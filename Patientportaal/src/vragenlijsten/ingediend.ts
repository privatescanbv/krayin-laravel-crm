/**
 * Lokaal ingediende vragenlijsten in deze browsersessie.
 * Het CRM zet de formulierstatus nog niet op verzonden; zonder deze markering
 * blijft de vragenlijst een open taak op het dashboard.
 * Alleen geheugen: geen vragenlijst-id's in webstorage.
 */

const geheugen = new Set<string>()

export function markeerVragenlijstIngediend(id: string): void {
  if (!id) return
  geheugen.add(id)
}

export function isVragenlijstIngediend(id: string): boolean {
  return Boolean(id) && geheugen.has(id)
}

export function wisIngediendeVragenlijsten(): void {
  geheugen.clear()
}
