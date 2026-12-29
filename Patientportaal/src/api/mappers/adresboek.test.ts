import { describe, expect, it } from 'vitest'
import { adresboekBody, leesAdresboekContact, leesAdresboekLijst, mapAdresboekContact } from './adresboek'

describe('adresboekmapping', () => {
  it('zet CRM-velden om naar een contact', () => {
    expect(mapAdresboekContact({ id: 12, name: 'Huisarts Jansen', email: 'arts@voorbeeld.nl' })).toEqual({
      id: '12',
      naam: 'Huisarts Jansen',
      email: 'arts@voorbeeld.nl',
    })
  })

  it('leest een gepagineerde lijst en slaat onvolledige rijen over', () => {
    expect(
      leesAdresboekLijst({
        data: [
          { id: 1, name: 'Anna', email: 'anna@voorbeeld.nl' },
          { id: 2, name: '', email: 'leeg@voorbeeld.nl' },
        ],
      }),
    ).toEqual([{ id: '1', naam: 'Anna', email: 'anna@voorbeeld.nl' }])
  })

  it('leest een enkel contact uit een data-wrapper', () => {
    expect(leesAdresboekContact({ data: { id: '9', naam: 'Piet', email: 'piet@voorbeeld.nl' } })).toEqual({
      id: '9',
      naam: 'Piet',
      email: 'piet@voorbeeld.nl',
    })
  })

  it('stuurt naam en e-mail in het CRM-formaat', () => {
    expect(adresboekBody({ naam: '  Anna  ', email: '  anna@voorbeeld.nl ' })).toEqual({
      name: 'Anna',
      email: 'anna@voorbeeld.nl',
    })
  })
})
