import { describe, expect, it } from 'vitest'
import type { Vraag } from '@/api/types'
import { valideerVraag } from './gvlValidatie'

const verplicht: Vraag = { id: 'achternaam', tekst: 'Achternaam', type: 'tekst', verplicht: true }
const optioneel: Vraag = { id: 'beroep', tekst: 'Beroep', type: 'tekst', verplicht: false }

describe('gvlValidatie', () => {
  it('meldt een leeg verplicht veld', () => {
    expect(valideerVraag(verplicht, '  ')).toBe('Dit veld is verplicht.')
  })

  it('laat een leeg optioneel veld toe', () => {
    expect(valideerVraag(optioneel, '')).toBeNull()
  })

  it('controleert e-mail, telefoon en leeftijd', () => {
    expect(valideerVraag({ id: 'email', tekst: 'E-mail', type: 'tekst', verplicht: true }, 'geen-mail')).toBe(
      'Vul een geldig e-mailadres in.',
    )
    expect(
      valideerVraag({ id: 'telefoon', tekst: 'Telefoon', type: 'tekst', verplicht: true }, '+316 12345678'),
    ).toBeNull()
    expect(
      valideerVraag(
        { id: 'geboortedatum', tekst: 'Geboortedatum', type: 'tekst', verplicht: true },
        '2020-01-01',
      ),
    ).toBe('Je moet minimaal 12 jaar zijn.')
  })
})
