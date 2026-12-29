import { describe, expect, it } from 'vitest'
import { bouwZorgtrajecten, mapAfspraak, mapVragenlijst } from './patient'
import type { Afspraak, Vragenlijst } from '../types'

describe('bouwZorgtrajecten', () => {
  const nu = new Date('2026-12-19T12:00:00+01:00')

  it('groepeert afspraken op sale/traject-id', () => {
    const afspraken: Afspraak[] = [
      {
        id: '1',
        titel: 'Total Bodyscan',
        status: 'Gepland',
        start: '2026-12-23T10:45:00+01:00',
        locatie: 'Evidia, Bochum',
        trajectId: '380',
        trajectLabel: 'Privatescan',
        merk: 'privatescan',
      },
      {
        id: '2',
        titel: 'Nabespreking',
        status: 'Gepland',
        start: '2027-01-10T09:00:00+01:00',
        locatie: 'Evidia, Bochum',
        trajectId: '380',
        trajectLabel: 'Privatescan',
        merk: 'privatescan',
      },
    ]

    const trajecten = bouwZorgtrajecten(afspraken, [], nu)
    expect(trajecten).toHaveLength(1)
    expect(trajecten[0]?.id).toBe('380')
    expect(trajecten[0]?.titel).toBe('Privatescan')
    expect(trajecten[0]?.actief).toBe(true)
    expect(trajecten[0]?.afspraken).toHaveLength(2)
    expect(trajecten[0]?.next).toContain('Total Bodyscan')
  })

  it('zet afgeronde trajecten zonder toekomstige afspraak op inactief', () => {
    const afspraken: Afspraak[] = [
      {
        id: '9',
        titel: 'Consult',
        status: 'Afgerond',
        start: '2026-01-05T10:00:00+01:00',
        locatie: 'Essen',
        trajectId: '99',
        trajectLabel: 'Herniapoli',
        merk: 'herniapoli',
      },
    ]

    const trajecten = bouwZorgtrajecten(afspraken, [], nu)
    expect(trajecten[0]?.actief).toBe(false)
    expect(trajecten[0]?.faseNu).toBe('Afgerond')
    expect(trajecten[0]?.acties).toHaveLength(0)
  })

  it('leest trajectlabel uit sale op de afspraakmapper', () => {
    const afspraak = mapAfspraak({
      id: '42',
      start_at: '2026-12-23T10:45:00+01:00',
      type: { id: 1, label: 'Total Bodyscan' },
      sale: { id: '380', label: 'Privatescan' },
      clinic: { id: 1, label: 'Evidia', address: 'Bergstrasse 25' },
    })
    expect(afspraak.trajectId).toBe('380')
    expect(afspraak.trajectLabel).toBe('Privatescan')
  })

  it('toont een verzonden vragenlijst bij het enige traject', () => {
    const afspraken: Afspraak[] = [
      {
        id: '1',
        titel: 'Afspraak',
        status: 'Afgerond',
        start: '2026-12-23T11:45:00+01:00',
        locatie: 'Evidia',
        trajectId: '380',
        trajectLabel: 'Privatescan',
        merk: 'privatescan',
      },
    ]
    const vragenlijsten: Vragenlijst[] = [
      {
        id: '5502',
        titel: 'Narcosevragenlijst',
        status: 'verzonden',
        stappen: [],
        trajectId: '101',
        trajectLabel: 'Total Bodyscan Royal+',
        verzondenOp: '2026-12-10T14:12:00+01:00',
        documentId: '41',
      },
    ]

    const trajecten = bouwZorgtrajecten(afspraken, [], nu, vragenlijsten)
    expect(trajecten[0]?.vragenlijsten).toHaveLength(1)
    expect(trajecten[0]?.acties).toHaveLength(0)
    expect(trajecten[0]?.tijdlijn.some((item) => item.titel === 'Narcosevragenlijst verzonden')).toBe(
      true,
    )
  })

  it('houdt een vragenlijst zonder koppeling bij het echte traject als er een demotraject is', () => {
    const afspraken: Afspraak[] = [
      {
        id: '1',
        titel: 'Afspraak',
        status: 'Afgerond',
        start: '2026-12-23T11:45:00+01:00',
        locatie: 'Evidia',
        trajectId: '380',
        trajectLabel: 'Privatescan',
        merk: 'privatescan',
      },
      {
        id: 'demo-intake',
        titel: 'Intake',
        status: 'Gepland',
        start: '2027-01-18',
        locatie: 'Essen',
        trajectId: 'demo-pted',
        trajectLabel: 'PTED operatie',
        merk: 'herniapoli',
      },
    ]
    const vragenlijsten: Vragenlijst[] = [
      {
        id: '5502',
        titel: 'Gezondheidsvragenlijst',
        status: 'verzonden',
        stappen: [],
        trajectId: '101',
        trajectLabel: 'Total Bodyscan Royal+',
        verzondenOp: '2026-12-10T14:12:00+01:00',
      },
    ]

    const trajecten = bouwZorgtrajecten(afspraken, [], nu, vragenlijsten)
    const echt = trajecten.find((traject) => traject.id === '380')
    const demo = trajecten.find((traject) => traject.id === 'demo-pted')
    expect(echt?.vragenlijsten).toHaveLength(1)
    expect(demo?.vragenlijsten ?? []).toHaveLength(0)
  })

  it('leest traject en verzendtijd van een CRM-formulier', () => {
    const lijst = mapVragenlijst({
      id: 5502,
      title: 'Narcosevragenlijst',
      status: { id: 'submitted', label: 'Verzonden' },
      submitted_at: '2026-12-10T14:12:00+01:00',
      sale: { id: '101', label: 'Total Bodyscan Royal+' },
    })
    expect(lijst.status).toBe('verzonden')
    expect(lijst.trajectId).toBe('101')
    expect(lijst.verzondenOp).toBe('2026-12-10T14:12:00+01:00')
  })
})
