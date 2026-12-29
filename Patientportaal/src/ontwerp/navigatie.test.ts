import { describe, expect, it } from 'vitest'
import { HOOFDNAV, MOBNAV, isActiefPad, mobNavLabel } from './navigatie'

describe('hoofdnavigatie', () => {
  it('bevat de zeven FO-onderdelen in vaste volgorde', () => {
    expect(HOOFDNAV.map((n) => n.label)).toEqual([
      'Overzicht',
      'Afspraken',
      'Mijn zorgtraject',
      'Mijn dossier',
      'Chatberichten',
      'Bestanden',
      'Mijn account',
    ])
  })

  it('gebruikt de mockup-iconen', () => {
    expect(HOOFDNAV.map((n) => n.icoon)).toEqual([
      'layout-dashboard',
      'calendar',
      'heart-pulse',
      'history',
      'message-circle',
      'folder',
      'user',
    ])
  })

  it('mobiele nav heeft Help erbij met juiste labels', () => {
    expect(MOBNAV.map((n) => mobNavLabel(n))).toEqual([
      'Overzicht',
      'Afspraken',
      'Zorg',
      'Dossier',
      'Berichten',
      'Bestanden',
      'Account',
      'Help',
    ])
    expect(MOBNAV.at(-1)?.icoon).toBe('help')
  })

  it('markeert actieve paden correct', () => {
    expect(isActiefPad('/', '/')).toBe(true)
    expect(isActiefPad('/afspraken/1', '/afspraken')).toBe(true)
    expect(isActiefPad('/zorg', '/')).toBe(false)
  })
})
