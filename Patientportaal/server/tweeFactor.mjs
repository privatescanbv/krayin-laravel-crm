/**
 * Server-side tweestapsverificatie.
 * De OTP wordt hier gemaakt en alleen als hash bewaard.
 * Na succes krijgt de browser een httpOnly-cookie die de API-proxy eist.
 */

import { createHmac, randomBytes, randomInt, timingSafeEqual } from 'node:crypto'
import { veiligeFetch } from './proxyBeveiliging.mjs'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

export const TWEE_FACTOR_COOKIE = 'pp_2fa'
export const SESSIE_COOKIE = 'pp_sid'
const OTP_TTL_MS = 10 * 60 * 1000
const OTP_MAX_POGINGEN = 5
const COOKIE_MAX_SEC = 8 * 60 * 60

/** @type {Map<string, { hash: string, exp: number, pogingen: number }>} */
const otpStore = new Map()

let geheugenGeheim = ''

function geheimPad(env = process.env) {
  const gekozen = typeof env.AUTH_SECRET_FILE === 'string' ? env.AUTH_SECRET_FILE.trim() : ''
  if (gekozen) return gekozen
  return join(dirname(fileURLToPath(import.meta.url)), '.data', 'auth-secret')
}

export async function leesAuthGeheim(env = process.env) {
  const uitEnv = typeof env.AUTH_SESSIE_SECRET === 'string' ? env.AUTH_SESSIE_SECRET.trim() : ''
  if (uitEnv.length >= 32) return uitEnv
  if (geheugenGeheim) return geheugenGeheim
  const pad = geheimPad(env)
  try {
    const bestaand = (await readFile(pad, 'utf8')).trim()
    if (bestaand.length >= 32) {
      geheugenGeheim = bestaand
      return bestaand
    }
  } catch {
    /* nieuw geheim */
  }
  const nieuw = randomBytes(32).toString('hex')
  try {
    await mkdir(dirname(pad), { recursive: true, mode: 0o700 })
    await writeFile(pad, nieuw, { encoding: 'utf8', mode: 0o600 })
  } catch {
    /* alleen geheugen als schijf niet schrijfbaar is */
  }
  geheugenGeheim = nieuw
  return nieuw
}

function hmac(geheim, waarde) {
  return createHmac('sha256', geheim).update(waarde).digest('base64url')
}

function gelijk(a, b) {
  const links = Buffer.from(String(a))
  const rechts = Buffer.from(String(b))
  if (links.length !== rechts.length) return false
  return timingSafeEqual(links, rechts)
}

export function maakOtp() {
  return String(randomInt(100000, 1000000))
}

export async function bewaarOtp(env, sub, code) {
  const geheim = await leesAuthGeheim(env)
  otpStore.set(sub, {
    hash: hmac(geheim, `otp|${sub}|${code}`),
    exp: Date.now() + OTP_TTL_MS,
    pogingen: 0,
  })
}

export function heeftGeldigeOtp(sub) {
  const rij = otpStore.get(sub)
  if (!rij || Date.now() > rij.exp) {
    if (rij) otpStore.delete(sub)
    return false
  }
  return true
}

export async function verifieerOtp(env, sub, code) {
  const rij = otpStore.get(sub)
  if (!rij || Date.now() > rij.exp) {
    otpStore.delete(sub)
    return false
  }
  if (rij.pogingen >= OTP_MAX_POGINGEN) {
    otpStore.delete(sub)
    return false
  }
  rij.pogingen += 1
  const geheim = await leesAuthGeheim(env)
  const verwacht = hmac(geheim, `otp|${sub}|${String(code || '').trim()}`)
  if (!gelijk(rij.hash, verwacht)) {
    if (rij.pogingen >= OTP_MAX_POGINGEN) otpStore.delete(sub)
    return false
  }
  otpStore.delete(sub)
  return true
}

export function wisOtp(sub) {
  if (sub) otpStore.delete(sub)
}

export function nieuweSessieId() {
  return randomBytes(16).toString('base64url')
}

export function leesCookieWaarde(req, naam) {
  const header = req.headers.cookie ?? ''
  for (const deel of header.split(';')) {
    const i = deel.indexOf('=')
    if (i < 0) continue
    if (deel.slice(0, i).trim() !== naam) continue
    return deel.slice(i + 1).trim()
  }
  return ''
}

export function leesSessieId(req) {
  const ruw = leesCookieWaarde(req, SESSIE_COOKIE)
  return /^[A-Za-z0-9_-]{16,64}$/.test(ruw) ? ruw : ''
}

export function sessieCookieRegel(waarde, secure, maxAge = COOKIE_MAX_SEC) {
  const delen = [
    `${SESSIE_COOKIE}=${waarde}`,
    'Path=/',
    'HttpOnly',
    'SameSite=Strict',
    `Max-Age=${maxAge}`,
  ]
  if (secure) delen.push('Secure')
  return delen.join('; ')
}

export async function maakTweeFactorCookieWaarde(env, sub, sessieId) {
  if (!sub || !sessieId) return ''
  const geheim = await leesAuthGeheim(env)
  const exp = Math.floor(Date.now() / 1000) + COOKIE_MAX_SEC
  const payload = `${sub}.${exp}.${sessieId}`
  return `${Buffer.from(payload).toString('base64url')}.${hmac(geheim, payload)}`
}

export async function leesTweeFactorSubject(req, env = process.env) {
  const ruw = leesCookieWaarde(req, TWEE_FACTOR_COOKIE)
  const sessieId = leesSessieId(req)
  if (!ruw || !sessieId) return ''
  const punt = ruw.lastIndexOf('.')
  if (punt < 1) return ''
  const payloadDeel = ruw.slice(0, punt)
  const sig = ruw.slice(punt + 1)
  let payload = ''
  try {
    payload = Buffer.from(payloadDeel, 'base64url').toString('utf8')
  } catch {
    return ''
  }
  const delen = payload.split('.')
  if (delen.length < 3) return ''
  const gebonden = delen.pop()
  const exp = Number(delen.pop())
  const sub = delen.join('.')
  if (!sub || !Number.isFinite(exp) || exp * 1000 < Date.now()) return ''
  if (!gebonden || !gelijk(gebonden, sessieId)) return ''
  const geheim = await leesAuthGeheim(env)
  if (!gelijk(sig, hmac(geheim, payload))) return ''
  return sub
}

export async function tweeFactorPastBijVerzoek(req, env = process.env, subject = '') {
  const cookieSub = await leesTweeFactorSubject(req, env)
  return Boolean(cookieSub && subject && cookieSub === subject)
}

export function zetTweeFactorCookie(res, waarde, secure) {
  const delen = [
    `${TWEE_FACTOR_COOKIE}=${waarde}`,
    'Path=/',
    'HttpOnly',
    'SameSite=Strict',
    `Max-Age=${COOKIE_MAX_SEC}`,
  ]
  if (secure) delen.push('Secure')
  res.setHeader('Set-Cookie', delen.join('; '))
}

export function wisTweeFactorCookieHeader(secure) {
  const delen = [`${TWEE_FACTOR_COOKIE}=`, 'Path=/', 'HttpOnly', 'SameSite=Strict', 'Max-Age=0']
  if (secure) delen.push('Secure')
  return delen.join('; ')
}

export async function leesKeycloakProfiel(env, token) {
  const url = (env.VITE_KEYCLOAK_URL || env.KEYCLOAK_URL || '').replace(/\/$/, '')
  const realm = env.VITE_KEYCLOAK_REALM || env.KEYCLOAK_REALM || 'crm'
  if (!url || !token || !/^[A-Za-z0-9._-]{1,64}$/.test(realm)) return null
  try {
    const doel = new URL(url)
    const lokaal = doel.hostname === 'localhost' || doel.hostname === '127.0.0.1'
    if (doel.protocol !== 'https:' && !(lokaal && doel.protocol === 'http:')) return null
  } catch {
    return null
  }
  let response
  try {
    response = await veiligeFetch(
      `${url}/realms/${encodeURIComponent(realm)}/protocol/openid-connect/userinfo`,
      {
        headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
        timeoutMs: 8_000,
      },
    )
  } catch {
    return null
  }
  if (!response.ok) return null
  const data = await response.json().catch(() => ({}))
  const sub = typeof data.sub === 'string' ? data.sub : ''
  const email = typeof data.email === 'string' ? data.email : ''
  if (!sub) return null
  return { sub, email }
}

function veiligeCrmTekst(tekst) {
  return String(tekst || '')
    .replace(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi, '[email]')
    .replace(/\b\d{6}\b/g, '[code]')
    .slice(0, 220)
}

export async function verstuurTweeFactorMail(env, profiel, code) {
  const upstream = (env.CRM_UPSTREAM || env.VITE_CRM_API_URL || '').replace(/\/$/, '')
  const key = env.CRM_API_KEY || ''
  if (!upstream || !key || !profiel?.email) {
    console.warn('[portaal:2fa] mail-config-ontbreekt')
    return false
  }
  let response
  try {
    const doel = new URL(upstream)
    if (doel.protocol !== 'https:' && doel.hostname !== 'localhost' && doel.hostname !== '127.0.0.1') {
      console.warn('[portaal:2fa] mail-config-ontbreekt')
      return false
    }
    response = await veiligeFetch(`${upstream.replace(/\/$/, '')}/api/two-factor/code`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-API-KEY': key,
      },
      body: JSON.stringify({
        email: profiel.email,
        code,
        keycloak_user_id: profiel.sub,
      }),
      timeoutMs: 15_000,
    })
  } catch {
    console.warn('[portaal:2fa] crm-onbereikbaar')
    return false
  }
  const tekst = await response.text().catch(() => '')
  console.warn('[portaal:2fa] crm-status', response.status, veiligeCrmTekst(tekst))
  return response.ok
}
