import { describe, expect, it } from 'vitest'
import { veiligeInfokaartHtml } from './infokaartHtml'

describe('veiligeInfokaartHtml', () => {
  it('houdt gewone tekst en lijsten', () => {
    expect(veiligeInfokaartHtml('<p>Hallo</p><ul><li>Een</li></ul>')).toContain('<p>Hallo</p>')
  })

  it('haalt scripts, handlers en javascript-links weg', () => {
    const html = veiligeInfokaartHtml(
      '<p onclick="alert(1)">x</p><script>alert(1)</script><a href="javascript:alert(1)">link</a><img src=x onerror=alert(1)>',
    )
    expect(html).not.toMatch(/script|onclick|onerror|javascript:/i)
    expect(html).not.toContain('<img')
  })
})
