import { describe, expect, it } from 'vitest'
import { mapDocument, mapNawNaarProfiel, mapSale } from './patient'
import {
  mapDeel,
  mapDossierContext,
  mapEmailWijziging,
  mapInfokaart,
  mapMachtiging,
  mapToegangHistorie,
} from './acc'

describe('ACC-contract mappers', () => {
  it('leest login_email uit details', () => {
    const profiel = mapNawNaarProfiel({
      first_name: 'Jan',
      last_name: 'Berg',
      login_email: 'login@example.test',
      emails: [{ value: 'login@example.test', is_default: true }],
    })
    expect(profiel.loginEmail).toBe('login@example.test')
  })

  it('herkent een financieel document aan de vaste key', () => {
    const doc = mapDocument({
      id: 512,
      title: 'Factuur',
      type: { id: 3, key: 'financial', label: 'Kostenoverzicht' },
      is_shareable: false,
    })
    expect(doc.categorie).toBe('financieel')
    expect(doc.typeKey).toBe('financial')
    expect(doc.deelbaar).toBe(false)
  })

  it('zet het openstaande bedrag om van centen naar euro', () => {
    const sale = mapSale({
      id: '101',
      label: 'Traject',
      outstanding_amount: { amount: 99500, currency: 'EUR' },
      payment_status: { id: 'partially_paid', label: 'Gedeeltelijk betaald' },
    })
    expect(sale.openstaandBedrag).toBe(995)
    expect(sale.betaalStatus).toBe('Gedeeltelijk betaald')
  })

  it('mapt machtiging, context, deel, infokaart, historie en e-mailwijziging', () => {
    expect(
      mapMachtiging({
        data: {
          id: 7,
          direction: 'outgoing',
          name: 'Gemachtigde',
          email: 'gemachtigde@example.test',
          purpose: 'Meekijken',
          permissions: ['dossier', 'documents'],
          can_act: false,
          status: 'active',
          sale: { id: '101', label: 'Traject' },
        },
      })?.status,
    ).toBe('actief')

    const context = mapDossierContext({
      data: {
        sale: { id: '101', label: 'Traject' },
        access: { relation: 'self', scopes: ['dossier', 'documents'] },
        modules: [{ id: 'info_cards' }],
        actions: [{ id: 'upload_document' }],
        is_closed: false,
      },
    })
    expect(context?.modules).toContain('info_cards')

    expect(
      mapDeel({
        id: 31,
        recipient: { name: 'Ontvanger', email: 'ontvanger@example.test' },
        documents: [{ id: 456 }],
        status: 'active',
        granted_at: '2027-01-04T10:00:00+01:00',
        valid_until: '2027-01-11T10:00:00+01:00',
      })?.documentIds,
    ).toEqual(['456'])

    expect(mapInfokaart({ card_id: 12, name: 'Voorbereiding', version_id: 9002, read_status: 'updated' })?.status).toBe(
      'updated',
    )

    expect(
      mapToegangHistorie({
        data: [{ id: 1250, occurred_at: '2026-12-30T14:05:00+01:00', actor: { label: 'Gemachtigde' }, action: 'downloaded', outcome: 'success' }],
        meta: { next_before: 1201 },
      }).volgende,
    ).toBe('1201')

    expect(mapEmailWijziging({ data: { id: 12, new_email: 'nieuw@example.test', status: 'pending', status_label: 'Wacht' } })?.status).toBe(
      'pending',
    )
  })
})
