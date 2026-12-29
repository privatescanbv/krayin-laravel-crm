import { describe, expect, it } from 'vitest'
import { isInternePad } from './origins'

describe('isInternePad', () => {
  it('accepteert alleen paden binnen de app', () => {
    expect(isInternePad('/dossier')).toBe(true)
    expect(isInternePad('/bestanden/1')).toBe(true)
  })

  it('weigert externe en gemanipuleerde redirects', () => {
    expect(isInternePad('https://evil.example')).toBe(false)
    expect(isInternePad('//evil.example')).toBe(false)
    expect(isInternePad('/\\evil.example')).toBe(false)
    expect(isInternePad('/dossier/../auth')).toBe(false)
    expect(isInternePad('dossier')).toBe(false)
    expect(isInternePad('/\\evil.example')).toBe(false)
    expect(isInternePad('/javascript:alert(1)')).toBe(false)
  })
})
