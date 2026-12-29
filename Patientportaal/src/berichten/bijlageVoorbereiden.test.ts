import { describe, expect, it } from 'vitest'
import { bereidBijlageVoor, standaardBerichtTekst } from './bijlageVoorbereiden'
import { leesEersteZipBestand } from './zipMedia'

describe('bijlageVoorbereiden', () => {
  it('laat een afbeelding ongewijzigd', async () => {
    const bestand = new File(['png'], 'foto.png', { type: 'image/png' })
    const klaar = await bereidBijlageVoor(bestand)
    expect(klaar.name).toBe('foto.png')
  })

  it('zet video in een zip', async () => {
    const bestand = new File(['clip'], 'clip.mp4', { type: 'video/mp4' })
    const klaar = await bereidBijlageVoor(bestand)
    expect(klaar.name).toBe('video.zip')
    const binnen = await leesEersteZipBestand(klaar)
    expect(binnen?.naam).toBe('video.mp4')
    expect(await binnen?.inhoud.text()).toBe('clip')
  })

  it('zet een spraakmemo in een zip', async () => {
    const bestand = new File(['memo'], 'spraakmemo.webm', { type: 'audio/webm' })
    const klaar = await bereidBijlageVoor(bestand)
    expect(klaar.name).toBe('spraakmemo.zip')
    expect(standaardBerichtTekst('', [klaar])).toBe('Spraakmemo')
  })
})
