import type { Betaling, Merk, TrajectSale, Zorgtraject } from '@/api/types'
import type { CrmSale } from '@/api/mappers/patient'

function alsTekst(waarde: unknown): string {
  if (typeof waarde === 'string') return waarde.trim()
  if (typeof waarde === 'number' && Number.isFinite(waarde)) return String(waarde)
  return ''
}

export function leesBedrag(waarde: unknown): number | undefined {
  if (waarde && typeof waarde === 'object' && 'amount' in waarde) {
    const centen = Number((waarde as { amount?: unknown }).amount)
    if (Number.isFinite(centen)) return centen / 100
  }
  if (typeof waarde === 'number' && Number.isFinite(waarde)) return waarde
  if (typeof waarde !== 'string') return undefined
  const schoon = waarde.replace(/[^\d,.-]/g, '').trim()
  if (!schoon) return undefined
  const genormaliseerd = schoon.includes(',')
    ? schoon.replace(/\./g, '').replace(',', '.')
    : schoon
  const bedrag = Number(genormaliseerd)
  return Number.isFinite(bedrag) ? bedrag : undefined
}

export function formatBedrag(bedrag: number): string {
  return new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' }).format(bedrag)
}

export function isBetaaldStatus(status: unknown): boolean {
  const tekst =
    typeof status === 'object' && status
      ? alsTekst((status as { label?: unknown; id?: unknown }).label) ||
        alsTekst((status as { id?: unknown }).id)
      : alsTekst(status)
  return /^(paid|betaald|voldaan|received|ontvangen|completed)$/i.test(tekst)
}

export function betaalStatusTekst(status: unknown): string | undefined {
  if (typeof status === 'object' && status) {
    return alsTekst((status as { label?: unknown }).label) || alsTekst((status as { id?: unknown }).id) || undefined
  }
  return alsTekst(status) || undefined
}

export function betalingRegels(behandeling: string): Array<{ label: string }> {
  return behandeling
    .split(',')
    .map((deel) => deel.trim())
    .filter(Boolean)
    .map((label) => ({ label }))
}

export function bouwBetaling(input: {
  trajectId: string
  traject: Pick<Zorgtraject, 'titel' | 'merk'>
  sale?: TrajectSale
  detail?: CrmSale
  deadline?: string
  titel?: string
  behandeling?: string | null
}): Betaling {
  const behandeling = (input.behandeling || input.sale?.behandeling || input.traject.titel).trim()
  const bedrag = leesBedrag(input.detail?.outstanding_amount)
  const status = betaalStatusTekst(input.detail?.payment_status)
  const merk: Merk = input.sale?.merk || input.traject.merk
  return {
    trajectId: input.trajectId,
    titel: input.titel || 'Openstaande betaling',
    behandeling,
    merk,
    bedrag,
    bedragTekst: bedrag == null ? undefined : formatBedrag(bedrag),
    status,
    betaald: isBetaaldStatus(input.detail?.payment_status),
    deadline: input.deadline,
    regels: betalingRegels(behandeling),
  }
}
