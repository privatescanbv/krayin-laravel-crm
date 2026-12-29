import { describe, expect, it } from 'vitest'
import { mapNominatimHit } from './nominatim'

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
})
