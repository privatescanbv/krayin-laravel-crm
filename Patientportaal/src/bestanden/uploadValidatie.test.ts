import { describe, expect, it } from 'vitest'
import { titelVanBestand, uploadFout } from './uploadValidatie'

describe('uploadValidatie', () => {
  it('accepteert een toegestaan bestand', () => {
    const bestand = new File(['Hallo'], 'verslag.txt', { type: 'text/plain' })
    expect(uploadFout(bestand)).toBeNull()
    expect(titelVanBestand('verslag.txt')).toBe('verslag')
  })

  it('weigert een onbekend type en een leeg bestand', () => {
    expect(uploadFout(new File(['x'], 'virus.exe'))).toBe('Dit bestandstype wordt niet ondersteund.')
    expect(uploadFout(new File([], 'leeg.pdf', { type: 'application/pdf' }))).toBe('Het bestand is leeg.')
  })
})
