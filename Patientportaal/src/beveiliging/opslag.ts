/**
 * Bewaakt wat er in webstorage mag staan.
 *
 * Alleen weergavevoorkeuren en cookiekeuze zijn toegestaan.
 * Tokens, namen, dossiergegevens of berichten horen hier niet.
 */

const TOEGESTANE_SLEUTELS = new Set([
  'pp.a11y.contrast',
  'pp.a11y.letters',
  'pp.a11y.compact',
  'pp.cookies.keuze',
  'pp.cookies.ts',
  'pp.theme.merk',
  'pp.sidebar.ingeklapt',
  'pp.onboarding.klaar',
  'pp.taal',
  'pp.voorwaarden.versie',
])

const VERBODEN_PATRONEN = [
  /token/i,
  /refresh/i,
  /access/i,
  /patient/i,
  /dossier/i,
  /bericht/i,
  /naam/i,
  /bsn/i,
  /jwt/i,
  /secret/i,
]

export function isToegestaneOpslagSleutel(sleutel: string): boolean {
  if (TOEGESTANE_SLEUTELS.has(sleutel)) return true
  return false
}

export function bevatVerbodenOpslagPatroon(sleutel: string): boolean {
  return VERBODEN_PATRONEN.some((patroon) => patroon.test(sleutel))
}

export function veiligLezen(sleutel: string): string | null {
  if (!isToegestaneOpslagSleutel(sleutel)) return null
  try {
    return localStorage.getItem(sleutel)
  } catch {
    return null
  }
}

export function veiligSchrijven(sleutel: string, waarde: string): void {
  if (!isToegestaneOpslagSleutel(sleutel)) {
    throw new Error('Opslagsleutel is niet toegestaan')
  }
  if (bevatVerbodenOpslagPatroon(sleutel) && !TOEGESTANE_SLEUTELS.has(sleutel)) {
    throw new Error('Opslagsleutel bevat een verboden patroon')
  }
  localStorage.setItem(sleutel, waarde)
}

/**
 * Controleert of de huidige localStorage patiëntvelden bevat.
 * Gebruikt in tests en als runtime-check na logout.
 */
export function vindVerbodenOpslagSleutels(): string[] {
  const gevonden: string[] = []
  try {
    for (let i = 0; i < localStorage.length; i += 1) {
      const sleutel = localStorage.key(i)
      if (!sleutel) continue
      if (!isToegestaneOpslagSleutel(sleutel) || bevatVerbodenOpslagPatroon(sleutel)) {
        if (!TOEGESTANE_SLEUTELS.has(sleutel)) {
          gevonden.push(sleutel)
        }
      }
    }
  } catch {
    /* storage niet beschikbaar */
  }
  return gevonden
}
