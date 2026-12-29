/**
 * Kleine ZIP (store, zonder compressie) zodat video en spraak
 * als toegestaan zip-bestand naar het CRM kunnen.
 */

const TEKST = new TextEncoder()

function crc32(data: Uint8Array): number {
  let crc = 0xffffffff
  for (const byte of data) {
    crc ^= byte
    for (let i = 0; i < 8; i += 1) {
      crc = (crc >>> 1) ^ (crc & 1 ? 0xedb88320 : 0)
    }
  }
  return (crc ^ 0xffffffff) >>> 0
}

function u16(waarde: number): Uint8Array {
  const uit = new Uint8Array(2)
  new DataView(uit.buffer).setUint16(0, waarde, true)
  return uit
}

function u32(waarde: number): Uint8Array {
  const uit = new Uint8Array(4)
  new DataView(uit.buffer).setUint32(0, waarde, true)
  return uit
}

function samenvoegen(delen: Uint8Array[]): Uint8Array {
  const lengte = delen.reduce((som, deel) => som + deel.length, 0)
  const uit = new Uint8Array(lengte)
  let offset = 0
  for (const deel of delen) {
    uit.set(deel, offset)
    offset += deel.length
  }
  return uit
}

export async function maakZip(bestandsnaam: string, inhoud: Blob): Promise<Blob> {
  const data = new Uint8Array(await inhoud.arrayBuffer())
  const naam = TEKST.encode(bestandsnaam)
  const crc = crc32(data)
  const lokaal = samenvoegen([
    u32(0x04034b50),
    u16(20),
    u16(0),
    u16(0),
    u16(0),
    u16(0),
    u32(crc),
    u32(data.length),
    u32(data.length),
    u16(naam.length),
    u16(0),
    naam,
    data,
  ])
  const centraal = samenvoegen([
    u32(0x02014b50),
    u16(20),
    u16(20),
    u16(0),
    u16(0),
    u16(0),
    u16(0),
    u32(crc),
    u32(data.length),
    u32(data.length),
    u16(naam.length),
    u16(0),
    u16(0),
    u16(0),
    u16(0),
    u32(0),
    u32(0),
    naam,
  ])
  const einde = samenvoegen([
    u32(0x06054b50),
    u16(0),
    u16(0),
    u16(1),
    u16(1),
    u32(centraal.length),
    u32(lokaal.length),
    u16(0),
  ])
  return new Blob([alsBuffer(samenvoegen([lokaal, centraal, einde]))], { type: 'application/zip' })
}

function alsBuffer(data: Uint8Array): ArrayBuffer {
  return data.buffer.slice(data.byteOffset, data.byteOffset + data.byteLength) as ArrayBuffer
}

export async function leesEersteZipBestand(
  zip: Blob,
): Promise<{ naam: string; inhoud: Blob } | null> {
  const buf = new Uint8Array(await zip.arrayBuffer())
  if (buf.length < 30) return null
  const view = new DataView(buf.buffer, buf.byteOffset, buf.byteLength)
  if (view.getUint32(0, true) !== 0x04034b50) return null
  const methode = view.getUint16(8, true)
  const naamLen = view.getUint16(26, true)
  const extraLen = view.getUint16(28, true)
  const grootte = view.getUint32(18, true)
  if (methode !== 0) return null
  const naamStart = 30
  const dataStart = naamStart + naamLen + extraLen
  const naam = new TextDecoder().decode(buf.slice(naamStart, naamStart + naamLen))
  const inhoud = buf.slice(dataStart, dataStart + grootte)
  return { naam, inhoud: new Blob([alsBuffer(inhoud)]) }
}
