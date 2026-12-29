import { describe, expect, it } from 'vitest'
import { leesEersteZipBestand, maakZip } from './zipMedia'

describe('zipMedia', () => {
  it('zet een bestand in een zip en leest het terug', async () => {
    const bron = new Blob(['spraak'], { type: 'audio/webm' })
    const zip = await maakZip('spraakmemo.webm', bron)
    const terug = await leesEersteZipBestand(zip)
    expect(terug?.naam).toBe('spraakmemo.webm')
    expect(await terug?.inhoud.text()).toBe('spraak')
  })
})
