import { describe, expect, it } from 'vitest'
import { jarenTerugIso, kalenderDagen, parseInvoer, toonDatum } from './datumKalender'

describe('datumKalender', () => {
  it('toont een ISO-datum als dd-mm-jjjj', () => {
    expect(toonDatum('1990-07-20')).toBe('20-07-1990')
  })

  it('leest Nederlandse en ISO-invoer', () => {
    expect(parseInvoer('20-07-1990')).toBe('1990-07-20')
    expect(parseInvoer('1990-07-20')).toBe('1990-07-20')
    expect(parseInvoer('31-02-1990')).toBeNull()
  })

  it('begint de kalender op maandag', () => {
    const dagen = kalenderDagen(2026, 11)
    expect(dagen[0]?.iso).toBe('2026-11-30')
    expect(dagen[1]?.iso).toBe('2026-12-01')
  })

  it('telt jaren terug voor een maximumleeftijd', () => {
    expect(jarenTerugIso(12, new Date(2026, 11, 19))).toBe('2014-12-19')
  })
})
