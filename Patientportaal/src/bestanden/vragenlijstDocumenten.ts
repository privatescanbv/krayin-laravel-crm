import type { DocumentItem } from '@/api/types'

const HANDTEKENING_ACHTERVOEGSEL = ' — handtekening'

function tekstVan(doc: DocumentItem): string {
  return `${doc.titel} ${doc.bestandsnaam ?? ''}`.toLowerCase()
}

export function isHandtekeningDocument(doc: DocumentItem): boolean {
  const titel = doc.titel.trim()
  if (titel.endsWith(HANDTEKENING_ACHTERVOEGSEL)) return true
  return tekstVan(doc).includes('handtekening') && tekstVan(doc).includes('vragenlijst')
}

export function vragenlijstSleutel(doc: DocumentItem): string | null {
  if (isHandtekeningDocument(doc)) {
    const titel = doc.titel.trim()
    if (titel.endsWith(HANDTEKENING_ACHTERVOEGSEL)) {
      return titel.slice(0, -HANDTEKENING_ACHTERVOEGSEL.length).trim().toLowerCase()
    }
  }
  if (!tekstVan(doc).includes('vragenlijst')) return null
  return doc.titel.trim().toLowerCase()
}

function tijdVan(doc: DocumentItem): number {
  const tijd = new Date(doc.datum).getTime()
  return Number.isNaN(tijd) ? 0 : tijd
}

function kiesHandtekening(
  hoofd: DocumentItem,
  handtekeningen: DocumentItem[],
): DocumentItem | undefined {
  if (handtekeningen.length === 0) return undefined
  const doel = tijdVan(hoofd)
  const dichtbij = [...handtekeningen].sort(
    (a, b) => Math.abs(tijdVan(a) - doel) - Math.abs(tijdVan(b) - doel),
  )[0]
  if (!dichtbij) return undefined
  if (Math.abs(tijdVan(dichtbij) - doel) <= 2 * 60_000) return dichtbij
  return handtekeningen[0]
}

/**
 * Eén vragenlijst hoort als één bestand te zien.
 * Het antwoordenbestand, de handtekening en eerdere inzendingen van dezelfde lijst
 * worden samengevoegd tot de nieuwste inzending.
 */
export function bundelVragenlijstDocumenten(documenten: DocumentItem[]): DocumentItem[] {
  const gebruikt = new Set<string>()
  const resultaat: DocumentItem[] = []

  for (const doc of documenten) {
    if (gebruikt.has(doc.id)) continue
    const sleutel = vragenlijstSleutel(doc)
    if (!sleutel) {
      resultaat.push(doc)
      continue
    }

    const groep = documenten.filter((item) => vragenlijstSleutel(item) === sleutel)
    for (const item of groep) gebruikt.add(item.id)

    const vragen = groep
      .filter((item) => !isHandtekeningDocument(item))
      .sort((a, b) => tijdVan(b) - tijdVan(a))
    const handtekeningen = groep
      .filter((item) => isHandtekeningDocument(item))
      .sort((a, b) => tijdVan(b) - tijdVan(a))
    const hoofd = vragen[0] ?? handtekeningen[0]
    if (!hoofd) continue

    const handtekening = vragen[0] ? kiesHandtekening(hoofd, handtekeningen) : undefined
    const gerelateerdeIds = groep.map((item) => item.id).filter((id) => id !== hoofd.id)

    resultaat.push({
      ...hoofd,
      handtekeningId: handtekening?.id,
      gerelateerdeIds: gerelateerdeIds.length > 0 ? gerelateerdeIds : undefined,
      ongelezen: groep.some((item) => item.ongelezen),
    })
  }

  return resultaat
}

export function documentIdsVan(doc: DocumentItem): string[] {
  return [doc.id, ...(doc.gerelateerdeIds ?? [])]
}

/** Een ingevulde vragenlijst blijft herkenbaar aan het antwoordenbestand of de handtekening. */
export function documentHoortBijVragenlijst(doc: DocumentItem, titel: string): boolean {
  const doel = titel.trim().toLowerCase()
  if (!doel) return false
  const docTitel = doc.titel.trim().toLowerCase()
  const bestand = (doc.bestandsnaam ?? '').trim().toLowerCase()
  return (
    docTitel === doel ||
    docTitel.startsWith(`${doel} `) ||
    docTitel.startsWith(`${doel}—`) ||
    docTitel.startsWith(`${doel} —`) ||
    bestand === doel ||
    bestand.startsWith(`${doel} `) ||
    bestand.startsWith(`${doel}—`) ||
    bestand.startsWith(`${doel} —`) ||
    bestand.startsWith(`${doel}.`)
  )
}
