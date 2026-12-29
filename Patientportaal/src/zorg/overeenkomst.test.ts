import { describe, expect, it } from 'vitest'
import type { DocumentItem, Vragenlijst, Zorgtraject } from '@/api/types'
import { bouwZorgtrajecten } from '@/api/mappers/patient'
import {
  overeenkomstActie,
  vindOndertekendeOvereenkomst,
  vindOpenOvereenkomst,
} from './overeenkomst'
import { maakOvereenkomstPdf } from './overeenkomstPdf'
import { mapCrmActie, openTrajectTaken } from './trajectTaken'

const traject: Zorgtraject = {
  id: '380',
  titel: 'Privatescan',
  merk: 'privatescan',
  faseNu: 'In behandeling',
  faseTekst: 'Je traject loopt.',
  actief: true,
  afspraken: [],
  acties: [],
  tijdlijn: [],
}

function doc(partial: Partial<DocumentItem> & Pick<DocumentItem, 'id' | 'titel'>): DocumentItem {
  return {
    type: 'Informatie',
    categorie: 'infokaart',
    datum: '2026-12-28T10:00:00+01:00',
    trajectId: '380',
    downloadbaar: true,
    mimeType: 'application/pdf',
    ...partial,
  }
}

describe('overeenkomst', () => {
  it('herkent een open en een ondertekende overeenkomst van hetzelfde traject', () => {
    const documenten = [
      doc({ id: '1', titel: 'Behandelingsovereenkomst' }),
      doc({ id: '2', titel: 'Behandelingsovereenkomst ondertekend' }),
    ]
    expect(vindOpenOvereenkomst(documenten, '380', 'Privatescan')?.id).toBe('1')
    expect(vindOndertekendeOvereenkomst(documenten, '380', 'Privatescan')?.id).toBe('2')
  })

  it('zet de ondertekenactie vooraan zolang de overeenkomst niet getekend is', () => {
    const vragenlijsten: Vragenlijst[] = [
      { id: '9', titel: 'Gezondheidsvragenlijst', status: 'verzonden', stappen: [] },
    ]
    const taken = openTrajectTaken({
      trajecten: [traject],
      sales: [
        {
          id: '380',
          label: 'Privatescan',
          behandeling: 'Bodyscan',
          merk: 'privatescan',
          gesloten: false,
        },
      ],
      acties: [
        {
          id: 1,
          type: 'form',
          label: 'Vul de gezondheidsvragenlijst in',
          sale: { id: 380 },
          target: { id: 9, label: 'Gezondheidsvragenlijst' },
        },
        {
          id: 2,
          type: 'payment',
          label: 'Betaal het openstaande bedrag',
          sale: { id: 380 },
        },
      ],
      vragenlijsten,
      documenten: [doc({ id: '1', titel: 'Behandelingsovereenkomst' })],
    })
    expect(taken[0]?.type).toBe('ondertekenen')
    expect(taken[0]?.doelPad).toBe('/zorg/380/overeenkomst')
    expect(taken.some((taak) => taak.type === 'vragenlijst')).toBe(false)
    expect(taken.some((taak) => taak.type === 'betalen')).toBe(true)
  })

  it('verbergt de ondertekenactie als de getekende overeenkomst in het dossier staat', () => {
    const taken = openTrajectTaken({
      trajecten: [traject],
      sales: [
        {
          id: '380',
          label: 'Privatescan',
          behandeling: 'Bodyscan',
          merk: 'privatescan',
          gesloten: false,
        },
      ],
      acties: [],
      vragenlijsten: [],
      documenten: [doc({ id: '2', titel: 'Behandelingsovereenkomst ondertekend' })],
    })
    expect(taken).toHaveLength(0)
  })

  it('houdt een open sale actief zonder toekomstige afspraak', () => {
    const trajecten = bouwZorgtrajecten(
      [
        {
          id: '1',
          titel: 'Onderzoek',
          status: 'Afgerond',
          start: '2026-12-23T11:45:00+01:00',
          locatie: 'Evidia',
          trajectId: '380',
          trajectLabel: 'Privatescan',
          merk: 'privatescan',
        },
      ],
      [],
      new Date('2026-12-28T12:00:00+01:00'),
      [],
      [
        {
          id: '380',
          label: 'Privatescan',
          behandeling: 'Bodyscan',
          merk: 'privatescan',
          gesloten: false,
          statusLabel: 'In behandeling',
        },
      ],
    )
    expect(trajecten[0]?.actief).toBe(true)
    expect(trajecten[0]?.faseNu).toBe('In behandeling')
  })

  it('maakt een PDF van de overeenkomst', async () => {
    const bytes = await maakOvereenkomstPdf({
      trajectId: '380',
      titel: 'Privatescan',
      behandeling: 'Bodyscan',
      patientNaam: 'Voorbeeld Patient',
      afspraak: '23-12-2026 11:45',
      locatie: 'Evidia',
      merk: 'privatescan',
      ondertekend: false,
    })
    expect(String.fromCharCode(...bytes.slice(0, 4))).toBe('%PDF')
  })

  it('koppelt een CRM-betaaltaak aan het traject', () => {
    const actie = mapCrmActie(
      { id: 3, type: 'payment', label: 'Betaal het openstaande bedrag', sale: { id: 380 } },
      [],
      'privatescan',
    )
    expect(actie?.doelPad).toBe('/zorg/380/taak/betaling')
    expect(overeenkomstActie('380').doelPad).toBe('/zorg/380/overeenkomst')
  })

  it('koppelt een CRM-taak met een ander sale-id aan het enige open traject', () => {
    const taken = openTrajectTaken({
      trajecten: [traject],
      sales: [
        {
          id: '380',
          label: 'Privatescan',
          behandeling: 'Bodyscan',
          merk: 'privatescan',
          gesloten: false,
        },
      ],
      acties: [
        {
          id: 4,
          type: 'document_request',
          label: 'Lever de verwijsbrief van uw huisarts aan',
          sale: { id: 101, label: 'Total Bodyscan Royal+' },
        },
      ],
      vragenlijsten: [],
      documenten: [doc({ id: '2', titel: 'Behandelingsovereenkomst ondertekend' })],
    })
    expect(taken).toHaveLength(1)
    expect(taken[0]?.type).toBe('upload')
    expect(taken[0]?.trajectId).toBe('380')
  })
})
