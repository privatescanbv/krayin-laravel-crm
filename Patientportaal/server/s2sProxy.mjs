/**
 * S2S-proxy voor Docker/nginx.
 * De API-key blijft in de Node-omgeving en komt niet in de nginx-config.
 * Alleen de allowlist; CRM-fouten gaan niet ruw terug naar de browser.
 */

import { isS2sPadToegestaan } from './s2sAllowlist.mjs'
import { s2sBodyFout } from './s2sBody.mjs'
import { clientSleutel, herkomstToegestaan } from './proxyBeveiliging.mjs'

const MAX_BODY = 8_192
const RATE_WINDOW_MS = 60_000
const RATE_MAX = 20
/** @type {Map<string, { start: number, count: number }>} */
const buckets = new Map()

function json(res, status, body) {
  res.statusCode = status
  res.setHeader('Content-Type', 'application/json')
  res.setHeader('Cache-Control', 'no-store')
  res.setHeader('X-Content-Type-Options', 'nosniff')
  res.end(JSON.stringify(body))
}

function beperkt(req) {
  const key = clientSleutel(req)
  const nu = Date.now()
  const bucket = buckets.get(key)
  if (!bucket || nu - bucket.start > RATE_WINDOW_MS) {
    buckets.set(key, { start: nu, count: 1 })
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
      if (totaal > MAX_BODY) {
        reject(new Error('body-te-groot'))
        req.destroy()
        return
      }
      stukken.push(stuk)
    })
    req.on('end', () => resolve(Buffer.concat(stukken).toString('utf8')))
    req.on('error', reject)
  })
}

function veiligeUpstream(env) {
  const ruw = String(env.CRM_UPSTREAM || env.VITE_CRM_API_URL || '').replace(/\/$/, '')
  try {
    const url = new URL(ruw)
    if (url.protocol === 'https:') return ruw
  } catch {
    return ''
  }
  return ''
}

/**
 * @returns {Promise<boolean>}
 */
export async function handelS2sProxy(req, res, env = process.env) {
  const rawUrl = req.url || ''
  const pad = rawUrl.split('?')[0] || ''
  if (!pad.startsWith('/crm-s2s')) return false

  const methode = String(req.method || 'GET').toUpperCase()
  if (methode === 'OPTIONS') {
    res.statusCode = 204
    res.setHeader('Cache-Control', 'no-store')
    res.end()
    return true
  }

  if (beperkt(req)) {
    json(res, 429, { ok: false })
    return true
  }

  if (methode !== 'POST' || !herkomstToegestaan(req)) {
    json(res, methode === 'POST' ? 403 : 404, { ok: false })
    return true
  }

  if (rawUrl.includes('?')) {
    json(res, 404, { ok: false })
    return true
  }

  const s2sPad = pad.replace(/^\/crm-s2s/, '') || '/'
  if (!isS2sPadToegestaan(methode, s2sPad)) {
    json(res, 404, { ok: false })
    return true
  }

  const type = String(req.headers['content-type'] || '').toLowerCase()
  if (!type.startsWith('application/json')) {
    json(res, 415, { ok: false })
    return true
  }

  const upstream = veiligeUpstream(env)
  const key = String(env.CRM_API_KEY || '')
  if (!upstream || !key) {
    json(res, 503, { ok: false })
    return true
  }

  let body = ''
  try {
    body = await leesBody(req)
  } catch {
    json(res, 400, { ok: false })
    return true
  }
  const schoonPad = s2sPad.startsWith('/api/') ? s2sPad.slice(4) : s2sPad
  if (s2sBodyFout(schoonPad.startsWith('/') ? schoonPad : `/${schoonPad}`, body)) {
    json(res, 400, { ok: false })
    return true
  }

  const doelPad = s2sPad.startsWith('/api/') ? s2sPad : `/api${s2sPad.startsWith('/') ? s2sPad : `/${s2sPad}`}`
  let upstreamRes
  try {
    upstreamRes = await fetch(`${upstream}${doelPad}`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: /\/share-links\/documents\/\d+\/(view|download)$/.test(s2sPad) ? '*/*' : 'application/json',
        'X-API-KEY': key,
      },
      body,
      redirect: 'manual',
      cache: 'no-store',
      signal: AbortSignal.timeout(15_000),
    })
  } catch {
    json(res, 502, { ok: false })
    return true
  }

  if (upstreamRes.status >= 300 && upstreamRes.status < 400) {
    json(res, 502, { ok: false })
    return true
  }

  const deel = schoonPad.startsWith('/share-links/')
  const bestand = /\/share-links\/documents\/\d+\/(view|download)$/.test(schoonPad)
  if (bestand) {
    const buffer = Buffer.from(await upstreamRes.arrayBuffer())
    if (buffer.length > 20 * 1024 * 1024) {
      json(res, 502, { ok: false })
      return true
    }
    if (!upstreamRes.ok) {
      json(res, upstreamRes.status === 429 ? 429 : upstreamRes.status === 404 ? 404 : 400, { ok: false })
      return true
    }
    const type = String(upstreamRes.headers.get('content-type') || 'application/pdf').split(';')[0].trim().toLowerCase()
    const pdf = buffer.length >= 4 && buffer.slice(0, 4).toString('latin1') === '%PDF'
    const jpeg = buffer.length >= 3 && buffer[0] === 0xff && buffer[1] === 0xd8 && buffer[2] === 0xff
    const png = buffer.length >= 4 && buffer[0] === 0x89 && buffer[1] === 0x50 && buffer[2] === 0x4e && buffer[3] === 0x47
    const toegestaan = new Set(['application/pdf', 'image/jpeg', 'image/png'])
    if (!toegestaan.has(type) || !(pdf || jpeg || png)) {
      json(res, 502, { ok: false })
      return true
    }
    res.statusCode = 200
    res.setHeader('Content-Type', pdf ? 'application/pdf' : jpeg ? 'image/jpeg' : 'image/png')
    res.setHeader('Cache-Control', 'no-store')
    res.setHeader('X-Content-Type-Options', 'nosniff')
    res.end(buffer)
    return true
  }

  const tekst = await upstreamRes.text()
  if (tekst.length > (deel ? 64_000 : 16_384)) {
    json(res, 502, { ok: false })
    return true
  }

  if (!upstreamRes.ok) {
    const status = upstreamRes.status
    json(res, deel && [404, 422, 429].includes(status) ? status : status === 429 ? 429 : 400, { ok: false })
    return true
  }

  let jsonBody
  try {
    jsonBody = tekst ? JSON.parse(tekst) : { ok: true }
  } catch {
    json(res, 502, { ok: false })
    return true
  }
  if (!jsonBody || typeof jsonBody !== 'object') {
    json(res, 502, { ok: false })
    return true
  }

  res.statusCode = upstreamRes.status
  res.setHeader('Content-Type', 'application/json')
  res.setHeader('Cache-Control', 'no-store')
  res.setHeader('X-Content-Type-Options', 'nosniff')
  res.end(JSON.stringify(jsonBody))
  return true
}

export function maakS2sProxyViteMiddleware(env) {
  return async function s2sProxyMiddleware(req, res, next) {
    try {
      const afgehandeld = await handelS2sProxy(req, res, env)
      if (!afgehandeld) next()
    } catch (fout) {
      next(fout)
    }
  }
}
