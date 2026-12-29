export interface DocumentVoorbeeldRegel {
  soort: 'kop' | 'veld' | 'tekst'
  label?: string
  waarde: string
}

/** Zet een ingevulde vragenlijst om naar koppen en antwoordregels. */
export function parseDocumentTekst(tekst: string, titel: string): DocumentVoorbeeldRegel[] {
  const regels: DocumentVoorbeeldRegel[] = []
  for (const ruw of tekst.split(/\r?\n/)) {
    const regel = ruw.trim()
    if (!regel) continue
    if (regel.toLowerCase() === titel.trim().toLowerCase()) continue
    if (/^handtekening:\s*getekend$/i.test(regel)) continue

    const scheiding = regel.indexOf(':')
    if (scheiding > 0 && scheiding < 80) {
      const label = regel.slice(0, scheiding).trim()
      const waarde = regel.slice(scheiding + 1).trim()
      if (label && waarde) {
        regels.push({ soort: 'veld', label, waarde })
        continue
      }
    }

    regels.push({ soort: regel.length <= 42 ? 'kop' : 'tekst', waarde: regel })
  }
  return regels
}

export function isTekstVoorbeeld(mime: string, bestandsnaam: string, titel: string): boolean {
  const type = mime.split(';')[0]?.trim().toLowerCase() ?? ''
  if (type.startsWith('text/')) return true
  const naam = `${bestandsnaam} ${titel}`.toLowerCase()
  return naam.includes('vragenlijst') || naam.endsWith('.txt')
}
