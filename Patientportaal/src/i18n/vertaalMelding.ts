import { en } from './en'
import { nl, type Vertalingen } from './nl'
import { leesVertalingen } from './index'

type Pad = string[]

function verzamel(waarde: unknown, pad: Pad, index: Map<string, Pad>): void {
  if (typeof waarde === 'string' && waarde) {
    if (!index.has(waarde)) index.set(waarde, pad)
    return
  }
  if (!waarde || typeof waarde !== 'object' || typeof waarde === 'function') return
  for (const [sleutel, kind] of Object.entries(waarde as Record<string, unknown>)) {
    verzamel(kind, [...pad, sleutel], index)
  }
}

function bouwIndex(): Map<string, Pad> {
  const index = new Map<string, Pad>()
  for (const catalogus of [nl, en]) {
    verzamel(catalogus.auth, ['auth'], index)
    verzamel(catalogus.validatie, ['validatie'], index)
    verzamel(catalogus.meldingen, ['meldingen'], index)
    verzamel(catalogus.login.mislukt, ['login', 'mislukt'], index)
    verzamel(catalogus.login.succes, ['login', 'succes'], index)
    verzamel(catalogus.vergeten.mislukt, ['vergeten', 'mislukt'], index)
    verzamel(catalogus.vergeten.succes, ['vergeten', 'succes'], index)
    verzamel(catalogus.voorwaarden.succes, ['voorwaarden', 'succes'], index)
    verzamel(catalogus.nav.uitgelogd, ['nav', 'uitgelogd'], index)
    verzamel(catalogus.a11y.opgeslagen, ['a11y', 'opgeslagen'], index)
  }
  return index
}

const INDEX = bouwIndex()

function leesPad(bron: Vertalingen, pad: Pad): string | undefined {
  let huidig: unknown = bron
  for (const stap of pad) {
    if (!huidig || typeof huidig !== 'object') return undefined
    huidig = (huidig as Record<string, unknown>)[stap]
  }
  return typeof huidig === 'string' ? huidig : undefined
}

const WACHTWOORD_MIN_NL = /^Gebruik minimaal (\d+) tekens\.$/
const WACHTWOORD_MIN_EN = /^Use at least (\d+) characters\.$/

/** Zet een bekende NL/EN-melding om naar de actieve taal. Onbekende tekst blijft staan. */
export function vertaalBekendeMelding(
  tekst: string,
  t: Vertalingen = leesVertalingen(),
): string {
  const pad = INDEX.get(tekst)
  if (pad) return leesPad(t, pad) ?? tekst
  const min = tekst.match(WACHTWOORD_MIN_NL) ?? tekst.match(WACHTWOORD_MIN_EN)
  if (min) return t.validatie.wachtwoordMin(Number(min[1]))
  return tekst
}
