import type { DocumentItem, Merk, OpenActie, TrajectSale, Vragenlijst, Zorgtraject } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'
import { overeenkomstActie, vindOndertekendeOvereenkomst } from './overeenkomst'
import { metActieChip } from './actieChip'

export interface CrmActieBron {
  id?: string | number | null
  type?: string | null
  label?: string | null
  due_at?: string | null
  sale?: { id?: string | number | null; label?: string | null } | null
  target?: { id?: string | number | null; label?: string | null } | null
}

function alsTekst(waarde: unknown): string {
  if (typeof waarde === 'string') return waarde.trim()
  if (typeof waarde === 'number') return String(waarde)
  return ''
}

function vragenlijstAlVerzonden(actie: CrmActieBron, vragenlijsten: Vragenlijst[]): boolean {
  const doelId = alsTekst(actie.target?.id)
  const label = (alsTekst(actie.target?.label) || alsTekst(actie.label)).toLowerCase()
  return vragenlijsten.some((lijst) => {
    if (lijst.status !== 'verzonden') return false
    if (doelId && lijst.id === doelId) return true
    const titel = lijst.titel.trim().toLowerCase()
    return Boolean(label && titel && (label === titel || label.includes(titel) || titel.includes(label)))
  })
}

export function mapCrmActie(
  raw: CrmActieBron,
  vragenlijsten: Vragenlijst[],
  merk?: Merk,
): OpenActie | null {
  const type = alsTekst(raw.type).toLowerCase()
  const trajectId = alsTekst(raw.sale?.id)
  const titel = alsTekst(raw.label) || alsTekst(raw.target?.label) || 'Openstaande taak'
  const doelId = alsTekst(raw.target?.id)
  const deadline = raw.due_at || undefined
  const nodigVoor = deadline ? `Nodig vóór ${formatDatumTijd(deadline)}` : undefined
  const urgent = Boolean(deadline && new Date(deadline).getTime() < Date.now())

  if (type === 'form' || type === 'questionnaire' || type === 'vragenlijst') {
    if (vragenlijstAlVerzonden(raw, vragenlijsten)) return null
    return {
      id: `actie-${alsTekst(raw.id) || doelId || titel}`,
      titel,
      nodigVoor: nodigVoor || 'Nog invullen',
      urgent,
      cta: 'Invullen',
      type: 'vragenlijst',
      doelPad: doelId ? `/vragenlijsten/${doelId}` : '/vragenlijsten',
      icoon: 'clipboard',
      merk,
      trajectId: trajectId || undefined,
      deadline,
    }
  }

  if (type === 'document_request' || type === 'upload' || type === 'document') {
    const uploadTitel = alsTekst(raw.target?.label) || titel
    return {
      id: `actie-${alsTekst(raw.id) || titel}`,
      titel,
      nodigVoor: nodigVoor || 'Nog aanleveren',
      urgent,
      cta: 'Uploaden',
      type: 'upload',
      doelPad: '/bestanden/upload',
      icoon: 'files',
      merk,
      trajectId: trajectId || undefined,
      deadline,
      uploadTitel,
      uploadTypeId: doelId || undefined,
      uploadTypeLabel: alsTekst(raw.target?.label) || undefined,
    }
  }

  if (type === 'payment' || type === 'betaling') {
    return {
      id: `actie-${alsTekst(raw.id) || titel}`,
      titel,
      nodigVoor: nodigVoor || 'Nog betalen',
      urgent,
      cta: 'Betalen',
      type: 'betalen',
      doelPad: trajectId ? `/zorg/${trajectId}/taak/betaling` : '/zorg',
      icoon: 'card',
      merk,
      trajectId: trajectId || undefined,
      deadline,
    }
  }

  if (
    type.includes('sign') ||
    type.includes('contract') ||
    type.includes('agreement') ||
    type.includes('overeenkomst') ||
    titel.toLowerCase().includes('overeenkomst')
  ) {
    if (!trajectId) return null
    return overeenkomstActie(trajectId, merk)
  }

  return {
    id: `actie-${alsTekst(raw.id) || titel}`,
    titel,
    nodigVoor,
    urgent,
    cta: 'Openen',
    type: 'anders',
    doelPad: trajectId ? `/zorg/${trajectId}` : '/',
    icoon: 'info',
    merk,
    trajectId: trajectId || undefined,
  }
}

function trajectVoorActie(raw: CrmActieBron, trajecten: Zorgtraject[]): Zorgtraject | undefined {
  const saleId = alsTekst(raw.sale?.id)
  const direct = trajecten.find((traject) => traject.id === saleId)
  if (direct) return direct
  const label = alsTekst(raw.sale?.label).toLowerCase()
  const opLabel = trajecten.find((traject) => {
    const titel = traject.titel.trim().toLowerCase()
    return Boolean(label && titel && (titel === label || titel.includes(label) || label.includes(titel)))
  })
  if (opLabel) return opLabel
  const actief = trajecten.filter((traject) => traject.actief)
  return actief.length === 1 ? actief[0] : undefined
}

export function openTrajectTaken(input: {
  trajecten: Zorgtraject[]
  sales: TrajectSale[]
  acties: CrmActieBron[]
  vragenlijsten: Vragenlijst[]
  documenten: DocumentItem[]
}): OpenActie[] {
  const taken: OpenActie[] = []
  const gezien = new Set<string>()

  const voegToe = (actie: OpenActie) => {
    const sleutel = `${actie.trajectId ?? ''}:${actie.doelPad}:${actie.titel}`
    if (gezien.has(sleutel) || gezien.has(actie.doelPad)) return
    gezien.add(sleutel)
    gezien.add(actie.doelPad)
    taken.push(actie)
  }

  for (const traject of input.trajecten) {
    if (!traject.actief) continue
    const sale = input.sales.find((item) => item.id === traject.id)
    const ondertekend = vindOndertekendeOvereenkomst(input.documenten, traject.id, traject.titel)
    if (!ondertekend && (sale ? !sale.gesloten : traject.actief)) {
      voegToe(metActieChip(overeenkomstActie(traject.id, traject.merk), undefined, traject))
    }
  }

  for (const raw of input.acties) {
    const traject = trajectVoorActie(raw, input.trajecten)
    if (traject && !traject.actief) continue
    const gemapt = mapCrmActie(raw, input.vragenlijsten, traject?.merk)
    if (!gemapt) continue
    if (traject) gemapt.trajectId = traject.id
    if (gemapt.type === 'betalen' && traject) gemapt.doelPad = `/zorg/${traject.id}/taak/betaling`
    voegToe(metActieChip(gemapt, raw.due_at || undefined, traject))
  }

  return taken
}
