import type { Bericht, BerichtConversatie } from '@/api/types'

export function normaliseerZoek(waarde: string): string {
  return waarde.trim().toLowerCase()
}

export function tekstPast(tekst: string, zoek: string): boolean {
  return zoek.length > 0 && tekst.toLowerCase().includes(zoek)
}

export function berichtPast(bericht: Bericht, zoek: string): boolean {
  if (tekstPast(bericht.tekst, zoek)) return true
  if (bericht.afzender && tekstPast(bericht.afzender, zoek)) return true
  return (bericht.bijlagen ?? []).some((bijlage) => tekstPast(bijlage.naam, zoek))
}

export function gesprekPast(
  gesprek: BerichtConversatie,
  berichten: Bericht[],
  zoek: string,
): boolean {
  if (!zoek) return true
  if (
    tekstPast(gesprek.titel, zoek) ||
    tekstPast(gesprek.categorie, zoek) ||
    tekstPast(gesprek.laatsteBericht, zoek) ||
    (gesprek.trajectLabel ? tekstPast(gesprek.trajectLabel, zoek) : false)
  ) {
    return true
  }
  return berichten.some((bericht) => bericht.conversatieId === gesprek.id && berichtPast(bericht, zoek))
}

export function berichtenVanGesprek(berichten: Bericht[], gesprekId: string): Bericht[] {
  return berichten.filter((bericht) => bericht.conversatieId === gesprekId)
}

export function eersteTreffer(berichten: Bericht[], zoek: string): Bericht | undefined {
  return berichten.find((bericht) => berichtPast(bericht, zoek))
}

export function snippetVan(tekst: string, zoek: string, max = 78): string {
  const schoon = tekst.replace(/\s+/g, ' ').trim()
  if (!schoon) return ''
  const index = schoon.toLowerCase().indexOf(zoek)
  if (index < 0) return schoon.length > max ? `${schoon.slice(0, max)}…` : schoon
  const start = Math.max(0, index - 16)
  const stuk = schoon.slice(start, start + max)
  return `${start > 0 ? '…' : ''}${stuk}${start + max < schoon.length ? '…' : ''}`
}
