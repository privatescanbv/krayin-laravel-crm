import type { DocumentItem, Notificatie, Vragenlijst } from './types'
import { isNotificatieLokaalGelezen } from '@/berichten/notificatieGelezen'

export function notificatieNogZichtbaar(
  notificatie: Notificatie,
  documenten: DocumentItem[] | null,
  vragenlijsten: Vragenlijst[] | null,
): boolean {
  if (notificatie.gelezen || isNotificatieLokaalGelezen(notificatie.id)) return false

  if (notificatie.soort === 'document' && documenten) {
    return documenten.some((doc) => doc.ongelezen)
  }

  if (notificatie.soort === 'vragenlijst' && vragenlijsten && vragenlijsten.length > 0) {
    return vragenlijsten.some((lijst) => lijst.status !== 'verzonden')
  }

  return true
}

export function zichtbareNotificaties(
  notificaties: Notificatie[],
  documenten: DocumentItem[] | null,
  vragenlijsten: Vragenlijst[] | null,
): Notificatie[] {
  return notificaties.filter((item) => notificatieNogZichtbaar(item, documenten, vragenlijsten))
}
