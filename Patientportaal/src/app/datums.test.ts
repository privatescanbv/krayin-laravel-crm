import { describe, expect, it } from 'vitest'
import { formatAankomst, formatDatumTijd } from './datums'

describe('formatDatumTijd', () => {
  it('zet een UTC-tijdstip om naar DD-MM-YYYY HH:MM', () => {
    const tekst = formatDatumTijd('2026-12-19T11:42:36.000000Z')
    expect(tekst).toMatch(/^\d{2}-\d{2}-2026 \d{2}:\d{2}$/)
    const lokaal = new Date('2026-12-19T11:42:36.000000Z')
    const verwacht = `${String(lokaal.getDate()).padStart(2, '0')}-${String(lokaal.getMonth() + 1).padStart(2, '0')}-2026 ${String(lokaal.getHours()).padStart(2, '0')}:${String(lokaal.getMinutes()).padStart(2, '0')}`
    expect(tekst).toBe(verwacht)
  })

  it('toont een datum zonder tijd als DD-MM-YYYY', () => {
    expect(formatDatumTijd('1990-07-20')).toBe('20-07-1990')
  })

  it('houdt een al goed gezette weergave in stand', () => {
    expect(formatDatumTijd('19-12-2026 12:42')).toBe('19-12-2026 12:42')
  })

  it('toont Tijd volgt als de afspraak nog geen tijd heeft', () => {
    expect(formatAankomst('2027-01-18')).toBe('Tijd volgt')
  })
})
