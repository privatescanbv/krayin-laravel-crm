/** Vorige stap in de vragenlijst. Stap 0 blijft op het overzicht. */
export function vorigeVragenlijstStap(stapIndex: number): number {
  return Math.max(0, stapIndex - 1)
}
