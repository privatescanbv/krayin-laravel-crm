import type { DocumentItem } from '@/api/types'

const EXTENSIE_VAN_MIME: Record<string, string> = {
  'application/pdf': 'pdf',
  'image/jpeg': 'jpg',
  'image/png': 'png',
  'image/tiff': 'tif',
  'image/heic': 'heic',
  'text/plain': 'txt',
  'application/zip': 'zip',
}

function veiligeBestandsnaam(naam: string): string {
  const schoon = naam.replace(/[<>:"/\\|?*\u0000-\u001f]/g, '_').trim()
  return schoon || 'document'
}

function extensieVan(naam: string): string {
  const punt = naam.lastIndexOf('.')
  if (punt <= 0 || punt === naam.length - 1) return ''
  return naam.slice(punt + 1).toLowerCase()
}

/** Bestandsnaam met de echte extensie, zodat een foto niet als PDF wordt bewaard. */
export function downloadBestandsnaam(
  doc: Pick<DocumentItem, 'titel' | 'bestandsnaam' | 'mimeType'>,
): string {
  const mime = (doc.mimeType ?? '').split(';')[0]?.trim().toLowerCase() ?? ''
  const mimeExt = EXTENSIE_VAN_MIME[mime] ?? ''
  const bron = (doc.bestandsnaam ?? '').trim()
  if (bron && extensieVan(bron)) return veiligeBestandsnaam(bron)

  const basis = veiligeBestandsnaam(bron || doc.titel || 'document')
  if (!mimeExt || basis.toLowerCase().endsWith(`.${mimeExt}`)) return basis
  return `${basis}.${mimeExt}`
}
