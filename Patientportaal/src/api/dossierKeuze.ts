/**
 * Gekozen dossier in deze sessie. Alleen in het geheugen.
 * Een gemachtigde praat daarna via mandates/{mandateId}.
 */

export type DossierKeuze =
  | { soort: 'zelf' }
  | {
      soort: 'gemachtigde'
      mandateId: string
      saleId: string
      canAct: boolean
      scopes: string[]
      naam: string
    }

let keuze: DossierKeuze | null = null

export function leesDossierKeuze(): DossierKeuze | null {
  return keuze
}

export function zetDossierKeuze(volgende: DossierKeuze): void {
  keuze = volgende
}

export function wisDossierKeuze(): void {
  keuze = null
}

const MACHTIGING_PADEN = [
  '/sales/',
  '/appointments',
  '/forms',
  '/actions',
  '/info-cards',
  '/documents',
  '/conversations',
  '/messages',
]

/** True als dit dossierpad voor een gemachtigde via het mandaat moet lopen. */
export function isMachtigingDossierPad(suffix: string): boolean {
  const pad = suffix.startsWith('/') ? suffix : `/${suffix}`
  const zonderQuery = pad.split('?')[0] ?? pad
  return MACHTIGING_PADEN.some(
    (prefix) => zonderQuery === prefix.replace(/\/$/, '') || zonderQuery.startsWith(prefix),
  )
}
