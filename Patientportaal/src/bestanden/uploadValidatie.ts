import { leesVertalingen } from '@/i18n'

export const UPLOAD_EXTENSIES = [
  'pdf',
  'doc',
  'docx',
  'xls',
  'xlsx',
  'csv',
  'jpg',
  'jpeg',
  'png',
  'tiff',
  'heic',
  'txt',
] as const

export const UPLOAD_ACCEPT = UPLOAD_EXTENSIES.map((ext) => `.${ext}`).join(',')
export const MAX_UPLOAD_BYTES = 20 * 1024 * 1024

export function bestandExtensie(naam: string): string {
  const punt = naam.lastIndexOf('.')
  return punt >= 0 ? naam.slice(punt + 1).toLowerCase() : ''
}

export function titelVanBestand(naam: string): string {
  return naam.replace(/\.[^.]+$/, '').trim() || naam
}

const MIME_PER_EXTENSIE: Record<string, readonly string[]> = {
  pdf: ['application/pdf'],
  doc: ['application/msword'],
  docx: ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
  xls: ['application/vnd.ms-excel'],
  xlsx: ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
  csv: ['text/csv', 'application/csv', 'text/plain'],
  jpg: ['image/jpeg'],
  jpeg: ['image/jpeg'],
  png: ['image/png'],
  tiff: ['image/tiff'],
  heic: ['image/heic', 'image/heif'],
  txt: ['text/plain'],
}

function mimeToegestaan(mime: string, extensie: string): boolean {
  if (!mime) return true
  const toegestaan = MIME_PER_EXTENSIE[extensie]
  return Boolean(toegestaan?.includes(mime.toLowerCase()))
}

export function uploadFout(bestand: File): string | null {
  const m = leesVertalingen().meldingen
  const extensie = bestandExtensie(bestand.name)
  if (!UPLOAD_EXTENSIES.includes(extensie as (typeof UPLOAD_EXTENSIES)[number])) {
    return m.uploadTypeNee
  }
  if (!mimeToegestaan(bestand.type, extensie)) {
    return m.uploadTypeNee
  }
  if (bestand.size > MAX_UPLOAD_BYTES) {
    return m.uploadTeGroot
  }
  if (bestand.size <= 0) {
    return m.uploadLeeg
  }
  return null
}

function begintMet(bytes: Uint8Array, waarden: number[]): boolean {
  return waarden.every((waarde, index) => bytes[index] === waarde)
}

function tekstZonderNul(bytes: Uint8Array): boolean {
  return !bytes.includes(0)
}

export async function uploadInhoudFout(bestand: File): Promise<string | null> {
  const basis = uploadFout(bestand)
  if (basis) return basis
  const m = leesVertalingen().meldingen
  const kop = new Uint8Array(await bestand.slice(0, 16).arrayBuffer())
  const extensie = bestandExtensie(bestand.name)
  if (extensie === 'pdf' && String.fromCharCode(...kop.slice(0, 4)) !== '%PDF') return m.uploadTypeNee
  if ((extensie === 'jpg' || extensie === 'jpeg') && !begintMet(kop, [0xff, 0xd8, 0xff])) return m.uploadTypeNee
  if (extensie === 'png' && !begintMet(kop, [0x89, 0x50, 0x4e, 0x47])) return m.uploadTypeNee
  if (extensie === 'tiff' && !(begintMet(kop, [0x49, 0x49, 0x2a, 0x00]) || begintMet(kop, [0x4d, 0x4d, 0x00, 0x2a]))) {
    return m.uploadTypeNee
  }
  if (extensie === 'heic') {
    const merk = String.fromCharCode(...kop.slice(4, 8))
    if (merk !== 'ftyp') return m.uploadTypeNee
  }
  if ((extensie === 'docx' || extensie === 'xlsx') && !begintMet(kop, [0x50, 0x4b])) return m.uploadTypeNee
  if ((extensie === 'doc' || extensie === 'xls') && !begintMet(kop, [0xd0, 0xcf, 0x11, 0xe0])) return m.uploadTypeNee
  if (extensie === 'txt' || extensie === 'csv') {
    const stuk = new Uint8Array(await bestand.slice(0, 512).arrayBuffer())
    if (!tekstZonderNul(stuk)) return m.uploadTypeNee
  }
  return null
}
