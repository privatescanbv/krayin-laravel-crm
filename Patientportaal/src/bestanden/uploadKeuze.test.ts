import { describe, expect, it } from 'vitest'
import { kiesUploadTypeId } from './uploadKeuze'

const types = [
  { id: '3', label: 'Recept' },
  { id: '7', label: 'Financieel' },
  { id: '8', label: 'Extern aangeleverd' },
]

describe('kiesUploadTypeId', () => {
  it('kiest een bestaand type-id uit het CRM', () => {
    expect(kiesUploadTypeId(types, { typeId: '3', typeLabel: 'Recept' })).toBe('3')
  })

  it('zet een verwijsbrief op extern aangeleverd als dat type niet bestaat', () => {
    expect(
      kiesUploadTypeId(types, {
        typeId: '77',
        typeLabel: 'Verwijsbrief huisarts',
        titel: 'Lever de verwijsbrief van uw huisarts aan',
      }),
    ).toBe('8')
  })
})
