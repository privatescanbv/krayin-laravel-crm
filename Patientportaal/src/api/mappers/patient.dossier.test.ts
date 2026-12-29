import { describe, expect, it } from 'vitest'
import { bouwDossier } from './patient'
import type { Afspraak, BerichtConversatie, DocumentItem, Zorgtraject } from '../types'

describe('bouwDossier', () => {
  it('combineert afspraken, documenten, berichten en trajectmijlpalen', () => {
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
    ]
    const documenten: DocumentItem[] = [
      {
        id: '35',
        titel: 'Uitslag',
        type: 'PDF',
        categorie: 'algemeen',
        datum: '2026-12-10',
        downloadbaar: true,
        trajectLabel: 'Privatescan',
      },
      {
        id: '90',
        titel: 'MRI beelden',
        type: 'MRI',
        categorie: 'mri',
        datum: '2026-12-11',
        downloadbaar: true,
      },
    ]
    const conversaties: BerichtConversatie[] = [
      {
        id: 'c1',
        titel: 'Afspraakbevestiging',
        categorie: 'Algemeen',
        laatsteBericht: 'Welkom',
        laatsteOp: '2026-12-12T09:00:00+01:00',
        ongelezen: false,
        trajectLabel: 'Privatescan',
      },
    ]
    const trajecten: Zorgtraject[] = [
      {
        id: '380',
        titel: 'Privatescan',
        merk: 'privatescan',
        faseNu: 'Onderzoek gepland',
        faseTekst: '',
        actief: true,
        afspraken,
        acties: [],
        tijdlijn: [],
      },
    ]

    const dossier = bouwDossier({ afspraken, documenten, conversaties, trajecten })
    expect(dossier.some((i) => i.type === 'afspraak')).toBe(true)
    expect(dossier.some((i) => i.type === 'document')).toBe(true)
    expect(dossier.some((i) => i.type === 'mri')).toBe(true)
    expect(dossier.some((i) => i.type === 'bericht')).toBe(true)
    expect(dossier.some((i) => i.type === 'mijlpaal')).toBe(true)
    expect(dossier.find((i) => i.type === 'afspraak')?.trajectLabel).toBe('Privatescan')
    expect(dossier.find((i) => i.type === 'document')?.trajectLabel).toBe('Privatescan')
    expect(dossier[0]?.wanneer >= dossier[dossier.length - 1]!.wanneer).toBe(true)
  })

  it('koppelt documenten via trajectlabel aan een traject-id', () => {
    const dossier = bouwDossier({
      afspraken: [],
      documenten: [
        {
          id: '1',
          titel: 'Brief',
          type: 'PDF',
          categorie: 'algemeen',
          datum: '2026-12-01',
          downloadbaar: true,
          trajectLabel: 'Privatescan',
        },
      ],
      conversaties: [],
      trajecten: [
        {
          id: '380',
          titel: 'Privatescan',
          merk: 'privatescan',
          faseNu: 'Afgerond',
          faseTekst: '',
          actief: false,
          afspraken: [],
          acties: [],
          tijdlijn: [],
        },
      ],
    })
    expect(dossier[0]?.trajectId).toBe('380')
  })
})
