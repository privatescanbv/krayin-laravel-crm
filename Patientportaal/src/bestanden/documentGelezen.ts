/**
 * Lokaal bijhouden welke documenten in deze sessie zijn bekeken,
 * zodat de blauwe ongelezen-stijl meteen verdwijnt (ook vóór CRM-roundtrip).
 */

const gelezenIds = new Set<string>()
const luisteraars = new Set<() => void>()

export function isDocumentLokaalGelezen(id: string): boolean {
  return gelezenIds.has(id)
}

export function markeerDocumentLokaalGelezen(id: string): void {
  if (!id || gelezenIds.has(id)) return
  gelezenIds.add(id)
  for (const fn of luisteraars) fn()
}

export function wisDocumentGelezenLokaal(): void {
  if (gelezenIds.size === 0) return
  gelezenIds.clear()
  for (const fn of luisteraars) fn()
}

/** Abonneer op wijzigingen (Bestanden-lijst hertekent). */
export function abonneerDocumentGelezen(fn: () => void): () => void {
  luisteraars.add(fn)
  return () => {
    luisteraars.delete(fn)
  }
}
