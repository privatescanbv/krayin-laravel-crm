import { describe, expect, it } from 'vitest'
import { isTekstVoorbeeld, parseDocumentTekst } from './documentVoorbeeld'

describe('parseDocumentTekst', () => {
  it('zet koppen en antwoorden om en laat de titel en getekende handtekening weg', () => {
    const regels = parseDocumentTekst(
      ['Gezondheidsvragenlijst', '', 'Persoonsgegevens', 'Aanhef: Dhr.', 'Handtekening: getekend'].join(
        '\n',
      ),
      'Gezondheidsvragenlijst',
    )

    expect(regels).toEqual([
      { soort: 'kop', waarde: 'Persoonsgegevens' },
      { soort: 'veld', label: 'Aanhef', waarde: 'Dhr.' },
    ])
  })
})

describe('isTekstVoorbeeld', () => {
  it('herkent een vragenlijstbestand als tekst', () => {
    expect(isTekstVoorbeeld('text/plain', 'Gezondheidsvragenlijst', 'Gezondheidsvragenlijst')).toBe(true)
    expect(isTekstVoorbeeld('application/pdf', 'uitslag.pdf', 'Uitslag')).toBe(false)
  })
})
