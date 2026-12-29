import { describe, expect, it } from 'vitest'
import { vorigeVragenlijstStap } from './stapNavigatie'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

describe('vorigeVragenlijstStap', () => {
  it('gaat één stap terug en blijft op de eerste stap staan', () => {
    expect(vorigeVragenlijstStap(2)).toBe(1)
    expect(vorigeVragenlijstStap(1)).toBe(0)
    expect(vorigeVragenlijstStap(0)).toBe(0)
  })

  it('gebruikt de terugstap in het invulscherm', () => {
    const bron = readFileSync(
      join(dirname(fileURLToPath(import.meta.url)), '../schermen/vragenlijsten/VragenlijstInvullen.tsx'),
      'utf8',
    )
    expect(bron).toContain('setStapIndex((huidig) => vorigeVragenlijstStap(huidig))')
    expect(bron).toContain('to="/vragenlijsten"')
  })
})
