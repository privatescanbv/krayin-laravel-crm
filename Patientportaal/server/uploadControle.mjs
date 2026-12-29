/**
 * Servercontrole van uploads. De browsercheck alleen is niet genoeg.
 */

const MAX_BESTAND = 20 * 1024 * 1024

const DOCUMENT_EXT = new Set(['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'jpg', 'jpeg', 'png', 'tiff', 'heic', 'txt'])

function extensie(naam) {
  const punt = String(naam || '').lastIndexOf('.')
  return punt >= 0 ? String(naam).slice(punt + 1).toLowerCase() : ''
}

function begintMet(bytes, waarden) {
  return waarden.every((waarde, index) => bytes[index] === waarde)
}

function tekstZonderNul(bytes) {
  const limiet = Math.min(bytes.length, 512)
  for (let i = 0; i < limiet; i += 1) {
    if (bytes[i] === 0) return false
  }
  return true
}

function documentInhoudOk(naam, bytes) {
  const ext = extensie(naam)
  if (!DOCUMENT_EXT.has(ext) || bytes.length <= 0 || bytes.length > MAX_BESTAND) return false
  if (ext === 'pdf') return bytes.slice(0, 4).toString('latin1') === '%PDF'
  if (ext === 'jpg' || ext === 'jpeg') return begintMet(bytes, [0xff, 0xd8, 0xff])
  if (ext === 'png') return begintMet(bytes, [0x89, 0x50, 0x4e, 0x47])
  if (ext === 'tiff') return begintMet(bytes, [0x49, 0x49, 0x2a, 0x00]) || begintMet(bytes, [0x4d, 0x4d, 0x00, 0x2a])
  if (ext === 'heic') return bytes.slice(4, 8).toString('latin1') === 'ftyp'
  if (ext === 'docx' || ext === 'xlsx') return begintMet(bytes, [0x50, 0x4b])
  if (ext === 'doc' || ext === 'xls') return begintMet(bytes, [0xd0, 0xcf, 0x11, 0xe0])
  if (ext === 'txt' || ext === 'csv') return tekstZonderNul(bytes)
  return false
}

function audioInhoudOk(naam, bytes) {
  if (bytes.length <= 0 || bytes.length > MAX_BESTAND) return false
  const ext = extensie(naam)
  if (naam.toLowerCase() === 'spraakmemo.zip') return begintMet(bytes, [0x50, 0x4b])
  if (ext === 'webm') return begintMet(bytes, [0x1a, 0x45, 0xdf, 0xa3])
  if (ext === 'ogg') return bytes.slice(0, 4).toString('latin1') === 'OggS'
  if (ext === 'wav') return bytes.slice(0, 4).toString('latin1') === 'RIFF'
  if (ext === 'mp3') return bytes.slice(0, 3).toString('latin1') === 'ID3' || (bytes[0] === 0xff && (bytes[1] & 0xe0) === 0xe0)
  if (ext === 'm4a' || ext === 'mp4') return bytes.slice(4, 8).toString('latin1') === 'ftyp'
  return false
}

export function bestandenUitMultipart(buffer, contentType) {
  const match = /boundary=([^;]+)/i.exec(String(contentType || ''))
  if (!match || !buffer) return []
  const boundary = match[1].trim().replace(/^"|"$/g, '')
  if (!boundary || boundary.length > 200) return []
  const ruw = Buffer.isBuffer(buffer) ? buffer : Buffer.from(buffer)
  const delen = ruw.toString('latin1').split(`--${boundary}`)
  const bestanden = []
  for (const deel of delen) {
    const scheiding = deel.indexOf('\r\n\r\n')
    if (scheiding < 0) continue
    const kop = deel.slice(0, scheiding)
    const naam = /filename="([^"]*)"/i.exec(kop)
    if (!naam) continue
    let inhoud = deel.slice(scheiding + 4)
    if (inhoud.endsWith('\r\n')) inhoud = inhoud.slice(0, -2)
    bestanden.push({ naam: naam[1], bytes: Buffer.from(inhoud, 'latin1') })
  }
  return bestanden
}

export function veldUitMultipart(buffer, contentType, veld) {
  const match = /boundary=([^;]+)/i.exec(String(contentType || ''))
  if (!match || !buffer) return ''
  const boundary = match[1].trim().replace(/^"|"$/g, '')
  const ruw = Buffer.isBuffer(buffer) ? buffer : Buffer.from(buffer)
  const delen = ruw.toString('latin1').split(`--${boundary}`)
  const patroon = new RegExp(`name="${veld}"`, 'i')
  for (const deel of delen) {
    const scheiding = deel.indexOf('\r\n\r\n')
    if (scheiding < 0) continue
    const kop = deel.slice(0, scheiding)
    if (!patroon.test(kop) || /filename=/i.test(kop)) continue
    let inhoud = deel.slice(scheiding + 4)
    if (inhoud.endsWith('\r\n')) inhoud = inhoud.slice(0, -2)
    return inhoud.trim()
  }
  return ''
}

export function uploadPadSoort(pad) {
  if (/\/documents$/.test(pad)) return 'document'
  if (/\/messages$/.test(pad) || /\/conversations$/.test(pad)) return 'audio'
  return ''
}

/** @returns {boolean} true als de upload geweigerd moet worden */
export function uploadGeweigerd(pad, contentType, body) {
  const soort = uploadPadSoort(pad)
  const multipart = String(contentType || '').toLowerCase().includes('multipart/form-data')
  if (!multipart) return false
  if (!soort) return true
  const bestanden = bestandenUitMultipart(body, contentType)
  if (soort === 'document') {
    if (bestanden.length !== 1) return true
    return !documentInhoudOk(bestanden[0].naam, bestanden[0].bytes)
  }
  return bestanden.some((bestand) => !audioInhoudOk(bestand.naam, bestand.bytes))
}
