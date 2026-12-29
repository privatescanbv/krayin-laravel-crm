import { describe, expect, it } from 'vitest'
import { mapAfspraak } from './patient'

describe('afspraakmapping', () => {
  it('leest klinieknaam uit clinic_ref en toont geen object als titel', () => {
    const afspraak = mapAfspraak({
      id: '42',
      start_at: '2026-12-23T10:45:00+01:00',
      department: 'Privatescan',
      clinic_ref: { id: 1, name: 'Evidia', address: 'Voorbeeldstraat 1' },
      sale: { id: '380', label: 'Privatescan' },
    })

    expect(afspraak.titel).toBe('Afspraak')
    expect(afspraak.locatie).toBe('Evidia, Voorbeeldstraat 1')
    expect(afspraak.merk).toBe('privatescan')
    expect(afspraak.trajectId).toBe('380')
  })

  it('zet kliniek en plaats op de locatie', () => {
    const afspraak = mapAfspraak({
      id: '42',
      start_at: '2026-12-23T10:45:00+01:00',
      clinic_ref: { id: 1, name: 'Evidia', address: 'Bergstrasse 25\n44791 Bochum' },
    })

    expect(afspraak.locatie).toBe('Evidia, Bochum')
    expect(afspraak.locatie).not.toContain('[object Object]')
  })

  it('gebruikt de behandelnaam uit het afspraakdetail', () => {
    const afspraak = mapAfspraak({
      id: '42',
      start_at: '2026-12-23T10:45:00+01:00',
      type: { id: 1, label: 'Total Bodyscan' },
      clinic: { id: 1, label: 'Evidia', address: 'Voorbeeldstraat 1' },
      sale: { id: '380', label: 'Niet tonen' },
      registration_note: 'Meld u bij de receptie.',
    })

    expect(afspraak.titel).toBe('Total Bodyscan')
    expect(afspraak.locatie).toBe('Evidia, Voorbeeldstraat 1')
    expect(afspraak.registratieNote).toBe('Meld u bij de receptie.')
    expect(afspraak.titel).not.toContain('Niet tonen')
  })

  it('toont de orderregel van een ingepland onderzoek', () => {
    const afspraak = mapAfspraak({
      id: '42',
      start_at: '2027-02-20T12:45:00+01:00',
      type: { id: 2, label: 'MRI scan' },
      department: 'Privatescan',
      sale: { id: '380', label: 'Dhr. Voorbeeld (Voorbeeld)' },
      items: [{ label: 'MRI Schedel en Carotiden inclusief CM — Voorbeeld' }],
    })
    expect(afspraak.titel).toBe('MRI Schedel en Carotiden inclusief CM')
    expect(afspraak.onderdelen).toEqual(['MRI Schedel en Carotiden inclusief CM'])
    expect(afspraak.trajectLabel).toBe('Privatescan')
  })
})
