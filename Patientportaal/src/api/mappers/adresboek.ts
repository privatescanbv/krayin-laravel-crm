/**
 * CRM-adresboek → portaalcontacten.
 * Contract: { id, name, email } of Nederlandse aliassen.
 */

import type { AdresboekContact } from '../types'

export interface CrmAdresboekContact {
  id?: string | number | null
  name?: string | null
  naam?: string | null
  email?: string | null
}

function tekst(waarde: unknown): string {
  return typeof waarde === 'string' ? waarde.trim() : ''
}

function alsRecord(waarde: unknown): Record<string, unknown> | null {
  if (!waarde || typeof waarde !== 'object' || Array.isArray(waarde)) return null
  return waarde as Record<string, unknown>
}

export function mapAdresboekContact(raw: CrmAdresboekContact | null | undefined): AdresboekContact | null {
  if (!raw) return null
  const id = raw.id == null ? '' : String(raw.id).trim()
  const naam = tekst(raw.name) || tekst(raw.naam)
  const email = tekst(raw.email)
  if (!id || !naam || !email) return null
  return { id, naam, email }
}

function contactenUitLijst(lijst: unknown): AdresboekContact[] {
  if (!Array.isArray(lijst)) return []
  return lijst
    .map((item) => mapAdresboekContact(alsRecord(item) as CrmAdresboekContact | null))
    .filter((item): item is AdresboekContact => item != null)
}

/** Leest GET /address-book: kale lijst, `{ data: [] }` of `{ data: { data: [] } }`. */
export function leesAdresboekLijst(raw: unknown): AdresboekContact[] {
  if (Array.isArray(raw)) return contactenUitLijst(raw)
  const bron = alsRecord(raw)
  if (!bron) return []
  if (Array.isArray(bron.data)) return contactenUitLijst(bron.data)
  const genest = alsRecord(bron.data)
  if (genest && Array.isArray(genest.data)) return contactenUitLijst(genest.data)
  return []
}

/** Leest POST/PUT-antwoord: contact, `{ data: contact }` of leeg. */
export function leesAdresboekContact(raw: unknown): AdresboekContact | null {
  const bron = alsRecord(raw)
  if (!bron) return null
  const direct = mapAdresboekContact(bron as CrmAdresboekContact)
  if (direct) return direct
  return mapAdresboekContact(alsRecord(bron.data) as CrmAdresboekContact | null)
}

export function adresboekBody(contact: { naam: string; email: string }): { name: string; email: string } {
  return {
    name: contact.naam.trim(),
    email: contact.email.trim(),
  }
}
