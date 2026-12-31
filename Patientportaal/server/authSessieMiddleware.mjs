/**
 * Same-origin auth-sessie: refresh-token in httpOnly-cookie.
 * Gebruikt door Vite (dev) en de lichte Node-proxy (Docker).
 * JS kan de cookie niet lezen (XSS); alleen /auth/sessie/* ziet hem.
 * Refresh-token wordt NOOIT in JSON naar de browser teruggegeven.
 */

import { leesVoorwaardenVersie, schrijfVoorwaardenVersie, isGeldigeVoorwaardenVersie } from './voorwaardenOpslag.mjs'
import { leesWachtwoordPolicy } from './wachtwoordPolicy.mjs'
import { clientSleutel, herkomstToegestaan, isSecureRequest, jwtSubject, leesBearer, veiligeFetch } from './proxyBeveiliging.mjs'
import { eisActiviteit, wisActiviteit } from './sessieActiviteit.mjs'
import {
  bewaarOtp,
  heeftGeldigeOtp,
  leesKeycloakProfiel,
  leesSessieId,
  leesTweeFactorSubject,
  maakOtp,
  maakTweeFactorCookieWaarde,
  nieuweSessieId,
  sessieCookieRegel,
  verifieerOtp,
  verstuurTweeFactorMail,
  wisOtp,
  wisTweeFactorCookieHeader,
} from './tweeFactor.mjs'

const COOKIE_NAAM = 'pp_rt'
const COOKIE_PAD = '/auth/sessie'
const MAX_LEEFTIJD_SEC = 8 * 60 * 60
const MAX_BODY_BYTES = 8_192
const RATE_WINDOW_MS = 60_000
const RATE_MAX = 30

/** @type {Map<string, { start: number, count: number }>} */
const rateBuckets = new Map()
/** @type {Map<string, { start: number, count: number }>} */
const loginBuckets = new Map()
/** @type {Map<string, { start: number, count: number }>} */
const tweeFactorBuckets = new Map()

function isTweeFactorBeperkt(sleutel, max, vensterMs) {
  const nu = Date.now()
  const bucket = tweeFactorBuckets.get(sleutel)
  if (!bucket || nu - bucket.start > vensterMs) {
    tweeFactorBuckets.set(sleutel, { start: nu, count: 1 })
    return false
  }
  bucket.count += 1
  return bucket.count > max
}

function isLoginBeperkt(req) {
  const key = clientSleutel(req)
  const nu = Date.now()
  const bucket = loginBuckets.get(key)
  if (!bucket || nu - bucket.start > RATE_WINDOW_MS) {
    loginBuckets.set(key, { start: nu, count: 1 })
    return false
  }
  bucket.count += 1
  return bucket.count > 10
}

function veiligeKeycloakBasis(env) {
  const ruw = String(env.VITE_KEYCLOAK_URL || env.KEYCLOAK_URL || '').replace(/\/$/, '')
  try {
    const url = new URL(ruw)
    const lokaal = url.hostname === 'localhost' || url.hostname === '127.0.0.1'
    if (url.protocol === 'https:') return ruw
    if (lokaal && url.protocol === 'http:') return ruw
  } catch {
    return ''
  }
  return ''
}

function veiligeNaam(waarde, fallback) {
  const tekst = String(waarde || fallback)
  return /^[A-Za-z0-9._-]{1,64}$/.test(tekst) ? tekst : ''
}

function isRateBeperkt(req) {
  const key = clientSleutel(req)
  const nu = Date.now()
  const bucket = rateBuckets.get(key)
  if (!bucket || nu - bucket.start > RATE_WINDOW_MS) {
    if (rateBuckets.size > 5000) {
      for (const [bestaand, rij] of rateBuckets) {
        if (nu - rij.start > RATE_WINDOW_MS) rateBuckets.delete(bestaand)
      }
    }
    rateBuckets.set(key, { start: nu, count: 1 })
    return false
  }
  bucket.count += 1
  return bucket.count > RATE_MAX
}

function leesBody(req) {
  return new Promise((resolve, reject) => {
    const stukken = []
    let totaal = 0
    req.on('data', (stuk) => {
      totaal += stuk.length
      if (totaal > MAX_BODY_BYTES) {
        reject(new Error('body-te-groot'))
        req.destroy()
        return
      }
      stukken.push(stuk)
    })
    req.on('end', () => {
      try {
        const raw = Buffer.concat(stukken).toString('utf8')
        resolve(raw ? JSON.parse(raw) : {})
      } catch (fout) {
        reject(fout)
      }
    })
    req.on('error', reject)
  })
}

function leesCookies(req) {
  const header = req.headers.cookie ?? ''
  const uit = {}
  for (const deel of header.split(';')) {
    const i = deel.indexOf('=')
    if (i < 0) continue
    const sleutel = deel.slice(0, i).trim()
    const waarde = deel.slice(i + 1).trim()
    if (!sleutel) continue
    try {
      uit[sleutel] = decodeURIComponent(waarde)
    } catch {
      uit[sleutel] = waarde
    }
  }
  return uit
}

function refreshCookieRegel(waarde, secure, maxAge) {
  const delen = [
    `${COOKIE_NAAM}=${waarde}`,
    `Path=${COOKIE_PAD}`,
    'HttpOnly',
    'SameSite=Strict',
    `Max-Age=${maxAge}`,
  ]
  if (secure) delen.push('Secure')
  return delen.join('; ')
}

function zetCookies(res, regels) {
  res.setHeader('Set-Cookie', regels)
}

function zetRefreshCookie(res, refreshToken, secure) {
  zetCookies(res, [refreshCookieRegel(encodeURIComponent(refreshToken), secure, MAX_LEEFTIJD_SEC)])
}

function wisSessieCookies(res, secure) {
  zetCookies(res, [
    refreshCookieRegel('', secure, 0),
    wisTweeFactorCookieHeader(secure),
    sessieCookieRegel('', secure, 0),
  ])
}

function maskeerEmail(email) {
  const schoon = String(email || '').trim()
  const at = schoon.indexOf('@')
  if (at < 1 || at === schoon.length - 1) return ''
  return `${schoon[0]}***${schoon.slice(at)}`
}

function json(res, status, body) {
  res.statusCode = status
  res.setHeader('Content-Type', 'application/json')
  res.setHeader('Cache-Control', 'no-store')
  res.end(JSON.stringify(body))
}

function noContent(res) {
  res.statusCode = 204
  res.setHeader('Cache-Control', 'no-store')
  res.end()
}

async function leesKeycloakSubject(env, token) {
  const profiel = await leesKeycloakProfiel(env, token)
  return profiel?.sub ?? ''
}

async function profielUitVerzoek(req, env, res, secure) {
  const bearer = leesBearer(req)
  if (bearer) return leesKeycloakProfiel(env, bearer)
  const refresh = leesCookies(req)[COOKIE_NAAM]
  if (!refresh) return null
  const { response, data } = await vernieuwBijKeycloak(env, refresh)
  if (!response.ok || typeof data.access_token !== 'string') return null
  if (typeof data.refresh_token === 'string' && data.refresh_token) {
    req.headers.cookie = String(req.headers.cookie || '').replace(
      new RegExp(`${COOKIE_NAAM}=[^;]*`),
      `${COOKIE_NAAM}=${encodeURIComponent(data.refresh_token)}`,
    )
    if (!String(req.headers.cookie).includes(`${COOKIE_NAAM}=`)) {
      req.headers.cookie = `${req.headers.cookie ? `${req.headers.cookie}; ` : ''}${COOKIE_NAAM}=${encodeURIComponent(data.refresh_token)}`
    }
    if (res) zetRefreshCookie(res, data.refresh_token, secure)
  }
  return leesKeycloakProfiel(env, data.access_token)
}

async function trekRefreshIn(env, refreshToken) {
  const url = veiligeKeycloakBasis(env)
  const realm = veiligeNaam(env.VITE_KEYCLOAK_REALM || env.KEYCLOAK_REALM, 'crm')
  const clientId = veiligeNaam(env.VITE_KEYCLOAK_CLIENT_ID || env.KEYCLOAK_CLIENT_ID, 'patient-portal')
  if (!url || !realm || !clientId || !refreshToken) return
  const body = new URLSearchParams({
    client_id: clientId,
    refresh_token: refreshToken,
  })
  await veiligeFetch(`${url}/realms/${encodeURIComponent(realm)}/protocol/openid-connect/logout`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body,
    timeoutMs: 10_000,
  }).catch(() => undefined)
}

async function vernieuwBijKeycloak(env, refreshToken) {
  const url = veiligeKeycloakBasis(env)
  const realm = veiligeNaam(env.VITE_KEYCLOAK_REALM || env.KEYCLOAK_REALM, 'crm')
  const clientId = veiligeNaam(env.VITE_KEYCLOAK_CLIENT_ID || env.KEYCLOAK_CLIENT_ID, 'patient-portal')
  if (!url || !realm || !clientId) {
    throw new Error('keycloak-url-ontbreekt')
  }
  const tokenUrl = `${url}/realms/${encodeURIComponent(realm)}/protocol/openid-connect/token`
  const body = new URLSearchParams({
    grant_type: 'refresh_token',
    client_id: clientId,
    refresh_token: refreshToken,
  })
  const response = await veiligeFetch(tokenUrl, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body,
    timeoutMs: 15_000,
  })
  const tekst = await response.text()
  let data = {}
  try {
    data = tekst ? JSON.parse(tekst) : {}
  } catch {
    data = {}
  }
  return { response, data }
}

/**
 * @param {import('http').IncomingMessage} req
 * @param {import('http').ServerResponse} res
 * @param {Record<string, string | undefined>} env
 * @returns {Promise<boolean>} true als het verzoek is afgehandeld
 */
export async function handelAuthSessie(req, res, env = process.env) {
  const pad = (req.url || '').split('?')[0]
  if (!pad.startsWith('/auth/sessie')) return false

  const methode = (req.method || 'GET').toUpperCase()
  const secure = isSecureRequest(req, env)

  if (pad === '/auth/sessie/wachtwoord-policy' && methode === 'GET') {
    try {
      const policy = await leesWachtwoordPolicy(env)
      json(res, 200, policy)
    } catch {
      json(res, 200, { beschikbaar: false, regels: [] })
    }
    return true
  }

  if (methode === 'OPTIONS') {
    res.statusCode = 204
    res.end()
    return true
  }

  if (isRateBeperkt(req)) {
    json(res, 429, { ok: false })
    return true
  }

  const mutatie = methode === 'POST' || methode === 'PUT' || methode === 'DELETE' || methode === 'PATCH'
  if (mutatie && !herkomstToegestaan(req)) {
    json(res, 403, { ok: false })
    return true
  }

  try {
    if (pad === '/auth/sessie/login' && methode === 'POST') {
      json(res, 410, { ok: false })
      return true
    }

    if (pad === '/auth/sessie/koppel' && methode === 'POST') {
      const type = String(req.headers['content-type'] || '')
      if (!type.toLowerCase().startsWith('application/json')) {
        json(res, 415, { ok: false })
        return true
      }
      let body = {}
      try {
        body = await leesBody(req)
      } catch {
        json(res, 400, { ok: false })
        return true
      }
      const access = typeof body.access_token === 'string' ? body.access_token : ''
      const refresh = typeof body.refresh_token === 'string' ? body.refresh_token : ''
      const sub = jwtSubject(access)
      if (!sub || !refresh || refresh.length > 4096 || access.length > 8192) {
        json(res, 400, { ok: false })
        return true
      }
      const url = veiligeKeycloakBasis(env)
      const realm = veiligeNaam(env.VITE_KEYCLOAK_REALM || env.KEYCLOAK_REALM, 'crm')
      const clientId = veiligeNaam(env.VITE_KEYCLOAK_CLIENT_ID || env.KEYCLOAK_CLIENT_ID, 'patient-portal')
      if (!url || !realm || !clientId) {
        json(res, 503, { ok: false })
        return true
      }
      let response
      try {
        response = await veiligeFetch(`${url}/realms/${encodeURIComponent(realm)}/protocol/openid-connect/token`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
            grant_type: 'refresh_token',
            client_id: clientId,
            refresh_token: refresh,
          }),
          timeoutMs: 15_000,
        })
      } catch {
        json(res, 502, { ok: false })
        return true
      }
      const data = await response.json().catch(() => ({}))
      if (!response.ok || typeof data.access_token !== 'string' || typeof data.refresh_token !== 'string') {
        json(res, 401, { ok: false })
        return true
      }
      if (jwtSubject(data.access_token) !== sub) {
        json(res, 401, { ok: false })
        return true
      }
      zetCookies(res, [
        refreshCookieRegel(encodeURIComponent(data.refresh_token), secure, MAX_LEEFTIJD_SEC),
        sessieCookieRegel(nieuweSessieId(), secure),
        wisTweeFactorCookieHeader(secure),
      ])
      json(res, 200, { ok: true, twee_factor_nodig: true })
      return true
    }

    if (pad === '/auth/sessie' && methode === 'POST') {
      // Refresh-token komt niet meer uit de browser. Alleen de server zet de cookie.
      json(res, 405, { ok: false })
      return true
    }

    if (pad === '/auth/sessie' && methode === 'DELETE') {
      const cookies = leesCookies(req)
      await trekRefreshIn(env, cookies[COOKIE_NAAM] || '')
      wisActiviteit(jwtSubject(leesBearer(req)))
      wisSessieCookies(res, secure)
      noContent(res)
      return true
    }

    if (pad === '/auth/sessie/2fa' && methode === 'GET') {
      const profiel = await profielUitVerzoek(req, env, res, secure)
      const cookieSub = await leesTweeFactorSubject(req, env)
      const geverifieerd = Boolean(profiel?.sub && cookieSub && profiel.sub === cookieSub)
      json(res, 200, {
        ok: true,
        geverifieerd,
        sessie: Boolean(profiel?.sub),
        adres: maskeerEmail(profiel?.email),
      })
      return true
    }

    if (pad === '/auth/sessie/2fa/verzend' && methode === 'POST') {
      const profiel = await profielUitVerzoek(req, env, res, secure)
      if (!profiel?.sub || !profiel.email) {
        json(res, 401, { ok: false })
        return true
      }
      let opnieuw = false
      try {
        const body = await leesBody(req)
        opnieuw = body?.opnieuw === true
      } catch {
        json(res, 400, { ok: false })
        return true
      }
      if (!opnieuw && heeftGeldigeOtp(profiel.sub)) {
        json(res, 200, { ok: true, hergebruikt: true })
        return true
      }
      if (
        isTweeFactorBeperkt(`2fa-verzend-ip:${clientSleutel(req)}`, 5, 15 * 60_000) ||
        isTweeFactorBeperkt(`2fa-verzend-sub:${profiel.sub}`, 5, 15 * 60_000)
      ) {
        json(res, 429, { ok: false })
        return true
      }
      const code = maakOtp()
      const verzonden = await verstuurTweeFactorMail(env, profiel, code)
      if (!verzonden) {
        json(res, 502, { ok: false })
        return true
      }
      await bewaarOtp(env, profiel.sub, code)
      json(res, 200, { ok: true })
      return true
    }

    if (pad === '/auth/sessie/2fa/verifieer' && methode === 'POST') {
      const profiel = await profielUitVerzoek(req, env, res, secure)
      if (!profiel?.sub) {
        json(res, 401, { ok: false })
        return true
      }
      let body = {}
      try {
        body = await leesBody(req)
      } catch {
        json(res, 400, { ok: false })
        return true
      }
      const code = typeof body.code === 'string' ? body.code.trim() : ''
      if (!/^[0-9]{6}$/.test(code)) {
        json(res, 400, { ok: false })
        return true
      }
      if (isTweeFactorBeperkt(`2fa-verifieer:${clientSleutel(req)}`, 10, 60_000)) {
        json(res, 429, { ok: false })
        return true
      }
      const goed = await verifieerOtp(env, profiel.sub, code)
      if (!goed) {
        json(res, 401, { ok: false })
        return true
      }
      const sessieId = leesSessieId(req)
      if (!sessieId) {
        json(res, 401, { ok: false })
        return true
      }
      const waarde = await maakTweeFactorCookieWaarde(env, profiel.sub, sessieId)
      eisActiviteit(profiel.sub, env)
      const refresh = leesCookies(req)[COOKIE_NAAM]
      if (!refresh) {
        json(res, 401, { ok: false })
        return true
      }
      const vernieuwd = await vernieuwBijKeycloak(env, refresh)
      if (!vernieuwd.response.ok || typeof vernieuwd.data.access_token !== 'string') {
        json(res, 401, { ok: false })
        return true
      }
      const nieuwRefresh =
        typeof vernieuwd.data.refresh_token === 'string' && vernieuwd.data.refresh_token
          ? vernieuwd.data.refresh_token
          : refresh
      zetCookies(res, [
        refreshCookieRegel(encodeURIComponent(nieuwRefresh), secure, MAX_LEEFTIJD_SEC),
        sessieCookieRegel(sessieId, secure),
        `pp_2fa=${waarde}; Path=/; HttpOnly; SameSite=Strict; Max-Age=${8 * 60 * 60}${secure ? '; Secure' : ''}`,
      ])
      json(res, 200, {
        ok: true,
        access_token: vernieuwd.data.access_token,
        id_token: vernieuwd.data.id_token,
        expires_in: vernieuwd.data.expires_in,
      })
      return true
    }

    if (pad === '/auth/sessie/2fa/poort' && methode === 'GET') {
      const token = leesBearer(req)
      const cookieSub = await leesTweeFactorSubject(req, env)
      const profiel = await leesKeycloakProfiel(env, token)
      if (cookieSub && profiel?.sub === cookieSub) {
        res.statusCode = 204
        res.setHeader('Cache-Control', 'no-store')
        res.end()
        return true
      }
      json(res, 401, { ok: false })
      return true
    }

    if (pad === '/auth/sessie/voorwaarden' && (methode === 'GET' || methode === 'PUT')) {
      const token = leesBearer(req)
      const userId = await leesKeycloakSubject(env, token)
      const cookieSub = await leesTweeFactorSubject(req, env)
      if (!userId || !cookieSub || cookieSub !== userId) {
        json(res, 401, { ok: false })
        return true
      }
      if (methode === 'GET') {
        const versie = await leesVoorwaardenVersie(userId, env)
        json(res, 200, { ok: true, versie })
        return true
      }
      let body = {}
      try {
        body = await leesBody(req)
      } catch {
        json(res, 400, { ok: false })
        return true
      }
      const versie = typeof body.versie === 'string' ? body.versie.trim() : ''
      if (!isGeldigeVoorwaardenVersie(versie)) {
        json(res, 400, { ok: false })
        return true
      }
      await schrijfVoorwaardenVersie(userId, versie, env)
      json(res, 200, { ok: true, versie })
      return true
    }

    if (pad === '/auth/sessie/vernieuw' && methode === 'POST') {
      const cookies = leesCookies(req)
      const refresh = cookies[COOKIE_NAAM]
      if (!refresh) {
        // Geen sessie is de normale uitgelogde stand, geen autorisatiefout.
        noContent(res)
        return true
      }
      const { response, data } = await vernieuwBijKeycloak(env, refresh)
      if (!response.ok || !data.access_token) {
        if (response.status === 400 || response.status === 401 || response.status === 403) {
          wisSessieCookies(res, secure)
        }
        json(res, response.status === 429 ? 429 : 401, { ok: false })
        return true
      }
      const sub = jwtSubject(data.access_token)
      if (!eisActiviteit(sub, env)) {
        await trekRefreshIn(env, refresh)
        wisSessieCookies(res, secure)
        json(res, 401, { ok: false })
        return true
      }
      const nieuwRefresh =
        typeof data.refresh_token === 'string' && data.refresh_token
          ? data.refresh_token
          : refresh
      const cookieSub = await leesTweeFactorSubject(req, env)
      if (!cookieSub || cookieSub !== sub) {
        zetRefreshCookie(res, nieuwRefresh, secure)
        json(res, 403, { ok: false, twee_factor_nodig: true })
        return true
      }
      zetRefreshCookie(res, nieuwRefresh, secure)
      // Geen refresh_token in JSON — blijft uitsluitend in httpOnly-cookie.
      json(res, 200, {
        access_token: data.access_token,
        id_token: data.id_token,
        expires_in: data.expires_in,
      })
      return true
    }

    json(res, 404, { ok: false })
    return true
  } catch {
    json(res, 500, { ok: false })
    return true
  }
}

/** Vite connect-middleware. */
export function maakAuthSessieViteMiddleware(env) {
  return async function authSessieMiddleware(req, res, next) {
    try {
      const afgehandeld = await handelAuthSessie(req, res, env)
      if (!afgehandeld) next()
    } catch (fout) {
      next(fout)
    }
  }
}
