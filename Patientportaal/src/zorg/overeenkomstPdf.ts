import { PDFDocument, StandardFonts, rgb, type PDFFont, type PDFPage, type RGB } from 'pdf-lib'
import type { Merk, Overeenkomst } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'
import { overeenkomstRegels } from './overeenkomst'

const A4 = { breedte: 595.28, hoogte: 841.89 }
const MARGE = 52

interface Stijl {
  naam: string
  diep: RGB
  accent: RGB
  papier: RGB
  inkt: RGB
  body: RGB
  lijn: RGB
}

const STIJL: Record<Merk, Stijl> = {
  privatescan: {
    naam: 'Privatescan',
    diep: rgb(0.133, 0.216, 0.424),
    accent: rgb(0.914, 0.51, 0.306),
    papier: rgb(0.953, 0.953, 0.941),
    inkt: rgb(0.09, 0.129, 0.247),
    body: rgb(0.373, 0.396, 0.451),
    lijn: rgb(0.886, 0.886, 0.867),
  },
  herniapoli: {
    naam: 'Herniapoli',
    diep: rgb(0.012, 0.231, 0.29),
    accent: rgb(0.271, 0.8, 0.773),
    papier: rgb(0.933, 0.98, 0.976),
    inkt: rgb(0.012, 0.231, 0.29),
    body: rgb(0.239, 0.353, 0.388),
    lijn: rgb(0.816, 0.886, 0.882),
  },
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

function pngBytes(dataUrl: string): Uint8Array | null {
  const komma = dataUrl.indexOf(',')
  if (komma < 0 || !dataUrl.startsWith('data:image/png')) return null
  const bin = atob(dataUrl.slice(komma + 1))
  const bytes = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i += 1) bytes[i] = bin.charCodeAt(i)
  return bytes
}

function tekenKop(pagina: PDFPage, stijl: Stijl, fonts: { gewoon: PDFFont; vet: PDFFont }, ondertitel: string) {
  pagina.drawRectangle({ x: 0, y: A4.hoogte - 92, width: A4.breedte, height: 92, color: stijl.diep })
  pagina.drawRectangle({ x: 0, y: A4.hoogte - 98, width: A4.breedte, height: 6, color: stijl.accent })
  pagina.drawText(stijl.naam, {
    x: MARGE,
    y: A4.hoogte - 48,
    size: 18,
    font: fonts.vet,
    color: rgb(1, 1, 1),
  })
  pagina.drawText(pdfTekst(ondertitel), {
    x: MARGE,
    y: A4.hoogte - 70,
    size: 11,
    font: fonts.gewoon,
    color: rgb(0.93, 0.93, 0.9),
  })
}

export async function maakOvereenkomstPdf(
  overeenkomst: Overeenkomst,
  handtekeningPng?: string | null,
): Promise<Uint8Array> {
  const stijl = STIJL[overeenkomst.merk]
  const doc = await PDFDocument.create()
  const gewoon = await doc.embedFont(StandardFonts.Helvetica)
  const vet = await doc.embedFont(StandardFonts.HelveticaBold)
  const pagina = doc.addPage([A4.breedte, A4.hoogte])
  pagina.drawRectangle({ x: 0, y: 0, width: A4.breedte, height: A4.hoogte, color: stijl.papier })
  tekenKop(
    pagina,
    stijl,
    { gewoon, vet },
    overeenkomst.ondertekend ? 'Ondertekende behandelingsovereenkomst' : 'Behandelingsovereenkomst',
  )

  let y = A4.hoogte - 132
  pagina.drawText('Behandelingsovereenkomst', {
    x: MARGE,
    y,
    size: 22,
    font: vet,
    color: stijl.inkt,
  })
  y -= 28

  const intro =
    'Deze behandelingsovereenkomst hoort bij het zorgtraject in het patiëntenportaal. De gegevens komen uit het dossier.'
  for (const regel of breek(intro, gewoon, 11, A4.breedte - MARGE * 2)) {
    pagina.drawText(regel, { x: MARGE, y, size: 11, font: gewoon, color: stijl.body })
    y -= 16
  }
  y -= 10

  for (const rij of overeenkomstRegels(overeenkomst)) {
    pagina.drawText(pdfTekst(rij.label), { x: MARGE, y, size: 10, font: gewoon, color: stijl.body })
    const waardeRegels = breek(rij.waarde, vet, 11, 320)
    let waardeY = y
    for (const waarde of waardeRegels) {
      pagina.drawText(waarde, {
        x: MARGE + 150,
        y: waardeY,
        size: 11,
        font: vet,
        color: stijl.inkt,
      })
      waardeY -= 14
    }
    y = waardeY - 8
    pagina.drawLine({
      start: { x: MARGE, y: y + 10 },
      end: { x: A4.breedte - MARGE, y: y + 10 },
      thickness: 0.6,
      color: stijl.lijn,
    })
  }

  y -= 16
  const slot = overeenkomst.ondertekend
    ? 'De patiënt heeft deze behandelingsovereenkomst gelezen en met een handtekening bevestigd.'
    : 'Lees deze behandelingsovereenkomst en onderteken haar in het patiëntenportaal. Na ondertekening staat de getekende versie bij Bestanden.'
  for (const regel of breek(slot, gewoon, 11, A4.breedte - MARGE * 2)) {
    pagina.drawText(regel, { x: MARGE, y, size: 11, font: gewoon, color: stijl.body })
    y -= 16
  }

  if (handtekeningPng) {
    const bytes = pngBytes(handtekeningPng)
    if (bytes) {
      const beeld = await doc.embedPng(bytes)
      const maxBreedte = 260
      const maxHoogte = 96
      const schaal = Math.min(maxBreedte / beeld.width, maxHoogte / beeld.height)
      const breedte = beeld.width * schaal
      const hoogte = beeld.height * schaal
      y -= hoogte + 18
      pagina.drawText('Handtekening', { x: MARGE, y: y + hoogte + 8, size: 10, font: gewoon, color: stijl.body })
      pagina.drawImage(beeld, { x: MARGE, y, width: breedte, height: hoogte })
      y -= 22
    }
  }

  const voet = overeenkomst.ondertekendOp
    ? `Vastgelegd op ${formatDatumTijd(overeenkomst.ondertekendOp)}`
    : `Opgesteld op ${formatDatumTijd(new Date().toISOString())}`
  pagina.drawText(pdfTekst(voet), { x: MARGE, y: 36, size: 9, font: gewoon, color: stijl.body })

  return doc.save()
}

export function overeenkomstPdfBestand(bytes: Uint8Array, ondertekend: boolean): File {
  const naam = ondertekend ? 'behandelingsovereenkomst-ondertekend.pdf' : 'behandelingsovereenkomst.pdf'
  const kopie = new Uint8Array(bytes.byteLength)
  kopie.set(bytes)
  return new File([kopie], naam, { type: 'application/pdf' })
}
