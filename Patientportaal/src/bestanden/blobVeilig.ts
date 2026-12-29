/**
 * Beoordeelt gedownloade blobs op inhoud, niet alleen op de Content-Type van het CRM.
 * HTML, SVG en script blijven downloadbaar noch inline.
 */

const TEKST_START = /^\s*(<!doctype html|<html|<svg|<\?xml|<script)/i

export type VeiligeBlobSoort = 'pdf' | 'jpeg' | 'png' | 'gif' | 'tiff' | 'tekst' | 'binair'

function begintMet(bytes: Uint8Array, waarden: number[]): boolean {
  return waarden.every((waarde, index) => bytes[index] === waarde)
}

export async function leesBlobKop(blob: Blob, lengte = 64): Promise<Uint8Array> {
  return new Uint8Array(await blob.slice(0, lengte).arrayBuffer())
}

export function soortVanKop(kop: Uint8Array): VeiligeBlobSoort | null {
  if (kop.length === 0) return null
  const ascii = String.fromCharCode(...kop)
  if (TEKST_START.test(ascii) || ascii.includes('<svg') || ascii.includes('<html')) return null
  if (ascii.startsWith('%PDF')) return 'pdf'
  if (begintMet(kop, [0xff, 0xd8, 0xff])) return 'jpeg'
  if (begintMet(kop, [0x89, 0x50, 0x4e, 0x47])) return 'png'
  if (ascii.startsWith('GIF8')) return 'gif'
  if (begintMet(kop, [0x49, 0x49, 0x2a, 0x00]) || begintMet(kop, [0x4d, 0x4d, 0x00, 0x2a])) return 'tiff'
  if (kop.includes(0)) return 'binair'
  return 'tekst'
}

export async function blobIsActieveInhoud(blob: Blob): Promise<boolean> {
  const soort = soortVanKop(await leesBlobKop(blob))
  return soort === null
}

export async function veiligeBlob(blob: Blob): Promise<Blob> {
  const soort = soortVanKop(await leesBlobKop(blob))
  if (!soort) {
    throw new Error('actieve-inhoud')
  }
  const type =
    soort === 'pdf'
      ? 'application/pdf'
      : soort === 'jpeg'
        ? 'image/jpeg'
        : soort === 'png'
          ? 'image/png'
          : soort === 'gif'
            ? 'image/gif'
            : soort === 'tiff'
              ? 'image/tiff'
              : soort === 'tekst'
                ? 'text/plain'
                : 'application/octet-stream'
  return blob.type === type ? blob : new Blob([blob], { type })
}
