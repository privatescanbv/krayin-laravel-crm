import { describe, expect, it } from 'vitest'
import { chipVoorActie, nodigVoorTraject } from './actieChip'

const nu = new Date('2026-12-28T12:00:00+01:00')

describe('chipVoorActie', () => {
  it('toont de ondertekenchip voor een open overeenkomst', () => {
    expect(chipVoorActie(undefined, { ondertekenen: true, nu }).chip).toBe('Nog te ondertekenen')
  })

  it('zet een deadline van morgen op Morgen nodig', () => {
    expect(chipVoorActie('2026-12-29T09:00:00+01:00', { nu })).toEqual({
      chip: 'Morgen nodig',
      chipToon: 'morgen',
      urgent: false,
    })
  })

  it('toont een latere deadline als datum en tijd', () => {
    expect(chipVoorActie('2027-01-08T23:59:00+01:00', { nu }).chip).toBe('Vóór 08-01-2027 23:59')
  })

  it('leidt de reden af uit het traject', () => {
    expect(
      nodigVoorTraject({
        titel: 'Privatescan',
        merk: 'privatescan',
        afspraken: [{ titel: 'MRI lage rug' } as never],
      }),
    ).toBe('Nodig voor je MRI-scan')
  })
})
