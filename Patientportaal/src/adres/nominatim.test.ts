import { describe, expect, it, vi } from 'vitest'
import { mapNominatimHit, zoekAdresSuggesties } from './nominatim'

describe('mapNominatimHit', () => {
  it('zet een Nederlands adres om naar de portalvelden', () => {
    const suggestie = mapNominatimHit({
      display_name: 'Voorbeeldstraat 12A, 1234 AB, Plaats',
      address: {
        road: 'Voorbeeldstraat',
        house_number: '12A',
        postcode: '1234 AB',
        city: 'Plaats',
        country: 'Nederland',
      },
    })
    expect(suggestie).toMatchObject({
      straat: 'Voorbeeldstraat',
      huisnummer: '12',
      toevoeging: 'A',
      postcode: '1234 AB',
      stad: 'Plaats',
      land: 'Nederland',
    })
  })

  it('stuurt geen adres naar een externe dienst', async () => {
    const fetchMock = vi.fn()
    vi.stubGlobal('fetch', fetchMock)
    await expect(zoekAdresSuggesties('Voorbeeldstraat 12')).resolves.toEqual({ bereikbaar: true, items: [] })
    expect(fetchMock).not.toHaveBeenCalled()
    vi.unstubAllGlobals()
  })
})
