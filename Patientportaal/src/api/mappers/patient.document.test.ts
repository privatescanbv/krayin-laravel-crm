import { describe, expect, it } from 'vitest'
import { mapDocument } from './patient'

describe('documentmapping', () => {
  it('bewaart bestandsnaam en MIME-type voor de download', () => {
    const doc = mapDocument({
      id: 35,
      title: 'Test',
      type: { id: 1, label: 'Algemeen' },
      file_name: 'scan.jpg',
      mime_type: 'image/jpeg',
      created_at: '2026-12-19T10:00:00+01:00',
    })

    expect(doc.id).toBe('35')
    expect(doc.bestandsnaam).toBe('scan.jpg')
    expect(doc.mimeType).toBe('image/jpeg')
    expect(doc.datum).toBe('2026-12-19T10:00:00+01:00')
  })

  it('markeert een document als ongelezen als is_read false is', () => {
    expect(mapDocument({ id: 1, title: 'Uitslag', is_read: false }).ongelezen).toBe(true)
    expect(mapDocument({ id: 2, title: 'Uitslag', is_read: true }).ongelezen).toBe(false)
  })

  it('gebruikt het trajectlabel als de documentgroep alleen een ordernaam is', () => {
    const doc = mapDocument({
      id: 46,
      title: 'Orderbevestiging PDF',
      group: 'Order Dhr. Voorbeeld',
      sale: { id: '380', label: 'Privatescan' },
    })
    expect(doc.trajectId).toBe('380')
    expect(doc.trajectLabel).toBe('Privatescan')
  })
})
