import type { CrmPoorten } from '@/api/poorten'
import type { DocumentItem, Merk } from '@/api/types'
import { documentHoortBijVragenlijst } from '@/bestanden/vragenlijstDocumenten'
import {
  isVragenlijstBestand,
  maakVragenlijstPdf,
  merkVoorOnderzoek,
  vragenlijstPdfBestandsnaam,
} from '@/bestanden/vragenlijstPdf'

async function blobNaarBytes(blob: Blob): Promise<Uint8Array> {
  return new Uint8Array(await blob.arrayBuffer())
}

async function laadAfbeelding(bron: string): Promise<HTMLImageElement> {
  const beeld = new Image()
  beeld.decoding = 'async'
  beeld.src = bron
  await beeld.decode()
  return beeld
}

function canvasNaarPng(canvas: HTMLCanvasElement): Promise<Uint8Array> {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (!blob) {
        reject(new Error('Logo kon niet worden omgezet.'))
        return
      }
      void blob.arrayBuffer().then((buffer) => resolve(new Uint8Array(buffer)), reject)
    }, 'image/png')
  })
}

async function rasterLogo(merk: Merk): Promise<Uint8Array | null> {
  try {
    const bron = merk === 'herniapoli' ? '/merken/herniapoli-logo.svg' : '/merken/privatescan-logo.png'
    const beeld = await laadAfbeelding(bron)
    const breedte = Math.max(1, beeld.naturalWidth || 640)
    const hoogte = Math.max(1, beeld.naturalHeight || 120)
    const canvas = document.createElement('canvas')
    canvas.width = breedte
    canvas.height = hoogte
    const ctx = canvas.getContext('2d')
    if (!ctx) return null
    ctx.drawImage(beeld, 0, 0, breedte, hoogte)
    const pixels = ctx.getImageData(0, 0, breedte, hoogte)
    for (let i = 0; i < pixels.data.length; i += 4) {
      const rood = pixels.data[i] ?? 0
      const groen = pixels.data[i + 1] ?? 0
      const blauw = pixels.data[i + 2] ?? 0
      const alfa = pixels.data[i + 3] ?? 0
      if (alfa === 0) continue
      if (rood < 22 && groen < 22 && blauw < 22) {
        pixels.data[i + 3] = 0
      }
    }
    ctx.putImageData(pixels, 0, 0)
    return canvasNaarPng(canvas)
  } catch {
    return null
  }
}

async function handtekeningPng(crm: CrmPoorten, id: string | undefined): Promise<Uint8Array | null> {
  if (!id) return null
  try {
    const blob = await crm.downloadDocument(id)
    if (blob.type.includes('png') || blob.type === '' || blob.type === 'application/octet-stream') {
      return blobNaarBytes(blob)
    }
    const url = URL.createObjectURL(blob)
    try {
      const beeld = await laadAfbeelding(url)
      const canvas = document.createElement('canvas')
      canvas.width = beeld.naturalWidth || 480
      canvas.height = beeld.naturalHeight || 160
      const ctx = canvas.getContext('2d')
      if (!ctx) return null
      ctx.drawImage(beeld, 0, 0)
      return canvasNaarPng(canvas)
    } finally {
      URL.revokeObjectURL(url)
    }
  } catch {
    return null
  }
}

export async function bepaalVragenlijstMerk(crm: CrmPoorten, doc: DocumentItem): Promise<Merk> {
  const direct = merkVoorOnderzoek([doc.trajectLabel, doc.type, doc.titel])
  if (direct) return direct

  if (doc.trajectId) {
    const traject = await crm.haalTraject(doc.trajectId).catch(() => null)
    if (traject?.merk) return traject.merk
    const vanTraject = merkVoorOnderzoek([traject?.titel])
    if (vanTraject) return vanTraject
  }

  const lijsten = await crm.haalVragenlijsten().catch(() => [])
  const lijst = lijsten.find((item) => documentHoortBijVragenlijst(doc, item.titel))
  if (lijst?.merk) return lijst.merk
  const vanLijst = merkVoorOnderzoek([lijst?.trajectLabel, lijst?.titel])
  if (vanLijst) return vanLijst

  if (doc.trajectLabel) {
    const trajecten = await crm.haalTrajecten().catch(() => [])
    const traject = trajecten.find(
      (item) => item.id === doc.trajectId || item.titel === doc.trajectLabel,
    )
    if (traject?.merk) return traject.merk
  }

  return 'privatescan'
}

export async function maakVragenlijstDownload(
  crm: CrmPoorten,
  doc: DocumentItem,
): Promise<{ blob: Blob; naam: string }> {
  const bron = await crm.downloadDocument(doc.id)
  const tekst = await bron.text()
  const merk = await bepaalVragenlijstMerk(crm, doc)
  const [logoPng, handtekening] = await Promise.all([
    rasterLogo(merk),
    handtekeningPng(crm, doc.handtekeningId),
  ])
  const bytes = await maakVragenlijstPdf({
    titel: doc.titel,
    tekst,
    datum: doc.datum,
    trajectLabel: doc.trajectLabel,
    merk,
    logoPng,
    handtekeningPng: handtekening,
  })
  return {
    blob: new Blob([Uint8Array.from(bytes)], { type: 'application/pdf' }),
    naam: vragenlijstPdfBestandsnaam(doc.titel),
  }
}

export function moetVragenlijstPdfMaken(doc: DocumentItem, mime = ''): boolean {
  if (!isVragenlijstBestand(doc)) return false
  const type = (mime || doc.mimeType || '').toLowerCase()
  return type.includes('text') || type === '' || (doc.bestandsnaam ?? '').toLowerCase().endsWith('.txt')
}
