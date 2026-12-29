/**
 * Item-id's in het patiëntpad moeten in de eigen lijst van die patiënt staan.
 * Een geraden id van een andere gebruiker gaat niet door naar het CRM.
 */

import { createHash } from 'node:crypto'
import { veiligeFetch } from './proxyBeveiliging.mjs'

const LIJST_TTL_MS = 5_000
/** @type {Map<string, { tot: number, ids: Set<string> }>} */
const lijstCache = new Map()

const GERESERVEERD = new Set(['mark_as_read'])

export function resourceEis(pad) {
  const match = String(pad || '').match(
    /^\/api\/patient\/(?:me|[A-Za-z0-9._-]{1,128})\/(documents|appointments|sales|forms|messages|notifications|address-book)\/([A-Za-z0-9._-]{1,128})(?:\/|$)/,
  )
  if (!match) return null
  if (GERESERVEERD.has(match[2])) return null
  return { soort: match[1], id: match[2] }
}

export function patientBasis(pad) {
  const match = String(pad || '').match(/^(\/api\/patient\/(?:me|[A-Za-z0-9._-]{1,128}))(?:\/|$)/)
  return match ? match[1] : ''
}

function lijstUit(json) {
  if (Array.isArray(json)) return json
  if (json && Array.isArray(json.data)) return json.data
  if (json && Array.isArray(json.notifications)) return json.notifications
  return []
}

export function idsUitLijst(json) {
  const ids = new Set()
  for (const item of lijstUit(json)) {
    if (item && item.id != null && item.id !== '') ids.add(String(item.id))
  }
  return ids
}

export function gesprekIdsUit(conversations, messages) {
  const ids = idsUitLijst(conversations)
  for (const item of lijstUit(messages)) {
    const gesprek = item?.conversation_id ?? item?.thread_id
    if (gesprek != null && gesprek !== '') ids.add(String(gesprek))
  }
  return ids
}

async function leesJson(upstream, token, pad) {
  const response = await veiligeFetch(`${upstream}${pad}`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    timeoutMs: 20_000,
  })
  if (!response.ok) return null
  return response.json().catch(() => null)
}

async function idsVanLijst(upstream, token, basis, soort) {
  const sleutel = `${createHash('sha256').update(token).digest('hex')}|${basis}|${soort}`
  const cached = lijstCache.get(sleutel)
  if (cached && cached.tot > Date.now()) return cached.ids
  const ids = new Set()
  for (let page = 1; page <= 20; page += 1) {
    const json = await leesJson(upstream, token, `${basis}/${soort}?per_page=100&page=${page}`)
    if (!json) return null
    const batch = idsUitLijst(json)
    for (const id of batch) ids.add(id)
    const laatste = Number(json?.meta?.last_page || json?.last_page || 1)
    if (!Number.isFinite(laatste) || page >= laatste || batch.size === 0) break
  }
  if (lijstCache.size > 200) {
    const nu = Date.now()
    for (const [bestaand, rij] of lijstCache) {
      if (rij.tot <= nu) lijstCache.delete(bestaand)
    }
  }
  lijstCache.set(sleutel, { tot: Date.now() + LIJST_TTL_MS, ids })
  return ids
}

export async function eigenResourceOntbreekt(pad, upstream, token) {
  const eis = resourceEis(pad)
  if (!eis) return false
  const basis = patientBasis(pad)
  if (!basis) return true
  const ids = await idsVanLijst(upstream, token, basis, eis.soort)
  if (!ids) return true
  return !ids.has(eis.id)
}

export async function vreemdGesprekOfTraject(pad, upstream, token, body, contentType) {
  const basis = patientBasis(pad)
  if (!basis) return false
  let gesprek = ''
  let traject = ''
  const type = String(contentType || '').toLowerCase()
  if (type.includes('application/json') && body?.length) {
    try {
      const json = JSON.parse(Buffer.from(body).toString('utf8'))
      gesprek = json?.conversation_id != null ? String(json.conversation_id) : ''
      traject = json?.sale_id != null ? String(json.sale_id) : json?.order_id != null ? String(json.order_id) : ''
    } catch {
      return true
    }
  } else if (type.includes('multipart/form-data') && body?.length) {
    const { veldUitMultipart } = await import('./uploadControle.mjs')
    gesprek = veldUitMultipart(body, contentType, 'conversation_id')
    traject = veldUitMultipart(body, contentType, 'sale_id') || veldUitMultipart(body, contentType, 'order_id')
  }
  if (gesprek) {
    if (!/^\d+$/.test(gesprek)) return true
    const [conversations, messages] = await Promise.all([
      leesJson(upstream, token, `${basis}/conversations`),
      leesJson(upstream, token, `${basis}/messages?per_page=100`),
    ])
    if (!gesprekIdsUit(conversations, messages).has(gesprek)) return true
  }
  if (traject) {
    if (!/^\d+$/.test(traject)) return true
    const ids = await idsVanLijst(upstream, token, basis, 'sales')
    if (!ids || !ids.has(traject)) return true
  }
  return false
}
