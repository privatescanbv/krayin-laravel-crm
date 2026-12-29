/** Een gesprek mag alleen open als het in de eigen lijst van de patiënt staat. */
export function magEigenGesprek(id: string, eigenIds: ReadonlySet<string>): boolean {
  return Boolean(id) && eigenIds.has(id)
}
