import { describe, expect, it } from 'vitest'
import { meetWachtwoordSterkte } from './validatie'

describe('meetWachtwoordSterkte', () => {
  it('is leeg zonder invoer', () => {
    expect(meetWachtwoordSterkte('')).toEqual({ niveau: 0, label: '', score: 0 })
  })

  it('scoort zwak bij korte eenvoudige invoer', () => {
    const r = meetWachtwoordSterkte('abc')
    expect(r.niveau).toBe(1)
    expect(r.label).toBe('Zwak')
  })

  it('scoort zeer sterk bij lang gemengd wachtwoord', () => {
    const r = meetWachtwoordSterkte('GoedWacht!woord99')
    expect(r.niveau).toBe(4)
    expect(r.label).toBe('Zeer sterk')
  })
})
