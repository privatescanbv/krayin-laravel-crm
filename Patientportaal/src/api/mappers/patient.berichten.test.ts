import { describe, expect, it } from 'vitest'
import {
  mapBericht,
  mapConversatie,
  gesprekIsOngelezen,
  mapConversatiesUitBerichten,
  telOngelezenChatberichten,
  mapNawNaarGvlAntwoorden,
  mapVragenlijst,
} from './patient'

describe('berichtmapping', () => {
  it('gebruikt conversation_id van het CRM', () => {
    const bericht = mapBericht({
      id: 1,
      body: 'Test',
      sender_type: 'staff',
      conversation_id: 165445,
      created_at: '2026-12-18T22:54:39.000000Z',
    })
    expect(bericht.conversatieId).toBe('165445')
    expect(bericht.van).toBe('zorg')
  })

  it('neemt de naam van de zorgverlener over', () => {
    const bericht = mapBericht({
      id: 3,
      body: 'Test',
      sender_type: 'staff',
      sender_name: 'Zorgverlener',
      conversation_id: 165445,
    })
    expect(bericht.afzender).toBe('Zorgverlener')
  })

  it('zet een spraakmemo-zip om naar een audiobijlage', () => {
    const bericht = mapBericht({
      id: 2,
      body: 'Spraakmemo',
      sender_type: 'patient',
      conversation_id: 165445,
      attachments: [{ id: 9, file_name: 'spraakmemo.zip', mime_type: 'application/zip' }],
    })
    expect(bericht.bijlagen?.[0]?.soort).toBe('audio')
    expect(bericht.bijlagen?.[0]?.naam).toBe('spraakmemo.zip')
  })

  it('zet is_read om naar gelezen-vinkje voor eigen berichten', () => {
    expect(
      mapBericht({
        id: 10,
        body: 'Hoi',
        sender_type: 'patient',
        conversation_id: 1,
        is_read: true,
      }).gelezen,
    ).toBe(true)
    expect(
      mapBericht({
        id: 11,
        body: 'Hoi',
        sender_type: 'patient',
        conversation_id: 1,
        is_read: false,
      }).gelezen,
    ).toBe(false)
    expect(
      mapBericht({
        id: 12,
        body: 'Antwoord',
        sender_type: 'staff',
        conversation_id: 1,
        is_read: true,
      }).gelezen,
    ).toBeUndefined()
  })

  it('telt alleen ongelezen berichten van de kliniek', () => {
    expect(
      telOngelezenChatberichten([
        { sender_type: 'staff', is_read: false },
        { sender_type: 'staff', is_read: true },
        { sender_type: 'patient', is_read: false },
        { sender_type: 'system', is_read: false },
      ]),
    ).toBe(2)
  })

  it('groepeert berichten per conversation_id', () => {
    const conversaties = mapConversatiesUitBerichten([
      {
        id: 1,
        body: 'Test',
        sender_type: 'staff',
        conversation_id: 165445,
        category: { id: 1, label: 'Voorbereiding' },
        created_at: '2026-12-18T22:54:39.000000Z',
      },
    ])
    expect(conversaties).toHaveLength(1)
    expect(conversaties[0]?.id).toBe('165445')
    expect(conversaties[0]?.categorie).toBe('Voorbereiding')
  })

  it('neemt onderwerp en categorie over uit een gesprek', () => {
    const conversatie = mapConversatie(
      {
        id: 165445,
        subject: 'Dit is een test',
        category: { id: 1, label: 'Voorbereiding' },
        sale: { id: 380, label: 'Privatescan' },
        last_message_at: '2026-12-18T22:54:39.000000Z',
        unread_count: 0,
      },
      { body: 'Test', created_at: '2026-12-18T22:54:39.000000Z' },
    )
    expect(conversatie.titel).toBe('Dit is een test')
    expect(conversatie.laatsteBericht).toBe('Test')
    expect(conversatie.trajectLabel).toBe('Privatescan')
    expect(conversatie.merk).toBe('privatescan')
  })

  it('herkent een Herniapoli-gesprek aan het verkooplabel', () => {
    const conversatie = mapConversatie({
      id: 2,
      subject: 'Operatie',
      sale: { id: 9, label: 'Herniapoli' },
      unread_count: 2,
    })
    expect(conversatie.merk).toBe('herniapoli')
    expect(conversatie.ongelezenAantal).toBe(2)
  })

  it('ziet een gesprek als ongelezen via de berichten als de teller achterloopt', () => {
    expect(
      gesprekIsOngelezen(0, [
        { sender_type: 'staff', is_read: false, conversation_id: 165445 },
        { sender_type: 'patient', is_read: false, conversation_id: 165445 },
      ]),
    ).toBe(true)
    expect(gesprekIsOngelezen(0, [{ sender_type: 'staff', is_read: true }])).toBe(false)
  })
})

describe('vragenlijstmapping', () => {
  it('zet een open CRM-formulier om naar een vragenlijst', () => {
    const lijst = mapVragenlijst({
      id: 5501,
      type: { id: 'gvl', label: 'Gezondheidsvragenlijst' },
      title: 'Gezondheidsvragenlijst',
      status: { id: 'open', label: 'Nog invullen' },
      deadline_at: '2027-01-05T23:59:00+01:00',
      open_url: 'https://patient.dev.privatescan.nl/patient/forms/5501/step/1',
    })
    expect(lijst.status).toBe('open')
    expect(lijst.deadline).toBe('2027-01-05T23:59:00+01:00')
    expect(lijst.openUrl).toContain('/patient/forms/5501/step/1')
    expect(lijst.merk).toBe('privatescan')
    expect(lijst.stappen.map((stap) => stap.titel)).toEqual([
      'Persoonsgegevens',
      'Gezondheid & Erfelijkheden',
      'Contra-indicaties',
      'Toestemming',
    ])
  })

  it('vult persoonsgegevens vanuit de NAW', () => {
    const antwoorden = mapNawNaarGvlAntwoorden({
      salutation: 'Dhr.',
      first_name: 'Jan',
      last_name: 'Jansen',
      initials: 'J.',
      date_of_birth: '1980-02-03',
      gender: 'male',
      phones: [{ value: '+31612345678', is_default: true }],
      emails: [{ value: 'jan@example.com', is_default: true }],
      address: {
        street: 'Kerkstraat',
        house_number: '1',
        postal_code: '1234AB',
        city: 'Utrecht',
        country: 'Nederland',
      },
    })
    expect(antwoorden.aanhef).toBe('Dhr.')
    expect(antwoorden.geslacht).toBe('M')
    expect(antwoorden.adres).toBe('Kerkstraat 1')
    expect(antwoorden.voorletters_roepnaam).toBe('J. Jan')
  })

  it('weigert een invul-URL buiten privatescan', () => {
    const lijst = mapVragenlijst({
      id: 1,
      title: 'Formulier',
      status: { id: 'open' },
      open_url: 'https://example.com/form',
    })
    expect(lijst.openUrl).toBeUndefined()
  })
})
