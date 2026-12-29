import { describe, expect, it } from 'vitest'
import { veiligeFormulierUrl } from './patient'

describe('veiligeFormulierUrl', () => {
  it('accepteert alleen https op privatescan.nl', () => {
    expect(veiligeFormulierUrl('https://forms.privatescan.nl/lijst/1')).toBe(
      'https://forms.privatescan.nl/lijst/1',
    )
    expect(veiligeFormulierUrl('https://privatescan.nl/form')).toBe('https://privatescan.nl/form')
  })

  it('weigert andere hosts en http', () => {
    expect(veiligeFormulierUrl('http://forms.privatescan.nl/lijst/1')).toBeUndefined()
    expect(veiligeFormulierUrl('https://evil.example/form')).toBeUndefined()
    expect(veiligeFormulierUrl('https://privatescan.nl.evil.example/form')).toBeUndefined()
    expect(veiligeFormulierUrl('javascript:alert(1)')).toBeUndefined()
  })
})
