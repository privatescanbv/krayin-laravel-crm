import { describe, expect, it } from 'vitest'
import { mapCounters, mapDashboardContact, mapSale, mapSaleTijdlijn } from './patient'

describe('mapSaleTijdlijn', () => {
  it('zet CRM-tijdlijnregels om naar portaalitems', () => {
    const items = mapSaleTijdlijn({
      data: [
        {
          id: 2,
          occurred_at: '2026-12-23T10:45:00+01:00',
          title: 'Total Bodyscan',
          type: 'appointment',
          status: 'Gepland',
          appointment_id: 9,
        },
        {
          id: 1,
          created_at: '2026-12-01T09:00:00+01:00',
          label: 'Traject gestart',
          type: 'milestone',
        },
      ],
    })
    expect(items.map((item) => item.titel)).toEqual(['Traject gestart', 'Total Bodyscan'])
    expect(items[1]?.objectPad).toBe('/afspraken/9')
  })

  it('geeft een lege lijst als de route geen bruikbare regels heeft', () => {
    expect(mapSaleTijdlijn({ message: 'Niet gevonden' })).toEqual([])
  })
})

describe('mapSale betaalvelden', () => {
  it('neemt type, betaalstatus, bedrag en features over', () => {
    const sale = mapSale({
      id: 380,
      label: 'Privatescan',
      type: { id: 1, label: 'Total Bodyscan' },
      payment_status: { id: 'open', label: 'Openstaand' },
      outstanding_amount: '1250.50',
      features: [{ label: 'MRI' }, 'Consult'],
    })
    expect(sale.typeLabel).toBe('Total Bodyscan')
    expect(sale.betaalStatus).toBe('Openstaand')
    expect(sale.openstaandBedrag).toBe(1250.5)
    expect(sale.features).toEqual(['MRI', 'Consult'])
  })
})

describe('mapCounters', () => {
  it('mapt formulieren en acties alleen als die velden bestaan', () => {
    expect(mapCounters({ new_messages_count: 1, new_appointments_count: 0, new_docs_count: 2 })).toEqual({
      berichten: 1,
      afspraken: 0,
      documenten: 2,
    })
    expect(
      mapCounters({
        new_messages_count: 1,
        new_appointments_count: 0,
        new_docs_count: 2,
        open_forms_count: 3,
        open_actions_count: 4,
      }),
    ).toEqual({
      berichten: 1,
      afspraken: 0,
      documenten: 2,
      formulieren: 3,
      acties: 4,
    })
  })
})

describe('mapDashboardContact', () => {
  it('neemt telefoon, e-mail en openingstijden over', () => {
    expect(
      mapDashboardContact({
        phone: '074 - 255 26 80',
        email: 'info@privatescan.nl',
        opening_hours: 'Werkdagen 08:00-17:00',
      }),
    ).toEqual({
      telefoon: '074 - 255 26 80',
      email: 'info@privatescan.nl',
      openingstijden: 'Werkdagen 08:00-17:00',
    })
  })

  it('laat lege contactvelden weg', () => {
    expect(mapDashboardContact({ phone: null, email: null, opening_hours: null })).toBeUndefined()
  })
})
