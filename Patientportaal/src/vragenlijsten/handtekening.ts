/** Hulpfuncties voor een getekende handtekening (PNG data-URL). */

const DATA_URL_PNG = /^data:image\/png;base64,[A-Za-z0-9+/=]+$/

export function isGetekendeHandtekening(waarde: string | undefined | null): waarde is string {
  return typeof waarde === 'string' && DATA_URL_PNG.test(waarde.trim())
}

export function handtekeningAlsBestand(dataUrl: string, bestandNaam: string): File {
  const komma = dataUrl.indexOf(',')
  if (komma < 0 || !isGetekendeHandtekening(dataUrl)) {
    throw new Error('ongeldige-handtekening')
  }
  const bin = atob(dataUrl.slice(komma + 1))
  const bytes = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i += 1) {
    bytes[i] = bin.charCodeAt(i)
  }
  return new File([bytes], bestandNaam, { type: 'image/png' })
}
