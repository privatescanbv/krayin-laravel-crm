import { describe, expect, it } from 'vitest'
import type { Afspraak } from './types'
import {
  afspraakVanOrderregel,
  parseOrderbevestiging,
  vulAanMetOrderregels,
} from './orderBevestiging'

const BEVESTIGING =
  'Beste Voorbeeld, Hierbij bevestigen wij uw afspraak voor order 202600001 (Dhr. Voorbeeld). Persoon Onderzoek Datum Aankomst tijd Locatie Adres Voorbeeld Persoon MRI Schedel en Carotiden inclusief CM 20 februari 2027 12:45 Evidia Bergstrasse 25, 44791 Bochum MRI Carotiden inclusief CM 21 februari 2027 14:45 Evidia Bergstrasse 25, 44791 Bochum Heeft u vragen?'

describe('orderbevestiging', () => {
  it('leest beide geplande onderzoeken uit de bevestiging', () => {
    const regels = parseOrderbevestiging(BEVESTIGING)
    expect(regels).toEqual([
      {
        titel: 'MRI Schedel en Carotiden inclusief CM',
        start: '2027-02-20T12:45:00+01:00',
        locatie: 'Evidia, Bochum',
      },
      {
        titel: 'MRI Carotiden inclusief CM',
        start: '2027-02-21T14:45:00+01:00',
        locatie: 'Evidia, Bochum',
      },
    ])
  })

  it('voegt alleen het onderzoek toe dat nog geen afspraak heeft', () => {
    const bestaand: Afspraak = {
      id: '1',
      titel: 'MRI Schedel en Carotiden inclusief CM',
      status: 'Gepland',
      start: '2027-02-20T12:45:00+01:00',
      locatie: 'Evidia, Bochum',
      trajectId: '380',
      trajectLabel: 'Privatescan',
      merk: 'privatescan',
    }
    const aangevuld = vulAanMetOrderregels(
      [bestaand],
      { id: '46', trajectId: '380', trajectLabel: 'Privatescan' },
      parseOrderbevestiging(BEVESTIGING),
    )
    expect(aangevuld).toHaveLength(2)
    expect(aangevuld[1]?.titel).toBe('MRI Carotiden inclusief CM')
    expect(aangevuld[1]?.start).toBe('2027-02-21T14:45:00+01:00')
    expect(aangevuld[1]?.bevestigingId).toBe('46')
    expect(aangevuld[1]?.trajectId).toBe('380')
  })

  it('maakt een stabiel afspraak-id zonder CRM-afspraak', () => {
    const afspraak = afspraakVanOrderregel(
      {
        titel: 'MRI Carotiden inclusief CM',
        start: '2027-02-21T14:45:00+01:00',
        locatie: 'Evidia, Bochum',
      },
      { id: '46', trajectId: '380', trajectLabel: 'Privatescan' },
    )
    expect(afspraak.id).toBe('orderbevestiging-46-202702211445')
  })
})
