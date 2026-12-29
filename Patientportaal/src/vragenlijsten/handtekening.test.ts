import { describe, expect, it } from 'vitest'
import { handtekeningAlsBestand, isGetekendeHandtekening } from './handtekening'

const PNG =
  'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='

describe('handtekening', () => {
  it('herkent alleen een PNG data-URL als getekende handtekening', () => {
    expect(isGetekendeHandtekening(PNG)).toBe(true)
    expect(isGetekendeHandtekening('Joey')).toBe(false)
    expect(isGetekendeHandtekening('')).toBe(false)
  })

  it('zet de data-URL om naar een PNG-bestand', () => {
    const bestand = handtekeningAlsBestand(PNG, 'handtekening.png')
    expect(bestand.name).toBe('handtekening.png')
    expect(bestand.type).toBe('image/png')
    expect(bestand.size).toBeGreaterThan(0)
  })
})
