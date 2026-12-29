import { describe, expect, it } from 'vitest'
import { formatChatDag, formatGesprekTijd } from './gesprekTijd'

describe('formatGesprekTijd', () => {
  it('toont datum en tijd als DD-MM-YYYY HH:MM', () => {
    expect(formatGesprekTijd('2026-12-18T16:20:00+01:00')).toBe('18-12-2026 16:20')
  })

  it('toont ook oudere gesprekken met datum en tijd', () => {
    expect(formatGesprekTijd('2026-09-10T09:00:00+02:00')).toBe('10-09-2026 09:00')
  })

  it('toont de chatdag als DD-MM-YYYY HH:MM', () => {
    expect(formatChatDag('2026-12-18T16:20:00+01:00')).toBe('18-12-2026')
  })
})
