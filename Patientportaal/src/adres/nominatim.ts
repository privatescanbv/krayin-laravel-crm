/**
 * Adresinvoer blijft lokaal. Er gaat geen getypt adres naar een externe dienst.
 */

export interface AdresSuggestie {
  label: string
  straat: string
  huisnummer: string
  toevoeging: string
  postcode: string
  stad: string
  land: string
}

interface NominatimAdres {
  road?: string
  pedestrian?: string
  house_number?: string
  postcode?: string
  city?: string
  town?: string
  village?: string
  municipality?: string
  country?: string
}

interface NominatimHit {
  display_name?: string
  address?: NominatimAdres
}

function splitsHuisnummer(waarde: string): { huisnummer: string; toevoeging: string } {
  const schoon = waarde.trim()
  const match = schoon.match(/^(\d+)\s*(.*)$/)
  if (!match) return { huisnummer: schoon, toevoeging: '' }
  return { huisnummer: match[1] ?? '', toevoeging: (match[2] ?? '').trim() }
}

export function mapNominatimHit(hit: NominatimHit): AdresSuggestie | null {
  const adres = hit.address ?? {}
  const straat = (adres.road || adres.pedestrian || '').trim()
  const stad = (adres.city || adres.town || adres.village || adres.municipality || '').trim()
  if (!straat && !adres.postcode && !stad) return null
  const nummer = splitsHuisnummer(adres.house_number || '')
  return {
    label: (hit.display_name || [straat, adres.house_number, adres.postcode, stad].filter(Boolean).join(', ')).trim(),
    straat,
    huisnummer: nummer.huisnummer,
    toevoeging: nummer.toevoeging,
    postcode: (adres.postcode || '').trim(),
    stad,
    land: (adres.country || '').trim(),
  }
}

export async function zoekAdresSuggesties(
  zoekterm: string,
  signal?: AbortSignal,
): Promise<{ bereikbaar: boolean; items: AdresSuggestie[] }> {
  const q = zoekterm.trim()
  if (q.length < 3) return { bereikbaar: true, items: [] }
  // Geen adres naar een externe dienst sturen. Handmatige invoer blijft beschikbaar.
  void signal
  return { bereikbaar: true, items: [] }
}
