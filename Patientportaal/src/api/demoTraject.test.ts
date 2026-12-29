import { describe, expect, it } from 'vitest'
import { vindTrajectDocument } from './demoTraject'
import type { DocumentItem } from './types'

describe('trajectbestanden', () => {
  it('koppelt een API-document op titel', () => {
    const docs: DocumentItem[] = [
      {
        id: '12',
        titel: 'Informatiefolder PTED behandeling',
        type: 'Informatie',
        categorie: 'infokaart',
        datum: '2026-12-01',
        downloadbaar: true,
      },
    ]
    expect(vindTrajectDocument(docs, 'Informatiefolder PTED behandeling', '380')?.id).toBe('12')
    expect(vindTrajectDocument(docs, 'Artsbrief', '380')).toBeUndefined()
  })
})
