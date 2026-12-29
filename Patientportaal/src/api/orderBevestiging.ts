import type { Afspraak, DocumentItem, Merk } from './types'
import { merkVanLocatie } from './mappers/patient'

const MAANDEN: Record<string, number> = {
  januari: 1,
  februari: 2,
  maart: 3,
  april: 4,
  mei: 5,
  juni: 6,
  juli: 7,
  augustus: 8,
  september: 9,
  oktober: 10,
  november: 11,
  december: 12,
}

const DATUM_PATROON =
  /(\d{1,2})\s+(januari|februari|maart|april|mei|juni|juli|augustus|september|oktober|november|december)\s+(\d{4})\s+(\d{1,2}):(\d{2})/gi

export interface OrderRegel {
  titel: string
  start: string
  locatie: string
}

export function isOrderbevestiging(doc: Pick<DocumentItem, 'titel' | 'bestandsnaam'>): boolean {
  return /orderbevestiging/i.test(`${doc.titel} ${doc.bestandsnaam ?? ''}`)
}

export function isOrderbevestigingAfspraak(id: string): boolean {
  return id.startsWith('orderbevestiging-')
}

function pad(waarde: number): string {
  return String(waarde).padStart(2, '0')
}

function amsterdamOffset(jaar: number, maand: number, dag: number): string {
  const delen = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Europe/Amsterdam',
    timeZoneName: 'shortOffset',
  }).formatToParts(new Date(Date.UTC(jaar, maand - 1, dag, 12, 0, 0)))
  const naam = delen.find((deel) => deel.type === 'timeZoneName')?.value ?? 'GMT+1'
  const match = /GMT([+-])(\d{1,2})(?::(\d{2}))?/.exec(naam)
  const teken = match?.[1] ?? '+'
  const uren = pad(Number(match?.[2] ?? 1))
  const minuten = match?.[3] ?? '00'
  return `${teken}${uren}:${minuten}`
}

export function amsterdamIso(
  jaar: number,
  maand: number,
  dag: number,
  uur: number,
  minuut: number,
): string {
  return `${jaar}-${pad(maand)}-${pad(dag)}T${pad(uur)}:${pad(minuut)}:00${amsterdamOffset(jaar, maand, dag)}`
}

function schoonOnderzoek(ruw: string): string {
  let tekst = ruw.replace(/\s+/g, ' ').trim()
  tekst = tekst.replace(/^.*\bAdres\b\s*/i, '')
  tekst = tekst.replace(/^.*\b(?:Bochum|Essen)\b\s*/i, '')
  const onderzoek = tekst.match(
    /((?:MRI|CT|TB\d+|Total|Intake|Consult|Echografie|Röntgen|PET|Cardiologie)[\s\S]*)$/i,
  )
  if (onderzoek?.[1]) return onderzoek[1].replace(/\s+/g, ' ').trim()
  return tekst.replace(/^(?:[A-ZÀ-Ý][\p{L}'.-]+\s+){1,4}/u, '').trim()
}

function locatieUitBlok(blok: string): string {
  const tekst = blok.replace(/\s+/g, ' ').trim()
  const adres =
    tekst.match(
      /([A-Za-zÀ-ÿ][\p{L} .'-]+\s+\d+[A-Za-z]?,\s*\d{4,5}\s+[A-Za-zÀ-ÿ][\p{L}'-]+)/u,
    )?.[1] ?? ''
  const plaats = adres.match(/\d{4,5}\s+([A-Za-zÀ-ÿ][\p{L}'-]+)/u)?.[1]?.trim()
  const naam = tekst
    .match(
      /^([A-Za-zÀ-ÿ][A-Za-zÀ-ÿ .'-]*?)(?=\s+[A-ZÀ-ÿ][\p{L}]+(?:strasse|straat|weg|laan|plein)\b|\s+\d|$)/iu,
    )?.[1]
    ?.trim()
  if (naam && plaats && !naam.toLowerCase().includes(plaats.toLowerCase())) {
    return `${naam}, ${plaats}`
  }
  return naam || plaats || 'Locatie volgt'
}

export function parseOrderbevestiging(tekst: string): OrderRegel[] {
  const schoon = tekst.replace(/\s+/g, ' ').trim()
  if (!schoon) return []
  const treffers = [...schoon.matchAll(DATUM_PATROON)]
  const regels: OrderRegel[] = []
  for (let i = 0; i < treffers.length; i += 1) {
    const treffer = treffers[i]
    if (!treffer || treffer.index == null) continue
    const vorige = treffers[i - 1]
    const vorigeEinde = vorige?.index != null ? vorige.index + vorige[0].length : 0
    const titel = schoonOnderzoek(schoon.slice(vorigeEinde, treffer.index))
    if (!titel || titel.length < 3) continue
    const maand = MAANDEN[treffer[2]?.toLowerCase() ?? '']
    const dag = Number(treffer[1])
    const jaar = Number(treffer[3])
    const uur = Number(treffer[4])
    const minuut = Number(treffer[5])
    if (!maand || !dag || !jaar) continue
    const naTijd = schoon.slice(treffer.index + treffer[0].length)
    const volgende = treffers[i + 1]
    const blokEinde =
      volgende?.index != null ? Math.max(0, volgende.index - (treffer.index + treffer[0].length)) : naTijd.length
    regels.push({
      titel,
      start: amsterdamIso(jaar, maand, dag, uur, minuut),
      locatie: locatieUitBlok(naTijd.slice(0, blokEinde)),
    })
  }
  return regels
}

function zelfdePlanning(afspraak: Afspraak, regel: OrderRegel): boolean {
  if (afspraak.start.slice(0, 16) === regel.start.slice(0, 16)) return true
  if (afspraak.start.slice(0, 10) !== regel.start.slice(0, 10)) return false
  const links = afspraak.titel.trim().toLowerCase()
  const rechts = regel.titel.trim().toLowerCase()
  return Boolean(links && rechts && (links.includes(rechts) || rechts.includes(links)))
}

export function afspraakVanOrderregel(
  regel: OrderRegel,
  document: Pick<DocumentItem, 'id' | 'trajectId' | 'trajectLabel'>,
): Afspraak {
  const merk: Merk = merkVanLocatie(`${regel.titel} ${regel.locatie} ${document.trajectLabel ?? ''}`) ?? 'privatescan'
  const sleutel = regel.start.slice(0, 16).replace(/[-:T]/g, '')
  return {
    id: `orderbevestiging-${document.id}-${sleutel}`,
    titel: regel.titel,
    status: 'Gepland',
    start: regel.start,
    locatie: regel.locatie,
    trajectId: document.trajectId,
    trajectLabel: document.trajectLabel,
    merk,
    onderdelen: [regel.titel],
    bevestigingId: document.id,
    registratieNote: 'Deze planning staat in je orderbevestiging.',
  }
}

export function vulAanMetOrderregels(
  afspraken: Afspraak[],
  document: Pick<DocumentItem, 'id' | 'trajectId' | 'trajectLabel'>,
  regels: OrderRegel[],
): Afspraak[] {
  const extra = regels
    .filter((regel) => !afspraken.some((afspraak) => zelfdePlanning(afspraak, regel)))
    .map((regel) => afspraakVanOrderregel(regel, document))
  return [...afspraken, ...extra].sort((a, b) => a.start.localeCompare(b.start))
}
