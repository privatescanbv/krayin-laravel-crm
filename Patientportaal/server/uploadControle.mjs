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

function zipMediaOk(naam, bytes) {
  if (!Buffer.isBuffer(bytes) || bytes.length < 30 || bytes.readUInt32LE(0) !== 0x04034b50) return false
  if (bytes.readUInt16LE(8) !== 0) return false
  const comp = bytes.readUInt32LE(18)
  const nameLen = bytes.readUInt16LE(26)
  const extra = bytes.readUInt16LE(28)
  const start = 30 + nameLen + extra
  if (start + comp > bytes.length || comp <= 0) return false
  const binnenNaam = bytes.slice(30, 30 + nameLen).toString('utf8').toLowerCase()
  if (binnenNaam.includes('..') || binnenNaam.includes('/') || binnenNaam.includes('\\')) return false
  const volgende = start + comp
  if (volgende + 4 <= bytes.length && bytes.readUInt32LE(volgende) === 0x04034b50) return false
  const inhoud = bytes.slice(start, start + comp)
  const audio = naam.toLowerCase() === 'spraakmemo.zip'
  if (audio) {
    return (
      binnenNaam.startsWith('spraakmemo.') &&
      (begintMet(inhoud, [0x1a, 0x45, 0xdf, 0xa3]) ||
        inhoud.slice(0, 4).toString('latin1') === 'OggS' ||
        inhoud.slice(0, 4).toString('latin1') === 'RIFF' ||
        inhoud.slice(0, 3).toString('latin1') === 'ID3' ||
        (inhoud[0] === 0xff && (inhoud[1] & 0xe0) === 0xe0) ||
        inhoud.slice(4, 8).toString('latin1') === 'ftyp')
    )
  }
  return binnenNaam.startsWith('video.') && (inhoud.slice(4, 8).toString('latin1') === 'ftyp' || begintMet(inhoud, [0x1a, 0x45, 0xdf, 0xa3]))
}

function audioInhoudOk(naam, bytes) {
  if (bytes.length <= 0 || bytes.length > MAX_BESTAND) return false
  const ext = extensie(naam)
  if (naam.toLowerCase() === 'spraakmemo.zip' || naam.toLowerCase() === 'video.zip') {
    return zipMediaOk(naam, bytes)
  }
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
