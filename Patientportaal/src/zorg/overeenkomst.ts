import type { DocumentItem, Merk, OpenActie, Overeenkomst } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'

export const OVEREENKOMST_TITEL = 'Behandelingsovereenkomst'
export const OVEREENKOMST_ONDERTEKEND_TITEL = 'Behandelingsovereenkomst ondertekend'
export const OVEREENKOMST_HANDTEKENING_TITEL = 'Behandelingsovereenkomst — handtekening'

function tekstVan(doc: Pick<DocumentItem, 'titel' | 'bestandsnaam' | 'type'>): string {
  return `${doc.titel} ${doc.bestandsnaam ?? ''} ${doc.type}`.toLowerCase()
}

export function documentHoortBijTraject(
  doc: Pick<DocumentItem, 'trajectId' | 'trajectLabel'>,
  trajectId: string,
  trajectLabel?: string,
): boolean {
  if (doc.trajectId) return doc.trajectId === trajectId
  const label = (doc.trajectLabel ?? '').trim().toLowerCase()
  const titel = (trajectLabel ?? '').trim().toLowerCase()
  if (label && titel && (label === titel || label.includes(titel) || titel.includes(label))) return true
  return !doc.trajectId && !label
}

export function isOvereenkomstDocument(doc: Pick<DocumentItem, 'titel' | 'bestandsnaam' | 'type'>): boolean {
  return tekstVan(doc).includes('behandelingsovereenkomst')
}

export function isOvereenkomstHandtekening(doc: Pick<DocumentItem, 'titel' | 'bestandsnaam' | 'type'>): boolean {
  const tekst = tekstVan(doc)
  return tekst.includes('behandelingsovereenkomst') && tekst.includes('handtekening')
}

export function isOndertekendeOvereenkomst(
  doc: Pick<DocumentItem, 'titel' | 'bestandsnaam' | 'type' | 'mimeType'>,
): boolean {
  if (!isOvereenkomstDocument(doc) || isOvereenkomstHandtekening(doc)) return false
  const tekst = tekstVan(doc)
  return tekst.includes('ondertekend')
}

export function overeenkomstDocumenten(
  documenten: DocumentItem[],
  trajectId: string,
  trajectLabel?: string,
): DocumentItem[] {
  return documenten.filter(
    (doc) => isOvereenkomstDocument(doc) && documentHoortBijTraject(doc, trajectId, trajectLabel),
  )
}

export function vindOndertekendeOvereenkomst(
  documenten: DocumentItem[],
  trajectId: string,
  trajectLabel?: string,
): DocumentItem | undefined {
  const eigen = overeenkomstDocumenten(documenten, trajectId, trajectLabel)
  return (
    eigen.find((doc) => isOndertekendeOvereenkomst(doc)) ??
    (eigen.some((doc) => isOvereenkomstHandtekening(doc))
      ? eigen.find((doc) => !isOvereenkomstHandtekening(doc) && (doc.mimeType ?? '').includes('pdf'))
      : undefined)
  )
}

export function vindOpenOvereenkomst(
  documenten: DocumentItem[],
  trajectId: string,
  trajectLabel?: string,
): DocumentItem | undefined {
  return overeenkomstDocumenten(documenten, trajectId, trajectLabel).find(
    (doc) => !isOvereenkomstHandtekening(doc) && !isOndertekendeOvereenkomst(doc),
  )
}

export function overeenkomstActie(trajectId: string, merk?: Merk): OpenActie {
  return {
    id: `overeenkomst-${trajectId}`,
    titel: 'Behandelingsovereenkomst ondertekenen',
    nodigVoor: 'Nodig voor je behandeling',
    urgent: true,
    chip: 'Nog te ondertekenen',
    chipToon: 'urgent',
    cta: 'Ondertekenen',
    type: 'ondertekenen',
    doelPad: `/zorg/${trajectId}/overeenkomst`,
    icoon: 'pen',
    merk,
    trajectId,
  }
}

export function overeenkomstRegels(overeenkomst: Overeenkomst): Array<{ label: string; waarde: string }> {
  const regels = [
    { label: 'Patiënt', waarde: overeenkomst.patientNaam },
    { label: 'Behandeling', waarde: overeenkomst.behandeling },
    { label: 'Zorgtraject', waarde: overeenkomst.titel },
  ]
  if (overeenkomst.afspraak) regels.push({ label: 'Afspraak', waarde: overeenkomst.afspraak })
  if (overeenkomst.locatie) regels.push({ label: 'Locatie', waarde: overeenkomst.locatie })
  if (overeenkomst.status) regels.push({ label: 'Status', waarde: overeenkomst.status })
  if (overeenkomst.ondertekendOp) {
    regels.push({ label: 'Ondertekend op', waarde: formatDatumTijd(overeenkomst.ondertekendOp) })
  }
  return regels.filter((regel) => regel.waarde.trim())
}
