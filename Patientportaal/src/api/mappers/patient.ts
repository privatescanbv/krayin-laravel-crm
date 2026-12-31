/**
 * CRM JSON → portaal-domeinmodellen.
 * Geen logging van namen of medische inhoud.
 */

import { isInternePad } from '@/beveiliging/origins'
import { isEigenPatientPad } from '../patientId'
import type {
  Afspraak,
  Bericht,
  BerichtBijlage,
  BerichtConversatie,
  DocumentItem,
  Merk,
  Notificatie,
  OpenActie,
  PatientContext,
  Profiel,
  TijdlijnItem,
  TrajectSale,
  Vragenlijst,
  Zorgtraject,
} from '../types'
import { gvlStappen, isGvlFormulier } from '../../vragenlijsten/gvlSchema'
import { formatDatumTijd } from '../../app/datums'

const INBOX_ID = 'inbox'

export interface CrmNaw {
  name?: string | null
  salutation?: string | null
  first_name?: string | null
  lastname_prefix?: string | null
  last_name?: string | null
  initials?: string | null
  married_name_prefix?: string | null
  married_name?: string | null
  date_of_birth?: string | null
  gender?: string | null
  phones?: Array<{ value?: string; label?: string; is_default?: boolean }> | null
  emails?: Array<{ value?: string; label?: string; is_default?: boolean }> | null
  login_email?: string | null
  address?: {
    street?: string | null
    house_number?: string | null
    house_number_suffix?: string | null
    postal_code?: string | null
    city?: string | null
    state?: string | null
    country?: string | null
  } | null
}

export interface CrmAppointment {
  id?: string | number | null
  patient_id?: string | number | null
  clinic_id?: string | number | null
  clinic_ref?: string | { id?: string | number; name?: string | null; label?: string | null; address?: string | null } | null
  start_at?: string | null
  end_at?: string | null
  timezone?: string | null
  title?: string | null
  label?: string | null
  status?: string | null
  location?: string | null
  department?: string | null
  registration_note?: string | null
  type?: string | { id?: string | number; label?: string | null; name?: string | null } | null
  sale?: { id?: string | number | null; label?: string | null } | null
  clinic?: { id?: string | number; label?: string | null; name?: string | null; address?: string | null } | null
  items?: Array<{ label?: string | null; name?: string | null; title?: string | null }> | null
}

export interface CrmDocument {
  id?: number | string
  patient_id?: number | string
  type?: { id?: number; key?: string | null; label?: string } | string | null
  is_shareable?: boolean | null
  group?: string | null
  title?: string | null
  file_name?: string | null
  mime_type?: string | null
  size?: number | null
  download_url?: string | null
  created_at?: string | null
  is_read?: boolean | null
  sale?: { id?: string | number | null; label?: string | null } | null
}

export interface CrmMessage {
  id?: number | string
  person_id?: number | string
  sender_type?: string | null
  sender_id?: number | string | null
  body?: string | null
  is_read?: boolean | null
  created_at?: string | null
  updated_at?: string | null
  sender_name?: string | null
  sender?: { name?: string | null } | null
  thread_id?: number | string | null
  conversation_id?: number | string | null
  category?: { id?: number | string; label?: string | null } | string | null
  sale?: { id?: number | string; label?: string | null } | null
  attachments?: CrmBijlage[] | null
}

export interface CrmBijlage {
  id?: number | string
  name?: string | null
  file_name?: string | null
  filename?: string | null
  mime_type?: string | null
  mime?: string | null
  url?: string | null
  download_url?: string | null
}

export interface CrmConversation {
  id?: number | string
  subject?: string | null
  category?: { id?: number | string; label?: string | null } | string | null
  sale?: { id?: number | string; label?: string | null } | null
  status?: string | null
  last_message_at?: string | null
  unread_count?: number | null
  created_at?: string | null
}

export interface CrmMessageCategory {
  id?: number | string
  label?: string | null
}

export interface CrmNotification {
  id?: number | string
  dismissable?: boolean
  is_read?: boolean | null
  title?: string | null
  summary?: string | null
  reference?: { type?: string; id?: number | string; url?: string } | null
  created_at?: string | null
}

export interface CrmCounters {
  new_messages_count?: number
  new_appointments_count?: number
  new_docs_count?: number
  new_forms_count?: number
  open_forms_count?: number
  forms_count?: number
  open_actions_count?: number
  new_actions_count?: number
  actions_count?: number
}

export interface CrmSale {
  id?: string | number | null
  label?: string | null
  description?: string | null
  department?: string | { id?: string | null; label?: string | null } | null
  type?: string | { id?: string | number | null; label?: string | null } | null
  status?: string | { id?: string | null; label?: string | null } | null
  is_closed?: boolean | null
  started_at?: string | null
  closed_at?: string | null
  clinic?: string | { id?: string | number | null; label?: string | null; name?: string | null; address?: string | null } | null
  payment_status?: string | { id?: string | null; label?: string | null } | null
  outstanding_amount?: string | number | null
  features?: unknown
}

export interface CrmAction {
  id?: string | number | null
  type?: string | null
  label?: string | null
  due_at?: string | null
  sale?: { id?: string | number | null; label?: string | null } | null
  target?: { id?: string | number | null; label?: string | null } | null
}

export interface CrmForm {
  id?: number | string
  type?: { id?: string; label?: string | null } | string | null
  title?: string | null
  status?: { id?: string; label?: string | null } | string | null
  deadline_at?: string | null
  open_url?: string | null
  submitted_at?: string | null
  sale?: { id?: string | number | null; label?: string | null } | null
}

export interface CrmPreferences {
  preferences?: {
    email_notifications_enabled?: { value?: boolean; is_system_managed?: boolean } | boolean
    language?: string | { value?: string }
    onboarding_completed_at?: string | { value?: string } | null
    terms_accepted_version?: string | { value?: string } | null
  }
}

function alsTekst(waarde: unknown, fallback = ''): string {
  if (typeof waarde === 'string') return waarde
  if (typeof waarde === 'number' || typeof waarde === 'boolean') return String(waarde)
  return fallback
}

function eersteTekst(...waarden: unknown[]): string {
  for (const waarde of waarden) {
    if (typeof waarde === 'string' && waarde.trim()) return waarde.trim()
    if (typeof waarde === 'number') return String(waarde)
  }
  return ''
}

function veldVanObject(waarde: unknown, sleutels: string[]): string {
  if (!waarde || typeof waarde !== 'object') return eersteTekst(waarde)
  const record = waarde as Record<string, unknown>
  return eersteTekst(...sleutels.map((sleutel) => record[sleutel]))
}

function plaatsVanAdres(adres: string): string {
  const regels = adres
    .split(/\n|,/)
    .map((deel) => deel.trim())
    .filter(Boolean)
  const laatste = regels.at(-1) ?? ''
  return laatste.replace(/^\d{4,5}\s+/, '').trim()
}

function locatieLabel(naam: string, adres: string): string {
  const plaats = plaatsVanAdres(adres)
  if (naam && plaats && !naam.toLowerCase().includes(plaats.toLowerCase())) {
    return `${naam}, ${plaats}`
  }
  return naam || plaats
}

function labelVan(waarde: unknown, fallback = ''): string {
  if (waarde && typeof waarde === 'object' && 'label' in waarde) {
    return alsTekst((waarde as { label?: unknown }).label, fallback)
  }
  return alsTekst(waarde, fallback)
}

export function conversatieIdVanBericht(raw: CrmMessage): string {
  return alsTekst(raw.conversation_id ?? raw.thread_id, INBOX_ID)
}

function tekstOfLeeg(waarde: unknown): string {
  return typeof waarde === 'string' ? waarde.trim() : ''
}

function achternaamVolledig(naw: CrmNaw): string {
  const prefix = tekstOfLeeg(naw.lastname_prefix)
  const last = tekstOfLeeg(naw.last_name)
  return [prefix, last].filter(Boolean).join(' ')
}

export function mapNawNaarProfiel(naw: CrmNaw): Profiel {
  const bron = naw ?? {}
  const telefoons = (Array.isArray(bron.phones) ? bron.phones : [])
    .filter((p) => p?.value)
    .map((p) => ({
      nummer: alsTekst(p.value),
      standaard: Boolean(p.is_default),
    }))
  const emails = (Array.isArray(bron.emails) ? bron.emails : [])
    .filter((e) => e?.value)
    .map((e) => ({
      adres: alsTekst(e.value),
      standaard: Boolean(e.is_default),
      label: e.label ?? undefined,
    }))

  return {
    aanhef: typeof bron.salutation === 'string' ? bron.salutation : undefined,
    voornaam: alsTekst(bron.first_name),
    achternaam: achternaamVolledig(bron) || alsTekst(bron.last_name),
    geboortedatum: alsTekst(bron.date_of_birth),
    telefoons: telefoons.length > 0 ? telefoons : [{ nummer: '', standaard: true }],
    emails: emails.length > 0 ? emails : [{ adres: '', standaard: true }],
    loginEmail: tekstOfLeeg(bron.login_email) || undefined,
    adres: {
      straat: alsTekst(bron.address?.street),
      huisnummer: alsTekst(bron.address?.house_number),
      toevoeging: typeof bron.address?.house_number_suffix === 'string' ? bron.address.house_number_suffix : undefined,
      postcode: alsTekst(bron.address?.postal_code),
      stad: alsTekst(bron.address?.city),
      land: alsTekst(bron.address?.country, 'Nederland'),
    },
  }
}

export function mapProfielNaarNawPatch(patch: Partial<Profiel>): Record<string, unknown> {
  const body: Record<string, unknown> = {}
  if (patch.aanhef !== undefined) body.salutation = patch.aanhef
  if (patch.voornaam !== undefined) body.first_name = patch.voornaam
  if (patch.achternaam !== undefined) body.last_name = patch.achternaam
  if (patch.geboortedatum !== undefined) body.date_of_birth = patch.geboortedatum
  if (patch.telefoons) {
    body.phones = patch.telefoons
      .filter((t) => t.nummer.trim())
      .map((t) => ({
        value: t.nummer,
        label: 'eigen',
        is_default: t.standaard,
      }))
  }
  if (patch.emails) {
    body.emails = patch.emails
      .filter((e) => e.adres.trim())
      .map((e) => ({
        value: e.adres,
        label: e.label === 'relatie' ? 'relatie' : e.label === 'anders' ? 'anders' : 'eigen',
        is_default: e.standaard,
      }))
  }
  if (patch.adres) {
    body.address = {
      street: patch.adres.straat,
      house_number: patch.adres.huisnummer,
      house_number_suffix: patch.adres.toevoeging ?? null,
      postal_code: patch.adres.postcode,
      city: patch.adres.stad,
      country: patch.adres.land,
    }
  }
  return body
}

export function mapNawNaarContext(naw: CrmNaw, patientId: string): PatientContext {
  const voornaam = alsTekst(naw.first_name)
  const achternaam = achternaamVolledig(naw)
  const weergave =
    alsTekst(naw.name) || [voornaam, achternaam].filter(Boolean).join(' ') || 'Patiënt'
  const initialen =
    alsTekst(naw.initials).replace(/\./g, '') ||
    `${voornaam.charAt(0)}${achternaam.charAt(0)}`.toUpperCase() ||
    '?'
  return {
    patientId,
    weergaveNaam: weergave,
    initialen: initialen.slice(0, 2).toUpperCase(),
    relatie: 'zelf',
  }
}

export function merkVanLocatie(tekst: string): Merk | undefined {
  if (/hernia/i.test(tekst)) return 'herniapoli'
  if (/private\s*scan/i.test(tekst)) return 'privatescan'
  return undefined
}

function onderzoekNaam(label: string): string {
  return label.replace(/\s+[—-]\s+[^—-]+$/, '').trim() || label.trim()
}

function isPersoonsLabel(label: string): boolean {
  return /^(dhr\.?|mevr\.?|mw\.?|heer|mevrouw)\b/i.test(label.trim())
}

export function mapAfspraak(raw: CrmAppointment): Afspraak {
  const kliniek =
    veldVanObject(raw.clinic, ['label', 'name']) ||
    veldVanObject(raw.clinic_ref, ['name', 'label']) ||
    eersteTekst(raw.location)
  const adres =
    veldVanObject(raw.clinic, ['address']) || veldVanObject(raw.clinic_ref, ['address'])
  const locatie = locatieLabel(kliniek, adres) || 'Locatie volgt'
  const onderdelen = (raw.items ?? [])
    .map((item) => onderzoekNaam(eersteTekst(item.label, item.name, item.title)))
    .filter(Boolean)
  const behandeling =
    veldVanObject(raw.type, ['label', 'name']) || eersteTekst(raw.title, raw.label)
  const titel = (onderdelen.length === 1 ? onderdelen[0] : '') || behandeling || 'Afspraak'
  const afdeling = eersteTekst(raw.department)
  const saleId = veldVanObject(raw.sale, ['id'])
  const saleLabel = veldVanObject(raw.sale, ['label'])
  const trajectLabel = saleLabel && !isPersoonsLabel(saleLabel) ? saleLabel : afdeling || undefined
  return {
    id: alsTekst(raw.id),
    titel,
    status: alsTekst(raw.status, 'Gepland'),
    start: alsTekst(raw.start_at),
    eind: raw.end_at ? alsTekst(raw.end_at) : undefined,
    locatie,
    trajectId: saleId || undefined,
    trajectLabel,
    merk: merkVanLocatie(`${afdeling} ${trajectLabel || ''} ${locatie} ${titel}`) ?? 'privatescan',
    registratieNote: eersteTekst(raw.registration_note) || undefined,
    onderdelen: onderdelen.length > 0 ? onderdelen : undefined,
  }
}

export function mapSale(raw: CrmSale): TrajectSale {
  const afdeling =
    typeof raw.department === 'object' && raw.department
      ? alsTekst(raw.department.label) || alsTekst(raw.department.id)
      : alsTekst(raw.department)
  const label = alsTekst(raw.label) || 'Zorgtraject'
  const behandeling =
    (typeof raw.type === 'object' && raw.type ? alsTekst(raw.type.label) : alsTekst(raw.type)) || label
  const statusLabel =
    typeof raw.status === 'object' && raw.status ? alsTekst(raw.status.label) : alsTekst(raw.status)
  const kliniek =
    typeof raw.clinic === 'object' && raw.clinic
      ? alsTekst(raw.clinic.label) || alsTekst(raw.clinic.name)
      : alsTekst(raw.clinic)
  return {
    id: alsTekst(raw.id),
    label: afdeling || label,
    behandeling,
    merk: merkVanLocatie(`${afdeling} ${label} ${kliniek}`) ?? 'privatescan',
    gesloten: raw.is_closed === true || Boolean(raw.closed_at),
    statusLabel: statusLabel || undefined,
    gestartOp: raw.started_at ? alsTekst(raw.started_at) : undefined,
    locatie: kliniek || undefined,
    typeLabel:
      (typeof raw.type === 'object' && raw.type ? alsTekst(raw.type.label) : alsTekst(raw.type)) ||
      undefined,
    betaalStatus: betaalStatusTekst(raw.payment_status),
    openstaandBedrag: leesSaleBedrag(raw.outstanding_amount),
    features: leesSaleFeatures(raw.features),
  }
}

function betaalStatusTekst(status: CrmSale['payment_status']): string | undefined {
  if (typeof status === 'object' && status) {
    return alsTekst(status.label) || alsTekst(status.id) || undefined
  }
  return alsTekst(status) || undefined
}

function leesSaleBedrag(waarde: unknown): number | undefined {
  if (waarde && typeof waarde === 'object' && 'amount' in waarde) {
    const centen = Number((waarde as { amount?: unknown }).amount)
    if (Number.isFinite(centen)) return centen / 100
  }
  if (typeof waarde === 'number' && Number.isFinite(waarde)) return waarde
  if (typeof waarde !== 'string') return undefined
  const schoon = waarde.replace(/[^\d,.-]/g, '').trim()
  if (!schoon) return undefined
  const genormaliseerd = schoon.includes(',') ? schoon.replace(/\./g, '').replace(',', '.') : schoon
  const bedrag = Number(genormaliseerd)
  return Number.isFinite(bedrag) ? bedrag : undefined
}

function leesSaleFeatures(waarde: unknown): string[] | undefined {
  if (!Array.isArray(waarde) || waarde.length === 0) return undefined
  const features = waarde
    .map((item) => {
      if (typeof item === 'string') return item.trim()
      if (item && typeof item === 'object') {
        const rij = item as { label?: unknown; name?: unknown; title?: unknown }
        return alsTekst(rij.label) || alsTekst(rij.name) || alsTekst(rij.title)
      }
      return ''
    })
    .filter(Boolean)
  return features.length > 0 ? features : undefined
}

export function mapSaleTijdlijn(raw: unknown): TijdlijnItem[] {
  const bron =
    Array.isArray(raw)
      ? raw
      : raw && typeof raw === 'object' && Array.isArray((raw as { data?: unknown }).data)
        ? (raw as { data: unknown[] }).data
        : raw && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)
          ? (raw as { items: unknown[] }).items
          : []
  const items: TijdlijnItem[] = []
  for (const [index, rij] of bron.entries()) {
    if (!rij || typeof rij !== 'object') continue
    const item = rij as Record<string, unknown>
    const wanneer =
      alsTekst(item.occurred_at) ||
      alsTekst(item.happened_at) ||
      alsTekst(item.date) ||
      alsTekst(item.start_at) ||
      alsTekst(item.created_at)
    const titel = alsTekst(item.title) || alsTekst(item.label) || alsTekst(item.name)
    if (!wanneer || !titel) continue
    const type = alsTekst(item.type) || 'mijlpaal'
    const tag = alsTekst(item.status) || alsTekst(item.tag) || undefined
    const objectId = alsTekst(item.appointment_id) || alsTekst(item.object_id)
    items.push({
      id: alsTekst(item.id) || `tl-api-${index}`,
      wanneer,
      titel,
      sub: alsTekst(item.description) || alsTekst(item.subtitle) || undefined,
      type,
      tag,
      objectPad: type.toLowerCase().includes('appoint') && objectId ? `/afspraken/${objectId}` : undefined,
    })
  }
  return items.sort((a, b) => a.wanneer.localeCompare(b.wanneer))
}

export function mapDashboardContact(raw: unknown): {
  telefoon?: string
  email?: string
  openingstijden?: string
} | undefined {
  if (!raw || typeof raw !== 'object') return undefined
  const contact = raw as { phone?: unknown; email?: unknown; opening_hours?: unknown }
  const telefoon = alsTekst(contact.phone) || undefined
  const email = alsTekst(contact.email) || undefined
  const openingstijden =
    typeof contact.opening_hours === 'string'
      ? alsTekst(contact.opening_hours) || undefined
      : undefined
  if (!telefoon && !email && !openingstijden) return undefined
  return { telefoon, email, openingstijden }
}

/**
 * Bouwt zorgtrajecten uit sales en afspraken, gegroepeerd op sale/traject.
 */
function vragenlijstHoortBijTraject(
  lijst: Vragenlijst,
  trajectId: string,
  trajectTitel: string,
  trajecten: Array<{ id: string; titel: string }>,
): boolean {
  if (lijst.trajectId && lijst.trajectId === trajectId) return true
  const label = (lijst.trajectLabel || '').trim().toLowerCase()
  const titel = trajectTitel.trim().toLowerCase()
  if (label && titel && (label === titel || label.includes(titel) || titel.includes(label))) {
    return true
  }
  const heeftKoppeling = trajecten.some((traject) => {
    if (lijst.trajectId && lijst.trajectId === traject.id) return true
    const ander = traject.titel.trim().toLowerCase()
    return Boolean(label && ander && (label === ander || label.includes(ander) || ander.includes(label)))
  })
  // Een demotraject telt niet mee: een formulier zonder koppeling blijft bij het echte traject.
  const echteTrajecten = trajecten.filter((traject) => !traject.id.startsWith('demo-'))
  return !heeftKoppeling && echteTrajecten.length === 1 && !trajectId.startsWith('demo-')
}

function vragenlijstActie(lijst: Vragenlijst): OpenActie {
  return {
    id: `form-${lijst.id}`,
    titel: lijst.titel,
    nodigVoor: lijst.deadline ? `Invullen vóór ${formatDatumTijd(lijst.deadline)}` : 'Nog invullen',
    urgent: false,
    cta: 'Invullen',
    type: 'vragenlijst',
    doelPad: `/vragenlijsten/${lijst.id}`,
    icoon: 'clipboard',
  }
}

export function bouwZorgtrajecten(
  afspraken: Afspraak[],
  acties: OpenActie[] = [],
  nu = new Date(),
  vragenlijsten: Vragenlijst[] = [],
  sales: TrajectSale[] = [],
): Zorgtraject[] {
  const groepen = new Map<
    string,
    { label: string; afspraken: Afspraak[]; merk: Merk; sale?: TrajectSale }
  >()

  for (const sale of sales) {
    if (!sale.id) continue
    groepen.set(sale.id, {
      label: sale.label || sale.behandeling || 'Zorgtraject',
      afspraken: [],
      merk: sale.merk,
      sale,
    })
  }

  for (const afspraak of afspraken) {
    const id = afspraak.trajectId || `afspraak-${afspraak.id}`
    const label = afspraak.trajectLabel || afspraak.titel || 'Zorgtraject'
    const bestaand = groepen.get(id)
    if (bestaand) {
      bestaand.afspraken.push(afspraak)
      if (afspraak.trajectLabel) bestaand.label = afspraak.trajectLabel
    } else {
      groepen.set(id, { label, afspraken: [afspraak], merk: afspraak.merk })
    }
  }

  const nuMs = nu.getTime()
  const resultaat: Zorgtraject[] = []

  for (const [id, groep] of groepen) {
    const gesorteerd = [...groep.afspraken].sort((a, b) => a.start.localeCompare(b.start))
    const toekomst = gesorteerd.filter((a) => new Date(a.start).getTime() >= nuMs)
    const actief = groep.sale ? !groep.sale.gesloten : toekomst.length > 0
    const volgende = toekomst[0]
    const vorige = gesorteerd.filter((a) => new Date(a.start).getTime() < nuMs)
    const laatste = vorige[vorige.length - 1]

    let faseNu = 'Voorbereiding'
    if (!actief) {
      faseNu = 'Afgerond'
    } else if (groep.sale?.statusLabel) {
      faseNu = groep.sale.statusLabel
    } else if (volgende?.status && !/^gepland$/i.test(volgende.status)) {
      faseNu = volgende.status
    } else if (volgende) {
      faseNu = 'Onderzoek gepland'
    }

    const next = actief && volgende
      ? `${volgende.titel} op ${kortDatumLabel(volgende.start)}`
      : undefined

    const tijdlijn: TijdlijnItem[] = gesorteerd.map((a) => ({
      id: `tl-${a.id}`,
      wanneer: a.start,
      titel: a.titel,
      sub: a.locatie,
      type: 'afspraak',
      tag: new Date(a.start).getTime() >= nuMs ? a.status || 'Gepland' : 'Afgerond',
      objectPad: `/afspraken/${a.id}`,
    }))

    const startMoment = gesorteerd[0]?.start || groep.sale?.gestartOp
    if (startMoment) {
      tijdlijn.unshift({
        id: `tl-start-${id}`,
        wanneer: startMoment,
        titel: 'Traject gestart',
        type: 'mijlpaal',
        tag: 'Gestart',
      })
    }

    resultaat.push({
      id,
      titel: groep.label,
      merk: groep.merk,
      faseNu,
      faseTekst: actief
        ? next
          ? `Volgende stap: ${next}`
          : 'Je traject loopt.'
        : 'Dit traject is afgerond.',
      next,
      actief,
      afgerondOp: !actief && laatste ? kortDatumLabel(laatste.start) : undefined,
      afspraken: gesorteerd,
      acties: [],
      tijdlijn,
      vragenlijsten: [],
    })
  }

  const koppen = resultaat.map((traject) => ({ id: traject.id, titel: traject.titel }))
  for (const traject of resultaat) {
    const eigen = vragenlijsten.filter((lijst) =>
      vragenlijstHoortBijTraject(lijst, traject.id, traject.titel, koppen),
    )
    traject.vragenlijsten = eigen
    if (traject.actief) {
      const gekoppeld = acties.filter((actie) => !actie.trajectId || actie.trajectId === traject.id)
      const vragenlijstActies = eigen
        .filter((lijst) => lijst.status !== 'verzonden')
        .map(vragenlijstActie)
      const samen = [...gekoppeld]
      for (const actie of vragenlijstActies) {
        if (!samen.some((bestaand) => bestaand.doelPad === actie.doelPad)) samen.push(actie)
      }
      traject.acties = samen
    }
    for (const lijst of eigen) {
      if (lijst.status !== 'verzonden') continue
      traject.tijdlijn.push({
        id: `tl-ql-${lijst.id}`,
        wanneer: lijst.verzondenOp || traject.afspraken[0]?.start || nu.toISOString(),
        titel: `${lijst.titel} verzonden`,
        type: 'vragenlijst',
        tag: 'Afgerond',
        objectPad: lijst.documentId ? `/bestanden/${lijst.documentId}` : `/vragenlijsten/${lijst.id}`,
      })
    }
    traject.tijdlijn.sort((a, b) => {
      const verschil = a.wanneer.localeCompare(b.wanneer)
      if (verschil !== 0) return verschil
      if (a.type === 'mijlpaal') return -1
      if (b.type === 'mijlpaal') return 1
      return 0
    })
  }

  return resultaat.sort((a, b) => {
    if (a.actief !== b.actief) return a.actief ? -1 : 1
    const aStart = a.afspraken[0]?.start ?? ''
    const bStart = b.afspraken[0]?.start ?? ''
    return bStart.localeCompare(aStart)
  })
}

function kortDatumLabel(iso: string): string {
  return formatDatumTijd(iso) || iso
}

/**
 * Bouwt de dossier-tijdlijn uit beschikbare CRM-bronnen.
 * Er is geen apart dossier-/audit-endpoint; auditregels ontbreken dus.
 */
export function bouwDossier(bron: {
  afspraken: Afspraak[]
  documenten: DocumentItem[]
  conversaties: BerichtConversatie[]
  trajecten: Zorgtraject[]
}): TijdlijnItem[] {
  const items: TijdlijnItem[] = []
  const trajectIdViaLabel = (label?: string) => {
    if (!label) return undefined
    const l = label.toLowerCase()
    return bron.trajecten.find((t) => t.titel.toLowerCase() === l || t.titel.toLowerCase().includes(l))
      ?.id
  }

  for (const a of bron.afspraken) {
    items.push({
      id: `dos-afsp-${a.id}`,
      wanneer: a.start,
      titel: a.titel,
      sub: a.locatie,
      type: 'afspraak',
      tag: a.status || 'Afspraak',
      objectPad: `/afspraken/${a.id}`,
      trajectId: a.trajectId,
      trajectLabel: a.trajectLabel,
    })
  }

  for (const d of bron.documenten) {
    const isMri = d.categorie === 'mri'
    const wanneer = d.datum.includes('T') ? d.datum : `${d.datum}T12:00:00`
    items.push({
      id: `dos-doc-${d.id}`,
      wanneer,
      titel: d.titel,
      sub: d.trajectLabel,
      type: isMri ? 'mri' : 'document',
      tag: isMri ? 'MRI' : d.type || 'Document',
      objectPad: `/bestanden/${d.id}`,
      trajectId: d.trajectId || trajectIdViaLabel(d.trajectLabel),
      trajectLabel: d.trajectLabel,
    })
  }

  for (const c of bron.conversaties) {
    if (!c.laatsteOp) continue
    items.push({
      id: `dos-msg-${c.id}`,
      wanneer: c.laatsteOp,
      titel: c.titel ? `Bericht: ${c.titel}` : 'Nieuw bericht',
      sub: c.trajectLabel || c.categorie,
      type: 'bericht',
      tag: 'Bericht',
      objectPad: `/berichten/${c.id}`,
      trajectId: trajectIdViaLabel(c.trajectLabel),
      trajectLabel: c.trajectLabel,
    })
  }

  for (const t of bron.trajecten) {
    const start = t.afspraken[0]?.start
    if (!start) continue
    items.push({
      id: `dos-tr-${t.id}`,
      wanneer: start,
      titel: `Traject ${t.titel} gestart`,
      type: 'mijlpaal',
      tag: t.actief ? 'Actief' : 'Afgerond',
      objectPad: `/zorg/${t.id}`,
      trajectId: t.id,
      trajectLabel: t.titel,
    })
  }

  return items.sort((a, b) => b.wanneer.localeCompare(a.wanneer))
}

function documentCategorie(typeLabel: string, typeKey?: string): DocumentItem['categorie'] {
  if (typeKey === 'financial') return 'financieel'
  if (typeKey === 'report') return 'algemeen'
  const t = typeLabel.toLowerCase()
  if (t.includes('mri') || t.includes('beeld')) return 'mri'
  if (typeKey === 'financial' || t.includes('factuur') || t.includes('financ')) return 'financieel'
  if (t.includes('vragenlijst') || t.includes('form')) return 'vragenlijst'
  if (t.includes('info')) return 'infokaart'
  return 'algemeen'
}

export function mapDocument(raw: CrmDocument): DocumentItem {
  const typeKey = typeof raw.type === 'object' && raw.type ? alsTekst(raw.type.key) : ''
  const typeLabel =
    typeof raw.type === 'object' && raw.type
      ? alsTekst(raw.type.label, 'Document')
      : alsTekst(raw.type, 'Document')
  const saleId = veldVanObject(raw.sale, ['id'])
  const saleLabel = veldVanObject(raw.sale, ['label'])
  const groep = alsTekst(raw.group)
  const trajectLabel = groep && !/^order\b/i.test(groep) ? groep : saleLabel || groep || undefined
  return {
    id: alsTekst(raw.id),
    titel: alsTekst(raw.title) || alsTekst(raw.file_name, 'Document'),
    type: typeLabel,
    categorie: documentCategorie(typeLabel, typeKey || undefined),
    typeKey: typeKey || undefined,
    deelbaar: raw.is_shareable === true,
    datum: alsTekst(raw.created_at),
    trajectId: saleId || undefined,
    trajectLabel,
    downloadbaar: true,
    bestandsnaam: alsTekst(raw.file_name) || undefined,
    mimeType: alsTekst(raw.mime_type) || undefined,
    ongelezen: raw.is_read === false,
  }
}

function bijlageSoort(naam: string, mime: string): BerichtBijlage['soort'] {
  const n = naam.toLowerCase()
  const m = mime.toLowerCase()
  if (n === 'spraakmemo.zip' || m.startsWith('audio/')) return 'audio'
  if (n === 'video.zip' || m.startsWith('video/')) return 'video'
  if (/^image\/(jpeg|png|webp|gif)$/.test(m) || /\.(jpe?g|png)$/.test(n)) return 'afbeelding'
  return 'bestand'
}

function downloadPadVan(url: string | null | undefined): string | undefined {
  if (!url) return undefined
  try {
    const doel = url.startsWith('http') ? new URL(url) : new URL(url, 'https://newcrm.dev.privatescan.nl')
    if (
      doel.pathname.startsWith('/api/patient/') &&
      !doel.pathname.includes('..') &&
      !doel.pathname.includes('%') &&
      isEigenPatientPad(doel.pathname)
    ) {
      return doel.pathname
    }
  } catch {
    return undefined
  }
  return undefined
}

export function mapBerichtBijlage(raw: CrmBijlage, index: number): BerichtBijlage {
  const naam = alsTekst(raw.file_name || raw.filename || raw.name, `Bijlage ${index + 1}`)
  const mime = alsTekst(raw.mime_type || raw.mime)
  return {
    id: alsTekst(raw.id, String(index)),
    naam,
    mime,
    soort: bijlageSoort(naam, mime),
    downloadPad: downloadPadVan(raw.download_url || raw.url),
  }
}

export function isBerichtVanPatient(raw: Pick<CrmMessage, 'sender_type'>): boolean {
  return raw.sender_type === 'patient' || raw.sender_type === 'person'
}

/** Ongelezen chatberichten van de kliniek. Eigen berichten tellen niet mee. */
export function telOngelezenChatberichten(berichten: CrmMessage[]): number {
  return berichten.filter((bericht) => !bericht.is_read && !isBerichtVanPatient(bericht)).length
}

export function mapBericht(raw: CrmMessage): Bericht {
  const van: Bericht['van'] = isBerichtVanPatient(raw) ? 'patient' : 'zorg'
  const bijlagen = (raw.attachments ?? []).map(mapBerichtBijlage)
  return {
    id: alsTekst(raw.id),
    conversatieId: conversatieIdVanBericht(raw),
    van,
    afzender: van === 'zorg' ? alsTekst(raw.sender_name) || alsTekst(raw.sender?.name) || undefined : undefined,
    tekst: alsTekst(raw.body),
    verzondenOp: alsTekst(raw.created_at),
    status: 'verzonden',
    // Voor eigen berichten: is_read = gelezen door het zorgteam.
    gelezen: van === 'patient' ? raw.is_read === true : undefined,
    bijlagen: bijlagen.length > 0 ? bijlagen : undefined,
  }
}

export function mapConversatie(
  raw: CrmConversation,
  laatste?: CrmMessage,
): BerichtConversatie {
  return {
    id: alsTekst(raw.id),
    titel: alsTekst(raw.subject, 'Gesprek'),
    categorie: labelVan(raw.category, 'Algemeen'),
    trajectLabel: raw.sale?.label ? alsTekst(raw.sale.label) : undefined,
    laatsteBericht: alsTekst(laatste?.body) || ((laatste?.attachments?.length ?? 0) > 0 ? 'Bijlage' : ''),
    laatsteOp: alsTekst(raw.last_message_at ?? laatste?.created_at ?? raw.created_at),
    ongelezen: (raw.unread_count ?? 0) > 0,
    ongelezenAantal: raw.unread_count ?? 0,
    merk: merkVanLocatie(alsTekst(raw.sale?.label) || alsTekst(laatste?.sale?.label)),
  }
}

export function gesprekIsOngelezen(
  unreadCount: number | null | undefined,
  berichten: CrmMessage[],
): boolean {
  return (unreadCount ?? 0) > 0 || telOngelezenChatberichten(berichten) > 0
}

export function mapConversatiesUitBerichten(berichten: CrmMessage[]): BerichtConversatie[] {
  if (berichten.length === 0) return []

  const threads = new Map<string, CrmMessage[]>()
  for (const m of berichten) {
    const tid = conversatieIdVanBericht(m)
    const lijst = threads.get(tid) ?? []
    lijst.push(m)
    threads.set(tid, lijst)
  }

  return [...threads.entries()].map(([id, msgs]) => {
    const gesorteerd = [...msgs].sort((a, b) =>
      alsTekst(b.created_at).localeCompare(alsTekst(a.created_at)),
    )
    const laatste = gesorteerd[0]!
    const ongelezenAantal = telOngelezenChatberichten(msgs)
    return {
      id,
      titel: id === INBOX_ID ? 'Zorgteam' : `Gesprek ${id}`,
      categorie: labelVan(laatste.category, 'Algemeen'),
      trajectLabel: laatste.sale?.label ? alsTekst(laatste.sale.label) : undefined,
      laatsteBericht: alsTekst(laatste.body) || ((laatste.attachments?.length ?? 0) > 0 ? 'Bijlage' : ''),
      laatsteOp: alsTekst(laatste.created_at),
      ongelezen: ongelezenAantal > 0,
      ongelezenAantal,
      merk: merkVanLocatie(alsTekst(laatste.sale?.label)),
    }
  })
}

export function veiligeFormulierUrl(url: string | null | undefined): string | undefined {
  if (!url) return undefined
  try {
    const doel = new URL(url)
    if (doel.protocol !== 'https:') return undefined
    if (doel.hostname === 'privatescan.nl' || doel.hostname.endsWith('.privatescan.nl')) {
      return doel.toString()
    }
  } catch {
    return undefined
  }
  return undefined
}

export function mapVragenlijst(raw: CrmForm): Vragenlijst {
  const statusId =
    typeof raw.status === 'object' && raw.status
      ? alsTekst(raw.status.id).toLowerCase()
      : alsTekst(raw.status).toLowerCase()
  const status: Vragenlijst['status'] =
    statusId === 'submitted' || statusId === 'verzonden' || Boolean(raw.submitted_at)
      ? 'verzonden'
      : statusId === 'concept' || statusId === 'draft'
        ? 'concept'
        : 'open'
  const typeId =
    typeof raw.type === 'object' && raw.type ? alsTekst(raw.type.id).toLowerCase() : alsTekst(raw.type).toLowerCase()
  const typeLabel =
    typeof raw.type === 'object' && raw.type ? alsTekst(raw.type.label) : alsTekst(raw.type)
  const titel = alsTekst(raw.title) || typeLabel || 'Vragenlijst'
  const saleId = veldVanObject(raw.sale, ['id'])
  const saleLabel = veldVanObject(raw.sale, ['label'])
  return {
    id: alsTekst(raw.id),
    titel,
    status,
    stappen: status !== 'verzonden' && isGvlFormulier(typeId, titel) ? gvlStappen() : [],
    deadline: raw.deadline_at || undefined,
    openUrl: veiligeFormulierUrl(raw.open_url),
    trajectId: saleId || undefined,
    trajectLabel: saleLabel || undefined,
    verzondenOp: raw.submitted_at || undefined,
    merk:
      merkVanLocatie(`${saleLabel} ${typeLabel} ${titel}`) ??
      (isGvlFormulier(typeId, titel) ? 'privatescan' : undefined),
  }
}

function eersteWaarde(
  items: Array<{ value?: string; is_default?: boolean }> | null | undefined,
): string {
  const lijst = items ?? []
  return alsTekst(lijst.find((item) => item.is_default)?.value || lijst.find((item) => item.value)?.value)
}

function aanhefVanNaw(salutation: string | null | undefined): string {
  const waarde = (salutation ?? '').trim().toLowerCase()
  if (!waarde) return ''
  if (waarde === 'dhr.' || waarde === 'dhr' || waarde === 'heer' || waarde === 'mr' || waarde === 'mr.') {
    return 'Dhr.'
  }
  if (
    waarde === 'mevr.' ||
    waarde === 'mevr' ||
    waarde === 'mevrouw' ||
    waarde === 'mrs' ||
    waarde === 'mrs.' ||
    waarde === 'ms' ||
    waarde === 'ms.'
  ) {
    return 'Mevr.'
  }
  if (waarde === 'anders') return 'Anders'
  return ''
}

function geslachtVanNaw(gender: string | null | undefined): string {
  const waarde = (gender ?? '').trim().toLowerCase()
  if (waarde === 'm' || waarde === 'male' || waarde === 'man') return 'M'
  if (waarde === 'f' || waarde === 'v' || waarde === 'female' || waarde === 'vrouw') return 'V'
  return ''
}

/** Vult persoonsgegevens van de GVL vanuit de NAW van het CRM. */
export function mapNawNaarGvlAntwoorden(naw: CrmNaw): Record<string, string> {
  const adres = [
    alsTekst(naw.address?.street),
    alsTekst(naw.address?.house_number),
    alsTekst(naw.address?.house_number_suffix),
  ]
    .filter(Boolean)
    .join(' ')
  const meisjes = [naw.married_name_prefix?.trim(), naw.married_name?.trim()].filter(Boolean).join(' ')
  const voorletters = [naw.initials?.trim(), naw.first_name?.trim()].filter(Boolean).join(' ')
  const antwoorden: Record<string, string> = {
    aanhef: aanhefVanNaw(naw.salutation),
    achternaam: achternaamVolledig(naw),
    meisjes_achternaam: meisjes,
    voorletters_roepnaam: voorletters,
    geboortedatum: alsTekst(naw.date_of_birth).slice(0, 10),
    geslacht: geslachtVanNaw(naw.gender),
    adres,
    postcode: alsTekst(naw.address?.postal_code),
    woonplaats: alsTekst(naw.address?.city),
    land: alsTekst(naw.address?.country, 'Nederland'),
    telefoon: eersteWaarde(naw.phones),
    email: eersteWaarde(naw.emails),
  }
  return Object.fromEntries(Object.entries(antwoorden).filter(([, waarde]) => waarde.trim()))
}

export function mapNotificatie(raw: CrmNotification): Notificatie {
  const refType = raw.reference?.type ?? ''
  let pad = '/account/notificaties'
  let icoon: Notificatie['icoon'] = 'info'
  let soort: Notificatie['soort'] = 'overig'
  if (refType.includes('appointment') || refType.includes('afspraak')) {
    pad = raw.reference?.id ? `/afspraken/${raw.reference.id}` : '/afspraken'
    icoon = 'calendar'
    soort = 'afspraak'
  } else if (refType.includes('message') || refType.includes('bericht')) {
    pad = '/berichten'
    icoon = 'mail'
    soort = 'bericht'
  } else if (
    refType.includes('document') ||
    refType.includes('file') ||
    refType.includes('activity')
  ) {
    pad = '/bestanden'
    icoon = 'files'
    soort = 'document'
  } else if (refType.includes('form') || refType.includes('gvl')) {
    pad = '/vragenlijsten'
    icoon = 'clipboard'
    soort = 'vragenlijst'
  } else if (raw.reference?.url && isInternePad(raw.reference.url)) {
    pad = raw.reference.url
  }

  return {
    id: alsTekst(raw.id),
    titel: alsTekst(raw.title) || alsTekst(raw.summary, 'Melding'),
    metaDatum: alsTekst(raw.created_at),
    pad,
    icoon,
    soort,
    gelezen: raw.is_read === true,
    dismissable: raw.dismissable !== false,
  }
}

export function mapCounters(raw: CrmCounters): {
  berichten: number
  afspraken: number
  documenten: number
  formulieren?: number
  acties?: number
} {
  const formulieren = eersteTeller(raw, ['new_forms_count', 'open_forms_count', 'forms_count'])
  const acties = eersteTeller(raw, ['open_actions_count', 'new_actions_count', 'actions_count'])
  return {
    berichten: Number(raw.new_messages_count ?? 0),
    afspraken: Number(raw.new_appointments_count ?? 0),
    documenten: Number(raw.new_docs_count ?? 0),
    ...(formulieren == null ? {} : { formulieren }),
    ...(acties == null ? {} : { acties }),
  }
}

function eersteTeller(raw: CrmCounters, sleutels: Array<keyof CrmCounters>): number | undefined {
  for (const sleutel of sleutels) {
    if (raw[sleutel] == null) continue
    const waarde = Number(raw[sleutel])
    if (Number.isFinite(waarde)) return waarde
  }
  return undefined
}

export function leesPreferenceBool(
  prefs: CrmPreferences['preferences'],
  key: 'email_notifications_enabled',
): boolean {
  const raw = prefs?.[key]
  if (typeof raw === 'boolean') return raw
  if (raw && typeof raw === 'object' && 'value' in raw) return Boolean(raw.value)
  return true
}

export function leesPreferenceTekst(
  prefs: CrmPreferences['preferences'],
  key: 'language' | 'onboarding_completed_at' | 'terms_accepted_version',
): string | undefined {
  const raw = prefs?.[key]
  if (typeof raw === 'string') return raw
  if (raw && typeof raw === 'object' && 'value' in raw && raw.value != null) {
    return String(raw.value)
  }
  return undefined
}

export { INBOX_ID }
