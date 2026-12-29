import { veiligLezen } from '@/beveiliging/opslag'
import { en } from './en'
import { nl, type Taal, type Vertalingen } from './nl'

export type { Taal, Vertalingen }
export { nl, en }

const CATALOGUS: Record<Taal, Vertalingen> = { nl, en }

let huidigeTaal: Taal = leesOpgeslagenTaal()

export function isTaal(waarde: string | null | undefined): waarde is Taal {
  return waarde === 'nl' || waarde === 'en'
}

export function leesOpgeslagenTaal(): Taal {
  const raw = veiligLezen('pp.taal')
  return isTaal(raw) ? raw : 'nl'
}

export function leesTaal(): Taal {
  return huidigeTaal
}

export function zetHuidigeTaal(taal: Taal): void {
  huidigeTaal = taal
}

export function leesVertalingen(taal: Taal = huidigeTaal): Vertalingen {
  return CATALOGUS[taal]
}

export function localeVoorTaal(taal: Taal = huidigeTaal): string {
  return taal === 'en' ? 'en-GB' : 'nl-NL'
}
