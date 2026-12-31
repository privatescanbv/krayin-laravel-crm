/**
 * Item-id's in het patiëntpad moeten in de eigen lijst van die patiënt staan.
 * Een geraden id van een andere gebruiker gaat niet door naar het CRM.
 */

import { createHash } from 'node:crypto'
import { veiligeFetch } from './proxyBeveiliging.mjs'

const LIJST_TTL_MS = 5_000
/** @type {Map<string, { tot: number, ids: Set<string> }>} */
const lijstCache = new Map()

const GERESERVEERD = new Set(['mark_as_read', 'invitations', 'current', 'verify'])

export function resourceEis(pad) {
  const match = String(pad || '').match(
    /^\/api\/patient\/(?:me|[A-Za-z0-9._-]{1,128})(?:\/mandates\/([A-Za-z0-9._-]{1,128}))?\/(documents|appointments|sales|forms|messages|notifications|address-book|mandates|shares|info-cards|email-change-requests)\/([A-Za-z0-9._-]{1,128})(?:\/|$)/,
  )
  if (!match) return null
  if (GERESERVEERD.has(match[3])) return null
  return { soort: match[2], id: match[3], mandateId: match[1] || '' }
}

export function patientBasis(pad) {
  const match = String(pad || '').match(
    /^(\/api\/patient\/(?:me|[A-Za-z0-9._-]{1,128})(?:\/mandates\/[A-Za-z0-9._-]{1,128})?)(?:\/|$)/,
  )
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
    if (item && item.card_id != null && item.card_id !== '') ids.add(String(item.card_id))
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

function saleIdUitQuery(query) {
  const params = new URLSearchParams(String(query || ''))
  const saleId = params.get('sale_id') || ''
  return /^\d+$/.test(saleId) ? saleId : ''
}

async function idsVanLijst(upstream, token, basis, soort, query = '') {
  const saleId = soort === 'info-cards' ? saleIdUitQuery(query) : ''
  if (soort === 'info-cards' && !saleId) return null
  const sleutel = `${createHash('sha256').update(token).digest('hex')}|${basis}|${soort}|${saleId}`
  const cached = lijstCache.get(sleutel)
  if (cached && cached.tot > Date.now()) return cached.ids
  const ids = new Set()
  if (soort === 'email-change-requests') {
    const json = await leesJson(upstream, token, `${basis}/email-change-requests/current`)
    if (!json) return null
    const id = json?.data?.id ?? json?.id
    if (id != null && id !== '') ids.add(String(id))
    lijstCache.set(sleutel, { tot: Date.now() + LIJST_TTL_MS, ids })
    return ids
  }
  for (let page = 1; page <= 20; page += 1) {
    const extra = saleId ? `&sale_id=${saleId}` : ''
    const json = await leesJson(upstream, token, `${basis}/${soort}?per_page=100&page=${page}${extra}`)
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

async function saleIdHoortBijSessie(upstream, token, basis, query) {
  const saleId = saleIdUitQuery(query)
  if (!saleId) return true
  const sales = await idsVanLijst(upstream, token, basis, 'sales')
  return Boolean(sales && sales.has(saleId))
}

async function gesprekHoortBijSessie(upstream, token, basis, pad) {
  const match = String(pad || '').match(/\/conversations\/([A-Za-z0-9._-]{1,128})(?:\/|$)/)
  if (!match) return true
  const [conversations, messages] = await Promise.all([
    leesJson(upstream, token, `${basis}/conversations`),
    leesJson(upstream, token, `${basis}/messages?per_page=100`),
  ])
  if (!conversations && !messages) return false
  return gesprekIdsUit(conversations, messages).has(match[1])
}

export async function eigenResourceOntbreekt(pad, upstream, token, query = '') {
  const basisVoorQuery = patientBasis(pad)
  if (basisVoorQuery && !(await saleIdHoortBijSessie(upstream, token, basisVoorQuery, query))) return true
  if (basisVoorQuery && !(await gesprekHoortBijSessie(upstream, token, basisVoorQuery, pad))) return true

  const uitnodiging = String(pad || '').match(
    /^\/api\/patient\/me\/mandates\/invitations\/([A-Za-z0-9._-]{1,128})(?:\/|$)/,
  )
  if (uitnodiging) {
    const json = await leesJson(upstream, token, '/api/patient/me/mandates/invitations')
    if (!json) return true
    return !idsUitLijst(json).has(uitnodiging[1])
  }

  const eis = resourceEis(pad)
  if (!eis) {
    const mandaat = String(pad || '').match(
      /^\/api\/patient\/me\/mandates\/([A-Za-z0-9._-]{1,128})(?:\/|$)/,
    )
    if (!mandaat || mandaat[1] === 'invitations') return false
    const ids = await idsVanLijst(upstream, token, '/api/patient/me', 'mandates')
    if (!ids) return true
    return !ids.has(mandaat[1])
  }
  const basis = patientBasis(pad)
  if (!basis) return true
  if (eis.mandateId) {
    const mandaten = await idsVanLijst(upstream, token, '/api/patient/me', 'mandates')
    if (!mandaten || !mandaten.has(eis.mandateId)) return true
  }
  const ids = await idsVanLijst(upstream, token, basis, eis.soort, query)
  if (!ids) return true
  return !ids.has(eis.id)
}

export async function mandaatSchrijvenGeweigerd(pad, methode, upstream, token) {
  const schrijven = !['GET', 'HEAD'].includes(String(methode || 'GET').toUpperCase())
  if (!schrijven) return false
  const match = String(pad || '').match(/^\/api\/patient\/me\/mandates\/([A-Za-z0-9._-]{1,128})\//)
  if (!match || match[1] === 'invitations') return false
  const json = await leesJson(upstream, token, `/api/patient/me/mandates/${encodeURIComponent(match[1])}`)
  const rij = json && typeof json === 'object' && json.data && typeof json.data === 'object' ? json.data : json
  return !rij || rij.can_act !== true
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
  if (/\/shares$/.test(String(pad || '')) && type.includes('application/json') && body?.length) {
    try {
      const json = JSON.parse(Buffer.from(body).toString('utf8'))
      const documentIds = Array.isArray(json?.document_ids) ? json.document_ids.map((id) => String(id)) : []
      if (documentIds.length === 0) return true
      const eigen = await idsVanLijst(upstream, token, basis, 'documents')
      if (!eigen || documentIds.some((id) => !eigen.has(id))) return true
    } catch {
      return true
    }
  }
  return false
}
