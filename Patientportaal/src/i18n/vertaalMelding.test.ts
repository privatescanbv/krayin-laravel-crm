import { describe, expect, it } from 'vitest'
import { en } from './en'
import { nl } from './nl'
import { vertaalBekendeMelding } from './vertaalMelding'

describe('vertaalBekendeMelding', () => {
  it('zet de login-verbindingsfout om naar Engels', () => {
    expect(vertaalBekendeMelding(nl.auth.verbinding, en)).toBe(en.auth.verbinding)
  })

  it('zet Engelse validatie terug naar Nederlands', () => {
    expect(vertaalBekendeMelding(en.validatie.emailLeeg, nl)).toBe(nl.validatie.emailLeeg)
  })

  it('vertaalt de minimumlengte van een wachtwoord', () => {
    expect(vertaalBekendeMelding(nl.validatie.wachtwoordMin(12), en)).toBe(en.validatie.wachtwoordMin(12))
  })

  it('laat onbekende tekst staan', () => {
    expect(vertaalBekendeMelding('Iets unieks van de server', en)).toBe('Iets unieks van de server')
  })
})
