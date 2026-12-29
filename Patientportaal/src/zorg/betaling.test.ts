import { describe, expect, it } from 'vitest'
import { bouwBetaling, formatBedrag, isBetaaldStatus, leesBedrag } from './betaling'

describe('betaling', () => {
  it('leest CRM-bedragen in punt- en komma-notatie', () => {
    expect(leesBedrag(2499)).toBe(2499)
    expect(leesBedrag('2499.5')).toBe(2499.5)
    expect(leesBedrag('€ 2.499,50')).toBe(2499.5)
    expect(leesBedrag(null)).toBeUndefined()
  })

  it('toont eurobedragen in Nederlandse notatie', () => {
    expect(formatBedrag(2499)).toMatch(/2\.499/)
  })

  it('herkent een betaalde status uit het CRM', () => {
    expect(isBetaaldStatus('paid')).toBe(true)
    expect(isBetaaldStatus({ label: 'Betaald' })).toBe(true)
    expect(isBetaaldStatus(null)).toBe(false)
  })

  it('bouwt de betaalkaart uit traject, sale en openstaande actie', () => {
    const betaling = bouwBetaling({
      trajectId: '380',
      traject: { titel: 'Privatescan', merk: 'privatescan' },
      sale: {
        id: '380',
        label: 'Privatescan',
        behandeling: 'Bodyscan, MRI',
        merk: 'privatescan',
        gesloten: false,
      },
      detail: { outstanding_amount: '1500.00', payment_status: 'open' },
      deadline: '2027-01-10T23:59:00+01:00',
      titel: 'Betaal het openstaande bedrag',
    })
    expect(betaling.bedrag).toBe(1500)
    expect(betaling.betaald).toBe(false)
    expect(betaling.regels.map((regel) => regel.label)).toEqual(['Bodyscan', 'MRI'])
    expect(betaling.deadline).toBe('2027-01-10T23:59:00+01:00')
  })
})
