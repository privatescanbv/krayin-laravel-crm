import { maakZip } from './zipMedia'

const AFBEELDING = /\.(jpe?g|png)$/i
const AFBEELDING_MIME = new Set(['image/jpeg', 'image/png'])
const MAX_BYTES = 20 * 1024 * 1024

export function isAfbeeldingBestand(file: File): boolean {
  if (file.type && !AFBEELDING_MIME.has(file.type)) return false
  return AFBEELDING_MIME.has(file.type) || AFBEELDING.test(file.name)
}

export function isAudioBestand(file: File): boolean {
  return file.type.startsWith('audio/') || /^spraakmemo\./i.test(file.name)
}

export function isVideoBestand(file: File): boolean {
  if (isAudioBestand(file)) return false
  return file.type.startsWith('video/') || /\.(mp4|webm|mov|m4v)$/i.test(file.name)
}

function extensieVan(file: File, fallback: string): string {
  const punt = file.name.lastIndexOf('.')
  if (punt >= 0) return file.name.slice(punt + 1).toLowerCase()
  if (file.type.includes('/')) return file.type.split('/')[1] || fallback
  return fallback
}

export async function bereidBijlageVoor(file: File): Promise<File> {
  if (file.size > MAX_BYTES) {
    throw new Error('Het bestand is te groot (max. 20 MB).')
  }
  if (isAfbeeldingBestand(file)) return file
  if (isAudioBestand(file)) {
    const binnen = `spraakmemo.${extensieVan(file, 'webm')}`
    const zip = await maakZip(binnen, file)
    return new File([zip], 'spraakmemo.zip', { type: 'application/zip' })
  }
  if (isVideoBestand(file)) {
    const binnen = `video.${extensieVan(file, 'mp4')}`
    const zip = await maakZip(binnen, file)
    return new File([zip], 'video.zip', { type: 'application/zip' })
  }
  throw new Error('Kies een afbeelding of een video.')
}

export function standaardBerichtTekst(tekst: string, bijlagen: File[]): string {
  const schoon = tekst.trim()
  if (schoon) return schoon
  if (bijlagen.some((f) => f.name === 'spraakmemo.zip')) return 'Spraakmemo'
  if (bijlagen.some((f) => f.name === 'video.zip')) return 'Video'
  if (bijlagen.some((f) => isAfbeeldingBestand(f))) return 'Afbeelding'
  return bijlagen[0]?.name || 'Bijlage'
}
