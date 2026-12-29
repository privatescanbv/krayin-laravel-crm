/**
 * Onthoudt alleen dát er een sessie was, zonder tokens.
 * Na een herlaadbeurt zijn tokens weg; deze vlag laat de verloopmelding zien.
 */

const SLEUTEL = 'pp.sessie-actief'

export function markeerSessieActief(): void {
  try {
    sessionStorage.setItem(SLEUTEL, '1')
  } catch {
    /* sessiemelding blijft optioneel */
  }
}

export function hadActieveSessie(): boolean {
  try {
    return sessionStorage.getItem(SLEUTEL) === '1'
  } catch {
    return false
  }
}

export function wisSessieVlag(): void {
  try {
    sessionStorage.removeItem(SLEUTEL)
  } catch {
    /* stil */
  }
}
