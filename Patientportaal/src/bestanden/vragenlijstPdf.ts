import { PDFDocument, StandardFonts, rgb, type PDFFont, type PDFImage, type PDFPage, type RGB } from 'pdf-lib'
import type { Merk } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'
import { merkVanLocatie } from '@/api/mappers/patient'
import { parseDocumentTekst } from '@/bestanden/documentVoorbeeld'

const A4 = { breedte: 595.28, hoogte: 841.89 }
const MARGE = 52

interface MerkStijl {
  naam: string
  diep: RGB
  accent: RGB
  accentZacht: RGB
  papier: RGB
  inkt: RGB
  body: RGB
  lijn: RGB
  wit: RGB
}

const STIJL: Record<Merk, MerkStijl> = {
  privatescan: {
    naam: 'Privatescan',
    diep: rgb(0.133, 0.216, 0.424),
    accent: rgb(0.914, 0.51, 0.306),
    accentZacht: rgb(0.973, 0.839, 0.753),
    papier: rgb(0.953, 0.953, 0.941),
    inkt: rgb(0.09, 0.129, 0.247),
    body: rgb(0.373, 0.396, 0.451),
    lijn: rgb(0.886, 0.886, 0.867),
    wit: rgb(1, 1, 1),
  },
  herniapoli: {
    naam: 'Herniapoli',
    diep: rgb(0.012, 0.231, 0.29),
    accent: rgb(0.271, 0.8, 0.773),
    accentZacht: rgb(0.855, 0.957, 0.949),
    papier: rgb(0.933, 0.98, 0.976),
    inkt: rgb(0.012, 0.231, 0.29),
    body: rgb(0.239, 0.353, 0.388),
    lijn: rgb(0.816, 0.886, 0.882),
    wit: rgb(1, 1, 1),
  },
}

export interface VragenlijstPdfInvoer {
  titel: string
  tekst: string
  datum?: string
  trajectLabel?: string
  merk: Merk
  logoPng?: Uint8Array | null
  handtekeningPng?: Uint8Array | null
  onderdelen?: number
}

export function isVragenlijstBestand(doc: {
  categorie?: string
  titel?: string
  type?: string
  placeholder?: boolean
}): boolean {
  if (doc.placeholder) return false
  const tekst = `${doc.categorie ?? ''} ${doc.type ?? ''} ${doc.titel ?? ''}`.toLowerCase()
  return doc.categorie === 'vragenlijst' || tekst.includes('vragenlijst')
}

export function merkVoorOnderzoek(teksten: Array<string | undefined | null>): Merk | undefined {
  for (const tekst of teksten) {
    const merk = tekst ? merkVanLocatie(tekst) : undefined
    if (merk) return merk
  }
  return undefined
}

export function vragenlijstPdfBestandsnaam(titel: string): string {
  const schoon = titel.replace(/[<>:"/\\|?*\u0000-\u001f]/g, '_').trim() || 'Vragenlijst'
  return schoon.toLowerCase().endsWith('.pdf') ? schoon : `${schoon}.pdf`
}

export function toonDocumentWaarde(waarde: string): string {
  if (/^\d{4}-\d{2}-\d{2}/.test(waarde)) return formatDatumTijd(waarde) || waarde
  if (/^ja$/i.test(waarde)) return 'Ja'
  if (/^nee$/i.test(waarde)) return 'Nee'
  return waarde
}

function pdfTekst(waarde: string): string {
  return waarde
    .replace(/[\u2018\u2019]/g, "'")
    .replace(/[\u201C\u201D]/g, '"')
    .replace(/[\u2013\u2014]/g, '-')
    .replace(/\u00A0/g, ' ')
    .replace(/[^\t\n\r\x20-\x7E\u00A0-\u00FF]/g, '')
}

function breek(tekst: string, font: PDFFont, grootte: number, maxBreedte: number): string[] {
  const woorden = pdfTekst(tekst).split(/\s+/).filter(Boolean)
  if (woorden.length === 0) return ['']
  const regels: string[] = []
  let huidig = ''
  for (const woord of woorden) {
    const kandidaat = huidig ? `${huidig} ${woord}` : woord
    if (font.widthOfTextAtSize(kandidaat, grootte) <= maxBreedte) {
      huidig = kandidaat
      continue
    }
    if (huidig) regels.push(huidig)
    huidig = woord
  }
  if (huidig) regels.push(huidig)
  return regels
}

function logoMaat(logo: PDFImage, maxBreedte: number, maxHoogte: number) {
  const schaal = Math.min(maxBreedte / logo.width, maxHoogte / logo.height)
  return { breedte: logo.width * schaal, hoogte: logo.height * schaal }
}

function tekenLogo(
  pagina: PDFPage,
  logo: PDFImage | null,
  x: number,
  y: number,
  maxBreedte: number,
  maxHoogte: number,
) {
  if (!logo) return { breedte: 0, hoogte: 0 }
  const maat = logoMaat(logo, maxBreedte, maxHoogte)
  pagina.drawImage(logo, { x, y: y - maat.hoogte, width: maat.breedte, height: maat.hoogte })
  return maat
}

function tekenGecentreerd(
  pagina: PDFPage,
  tekst: string,
  y: number,
  font: PDFFont,
  grootte: number,
  kleur: RGB,
) {
  const schoon = pdfTekst(tekst)
  const breedte = font.widthOfTextAtSize(schoon, grootte)
  pagina.drawText(schoon, {
    x: (A4.breedte - breedte) / 2,
    y,
    size: grootte,
    font,
    color: kleur,
  })
}

function tekenVoorblad(
  pagina: PDFPage,
  stijl: MerkStijl,
  invoer: VragenlijstPdfInvoer,
  fonts: { gewoon: PDFFont; vet: PDFFont },
  logo: PDFImage | null,
) {
  pagina.drawRectangle({ x: 0, y: 0, width: A4.breedte, height: A4.hoogte, color: stijl.papier })
  pagina.drawRectangle({ x: 0, y: 92, width: 10, height: A4.hoogte - 92, color: stijl.diep })
  pagina.drawRectangle({ x: 10, y: 92, width: 4, height: A4.hoogte - 92, color: stijl.accent })

  if (logo) {
    const maat = logoMaat(logo, 248, 52)
    pagina.drawImage(logo, {
      x: (A4.breedte - maat.breedte) / 2,
      y: A4.hoogte - 156,
      width: maat.breedte,
      height: maat.hoogte,
    })
  } else {
    tekenGecentreerd(pagina, stijl.naam, A4.hoogte - 146, fonts.vet, 24, stijl.diep)
  }

  tekenGecentreerd(pagina, 'PATIËNTPORTAAL', A4.hoogte - 194, fonts.vet, 10, stijl.body)

  let y = A4.hoogte - 268
  tekenGecentreerd(pagina, 'INGEVULDE VRAGENLIJST', y, fonts.vet, 11, stijl.accent)
  y -= 42
  for (const regel of breek(invoer.titel, fonts.vet, 30, A4.breedte - 120)) {
    tekenGecentreerd(pagina, regel, y, fonts.vet, 30, stijl.inkt)
    y -= 36
  }

  y -= 8
  pagina.drawRectangle({
    x: (A4.breedte - 42) / 2,
    y,
    width: 42,
    height: 3,
    color: stijl.accent,
  })

  const meta: Array<[string, string]> = [['Onderzoek', stijl.naam]]
  if (invoer.datum) meta.push(['Ingevuld op', formatDatumTijd(invoer.datum)])
  if (invoer.trajectLabel) meta.push(['Traject', invoer.trajectLabel])

  y -= 48
  const kaartBreedte = 340
  const kaartX = (A4.breedte - kaartBreedte) / 2
  const kaartHoogte = 22 + meta.length * 46
  pagina.drawRectangle({
    x: kaartX,
    y: y - kaartHoogte + 28,
    width: kaartBreedte,
    height: kaartHoogte,
    color: stijl.wit,
  })

  let metaY = y
  for (const [label, waarde] of meta) {
    tekenGecentreerd(pagina, label.toUpperCase(), metaY, fonts.gewoon, 8, stijl.body)
    tekenGecentreerd(pagina, waarde, metaY - 16, fonts.vet, 13, stijl.inkt)
    metaY -= 46
  }

  const onderdelen = parseDocumentTekst(invoer.tekst, invoer.titel).filter((regel) => regel.soort === 'kop').length
  const status = [
    onderdelen > 0 ? `${onderdelen} onderdelen` : '',
    invoer.handtekeningPng ? 'Voorzien van handtekening' : '',
  ]
    .filter(Boolean)
    .join('  ·  ')
  if (status) {
    tekenGecentreerd(pagina, status, y - kaartHoogte - 8, fonts.gewoon, 10, stijl.body)
  }

  pagina.drawRectangle({ x: 0, y: 0, width: A4.breedte, height: 92, color: stijl.diep })
  tekenGecentreerd(pagina, stijl.naam, 52, fonts.vet, 12, stijl.wit)
  tekenGecentreerd(
    pagina,
    'Weergave van de vragenlijst zoals die in het portaal is ingediend.',
    32,
    fonts.gewoon,
    9,
    stijl.wit,
  )
}

function nieuweInhoudPagina(
  pdf: PDFDocument,
  stijl: MerkStijl,
  titel: string,
  fonts: { gewoon: PDFFont; vet: PDFFont },
  logo: PDFImage | null,
): { pagina: PDFPage; y: number } {
  const pagina = pdf.addPage([A4.breedte, A4.hoogte])
  pagina.drawRectangle({ x: 0, y: 0, width: A4.breedte, height: A4.hoogte, color: stijl.wit })
  pagina.drawRectangle({ x: 0, y: A4.hoogte - 6, width: A4.breedte, height: 6, color: stijl.accent })
  const maat = tekenLogo(pagina, logo, MARGE, A4.hoogte - 22, 128, 24)
  if (!logo) {
    pagina.drawText(stijl.naam, {
      x: MARGE,
      y: A4.hoogte - 38,
      size: 11,
      font: fonts.vet,
      color: stijl.diep,
    })
  }
  const kop = pdfTekst(titel)
  const kopBreedte = fonts.gewoon.widthOfTextAtSize(kop, 9)
  pagina.drawText(kop, {
    x: A4.breedte - MARGE - kopBreedte,
    y: A4.hoogte - 36,
    size: 9,
    font: fonts.gewoon,
    color: stijl.body,
  })
  pagina.drawLine({
    start: { x: MARGE, y: A4.hoogte - 58 },
    end: { x: A4.breedte - MARGE, y: A4.hoogte - 58 },
    thickness: 0.6,
    color: stijl.lijn,
  })
  void maat
  return { pagina, y: A4.hoogte - 86 }
}

function tekenVoet(
  pagina: PDFPage,
  stijl: MerkStijl,
  fonts: { gewoon: PDFFont; vet: PDFFont },
  paginaNummer: number,
  totaal: number,
) {
  pagina.drawLine({
    start: { x: MARGE, y: 38 },
    end: { x: A4.breedte - MARGE, y: 38 },
    thickness: 0.6,
    color: stijl.lijn,
  })
  pagina.drawText(stijl.naam, { x: MARGE, y: 22, size: 8, font: fonts.vet, color: stijl.body })
  const nummer = `${paginaNummer} / ${totaal}`
  pagina.drawText(nummer, {
    x: A4.breedte - MARGE - fonts.gewoon.widthOfTextAtSize(nummer, 8),
    y: 22,
    size: 8,
    font: fonts.gewoon,
    color: stijl.body,
  })
}

function isKortAntwoord(waarde: string): boolean {
  return /^(ja|nee)$/i.test(waarde.trim())
}

export async function maakVragenlijstPdf(invoer: VragenlijstPdfInvoer): Promise<Uint8Array> {
  const stijl = STIJL[invoer.merk]
  const pdf = await PDFDocument.create()
  pdf.setTitle(invoer.titel)
  pdf.setAuthor(stijl.naam)
  pdf.setSubject('Ingevulde vragenlijst')
  const gewoon = await pdf.embedFont(StandardFonts.Helvetica)
  const vet = await pdf.embedFont(StandardFonts.HelveticaBold)
  const fonts = { gewoon, vet }
  const logo = invoer.logoPng ? await pdf.embedPng(invoer.logoPng).catch(() => null) : null
  const handtekening = invoer.handtekeningPng
    ? await pdf.embedPng(invoer.handtekeningPng).catch(() => null)
    : null

  const voorblad = pdf.addPage([A4.breedte, A4.hoogte])
  tekenVoorblad(voorblad, stijl, invoer, fonts, logo)

  const regels = parseDocumentTekst(invoer.tekst, invoer.titel)
  let { pagina, y } = nieuweInhoudPagina(pdf, stijl, invoer.titel, fonts, logo)
  const inhoudBreedte = A4.breedte - MARGE * 2

  const zorgRuimte = (nodig: number) => {
    if (y - nodig >= 58) return
    ;({ pagina, y } = nieuweInhoudPagina(pdf, stijl, invoer.titel, fonts, logo))
  }

  for (const regel of regels) {
    if (regel.soort === 'kop') {
      zorgRuimte(42)
      y -= 14
      pagina.drawText(pdfTekst(regel.waarde), {
        x: MARGE,
        y,
        size: 13,
        font: vet,
        color: stijl.inkt,
      })
      y -= 8
      pagina.drawRectangle({ x: MARGE, y, width: 28, height: 2.5, color: stijl.accent })
      y -= 18
      continue
    }

    if (regel.soort === 'veld' && regel.label) {
      const waarde = toonDocumentWaarde(regel.waarde)
      const kort = isKortAntwoord(waarde)
      const labelBreedte = kort ? inhoudBreedte - 64 : inhoudBreedte * 0.62
      const labelRegels = breek(regel.label, gewoon, 10, labelBreedte)
      const waardeRegels = kort ? [waarde] : breek(waarde, vet, 10, inhoudBreedte * 0.34)
      const hoogte = Math.max(labelRegels.length, waardeRegels.length) * 13 + 12
      zorgRuimte(hoogte)
      labelRegels.forEach((stuk, index) => {
        pagina.drawText(stuk, {
          x: MARGE,
          y: y - index * 13,
          size: 10,
          font: gewoon,
          color: stijl.body,
        })
      })
      if (kort) {
        const chipBreedte = vet.widthOfTextAtSize(waarde, 9) + 16
        pagina.drawRectangle({
          x: A4.breedte - MARGE - chipBreedte,
          y: y - 4,
          width: chipBreedte,
          height: 16,
          color: waarde === 'Ja' ? stijl.accentZacht : stijl.papier,
        })
        pagina.drawText(waarde, {
          x: A4.breedte - MARGE - chipBreedte + 8,
          y: y,
          size: 9,
          font: vet,
          color: stijl.inkt,
        })
      } else {
        waardeRegels.forEach((stuk, index) => {
          const breedte = vet.widthOfTextAtSize(stuk, 10)
          pagina.drawText(stuk, {
            x: A4.breedte - MARGE - breedte,
            y: y - index * 13,
            size: 10,
            font: vet,
            color: stijl.inkt,
          })
        })
      }
      y -= hoogte - 4
      pagina.drawLine({
        start: { x: MARGE, y: y + 8 },
        end: { x: A4.breedte - MARGE, y: y + 8 },
        thickness: 0.4,
        color: stijl.lijn,
      })
      continue
    }

    const tekstRegels = breek(regel.waarde, gewoon, 10, inhoudBreedte)
    zorgRuimte(tekstRegels.length * 13 + 8)
    for (const stuk of tekstRegels) {
      pagina.drawText(stuk, { x: MARGE, y, size: 10, font: gewoon, color: stijl.body })
      y -= 13
    }
    y -= 4
  }

  if (handtekening) {
    zorgRuimte(140)
    y -= 10
    pagina.drawText('Handtekening', { x: MARGE, y, size: 13, font: vet, color: stijl.inkt })
    y -= 8
    pagina.drawRectangle({ x: MARGE, y, width: 28, height: 2.5, color: stijl.accent })
    y -= 18
    const maxBreedte = 260
    const maxHoogte = 84
    const schaal = Math.min(maxBreedte / handtekening.width, maxHoogte / handtekening.height)
    const breedte = handtekening.width * schaal
    const hoogte = handtekening.height * schaal
    pagina.drawRectangle({
      x: MARGE,
      y: y - hoogte - 18,
      width: Math.max(breedte + 32, 220),
      height: hoogte + 28,
      color: stijl.papier,
    })
    pagina.drawImage(handtekening, {
      x: MARGE + 16,
      y: y - hoogte - 4,
      width: breedte,
      height: hoogte,
    })
  }

  const paginas = pdf.getPages()
  paginas.forEach((item, index) => {
    if (index === 0) return
    tekenVoet(item, stijl, fonts, index, paginas.length - 1)
  })

  return pdf.save()
}
