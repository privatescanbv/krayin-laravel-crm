/**
 * Adressuggesties via OpenStreetMap Nominatim.
 * Bij timeout of netwerkfout blijft handmatige invoer de terugval.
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

const NOMINATIM = 'https://nominatim.openstreetmap.org/search'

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

  const url = new URL(NOMINATIM)
  url.searchParams.set('format', 'jsonv2')
  url.searchParams.set('addressdetails', '1')
  url.searchParams.set('limit', '5')
  url.searchParams.set('countrycodes', 'nl')
  url.searchParams.set('q', q)

  const timeout = new AbortController()
  const timer = setTimeout(() => timeout.abort(), 4000)
  const opAbort = () => timeout.abort()
  signal?.addEventListener('abort', opAbort, { once: true })

  try {
    const res = await fetch(url, {
      method: 'GET',
      headers: { Accept: 'application/json' },
      signal: timeout.signal,
    })
    if (!res.ok) return { bereikbaar: false, items: [] }
    const data = (await res.json()) as NominatimHit[]
    if (!Array.isArray(data)) return { bereikbaar: false, items: [] }
    return {
      bereikbaar: true,
      items: data.map(mapNominatimHit).filter((item): item is AdresSuggestie => item !== null),
    }
  } catch {
    return { bereikbaar: false, items: [] }
  } finally {
    clearTimeout(timer)
    signal?.removeEventListener('abort', opAbort)
  }
}
