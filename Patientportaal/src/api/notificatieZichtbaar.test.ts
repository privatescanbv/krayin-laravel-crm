import { describe, expect, it } from 'vitest'
import { zichtbareNotificaties } from './notificatieZichtbaar'
import type { DocumentItem, Notificatie, Vragenlijst } from './types'

const documentMelding: Notificatie = {
  id: 'n1',
  titel: 'Documenten beschikbaar',
  metaDatum: '2026-12-19T11:42:36.000000Z',
  pad: '/bestanden',
  soort: 'document',
}

const vragenlijstMelding: Notificatie = {
  id: 'n2',
  titel: 'Gezondheidsvragenlijst beschikbaar',
  metaDatum: '2026-12-18T23:12:21.000000Z',
  pad: '/vragenlijsten',
  soort: 'vragenlijst',
}

const gelezenDocument: DocumentItem = {
  id: 'd1',
  titel: 'Uitslag',
  type: 'Document',
  categorie: 'algemeen',
  datum: '2026-12-19',
  downloadbaar: true,
  ongelezen: false,
}

const verzondenLijst: Vragenlijst = {
  id: 'f1',
  titel: 'Gezondheidsvragenlijst',
  status: 'verzonden',
  stappen: [],
}

describe('zichtbareNotificaties', () => {
  it('verbergt een documentmelding als alle documenten al zijn ingezien', () => {
    expect(zichtbareNotificaties([documentMelding], [gelezenDocument], [])).toEqual([])
  })

  it('verbergt een vragenlijstmelding als de vragenlijst al is verzonden', () => {
    expect(zichtbareNotificaties([vragenlijstMelding], [], [verzondenLijst])).toEqual([])
  })

  it('houdt een melding zichtbaar als het bijbehorende item nog openstaat', () => {
    expect(
      zichtbareNotificaties(
        [documentMelding],
        [{ ...gelezenDocument, ongelezen: true }],
        [],
      ),
    ).toHaveLength(1)
    expect(
      zichtbareNotificaties([vragenlijstMelding], [], [{ ...verzondenLijst, status: 'open' }]),
    ).toHaveLength(1)
  })
})
