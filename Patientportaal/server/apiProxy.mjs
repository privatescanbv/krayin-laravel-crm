/**
 * Same-origin CRM-proxy.
 * Eist een bij Keycloak gecontroleerd Bearer-token, een geldige 2FA-cookie
 * en een eigen patiëntroute. Stuurt geen cookies of API-key naar het CRM.
 */

import {
  isToegestaneApiMethode,
  isToegestaanPatientApiPad,
  isVeiligeQuery,
  isVeiligApiPad,
  jwtSubject,
  leesBearer,
  veiligContentType,
  veiligVerzoekContentType,
} from './proxyBeveiliging.mjs'
import { leesKeycloakProfiel, tweeFactorPastBijVerzoek } from './tweeFactor.mjs'
import { eisActiviteit } from './sessieActiviteit.mjs'
import { uploadGeweigerd } from './uploadControle.mjs'
import { eigenResourceOntbreekt, mandaatSchrijvenGeweigerd, vreemdGesprekOfTraject } from './resourceEigendom.mjs'
import { clientSleutel } from './proxyBeveiliging.mjs'

const MAX_BODY = 21 * 1024 * 1024
const MAX_ANTWOORD = 25 * 1024 * 1024
const API_RATE_VENSTER_MS = 60_000
const API_RATE_MAX = 120
/** @type {Map<string, { start: number, count: number }>} */
const apiRate = new Map()

function apiRateBeperkt(req) {
  const sleutel = clientSleutel(req)
  const nu = Date.now()
  const bucket = apiRate.get(sleutel)
  if (!bucket || nu - bucket.start > API_RATE_VENSTER_MS) {
    apiRate.set(sleutel, { start: nu, count: 1 })
    return false
  }
  bucket.count += 1
  return bucket.count > API_RATE_MAX
}

function json(res, status, body) {
  res.statusCode = status
  res.setHeader('Content-Type', 'application/json')
  res.setHeader('Cache-Control', 'no-store')
  res.setHeader('X-Content-Type-Options', 'nosniff')
  res.end(JSON.stringify(body))
}

function leesBody(req) {
  return new Promise((resolve, reject) => {
    const stukken = []
    let totaal = 0
    req.on('data', (stuk) => {
      totaal += stuk.length
      if (totaal > MAX_BODY) {
        reject(new Error('body-te-groot'))
        req.destroy()
        return
      }
      stukken.push(stuk)
    })
    req.on('end', () => resolve(Buffer.concat(stukken)))
    req.on('error', reject)
  })
}

function mockPoortOpen(env) {
  return env.VITE_AUTH_MODE === 'mock' && env.NODE_ENV !== 'production'
}

/**
 * @returns {Promise<boolean>}
 */
export async function handelApiProxy(req, res, env = process.env) {
  const rawUrl = req.url || ''
  const vraag = rawUrl.indexOf('?')
  const pad = vraag >= 0 ? rawUrl.slice(0, vraag) : rawUrl
  const query = vraag >= 0 ? rawUrl.slice(vraag + 1) : ''
  if (!pad.startsWith('/api/') && pad !== '/api') return false

  const methode = String(req.method || 'GET').toUpperCase()
  if (methode === 'OPTIONS') {
    res.statusCode = 204
    res.setHeader('Cache-Control', 'no-store')
    res.end()
    return true
  }

  if (!isToegestaneApiMethode(methode) || !isVeiligApiPad(pad) || !isVeiligeQuery(query)) {
    json(res, 404, { ok: false })
    return true
  }

  if (apiRateBeperkt(req)) {
    json(res, 429, { ok: false })
    return true
  }

  const token = leesBearer(req)
  if (!token) {
    json(res, 401, { ok: false })
    return true
  }

  let sub = ''
  if (mockPoortOpen(env)) {
    sub = jwtSubject(token)
  } else {
    const profiel = await leesKeycloakProfiel(env, token)
    sub = profiel?.sub || ''
  }
  if (!sub) {
    json(res, 401, { ok: false })
    return true
  }

  if (!isToegestaanPatientApiPad(pad, sub)) {
    json(res, 404, { ok: false })
    return true
  }

  if (!mockPoortOpen(env)) {
    const poort = await tweeFactorPastBijVerzoek(req, env, sub)
    if (!poort) {
      json(res, 401, { ok: false })
      return true
    }
  }

  if (!eisActiviteit(sub, env)) {
    json(res, 401, { ok: false })
    return true
  }

  const upstreamRuw = (env.CRM_UPSTREAM || env.VITE_CRM_API_URL || '').replace(/\/$/, '')
  let upstream = ''
  try {
    const doelUrl = new URL(upstreamRuw)
    const lokaal = doelUrl.hostname === 'localhost' || doelUrl.hostname === '127.0.0.1'
    if (doelUrl.protocol === 'https:' || (lokaal && doelUrl.protocol === 'http:')) {
      upstream = upstreamRuw
    }
  } catch {
    upstream = ''
  }
  if (!upstream) {
    json(res, 503, { ok: false })
    return true
  }

  let body
  if (methode !== 'GET' && methode !== 'HEAD') {
    const type = veiligVerzoekContentType(req.headers['content-type'])
    if (!type) {
      json(res, 415, { ok: false })
      return true
    }
    try {
      body = await leesBody(req)
    } catch {
      json(res, 413, { ok: false })
      return true
    }
  }

  const doel = `${upstream}${pad}${query ? `?${query}` : ''}`
  const headers = {
    Accept: typeof req.headers.accept === 'string' ? req.headers.accept.slice(0, 200) : 'application/json',
    Authorization: `Bearer ${token}`,
  }
  if (body) {
    headers['Content-Type'] = veiligVerzoekContentType(req.headers['content-type'])
  }

  if (uploadGeweigerd(pad, req.headers['content-type'], body)) {
    json(res, 415, { ok: false })
    return true
  }

  try {
    if (await eigenResourceOntbreekt(pad, upstream, token, query)) {
      json(res, 404, { ok: false })
      return true
    }
    if (await vreemdGesprekOfTraject(pad, upstream, token, body, req.headers['content-type'])) {
      json(res, 404, { ok: false })
      return true
    }
    if (await mandaatSchrijvenGeweigerd(pad, methode, upstream, token)) {
      json(res, 403, { ok: false })
      return true
    }
  } catch {
    json(res, 502, { ok: false })
    return true
  }

  let upstreamRes
  try {
    upstreamRes = await fetch(doel, {
      method: methode,
      headers,
      body: body && body.length ? body : undefined,
      redirect: 'manual',
      cache: 'no-store',
      signal: AbortSignal.timeout(45_000),
    })
  } catch {
    json(res, 502, { ok: false })
    return true
  }

  if (upstreamRes.status >= 300 && upstreamRes.status < 400) {
    json(res, 502, { ok: false })
    return true
  }

  const veiligType = veiligContentType(upstreamRes.headers.get('content-type'))
  if (!veiligType && upstreamRes.status !== 204) {
    json(res, 502, { ok: false })
    return true
  }

  const buf = Buffer.from(await upstreamRes.arrayBuffer())
  if (buf.length > MAX_ANTWOORD) {
    json(res, 502, { ok: false })
    return true
  }
  res.statusCode = upstreamRes.status
  res.setHeader('Content-Type', veiligType || 'application/json')
  res.setHeader('Cache-Control', 'no-store')
  res.setHeader('X-Content-Type-Options', 'nosniff')
  res.setHeader('Referrer-Policy', 'no-referrer')
  res.end(buf)
  return true
}

export function maakApiProxyViteMiddleware(env) {
  return async function apiProxyMiddleware(req, res, next) {
    try {
      const afgehandeld = await handelApiProxy(req, res, env)
      if (!afgehandeld) next()
    } catch (fout) {
      next(fout)
    }
  }
}
