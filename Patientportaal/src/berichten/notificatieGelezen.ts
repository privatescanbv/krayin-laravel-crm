/**
 * Lokaal bijhouden welke meldingen in deze sessie zijn gezien.
 * Nodig als het CRM een melding niet laat wegklikken.
 */

const gelezenIds = new Set<string>()

export function isNotificatieLokaalGelezen(id: string): boolean {
  return gelezenIds.has(id)
}

export function markeerNotificatieLokaalGelezen(id: string): void {
  if (!id) return
  gelezenIds.add(id)
}

export function wisNotificatieGelezenLokaal(): void {
  gelezenIds.clear()
}
