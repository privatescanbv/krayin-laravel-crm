import { describe, expect, it } from 'vitest'
import { vragenlijstSubmitBody } from './verzenden'

describe('vragenlijstSubmitBody', () => {
  it('stuurt antwoorden en dezelfde handtekening naar de API', () => {
    const body = vragenlijstSubmitBody({ achternaam: 'Jansen' }, 'data:image/png;base64,abc')
    expect(body.answers).toEqual({ achternaam: 'Jansen' })
    expect(body.handtekening).toBe('data:image/png;base64,abc')
    expect(body.signature).toBe(body.handtekening)
  })
})
