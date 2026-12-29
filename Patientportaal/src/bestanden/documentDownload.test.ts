import { describe, expect, it } from 'vitest'
import { downloadBestandsnaam } from './documentDownload'

describe('downloadBestandsnaam', () => {
  it('houdt de originele bestandsnaam met extensie', () => {
    expect(
      downloadBestandsnaam({
        titel: 'Test',
        bestandsnaam: 'scan.jpg',
        mimeType: 'image/jpeg',
      }),
    ).toBe('scan.jpg')
  })

  it('zet de extensie uit het MIME-type als de naam die mist', () => {
    expect(
      downloadBestandsnaam({
        titel: 'Verslag',
        mimeType: 'application/pdf',
      }),
    ).toBe('Verslag.pdf')
  })
})
