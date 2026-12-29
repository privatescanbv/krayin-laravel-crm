/**
 * Redactie van fouten voor gebruikers en logs.
 *
 * Medische inhoud, tokens en responsebodies horen nooit in een
 * gebruikersmelding of console-log. In productie ziet de patiënt
 * alleen een vaste, veilige zin.
 */

export const VEILIGE_FOUTMELDING =
  'Er is een technische storing. Probeer het later opnieuw of neem contact op.'

export const API_NIET_GEBOUWD_MELDING = 'API onderdeel moet nog worden gebouwd.'

export const GEEN_TOEGANG_MELDING =
  'Deze informatie is niet beschikbaar of u heeft geen toegang.'

/**
 * Zet een onbekende fout om naar een veilige gebruikersmelding.
 * Stacktraces en API-bodies worden nooit doorgelaten.
 */
export function naarVeiligeFoutmelding(fout: unknown): string {
  if (
    fout instanceof Error &&
    fout.message === API_NIET_GEBOUWD_MELDING
  ) {
    return API_NIET_GEBOUWD_MELDING
  }
  return VEILIGE_FOUTMELDING
}

/**
 * Logt uitsluitend een code/categorie, nooit de inhoud van de fout.
 */
export function logVeiligeFout(categorie: string, code?: string): void {
  if (import.meta.env.DEV) {
    // Alleen categorie en optionele code — geen body, token of patiëntnaam.
    console.warn(`[portaal:${categorie}]`, code ?? 'onbekend')
  }
}
