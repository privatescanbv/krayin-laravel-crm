import { describe, expect, it } from 'vitest'
import type { DocumentItem } from '@/api/types'
import { bundelVragenlijstDocumenten, documentHoortBijVragenlijst } from './vragenlijstDocumenten'

function doc(partial: Partial<DocumentItem> & Pick<DocumentItem, 'id' | 'titel' | 'datum'>): DocumentItem {
  return {
    type: 'Extern aangeleverd',
    categorie: 'algemeen',
    downloadbaar: true,
    ...partial,
  }
}

describe('bundelVragenlijstDocumenten', () => {
  it('toont vragenlijst en handtekening als één document', () => {
    const gebundeld = bundelVragenlijstDocumenten([
      doc({
        id: '1',
        titel: 'Gezondheidsvragenlijst',
        datum: '2026-12-27T21:34:06.000000Z',
        mimeType: 'text/plain',
      }),
      doc({
        id: '2',
        titel: 'Gezondheidsvragenlijst — handtekening',
        datum: '2026-12-27T21:34:06.000000Z',
        mimeType: 'image/png',
      }),
      doc({
        id: '3',
        titel: 'Proef',
        datum: '2026-12-19T11:16:16.000000Z',
      }),
    ])

    expect(gebundeld.map((item) => item.titel)).toEqual(['Gezondheidsvragenlijst', 'Proef'])
    expect(gebundeld[0]?.handtekeningId).toBe('2')
    expect(gebundeld[0]?.gerelateerdeIds).toEqual(['2'])
  })

  it('houdt alleen de nieuwste inzending van dezelfde vragenlijst', () => {
    const gebundeld = bundelVragenlijstDocumenten([
      doc({ id: 'nieuw', titel: 'Gezondheidsvragenlijst', datum: '2026-12-27T21:34:06.000000Z' }),
      doc({
        id: 'nieuw-sig',
        titel: 'Gezondheidsvragenlijst — handtekening',
        datum: '2026-12-27T21:34:06.000000Z',
      }),
      doc({ id: 'oud', titel: 'Gezondheidsvragenlijst', datum: '2026-12-27T21:26:30.000000Z' }),
    ])

    expect(gebundeld).toHaveLength(1)
    expect(gebundeld[0]?.id).toBe('nieuw')
    expect(gebundeld[0]?.handtekeningId).toBe('nieuw-sig')
    expect(gebundeld[0]?.gerelateerdeIds).toEqual(['nieuw-sig', 'oud'])
  })
})

describe('documentHoortBijVragenlijst', () => {
  it('herkent het antwoordenbestand en de handtekening van dezelfde vragenlijst', () => {
    expect(
      documentHoortBijVragenlijst(
        doc({ id: '1', titel: 'Gezondheidsvragenlijst', datum: '2026-12-27' }),
        'Gezondheidsvragenlijst',
      ),
    ).toBe(true)
    expect(
      documentHoortBijVragenlijst(
        doc({
          id: '2',
          titel: 'Gezondheidsvragenlijst — handtekening',
          datum: '2026-12-27',
        }),
        'Gezondheidsvragenlijst',
      ),
    ).toBe(true)
    expect(
      documentHoortBijVragenlijst(
        doc({ id: '3', titel: 'Narcosevragenlijst', datum: '2026-12-27' }),
        'Gezondheidsvragenlijst',
      ),
    ).toBe(false)
  })
})
