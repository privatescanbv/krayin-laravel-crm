/**
 * Mappers voor de ACC-routes onder api/patient/me.
 * Vormen volgen het CRM-contract; geen patiëntgegevens loggen.
 */

import type {
  AdresboekContact,
  DeelRegistratie,
  Infokaart,
  Machtiging,
  ToegangHistorieItem,
  ToegangOverzicht,
} from '../types'

function tekst(waarde: unknown): string {
  if (typeof waarde === 'string') return waarde.trim()
  if (typeof waarde === 'number' && Number.isFinite(waarde)) return String(waarde)
  return ''
}

function lijst(raw: unknown): unknown[] {
  if (Array.isArray(raw)) return raw
  if (raw && typeof raw === 'object' && Array.isArray((raw as { data?: unknown }).data)) {
    return (raw as { data: unknown[] }).data
  }
  return []
}

function dataVan(raw: unknown): Record<string, unknown> | null {
  if (!raw || typeof raw !== 'object') return null
  const rij = raw as { data?: unknown }
  if (rij.data && typeof rij.data === 'object' && !Array.isArray(rij.data)) {
    return rij.data as Record<string, unknown>
  }
  return raw as Record<string, unknown>
}

const STATUS_MACHTIGING: Record<string, Machtiging['status']> = {
  active: 'actief',
  pending: 'in-afwachting',
  declined: 'afgewezen',
  revoked: 'ingetrokken',
  expired: 'verlopen',
  cancelled: 'geannuleerd',
}

export function mapMachtiging(raw: unknown): Machtiging | null {
  const rij = dataVan(raw)
  if (!rij) return null
  const id = tekst(rij.id)
  if (!id) return null
  const sale = rij.sale && typeof rij.sale === 'object' ? (rij.sale as { id?: unknown; label?: unknown }) : null
  const rechten = Array.isArray(rij.permissions) ? rij.permissions.map(tekst).filter(Boolean) : []
  return {
    id,
    naam: tekst(rij.name) || 'Gemachtigde',
    email: tekst(rij.email),
    doel: tekst(rij.purpose),
    status: STATUS_MACHTIGING[tekst(rij.status)] ?? 'in-afwachting',
    rechten,
    sinds: tekst(rij.since) || undefined,
    richting: tekst(rij.direction) === 'incoming' ? 'inkomend' : 'uitgaand',
    canAct: rij.can_act === true,
    saleId: sale ? tekst(sale.id) || undefined : undefined,
    saleLabel: sale ? tekst(sale.label) || undefined : undefined,
    geldigTot: tekst(rij.valid_until) || undefined,
  }
}

export function mapMachtigingen(raw: unknown): Machtiging[] {
  return lijst(raw)
    .map(mapMachtiging)
    .filter((item): item is Machtiging => item != null)
}

export interface UitnodigingWeergave {
  naam: string
  doel: string
  rechten: string[]
  canAct: boolean
  status: string
  geldigTot?: string
}

export function mapUitnodiging(raw: unknown): UitnodigingWeergave | null {
  const rij = dataVan(raw)
  if (!rij) return null
  return {
    naam: tekst(rij.name) || 'Patiënt',
    doel: tekst(rij.purpose),
    rechten: Array.isArray(rij.permissions) ? rij.permissions.map(tekst).filter(Boolean) : [],
    canAct: rij.can_act === true,
    status: tekst(rij.status),
    geldigTot: tekst(rij.valid_until) || undefined,
  }
}

const STATUS_DEEL: Record<string, DeelRegistratie['status']> = {
  active: 'verzonden',
  revoked: 'ingetrokken',
  expired: 'verlopen',
}

export function mapDeel(raw: unknown): DeelRegistratie | null {
  const rij = dataVan(raw)
  if (!rij) return null
  const id = tekst(rij.id)
  if (!id) return null
  const ontvanger =
    rij.recipient && typeof rij.recipient === 'object'
      ? (rij.recipient as { name?: unknown; email?: unknown })
      : {}
  const documenten = Array.isArray(rij.documents) ? rij.documents : []
  return {
    id,
    ontvangerNaam: tekst(ontvanger.name) || 'Ontvanger',
    ontvangerEmail: tekst(ontvanger.email),
    documentIds: documenten
      .map((doc) => (doc && typeof doc === 'object' ? tekst((doc as { id?: unknown }).id) : ''))
      .filter(Boolean),
    status: STATUS_DEEL[tekst(rij.status)] ?? 'verzonden',
    gedeeldOp: tekst(rij.granted_at),
    geldigTot: tekst(rij.valid_until),
  }
}

export function mapDelen(raw: unknown): DeelRegistratie[] {
  return lijst(raw)
    .map(mapDeel)
    .filter((item): item is DeelRegistratie => item != null)
}

export function mapInfokaart(raw: unknown): Infokaart | null {
  const rij = dataVan(raw)
  if (!rij) return null
  const id = tekst(rij.card_id)
  if (!id) return null
  const status = tekst(rij.read_status)
  return {
    id,
    naam: tekst(rij.name) || 'Infokaart',
    versieId: tekst(rij.version_id),
    versie: tekst(rij.version),
    taal: tekst(rij.language) || 'nl',
    taalTerugval: rij.language_fallback === true,
    status: status === 'read' || status === 'updated' ? status : 'unread',
    inhoud: typeof rij.content === 'string' ? rij.content : undefined,
    inhoudOnleesbaar: rij.content_unreadable === true,
    gepubliceerdOp: tekst(rij.published_at) || undefined,
  }
}

export function mapInfokaarten(raw: unknown): Infokaart[] {
  return lijst(raw)
    .map(mapInfokaart)
    .filter((item): item is Infokaart => item != null)
}

export interface DossierContext {
  saleId: string
  label: string
  relatie: 'self' | 'delegate'
  scopes: string[]
  modules: string[]
  acties: string[]
  gesloten: boolean
}

export function mapDossierContext(raw: unknown): DossierContext | null {
  const rij = dataVan(raw)
  if (!rij) return null
  const sale = rij.sale && typeof rij.sale === 'object' ? (rij.sale as { id?: unknown; label?: unknown }) : null
  const saleId = sale ? tekst(sale.id) : ''
  if (!saleId) return null
  const access =
    rij.access && typeof rij.access === 'object'
      ? (rij.access as { relation?: unknown; scopes?: unknown })
      : {}
  const modules = Array.isArray(rij.modules) ? rij.modules : []
  const acties = Array.isArray(rij.actions) ? rij.actions : []
  return {
    saleId,
    label: sale ? tekst(sale.label) : '',
    relatie: tekst(access.relation) === 'delegate' ? 'delegate' : 'self',
    scopes: Array.isArray(access.scopes) ? access.scopes.map(tekst).filter(Boolean) : [],
    modules: modules
      .map((item) => (item && typeof item === 'object' ? tekst((item as { id?: unknown }).id) : ''))
      .filter(Boolean),
    acties: acties
      .map((item) => (item && typeof item === 'object' ? tekst((item as { id?: unknown }).id) : ''))
      .filter(Boolean),
    gesloten: rij.is_closed === true,
  }
}

export function mapToegang(raw: unknown): ToegangOverzicht[] {
  return lijst(raw).map((item) => {
    const rij = item && typeof item === 'object' ? (item as Record<string, unknown>) : {}
    const sale = rij.sale && typeof rij.sale === 'object' ? (rij.sale as { id?: unknown; label?: unknown }) : {}
    const delegates = Array.isArray(rij.delegates) ? rij.delegates : []
    return {
      saleId: tekst(sale.id),
      saleLabel: tekst(sale.label),
      gemachtigden: delegates.map((d) => {
        const g = d && typeof d === 'object' ? (d as Record<string, unknown>) : {}
        return {
          mandateId: tekst(g.mandate_id),
          naam: tekst(g.name),
          rechten: Array.isArray(g.permissions) ? g.permissions.map(tekst).filter(Boolean) : [],
          canAct: g.can_act === true,
        }
      }),
    }
  })
}

export function mapToegangHistorie(raw: unknown): { items: ToegangHistorieItem[]; volgende: string | null } {
  const meta = raw && typeof raw === 'object' ? (raw as { meta?: { next_before?: unknown } }).meta : undefined
  const items = lijst(raw).map((item) => {
    const rij = item && typeof item === 'object' ? (item as Record<string, unknown>) : {}
    const actor = rij.actor && typeof rij.actor === 'object' ? (rij.actor as { label?: unknown }) : {}
    const sale = rij.sale && typeof rij.sale === 'object' ? (rij.sale as { label?: unknown }) : null
    return {
      id: tekst(rij.id),
      wanneer: tekst(rij.occurred_at),
      actor: tekst(actor.label) || 'Onbekend',
      actie: tekst(rij.action),
      uitkomst: tekst(rij.outcome),
      dossier: sale ? tekst(sale.label) || undefined : undefined,
    }
  })
  const volgende = meta?.next_before == null || meta.next_before === '' ? null : tekst(meta.next_before)
  return { items, volgende }
}

export interface EmailWijziging {
  id: string
  nieuwEmail: string
  status: string
  statusLabel: string
  verlooptOp?: string
}

export function mapEmailWijziging(raw: unknown): EmailWijziging | null {
  const rij = dataVan(raw)
  if (!rij || !tekst(rij.id)) return null
  return {
    id: tekst(rij.id),
    nieuwEmail: tekst(rij.new_email),
    status: tekst(rij.status),
    statusLabel: tekst(rij.status_label) || tekst(rij.status),
    verlooptOp: tekst(rij.expires_at) || undefined,
  }
}

export function mapGedeeldDocument(raw: unknown): {
  id: string
  titel: string
  bestandsnaam?: string
} | null {
  const rij = raw && typeof raw === 'object' ? (raw as Record<string, unknown>) : null
  if (!rij) return null
  const id = tekst(rij.id)
  if (!id) return null
  return {
    id,
    titel: tekst(rij.title) || tekst(rij.file_name) || 'Document',
    bestandsnaam: tekst(rij.file_name) || undefined,
  }
}

export function mapGedeeldeDocumenten(raw: unknown): Array<{ id: string; titel: string; bestandsnaam?: string }> {
  return lijst(raw)
    .map(mapGedeeldDocument)
    .filter((item): item is { id: string; titel: string; bestandsnaam?: string } => item != null)
}

/** Alleen om het adresboektype in dit bestand te houden voor latere uitbreiding. */
export type AccAdresboek = AdresboekContact
