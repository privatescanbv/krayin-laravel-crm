/**
 * Echte CRM-client tegen Privatescan CRM patient-API.
 * Auth: Keycloak Bearer. S2S (forgot/reset/2FA): same-origin `/crm-s2s` + server API-key.
 */

import { formatDatumTijd } from '@/app/datums'
import { veiligLezen, veiligSchrijven } from '@/beveiliging/opslag'
import { API_NIET_GEBOUWD_MELDING, GEEN_TOEGANG_MELDING, VEILIGE_FOUTMELDING } from '@/beveiliging/fouten'
import type { CrmPoorten, PortalVoorkeuren } from './poorten'
import {
  apiDownload,
  apiRequest,
  apiUpload,
  apiUploadMetVoortgang,
  ApiFout,
  metSoftCrm,
  metUiAbort,
} from './httpClient'
import { uploadInhoudFout } from '@/bestanden/uploadValidatie'
import { magEigenGesprek } from './gesprekToegang'
import {
  isDocumentLokaalGelezen,
  markeerDocumentLokaalGelezen,
  wisDocumentGelezenLokaal,
} from '@/bestanden/documentGelezen'
import {
  markeerNotificatieLokaalGelezen,
  wisNotificatieGelezenLokaal,
} from '@/berichten/notificatieGelezen'
import { zichtbareNotificaties } from './notificatieZichtbaar'
import {
  isOrderbevestiging,
  isOrderbevestigingAfspraak,
  parseOrderbevestiging,
  vulAanMetOrderregels,
} from './orderBevestiging'
import { leesPdfTekst } from '@/bestanden/pdfTekst'
import {
  bundelVragenlijstDocumenten,
  documentHoortBijVragenlijst,
  documentIdsVan,
} from '@/bestanden/vragenlijstDocumenten'
import { isEigenPatientPad, leesKeycloakSubject, patientPad } from './patientId'
import { leesDossierKeuze } from './dossierKeuze'
import {
  mapDeel,
  mapDelen,
  mapDossierContext,
  mapEmailWijziging,
  mapGedeeldeDocumenten,
  mapInfokaart,
  mapInfokaarten,
  mapMachtiging,
  mapMachtigingen,
  mapToegang,
  mapToegangHistorie,
  mapUitnodiging,
} from './mappers/acc'
import { apiS2sBestand } from './httpClient'
import {
  INBOX_ID,
  leesPreferenceBool,
  leesPreferenceTekst,
  bouwDossier,
  bouwZorgtrajecten,
  mapAfspraak,
  mapBericht,
  conversatieIdVanBericht,
  mapConversatie,
  merkVanLocatie,
  mapConversatiesUitBerichten,
  mapCounters,
  mapDashboardContact,
  mapDocument,
  mapSale,
  mapSaleTijdlijn,
  mapNawNaarContext,
  mapNawNaarProfiel,
  mapNotificatie,
  mapProfielNaarNawPatch,
  mapNawNaarGvlAntwoorden,
  mapVragenlijst,
  type CrmAction,
  type CrmAppointment,
  type CrmConversation,
  type CrmCounters,
  type CrmDocument,
  type CrmForm,
  type CrmSale,
  type CrmMessage,
  type CrmMessageCategory,
  type CrmNaw,
  type CrmNotification,
  type CrmPreferences,
} from './mappers/patient'
import {
  adresboekBody,
  leesAdresboekContact,
  leesAdresboekLijst,
} from './mappers/adresboek'
import type {
  AdresboekContact,
  Afspraak,
  Bericht,
  BerichtBijlage,
  DocumentItem,
  OpenActie,
  Betaling,
  Overeenkomst,
  OverzichtData,
  TrajectSale,
  Vragenlijst,
} from './types'
import {
  OVEREENKOMST_HANDTEKENING_TITEL,
  OVEREENKOMST_ONDERTEKEND_TITEL,
  OVEREENKOMST_TITEL,
  vindOndertekendeOvereenkomst,
  vindOpenOvereenkomst,
} from '@/zorg/overeenkomst'
import { maakOvereenkomstPdf, overeenkomstPdfBestand } from '@/zorg/overeenkomstPdf'
import { openTrajectTaken } from '@/zorg/trajectTaken'
import { bouwBetaling } from '@/zorg/betaling'
import { chipVoorActie } from '@/zorg/actieChip'
import { handtekeningAlsBestand, isGetekendeHandtekening } from '@/vragenlijsten/handtekening'
import { vragenlijstSubmitBody } from '@/vragenlijsten/verzenden'
import { isAudioBestand } from '@/berichten/bijlageVoorbereiden'
import { wisIngediendeVragenlijsten } from '@/vragenlijsten/ingediend'

/** Conceptantwoorden blijven alleen in het geheugen van deze sessie. */
const vragenlijstConcepten = new Map<string, Record<string, string>>()

function berichtFormulier(input: {
  body: string
  conversation_id?: string
  bijlagen: File[]
}): FormData {
  const form = new FormData()
  form.append('body', input.body)
  if (input.conversation_id) form.append('conversation_id', input.conversation_id)
  for (const bestand of input.bijlagen) {
    form.append('attachments[]', bestand, bestand.name)
  }
  return form
}

function nogNietBeschikbaar(): never {
  throw new ApiFout(501, 'api-niet-gebouwd', API_NIET_GEBOUWD_MELDING)
}

function tekstOfLeegEmail(waarde: unknown): string {
  return typeof waarde === 'string' ? waarde.trim() : ''
}

function leesDetailsBody(raw: CrmNaw | { data?: CrmNaw }): CrmNaw {
  if (raw && typeof raw === 'object' && 'data' in raw && raw.data && !('first_name' in raw)) {
    return raw.data
  }
  return raw as CrmNaw
}

async function haalDetails(): Promise<CrmNaw> {
  const raw = await apiRequest<CrmNaw | { data?: CrmNaw }>(patientPad('/details'))
  return leesDetailsBody(raw)
}

function eisHandelen(): void {
  const keuze = leesDossierKeuze()
  if (keuze?.soort === 'gemachtigde' && !keuze.canAct) {
    throw new ApiFout(403, 'geen-toegang', GEEN_TOEGANG_MELDING)
  }
}

function zonderFinancieel<T extends { betaalStatus?: string; openstaandBedrag?: number }>(item: T): T {
  const keuze = leesDossierKeuze()
  if (keuze?.soort === 'gemachtigde' && !keuze.scopes.includes('financial')) {
    return { ...item, betaalStatus: undefined, openstaandBedrag: undefined }
  }
  return item
}

let gedeeldeToegang: { token: string; tot: number } | null = null

export function wisGedeeldeToegang(): void {
  gedeeldeToegang = null
}

/** Collectie-404 betekent dat `/address-book` nog niet live is. */
function adresboekRouteOntbreekt(fout: unknown): boolean {
  return fout instanceof ApiFout && (fout.status === 404 || fout.status === 501)
}

async function contactNaSchrijven(
  raw: unknown,
  fallback: { id?: string; naam: string; email: string },
  herladen: () => Promise<AdresboekContact[]>,
): Promise<AdresboekContact> {
  const gemapt = leesAdresboekContact(raw)
  if (gemapt) return gemapt
  const lijst = await herladen()
  const match =
    (fallback.id ? lijst.find((c) => c.id === fallback.id) : undefined) ??
    lijst.find((c) => c.email.toLowerCase() === fallback.email.trim().toLowerCase())
  if (match) return match
  throw new ApiFout(500, 'storing', VEILIGE_FOUTMELDING)
}

interface Paginated<T> {
  data?: T[]
  notifications?: T[]
  meta?: { current_page?: number; per_page?: number; total?: number }
}

let berichtenCache: { data: CrmMessage[]; tot: number } | null = null
let berichtenInFlight: Promise<CrmMessage[]> | null = null
const BERICHTEN_CACHE_MS = 30_000

function wisBerichtenCache(): void {
  berichtenCache = null
}

async function haalAlleBerichten(): Promise<CrmMessage[]> {
  if (berichtenCache && Date.now() < berichtenCache.tot) return berichtenCache.data
  if (berichtenInFlight) return berichtenInFlight
  berichtenInFlight = (async () => {
    const res = await apiRequest<Paginated<CrmMessage> | CrmMessage[]>(patientPad('/messages?per_page=100'))
    const data = Array.isArray(res) ? res : (res.data ?? [])
    berichtenCache = { data, tot: Date.now() + BERICHTEN_CACHE_MS }
    return data
  })().finally(() => {
    berichtenInFlight = null
  })
  return berichtenInFlight
}

async function haalRuweConversaties(): Promise<CrmConversation[]> {
  const res = await apiRequest<Paginated<CrmConversation> | CrmConversation[]>(
    patientPad('/conversations'),
  )
  if (Array.isArray(res)) return res
  return res.data ?? []
}

const lokaleBerichtBestanden = new Map<string, File[]>()
const afspraakDetailCache = new Map<string, Afspraak>()
let berichtenTellerCache: { tot: number; aantal: number } | null = null
/** Dedup: Strict Mode start twee overlays tegelijk — één in-flight deelt het resultaat. */
let overzichtInFlight: Promise<OverzichtData> | null = null
/** Korte cache: remounts/navigatie terug zonder opnieuw 5+ CRM-calls. */
let overzichtCache: { data: OverzichtData; tot: number } | null = null
const OVERZICHT_CACHE_MS = 30_000
const afsprakenInFlight = new Map<string, Promise<Afspraak[]>>()
const afsprakenCache = new Map<string, { data: Afspraak[]; tot: number }>()
const AFSPRAKEN_CACHE_MS = 60_000
let documentenCache: { data: DocumentItem[]; tot: number } | null = null
let documentenInFlight: Promise<DocumentItem[]> | null = null
const DOCUMENTEN_CACHE_MS = 60_000
let salesCache: { data: TrajectSale[]; tot: number } | null = null
let salesInFlight: Promise<TrajectSale[]> | null = null
let actiesCache: { data: CrmAction[]; tot: number } | null = null
let actiesInFlight: Promise<CrmAction[]> | null = null
const SALES_CACHE_MS = 60_000
let vragenlijstenCache: { data: Vragenlijst[]; tot: number } | null = null
let vragenlijstenInFlight: Promise<Vragenlijst[]> | null = null
const VRAGENLIJSTEN_CACHE_MS = 60_000
let countersCache: { data: ReturnType<typeof mapCounters>; tot: number } | null = null
const COUNTERS_CACHE_MS = 30_000
let voorkeurenCache: { data: ReturnType<typeof mapVoorkeuren>; tot: number } | null = null
let voorkeurenInFlight: Promise<ReturnType<typeof mapVoorkeuren>> | null = null
const VOORKEUREN_CACHE_MS = 60_000
const overeenkomstAanmaak = new Map<string, Promise<void>>()
const orderTekstCache = new Map<string, string>()

/** Wis alle client-side PHI-caches (logout / sessie-timeout). */
export function wisCrmClientCaches(): void {
  vragenlijstConcepten.clear()
  wisIngediendeVragenlijsten()
  lokaleBerichtBestanden.clear()
  afspraakDetailCache.clear()
  berichtenTellerCache = null
  berichtenCache = null
  berichtenInFlight = null
  overzichtCache = null
  overzichtInFlight = null
  afsprakenInFlight.clear()
  afsprakenCache.clear()
  documentenCache = null
  documentenInFlight = null
  salesCache = null
  salesInFlight = null
  actiesCache = null
  actiesInFlight = null
  vragenlijstenCache = null
  vragenlijstenInFlight = null
  countersCache = null
  voorkeurenCache = null
  voorkeurenInFlight = null
  overeenkomstAanmaak.clear()
  orderTekstCache.clear()
  wisDocumentGelezenLokaal()
  wisNotificatieGelezenLokaal()
}

function soortVanBestand(bestand: File): BerichtBijlage['soort'] {
  const naam = bestand.name.toLowerCase()
  if (naam === 'spraakmemo.zip' || bestand.type.startsWith('audio/')) return 'audio'
  if (naam === 'video.zip' || bestand.type.startsWith('video/')) return 'video'
  if (bestand.type.startsWith('image/')) return 'afbeelding'
  return 'bestand'
}

function lokaleBijlagenVan(berichtId: string): BerichtBijlage[] | undefined {
  const bestanden = lokaleBerichtBestanden.get(berichtId)
  if (!bestanden || bestanden.length === 0) return undefined
  return bestanden.map((bestand, index) => ({
    id: `lokaal-${berichtId}-${index}`,
    naam: bestand.name,
    mime: bestand.type,
    soort: soortVanBestand(bestand),
  }))
}

function metLokaleBijlagen(bericht: Bericht): Bericht {
  if (bericht.bijlagen && bericht.bijlagen.length > 0) return bericht
  const bijlagen = lokaleBijlagenVan(bericht.id)
  return bijlagen ? { ...bericht, bijlagen } : bericht
}

function bewaarLokaleBijlagen(berichtId: string, bijlagen: File[]) {
  if (berichtId && bijlagen.length > 0) lokaleBerichtBestanden.set(berichtId, bijlagen)
}

async function berichtIdNaVerzenden(
  mappedId: string,
  conversatieId: string,
  metBijlagen: boolean,
): Promise<string> {
  if (!metBijlagen && mappedId && !mappedId.startsWith('tmp-')) return mappedId
  const msgs = await haalAlleBerichten().catch(() => [] as CrmMessage[])
  const match = msgs
    .filter(
      (m) =>
        conversatieIdVanBericht(m) === conversatieId &&
        (m.sender_type === 'patient' || m.sender_type === 'person'),
    )
    .sort((a, b) => String(b.created_at ?? '').localeCompare(String(a.created_at ?? '')))[0]
  return match?.id != null ? String(match.id) : mappedId
}

function isEchteConversatieId(id: string | undefined): id is string {
  return Boolean(id && id !== INBOX_ID && /^\d+$/.test(id))
}

async function eigenGesprekIds(): Promise<Set<string>> {
  const msgs = await haalAlleBerichten()
  const convs = await haalRuweConversaties().catch(() => [] as CrmConversation[])
  const ids = new Set<string>()
  for (const conv of convs) {
    if (conv.id != null && isEchteConversatieId(String(conv.id))) ids.add(String(conv.id))
  }
  for (const msg of msgs) {
    const id = conversatieIdVanBericht(msg)
    if (isEchteConversatieId(id)) ids.add(id)
  }
  return ids
}

async function eisEigenGesprek(id: string): Promise<void> {
  const eigen = await eigenGesprekIds()
  if (!magEigenGesprek(id, eigen)) {
    throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
  }
}

function categorieIdVan(waarde: string): number {
  const n = Number(waarde)
  if (Number.isInteger(n) && n >= 1) return n
  const sleutel = waarde.trim().toLowerCase()
  if (sleutel.includes('voorbereid')) return 1
  if (sleutel.includes('afspraak')) return 2
  if (sleutel.includes('financ') || sleutel.includes('factuur')) return 3
  if (sleutel.includes('uitslag')) return 4
  return 5
}

function alsRecord(waarde: unknown): Record<string, unknown> | null {
  if (!waarde || typeof waarde !== 'object') return null
  return waarde as Record<string, unknown>
}

function unwrapData(raw: unknown): unknown {
  const rec = alsRecord(raw)
  if (rec && 'data' in rec && rec.data) return rec.data
  return raw
}

function berichtUitAntwoord(
  raw: unknown,
  fallback: { tekst: string; conversatieId: string },
): CrmMessage {
  const data = unwrapData(raw)
  const rec = alsRecord(data)
  if (rec && (rec.body != null || rec.conversation_id != null || rec.sender_type != null)) {
    return rec as CrmMessage
  }
  return {
    id: rec?.id != null ? String(rec.id) : `tmp-${Date.now()}`,
    body: fallback.tekst,
    conversation_id: fallback.conversatieId,
    sender_type: 'patient',
    created_at: new Date().toISOString(),
  }
}

async function resolveConversatieId(id: string | undefined): Promise<string | undefined> {
  if (!id) return undefined
  if (isEchteConversatieId(id)) {
    await eisEigenGesprek(id)
    return id
  }

  const ids = [...(await eigenGesprekIds())]
  if (ids.length === 1) return ids[0]
  if (ids.length === 0) return undefined
  throw new ApiFout(422, 'validatie', 'Kies eerst een gesprek om op te antwoorden.')
}

async function vulAanMetOrderbevestigingen(
  afspraken: Afspraak[],
  filter: 'aankomend' | 'eerder' | 'alle',
): Promise<Afspraak[]> {
  const documenten = await crmClient.haalDocumenten().catch(() => [])
  const bevestigingen = documenten.filter(isOrderbevestiging)
  if (bevestigingen.length === 0) return afspraken
  let aangevuld = afspraken
  const nu = Date.now()
  for (const document of bevestigingen) {
    try {
      let tekst = orderTekstCache.get(document.id)
      if (!tekst) {
        const blob = await crmClient.downloadDocument(document.id)
        tekst = await leesPdfTekst(blob)
        orderTekstCache.set(document.id, tekst)
      }
      const regels = parseOrderbevestiging(tekst).filter((regel) => {
        const start = new Date(regel.start).getTime()
        if (!Number.isFinite(start)) return false
        if (filter === 'aankomend') return start >= nu
        if (filter === 'eerder') return start < nu
        return true
      })
      aangevuld = vulAanMetOrderregels(aangevuld, document, regels)
    } catch {
      /* De bevestiging blijft beschikbaar als bestand. */
    }
  }
  return aangevuld
}

function mapVoorkeuren(raw: CrmPreferences): PortalVoorkeuren {
  const prefs = raw.preferences ?? {}
  return {
    emailNotificationsEnabled: leesPreferenceBool(prefs, 'email_notifications_enabled'),
    language: leesPreferenceTekst(prefs, 'language') ?? 'nl',
    onboardingCompletedAt: leesPreferenceTekst(prefs, 'onboarding_completed_at'),
    termsAcceptedVersion: leesPreferenceTekst(prefs, 'terms_accepted_version'),
  }
}

async function laadDocumenten(
  filters: { trajectId?: string; categorie?: string } | undefined,
  ongefilterd: boolean,
) {
  try {
    const params = new URLSearchParams({ per_page: '50' })
    if (filters?.trajectId) params.set('sale_id', filters.trajectId)
    if (filters?.categorie && /^\d+$/.test(filters.categorie)) {
      params.set('type', filters.categorie)
    }
    const res = await apiRequest<Paginated<CrmDocument> | CrmDocument[]>(
      patientPad(`/documents?${params}`),
    )
    const ruw = Array.isArray(res) ? res : res?.data
    let items = (Array.isArray(ruw) ? ruw : []).map(mapDocument).map((doc) =>
      isDocumentLokaalGelezen(doc.id) ? { ...doc, ongelezen: false } : doc,
    )
    const keuze = leesDossierKeuze()
    if (keuze?.soort === 'gemachtigde' && !keuze.scopes.includes('financial')) {
      items = items.filter((doc) => doc.typeKey !== 'financial' && doc.categorie !== 'financieel')
    }
    items = bundelVragenlijstDocumenten(items).map((doc) =>
      documentIdsVan(doc).every((docId) => isDocumentLokaalGelezen(docId))
        ? { ...doc, ongelezen: false }
        : doc,
    )
    if (filters?.categorie && !/^\d+$/.test(filters.categorie)) {
      items = items.filter((d) => d.categorie === filters.categorie)
    }
    if (ongefilterd) documentenCache = { data: items, tot: Date.now() + DOCUMENTEN_CACHE_MS }
    return items
  } catch (fout) {
    if (ongefilterd && documentenCache) return documentenCache.data
    throw fout
  }
}

async function laadVragenlijsten(): Promise<Vragenlijst[]> {
  const res = await apiRequest<Paginated<CrmForm> | CrmForm[]>(patientPad('/forms?per_page=50'))
  const lijst = Array.isArray(res) ? res : (res.data ?? [])
  const gemapt = lijst.map((raw) => mapVragenlijst(raw))
  const documenten = gemapt.length > 0 ? await crmClient.haalDocumenten().catch(() => []) : []
  const resultaat = gemapt.map((item) => {
    const doc = documenten.find((document) => documentHoortBijVragenlijst(document, item.titel))
    if (item.status === 'verzonden') {
      return {
        ...item,
        status: 'verzonden' as const,
        stappen: [],
        documentId: doc?.id,
        verzondenOp: item.verzondenOp || doc?.datum,
      }
    }
    if (vragenlijstConcepten.has(item.id)) {
      return { ...item, status: 'concept' as const }
    }
    return item
  })
  vragenlijstenCache = { data: resultaat, tot: Date.now() + VRAGENLIJSTEN_CACHE_MS }
  return resultaat
}

export const crmClient: CrmPoorten = {
  async haalPatientContexten() {
    const subject = leesKeycloakSubject()
    const contexten: import('./types').PatientContext[] = []
    try {
      const details = await haalDetails()
      contexten.push(mapNawNaarContext(details, subject))
    } catch {
      /* Geen eigen dossier: alleen ontvangen machtigingen. */
    }
    try {
      const raw = await apiRequest<unknown>('/api/patient/me/mandates')
      for (const machtiging of mapMachtigingen(raw)) {
        if (machtiging.richting !== 'inkomend' || machtiging.status !== 'actief' || !machtiging.saleId) continue
        contexten.push({
          patientId: machtiging.id,
          weergaveNaam: machtiging.naam,
          initialen: machtiging.naam.slice(0, 2).toUpperCase() || '?',
          relatie: 'gemachtigde',
          mandateId: machtiging.id,
          saleId: machtiging.saleId,
          canAct: machtiging.canAct === true,
          scopes: machtiging.rechten,
        })
      }
    } catch {
      /* Machtigingen zijn optioneel zolang het eigen dossier laadt. */
    }
    if (contexten.length === 0) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    return contexten
  },

  async haalOverzicht() {
    if (overzichtCache && Date.now() < overzichtCache.tot) {
      return overzichtCache.data
    }
    if (overzichtInFlight) {
      return overzichtInFlight
    }
    const self = this
    // Never-abort: remount/Strict Mode mag gedeelde load niet killen (naw-429 → storing).
    const houdVast = new AbortController()
    overzichtInFlight = metUiAbort(houdVast.signal, async (): Promise<OverzichtData> => {
      try {
        const keuze = leesDossierKeuze()
        const naw =
          keuze?.soort === 'gemachtigde'
            ? ({ first_name: keuze.naam, name: keuze.naam } as CrmNaw)
            : await haalDetails()
        const leegCounters = { berichten: 0, afspraken: 0, documenten: 0 }
        const fallbackPrefs = (): PortalVoorkeuren => ({
          emailNotificationsEnabled: true,
          language: 'nl',
          onboardingCompletedAt: veiligLezen('pp.onboarding.klaar') === '1' ? '1' : undefined,
        })
        // 1-voor-1 soft (geen 429-retry): Promise.all joeg alsnog rate-limit bij remounts.
        const afspraken = await metSoftCrm(() => self.haalAfspraken('aankomend').catch(() => []))
        const counters = await metSoftCrm(() =>
          self.haalCounters().catch(() => leegCounters),
        )
        const notificaties = await metSoftCrm(() => self.haalNotificaties().catch(() => []))
        const dashboard = await metSoftCrm(() =>
          apiRequest<{ data?: { contact?: unknown }; contact?: unknown }>(patientPad('/dashboard')).catch(
            () => null,
          ),
        )
        const vragenlijsten = await metSoftCrm(() => self.haalVragenlijsten().catch(() => null))
        const prefs = await metSoftCrm(() => self.haalVoorkeuren().catch(fallbackPrefs))
        // new_docs_count loopt achter: gelezen documenten blijven meetellen.
        const documenten = await metSoftCrm(() => self.haalDocumenten().catch(() => null))
        const openNotificaties = zichtbareNotificaties(notificaties, documenten, vragenlijsten)
        const nieuweDocumenten = documenten
          ? documenten.filter((doc) => doc.ongelezen).length
          : counters.documenten

        const acties: OpenActie[] = []
        if (counters.berichten > 0) {
          acties.push({
            id: 'actie-berichten',
            titel:
              counters.berichten === 1
                ? 'Je hebt een nieuw bericht'
                : `Je hebt ${counters.berichten} nieuwe berichten`,
            urgent: false,
            cta: 'Openen',
            type: 'bericht',
            doelPad: '/berichten',
            icoon: 'mail',
          })
        }
        for (const lijst of (vragenlijsten ?? []).filter((v) => v.status !== 'verzonden')) {
          const chip = chipVoorActie(lijst.deadline)
          acties.push({
            id: `form-${lijst.id}`,
            titel: lijst.titel,
            nodigVoor: lijst.merk === 'herniapoli' ? 'Nodig voor je behandeling' : 'Nodig voor je onderzoek',
            urgent: chip.urgent,
            chip: chip.chip,
            chipToon: chip.chipToon,
            cta: 'Invullen',
            type: 'vragenlijst',
            doelPad: `/vragenlijsten/${lijst.id}`,
            icoon: 'clipboard',
            merk: lijst.merk,
            deadline: lijst.deadline,
          })
        }
        if (nieuweDocumenten > 0) {
          const nieuw = nieuweDocumenten
          acties.push({
            id: 'actie-documenten',
            titel:
              nieuw === 1
                ? 'Er staat een nieuw document klaar'
                : `Er staan ${nieuw} nieuwe documenten klaar`,
            urgent: false,
            cta: 'Bekijken',
            type: 'anders',
            doelPad: '/bestanden',
            icoon: 'files',
          })
        }

        const trajectTaken = await metSoftCrm(() => self.haalTrajectTaken().catch(() => []))
        for (const taak of trajectTaken) {
          if (acties.some((actie) => actie.doelPad === taak.doelPad)) continue
          acties.push(taak)
        }

        // Actieve trajecten komen uit sales + afspraken, ook als de afspraak al voorbij is.
        const trajectLijst = await metSoftCrm(() => self.haalTrajecten().catch(() => []))
        const volgende = afspraken[0]
        const data: OverzichtData = {
          firstName: naw.first_name?.trim() || 'daar',
          volgende,
          meerAfspraken: Math.max(0, afspraken.length - (volgende ? 1 : 0)),
          acties,
          nieuws: openNotificaties.slice(0, 5),
          trajecten: trajectLijst.filter((traject) => traject.actief),
          showOnboarding: !prefs.onboardingCompletedAt && veiligLezen('pp.onboarding.klaar') !== '1',
          contact: mapDashboardContact(dashboard?.data?.contact ?? dashboard?.contact),
        }
        overzichtCache = { data, tot: Date.now() + OVERZICHT_CACHE_MS }
        return data
      } catch (fout) {
        // Stale cache > “technische storing” bij naw-429.
        if (overzichtCache) {
          return overzichtCache.data
        }
        throw fout
      }
    }).finally(() => {
      overzichtInFlight = null
    })
    return overzichtInFlight
  },

  async haalCounters() {
    if (countersCache && Date.now() < countersCache.tot) return countersCache.data
    // Alleen het lichte counters-endpoint — geen volledige berichtenlijst (voorkomt 429).
    const raw = await apiRequest<CrmCounters | { data?: CrmCounters }>(patientPad('/counters'))
    const bron = raw && typeof raw === 'object' && 'data' in raw && raw.data ? raw.data : (raw as CrmCounters)
    const counters = mapCounters(bron)
    if (berichtenTellerCache && Date.now() < berichtenTellerCache.tot) {
      counters.berichten = Math.max(counters.berichten, berichtenTellerCache.aantal)
    }
    countersCache = { data: counters, tot: Date.now() + COUNTERS_CACHE_MS }
    return counters
  },

  async haalAfspraken(filter = 'alle') {
    const cached = afsprakenCache.get(filter)
    if (cached && Date.now() < cached.tot) return cached.data
    const bestaand = afsprakenInFlight.get(filter)
    if (bestaand) return bestaand
    const werk = (async () => {
      const params = new URLSearchParams({ per_page: '50' })
      if (filter === 'aankomend') params.set('filter', 'future')
      if (filter === 'eerder') params.set('filter', 'past')
      const res = await apiRequest<Paginated<CrmAppointment> | CrmAppointment[]>(
        patientPad(`/appointments?${params}`),
      )
      const items = Array.isArray(res) ? res : (res.data ?? [])
      const data: Afspraak[] = []
      for (const raw of items) {
        const id = raw.id == null ? '' : String(raw.id)
        if (!id || raw.type || (raw.items && raw.items.length > 0)) {
          data.push(mapAfspraak(raw))
          continue
        }
        try {
          const detailRaw = await apiRequest<CrmAppointment | { data?: CrmAppointment }>(
            patientPad(`/appointments/${encodeURIComponent(id)}`),
          )
          const detail =
            detailRaw && typeof detailRaw === 'object' && 'data' in detailRaw && detailRaw.data
              ? detailRaw.data
              : (detailRaw as CrmAppointment)
          data.push(mapAfspraak({ ...raw, ...detail, id: detail.id ?? raw.id }))
        } catch {
          data.push(mapAfspraak(raw))
        }
      }
      const aangevuld = await vulAanMetOrderbevestigingen(data, filter)
      afsprakenCache.set(filter, { data: aangevuld, tot: Date.now() + AFSPRAKEN_CACHE_MS })
      return aangevuld
    })().finally(() => {
      afsprakenInFlight.delete(filter)
    })
    afsprakenInFlight.set(filter, werk)
    return werk
  },

  async haalAfspraak(id) {
    const sleutel = `${leesKeycloakSubject()}:${id}`
    const cached = afspraakDetailCache.get(sleutel)
    if (cached) return cached
    const lijst = await this.haalAfspraken('alle').catch(() => [])
    const uitLijstVooraf = lijst.find((afspraak) => afspraak.id === id)
    if (!uitLijstVooraf) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    if (uitLijstVooraf.bevestigingId) {
      afspraakDetailCache.set(`${leesKeycloakSubject()}:${id}`, uitLijstVooraf)
      return uitLijstVooraf
    }
    const raw = await apiRequest<CrmAppointment | { data?: CrmAppointment }>(
      patientPad(`/appointments/${encodeURIComponent(id)}`),
    )
    const item = 'data' in raw && raw.data ? raw.data : (raw as CrmAppointment)
    if (item.id != null && String(item.id) !== id) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    const uitLijst = lijst.find((afspraak) => afspraak.id === id)
    const gemapt = mapAfspraak(item)
    const afspraak = {
      ...gemapt,
      trajectId: gemapt.trajectId || uitLijst?.trajectId,
      trajectLabel: gemapt.trajectLabel || uitLijst?.trajectLabel,
      onderdelen: gemapt.onderdelen || uitLijst?.onderdelen,
    }
    afspraakDetailCache.set(sleutel, afspraak)
    return afspraak
  },

  async vraagAfspraakVerzoek(id, input) {
    eisHandelen()
    if (isOrderbevestigingAfspraak(id)) {
      throw new ApiFout(
        422,
        'validatie',
        'Deze planning staat alleen in je orderbevestiging. Een wijzigingsverzoek kan pas als de afspraak in het portaal is ingepland.',
      )
    }
    const reason = input.reason.trim()
    if (input.type !== 'change' && input.type !== 'cancel') {
      throw new ApiFout(400, 'validatie', 'Kies of je de afspraak wilt wijzigen of annuleren.')
    }
    if (!reason) {
      throw new ApiFout(400, 'validatie', 'Geef een korte toelichting.')
    }
    const lijst = await this.haalAfspraken('alle').catch(() => [])
    if (!lijst.some((afspraak) => afspraak.id === id)) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    await apiRequest(patientPad(`/appointments/${encodeURIComponent(id)}/requests`), {
      method: 'POST',
      body: { type: input.type, reason },
    })
  },

  async haalSales() {
    if (salesCache && Date.now() < salesCache.tot) return salesCache.data
    if (salesInFlight) return salesInFlight
    salesInFlight = (async () => {
      const keuze = leesDossierKeuze()
      if (keuze?.soort === 'gemachtigde') {
        const raw = await apiRequest<CrmSale | { data?: CrmSale }>(
          patientPad(`/sales/${encodeURIComponent(keuze.saleId)}`),
        )
        const detail = raw && typeof raw === 'object' && 'data' in raw && raw.data ? raw.data : (raw as CrmSale)
        const sales = [zonderFinancieel(mapSale({ ...detail, id: detail.id ?? keuze.saleId }))]
        salesCache = { data: sales, tot: Date.now() + SALES_CACHE_MS }
        return sales
      }
      const res = await apiRequest<Paginated<CrmSale> | CrmSale[]>(patientPad('/sales?per_page=50'))
      const lijst = Array.isArray(res) ? res : (res.data ?? [])
      const sales: TrajectSale[] = []
      for (const item of lijst) {
        const id = item.id == null ? '' : String(item.id)
        if (!id) continue
        const lijstIsCompleet = typeof item.is_closed === 'boolean' || Boolean(item.closed_at)
        if (lijstIsCompleet) {
          sales.push(mapSale(item))
          continue
        }
        try {
          const raw = await apiRequest<CrmSale | { data?: CrmSale }>(
            patientPad(`/sales/${encodeURIComponent(id)}`),
          )
          const detail = raw && typeof raw === 'object' && 'data' in raw && raw.data ? raw.data : (raw as CrmSale)
          sales.push(mapSale({ ...item, ...detail, id: detail.id ?? item.id }))
        } catch {
          sales.push(mapSale(item))
        }
      }
      salesCache = { data: sales, tot: Date.now() + SALES_CACHE_MS }
      return sales
    })().finally(() => {
      salesInFlight = null
    })
    return salesInFlight
  },

  async haalActies() {
    if (actiesCache && Date.now() < actiesCache.tot) return actiesCache.data
    if (actiesInFlight) return actiesInFlight
    actiesInFlight = (async () => {
      const res = await apiRequest<Paginated<CrmAction> | CrmAction[]>(patientPad('/actions?per_page=50'))
      const data = Array.isArray(res) ? res : (res.data ?? [])
      actiesCache = { data, tot: Date.now() + SALES_CACHE_MS }
      return data
    })().finally(() => {
      actiesInFlight = null
    })
    return actiesInFlight
  },

  async haalTrajectTaken() {
    const afspraken = await this.haalAfspraken('alle').catch(() => [])
    const vragenlijsten = await this.haalVragenlijsten().catch(() => [])
    const sales = await this.haalSales().catch(() => [])
    const acties = await this.haalActies().catch(() => [])
    const documenten = await this.haalDocumenten().catch(() => [])
    const trajecten = bouwZorgtrajecten(afspraken, [], new Date(), vragenlijsten, sales)
    return openTrajectTaken({ trajecten, sales, acties, vragenlijsten, documenten })
  },

  async haalTrajecten() {
    const afspraken = await this.haalAfspraken('alle').catch(() => [])
    const vragenlijsten = await this.haalVragenlijsten().catch(() => [])
    const sales = await this.haalSales().catch(() => [])
    const ruweActies = await this.haalActies().catch(() => [])
    const documenten = await this.haalDocumenten().catch(() => [])
    const trajecten = bouwZorgtrajecten(afspraken, [], new Date(), vragenlijsten, sales)
    const taken = openTrajectTaken({
      trajecten,
      sales,
      acties: ruweActies,
      vragenlijsten,
      documenten,
    })
    return trajecten.map((traject) => {
      if (!traject.actief) return { ...traject, acties: [] }
      const eigen = taken.filter((taak) => !taak.trajectId || taak.trajectId === traject.id)
      for (const actie of traject.acties) {
        if (!eigen.some((taak) => taak.doelPad === actie.doelPad)) eigen.push(actie)
      }
      eigen.sort((a, b) => Number(b.type === 'ondertekenen') - Number(a.type === 'ondertekenen'))
      return { ...traject, acties: eigen }
    })
  },

  async haalTraject(id) {
    const lijst = await this.haalTrajecten()
    const item = lijst.find((t) => t.id === id)
    if (!item) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    let detail: TrajectSale | undefined
    try {
      const raw = await apiRequest<CrmSale | { data?: CrmSale }>(
        patientPad(`/sales/${encodeURIComponent(id)}`),
      )
      const bron = raw && typeof raw === 'object' && 'data' in raw && raw.data ? raw.data : (raw as CrmSale)
      const gemaptDetail = mapSale(bron)
      detail = gemaptDetail.id === id ? gemaptDetail : undefined
    } catch {
      detail = undefined
    }
    let tijdlijn = item.tijdlijn
    try {
      const raw = await apiRequest<unknown>(patientPad(`/sales/${encodeURIComponent(id)}/timeline`))
      const gemapt = mapSaleTijdlijn(raw)
      if (gemapt.length > 0) tijdlijn = gemapt
    } catch {
      // Zolang de tijdlijnroute 404 geeft, blijft de tijdlijn uit afspraken staan.
    }
    return {
      ...item,
      tijdlijn,
      typeLabel: detail?.typeLabel,
      betaalStatus: zonderFinancieel({ betaalStatus: detail?.betaalStatus }).betaalStatus,
      openstaandBedrag: zonderFinancieel({ openstaandBedrag: detail?.openstaandBedrag }).openstaandBedrag,
      features: detail?.features,
    }
  },

  async haalBetaling(trajectId: string): Promise<Betaling> {
    const keuze = leesDossierKeuze()
    if (keuze?.soort === 'gemachtigde' && !keuze.scopes.includes('financial')) {
      throw new ApiFout(403, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    const traject = await this.haalTraject(trajectId)
    const sales = await this.haalSales().catch(() => [])
    const sale = sales.find((item) => item.id === trajectId)
    let detail: CrmSale | undefined
    try {
      const raw = await apiRequest<CrmSale | { data?: CrmSale }>(
        patientPad(`/sales/${encodeURIComponent(trajectId)}`),
      )
      detail = raw && typeof raw === 'object' && 'data' in raw && raw.data ? raw.data : (raw as CrmSale)
    } catch {
      detail = undefined
    }
    const acties = await this.haalActies().catch(() => [])
    const taak = traject.acties.find((actie) => actie.type === 'betalen')
    const betaalActie = acties.find((actie) => {
      const type = String(actie.type ?? '').toLowerCase()
      if (type !== 'payment' && type !== 'betaling') return false
      const saleId = actie.sale?.id == null ? '' : String(actie.sale.id)
      if (saleId && saleId === trajectId) return true
      const label = String(actie.sale?.label ?? '').trim().toLowerCase()
      const titel = traject.titel.trim().toLowerCase()
      if (label && titel && (label === titel || label.includes(titel) || titel.includes(label))) return true
      return Boolean(taak)
    })
    const types = await this.haalDocumentTypes().catch(() => [])
    const financieel = types.find((type) => type.key === 'financial')
    const documenten = financieel
      ? await this.haalDocumenten({ trajectId, categorie: financieel.id }).catch(() => [])
      : []
    return {
      ...bouwBetaling({
        trajectId,
        traject,
        sale,
        detail,
        deadline: taak?.deadline || betaalActie?.due_at || undefined,
        titel: taak?.titel || betaalActie?.label || undefined,
        behandeling: sale?.behandeling || betaalActie?.target?.label || detail?.description || traject.titel,
      }),
      documenten: documenten.map((doc) => ({ id: doc.id, titel: doc.titel })),
    }
  },

  async bouwOvereenkomstGegevens(trajectId: string): Promise<Overeenkomst> {
    const traject = await this.haalTraject(trajectId)
    const profiel = await this.haalProfiel()
    const sales = await this.haalSales().catch(() => [])
    const sale = sales.find((item) => item.id === trajectId)
    const documenten = await this.haalDocumenten().catch(() => [])
    const ondertekend = vindOndertekendeOvereenkomst(documenten, trajectId, traject.titel)
    const open = vindOpenOvereenkomst(documenten, trajectId, traject.titel)
    const afspraak = [...traject.afspraken].sort((a, b) => b.start.localeCompare(a.start))[0]
    const patientNaam = `${profiel.voornaam} ${profiel.achternaam}`.trim()
    return {
      trajectId,
      titel: traject.titel,
      behandeling: sale?.behandeling || traject.titel,
      patientNaam: patientNaam || 'Patiënt',
      afspraak: afspraak ? formatDatumTijd(afspraak.start) : undefined,
      locatie: afspraak?.locatie || sale?.locatie,
      status: sale?.statusLabel || traject.faseNu,
      merk: traject.merk,
      ondertekend: Boolean(ondertekend),
      ondertekendOp: ondertekend?.datum,
      documentId: ondertekend?.id || open?.id,
    }
  },

  async zorgOvereenkomstAan(trajectId) {
    const lopend = overeenkomstAanmaak.get(trajectId)
    if (lopend) return lopend
    const werk = (async () => {
      const traject = await this.haalTraject(trajectId)
      if (!traject.actief) return
      documentenCache = null
      const documenten = await this.haalDocumenten()
      if (
        vindOndertekendeOvereenkomst(documenten, trajectId, traject.titel) ||
        vindOpenOvereenkomst(documenten, trajectId, traject.titel)
      ) {
        return
      }
      const gegevens = await this.bouwOvereenkomstGegevens(trajectId)
      const pdf = await maakOvereenkomstPdf({ ...gegevens, ondertekend: false })
      const file = overeenkomstPdfBestand(pdf, false)
      const types = await this.haalDocumentTypes().catch(() => [])
      const informatie = types.find((type) => type.key === 'own_upload')
      await this.uploadDocument({
        titel: OVEREENKOMST_TITEL,
        type: informatie?.label || 'Informatie',
        documentTypeId: informatie?.id,
        trajectId,
        bestandNaam: file.name,
        omvang: file.size,
        file,
        description: 'Behandelingsovereenkomst uit het patiëntenportaal',
      })
      overzichtCache = null
      salesCache = null
      actiesCache = null
    })().finally(() => {
      overeenkomstAanmaak.delete(trajectId)
    })
    overeenkomstAanmaak.set(trajectId, werk)
    return werk
  },

  async haalOvereenkomst(trajectId) {
    await this.zorgOvereenkomstAan(trajectId)
    return this.bouwOvereenkomstGegevens(trajectId)
  },

  async ondertekenOvereenkomst(trajectId, handtekening) {
    eisHandelen()
    if (!isGetekendeHandtekening(handtekening)) {
      throw new ApiFout(400, 'validatie', 'Teken je handtekening.')
    }
    const huidig = await this.bouwOvereenkomstGegevens(trajectId)
    if (huidig.ondertekend) return huidig
    const ondertekendOp = new Date().toISOString()
    const gegevens: Overeenkomst = { ...huidig, ondertekend: true, ondertekendOp }
    const pdf = await maakOvereenkomstPdf(gegevens, handtekening)
    const file = overeenkomstPdfBestand(pdf, true)
    const types = await this.haalDocumentTypes().catch(() => [])
      const informatie = types.find((type) => type.key === 'own_upload')
    const opgeslagen = await this.uploadDocument({
      titel: OVEREENKOMST_ONDERTEKEND_TITEL,
      type: informatie?.label || 'Informatie',
      documentTypeId: informatie?.id,
      trajectId,
      bestandNaam: file.name,
      omvang: file.size,
      file,
      description: `Ondertekend op ${formatDatumTijd(ondertekendOp)}`,
    })
    const pngNaam = 'behandelingsovereenkomst-handtekening.png'
    const png = handtekeningAlsBestand(handtekening, pngNaam)
    await this.uploadDocument({
      titel: OVEREENKOMST_HANDTEKENING_TITEL,
      type: informatie?.label || 'Informatie',
      documentTypeId: informatie?.id,
      trajectId,
      bestandNaam: pngNaam,
      omvang: png.size,
      file: png,
      description: 'Getekende handtekening bij de behandelingsovereenkomst',
    })
    documentenCache = null
    overzichtCache = null
    salesCache = null
    actiesCache = null
    return { ...gegevens, documentId: opgeslagen.id }
  },

  async haalDossier(filters) {
    // Soft + géén haalTrajecten: die deed nóg appointments+forms (logs: 4× appointments → 429).
    return metSoftCrm(async () => {
      const afspraken = await this.haalAfspraken('alle').catch(() => [])
      const documenten = await this.haalDocumenten().catch(() => [])
      const conversaties = await this.haalConversaties().catch(() => [])
      const trajecten = bouwZorgtrajecten(afspraken, [])
      let items = bouwDossier({ afspraken, documenten, conversaties, trajecten })
      if (!filters?.audit) {
        items = items.filter((i) => !i.isAudit)
      }
      if (filters?.type) {
        items = items.filter((i) => i.type === filters.type)
      }
      if (filters?.trajectId) {
        items = items.filter(
          (i) =>
            i.trajectId === filters.trajectId ||
            i.objectPad?.includes(`/zorg/${filters.trajectId}`) === true,
        )
      }
      return items
    })
  },

  async haalDocumenten(filters) {
    const ongefilterd = !filters?.trajectId && !filters?.categorie
    if (ongefilterd && documentenCache && Date.now() < documentenCache.tot) {
      return documentenCache.data
    }
    if (ongefilterd && documentenInFlight) return documentenInFlight
    const werk = laadDocumenten(filters, ongefilterd)
    if (!ongefilterd) return werk
    documentenInFlight = werk.finally(() => {
      documentenInFlight = null
    })
    return documentenInFlight
  },

  async haalDocument(id) {
    const docs = await this.haalDocumenten()
    const item = docs.find((d) => d.id === id || d.gerelateerdeIds?.includes(id))
    if (!item) {
      throw new ApiFout(404, 'geen-toegang', 'Dit onderdeel is niet beschikbaar.')
    }
    return item
  },

  async haalDocumentTypes() {
    const res = await apiRequest<{ data?: Array<{ id?: number | string; key?: string | null; label?: string }> }>(
      patientPad('/document-types'),
    )
    return (res.data ?? []).map((t) => ({
      id: String(t.id ?? ''),
      label: String(t.label ?? 'Type'),
      key: t.key ?? null,
    }))
  },

  async downloadDocument(id) {
    const docs = await this.haalDocumenten().catch(() => [])
    const bekend = docs.some((d) => d.id === id || d.gerelateerdeIds?.includes(id))
    if (!bekend) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    return apiDownload(patientPad(`/documents/${encodeURIComponent(id)}/download`))
  },

  async markeerDocumentGelezen(id) {
    const docs = await this.haalDocumenten().catch(() => [])
    const item = docs.find((d) => d.id === id || d.gerelateerdeIds?.includes(id))
    if (!item) {
      throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    const ids = documentIdsVan(item)
    for (const docId of ids) {
      markeerDocumentLokaalGelezen(docId)
    }
    overzichtCache = null
    for (const docId of ids) {
      try {
        await apiRequest(patientPad(`/documents/${encodeURIComponent(docId)}/read`), {
          method: 'POST',
        })
      } catch {
        // Endpoint kan ontbreken of al gelezen zijn — lokale UI blijft bijgewerkt.
      }
    }
  },

  async uploadDocument(meta) {
    eisHandelen()
    if (!meta.file) {
      throw new ApiFout(400, 'validatie', 'Kies een bestand om te uploaden.')
    }
    const bestandFout = await uploadInhoudFout(meta.file)
    if (bestandFout) {
      throw new ApiFout(400, 'validatie', bestandFout)
    }
    if (meta.trajectId) {
      await this.haalTraject(meta.trajectId)
    }
    const form = new FormData()
    form.append('name', meta.titel)
    if (meta.description) form.append('description', meta.description)
    if (meta.type) form.append('type', meta.type)
    if (meta.documentTypeId) form.append('document_type_id', meta.documentTypeId)
    if (meta.trajectId) {
      form.append('sale_id', meta.trajectId)
      form.append('order_id', meta.trajectId)
    }
    form.append('file', meta.file, meta.bestandNaam)
    const res = await apiUploadMetVoortgang<{ message?: string; id?: number | string }>(
      patientPad('/documents'),
      form,
      { signal: meta.signal, onVoortgang: meta.onVoortgang },
    )
    overzichtCache = null
    documentenCache = null
    actiesCache = null
    countersCache = null
    return {
      id: String(res.id ?? `up-${Date.now()}`),
      titel: meta.titel,
      type: meta.type || 'Upload',
      categorie: 'algemeen',
      datum: new Date().toISOString(),
      trajectId: meta.trajectId,
      downloadbaar: true,
    }
  },

  async haalConversaties() {
    // Geen parallel /messages hier: ConversatiePagina haalt berichten apart.
    // Dubbele messages-fetch + Overzicht-fan-out → CRM 429.
    const convs = await haalRuweConversaties()
    if (convs.length === 0) {
      const msgs = await haalAlleBerichten().catch(() => [] as CrmMessage[])
      const uitBerichten = mapConversatiesUitBerichten(msgs)
      berichtenTellerCache = {
        tot: Date.now() + 60_000,
        aantal: uitBerichten.reduce((som, c) => som + (c.ongelezenAantal ?? 0), 0),
      }
      return uitBerichten
    }
    const resultaat = convs.map((conv) => {
      const gesprek = mapConversatie(conv)
      return {
        ...gesprek,
        merk: gesprek.merk ?? merkVanLocatie(String(conv.sale?.label ?? '')),
      }
    })
    berichtenTellerCache = {
      tot: Date.now() + 60_000,
      aantal: resultaat.reduce((som, c) => som + (c.ongelezenAantal ?? 0), 0),
    }
    return resultaat
  },

  async haalBerichten(conversatieId) {
    if (conversatieId !== INBOX_ID) {
      await eisEigenGesprek(conversatieId)
    }
    const msgs = await haalAlleBerichten()
    return msgs
      .map(mapBericht)
      .map(metLokaleBijlagen)
      .filter((b) => b.conversatieId === conversatieId || conversatieId === INBOX_ID)
      .sort((a, b) => a.verzondenOp.localeCompare(b.verzondenOp))
  },

  async haalBerichtCategorieen() {
    const res = await apiRequest<Paginated<CrmMessageCategory> | CrmMessageCategory[]>(
      patientPad('/message-categories'),
    )
    const lijst = Array.isArray(res) ? res : (res.data ?? [])
    return lijst
      .filter((c) => c.id != null)
      .map((c) => ({ id: String(c.id), label: c.label?.trim() || `Categorie ${c.id}` }))
  },

  async verzendBericht(input) {
    const conversatieId = await resolveConversatieId(input.conversatieId)
    if (input.trajectId) {
      await this.haalTraject(input.trajectId)
    }
    const bijlagen = input.bijlagen ?? []
    if (bijlagen.some((bestand) => !isAudioBestand(bestand))) {
      throw new ApiFout(400, 'validatie', 'Bestanden kunnen niet via de chat worden verstuurd.')
    }
    if (conversatieId) {
      eisHandelen()
      const raw =
        bijlagen.length > 0
          ? await apiUpload<unknown>(patientPad('/messages'), berichtFormulier({
              body: input.tekst,
              conversation_id: String(Number(conversatieId)),
              bijlagen,
            }))
          : await apiRequest<unknown>(patientPad('/messages'), {
              method: 'POST',
              body: { body: input.tekst, conversation_id: Number(conversatieId) },
            })
      wisBerichtenCache()
      const mapped = mapBericht(berichtUitAntwoord(raw, { tekst: input.tekst, conversatieId }))
      const berichtId = await berichtIdNaVerzenden(mapped.id, conversatieId, bijlagen.length > 0)
      bewaarLokaleBijlagen(berichtId, bijlagen)
      return metLokaleBijlagen({
        ...mapped,
        id: berichtId,
        conversatieId,
        tekst: mapped.tekst || input.tekst,
        van: 'patient',
        status: 'verzonden',
      })
    }

    eisHandelen()
    const onderwerp = (input.onderwerp ?? input.categorie).trim() || 'Bericht'
    let raw: unknown
    if (bijlagen.length > 0) {
      const form = berichtFormulier({ body: input.tekst, bijlagen })
      form.append('subject', onderwerp)
      form.append('category', String(categorieIdVan(input.categorie)))
      if (input.trajectId && /^\d+$/.test(input.trajectId)) {
        form.append('sale_id', input.trajectId)
      }
      raw = await apiUpload<unknown>(patientPad('/conversations'), form)
    } else {
      const payload: Record<string, unknown> = {
        subject: onderwerp,
        category: categorieIdVan(input.categorie),
        body: input.tekst,
      }
      if (input.trajectId && /^\d+$/.test(input.trajectId)) {
        payload.sale_id = Number(input.trajectId)
      }
      raw = await apiRequest<unknown>(patientPad('/conversations'), {
        method: 'POST',
        body: payload,
      })
    }
    wisBerichtenCache()
    const data = alsRecord(unwrapData(raw))
    const nieuwId =
      data?.conversation_id != null
        ? String(data.conversation_id)
        : data?.id != null && data.subject != null
          ? String(data.id)
          : INBOX_ID
    const mapped = mapBericht(
      berichtUitAntwoord(raw, { tekst: input.tekst, conversatieId: nieuwId }),
    )
    const conversatie = mapped.conversatieId === INBOX_ID ? nieuwId : mapped.conversatieId
    const berichtId = await berichtIdNaVerzenden(mapped.id, conversatie, bijlagen.length > 0)
    bewaarLokaleBijlagen(berichtId, bijlagen)
    return metLokaleBijlagen({
      ...mapped,
      id: berichtId,
      conversatieId: conversatie,
      tekst: mapped.tekst || input.tekst,
      van: 'patient',
      status: 'verzonden',
    })
  },

  async downloadBerichtBijlage(berichtId, bijlage) {
    const lokaal = lokaleBerichtBestanden.get(berichtId)?.find((bestand, index) => {
      return bijlage.id === `lokaal-${berichtId}-${index}` || bestand.name === bijlage.naam
    })
    if (lokaal) return lokaal
    const veiligPad =
      bijlage.downloadPad && isEigenPatientPad(bijlage.downloadPad) ? bijlage.downloadPad : undefined
    const paden = [
      veiligPad,
      patientPad(`/messages/${encodeURIComponent(berichtId)}/attachments/${encodeURIComponent(bijlage.id)}/download`),
      patientPad(`/messages/${encodeURIComponent(berichtId)}/attachments/${encodeURIComponent(bijlage.id)}`),
    ].filter((pad): pad is string => Boolean(pad))
    let laatste: unknown
    for (const pad of paden) {
      try {
        return await apiDownload(pad)
      } catch (fout) {
        laatste = fout
      }
    }
    throw laatste instanceof Error ? laatste : new ApiFout(404, 'geen-toegang', 'Dit onderdeel is niet beschikbaar.')
  },

  async markeerBerichtenGelezen() {
    await apiRequest(patientPad('/messages/mark_as_read'), { method: 'PUT' })
  },

  async haalNotificaties() {
    const res = await apiRequest<
      Paginated<CrmNotification> | { notifications?: CrmNotification[] }
    >(patientPad('/notifications?per_page=10'))
    const items =
      ('notifications' in res && res.notifications) ||
      ('data' in res && res.data) ||
      []
    return items.map(mapNotificatie).filter((item) => !item.gelezen)
  },

  async haalOpenNotificaties() {
    const notificaties = await this.haalNotificaties()
    const documenten = await this.haalDocumenten().catch(() => null)
    const vragenlijsten = await this.haalVragenlijsten().catch(() => null)
    return zichtbareNotificaties(notificaties, documenten, vragenlijsten)
  },

  async markeerNotificatieGelezen(id) {
    markeerNotificatieLokaalGelezen(id)
    overzichtCache = null
    try {
      await apiRequest(patientPad(`/notifications/${encodeURIComponent(id)}/read`), {
        method: 'POST',
      })
    } catch {
      // Sommige meldingen zijn in het CRM niet weg te klikken. Lokaal blijven ze verborgen.
    }
  },

  async haalProfiel() {
    return mapNawNaarProfiel(await haalDetails())
  },

  async werkContactBij(patch) {
    const huidig = await haalDetails()
    const { emails: _emails, ...zonderEmail } = patch
    const body = mapProfielNaarNawPatch(zonderEmail)
    const login = tekstOfLeegEmail(huidig.login_email)
    const emails = Array.isArray(huidig.emails) ? [...huidig.emails] : []
    if (login && !emails.some((item) => (item.value ?? '').trim().toLowerCase() === login.toLowerCase())) {
      emails.push({ value: login, label: 'eigen', is_default: emails.length === 0 })
    }
    if (emails.length > 0) body.emails = emails
    const raw = await apiRequest<CrmNaw | { data?: CrmNaw }>(patientPad('/details'), {
      method: 'PATCH',
      body,
    })
    return mapNawNaarProfiel(leesDetailsBody(raw))
  },

  async haalVoorkeuren() {
    if (voorkeurenCache && Date.now() < voorkeurenCache.tot) return voorkeurenCache.data
    if (voorkeurenInFlight) return voorkeurenInFlight
    voorkeurenInFlight = (async () => {
      const raw = await apiRequest<CrmPreferences>(patientPad('/preferences'))
      const data = mapVoorkeuren(raw)
      voorkeurenCache = { data, tot: Date.now() + VOORKEUREN_CACHE_MS }
      return data
    })().finally(() => {
      voorkeurenInFlight = null
    })
    return voorkeurenInFlight
  },

  async zetVoorkeuren(patch) {
    const preferences: Record<string, unknown> = {}
    if (patch.emailNotificationsEnabled !== undefined) {
      preferences.email_notifications_enabled = patch.emailNotificationsEnabled
    }
    if (patch.language !== undefined) {
      preferences.language = patch.language
    }
    if (patch.onboardingCompletedAt !== undefined) {
      preferences.onboarding_completed_at = patch.onboardingCompletedAt
    }
    // CRM kent terms_accepted_version nog niet en antwoordt daarop met 500.
    // Het akkoord blijft op de portalserver en in lokale opslag.
    if (Object.keys(preferences).length === 0) {
      return this.haalVoorkeuren()
    }
    const raw = await apiRequest<CrmPreferences>(patientPad('/preferences'), {
      method: 'PUT',
      body: { preferences },
    })
    const data = mapVoorkeuren(raw)
    voorkeurenCache = { data, tot: Date.now() + VOORKEUREN_CACHE_MS }
    return data
  },

  async haalToestemmingen() {
    nogNietBeschikbaar()
  },
  async haalToestemmingHistorie() {
    nogNietBeschikbaar()
  },
  async zetToestemming() {
    nogNietBeschikbaar()
  },
  async haalVragenlijsten() {
    if (vragenlijstenCache && Date.now() < vragenlijstenCache.tot) return vragenlijstenCache.data
    if (vragenlijstenInFlight) return vragenlijstenInFlight
    vragenlijstenInFlight = laadVragenlijsten().finally(() => {
      vragenlijstenInFlight = null
    })
    return vragenlijstenInFlight
  },
  async haalVragenlijst(id) {
    const lijst = await this.haalVragenlijsten()
    const item = lijst.find((v) => v.id === id)
    if (!item) {
      throw new ApiFout(404, 'geen-toegang', 'Dit onderdeel is niet beschikbaar.')
    }
    if (item.status === 'verzonden' || item.stappen.length === 0) return item
    const naw = await haalDetails()
    const concept = vragenlijstConcepten.get(id) ?? {}
    return {
      ...item,
      antwoorden: { ...mapNawNaarGvlAntwoorden(naw), ...concept },
    }
  },
  async bewaarVragenlijstAntwoorden(id, antwoorden) {
    eisHandelen()
    const lijst = await this.haalVragenlijsten()
    const item = lijst.find((v) => v.id === id)
    if (!item || item.status === 'verzonden') {
      throw new ApiFout(404, 'geen-toegang', 'Dit onderdeel is niet beschikbaar.')
    }
    vragenlijstConcepten.set(id, { ...antwoorden })
  },
  async verzendVragenlijst(id, antwoorden, handtekening) {
    eisHandelen()
    const item: Vragenlijst = await this.haalVragenlijst(id)
    if (item.status === 'verzonden' || item.stappen.length === 0) {
      throw new ApiFout(404, 'geen-toegang', 'Dit onderdeel is niet beschikbaar.')
    }
    if (!isGetekendeHandtekening(handtekening)) {
      throw new ApiFout(400, 'validatie', 'Teken je handtekening.')
    }
    vragenlijstConcepten.set(id, { ...antwoorden })
    const body = vragenlijstSubmitBody(antwoorden, handtekening)
    try {
      await apiRequest(patientPad(`/forms/${encodeURIComponent(id)}/submit`), {
        method: 'POST',
        body,
      })
    } catch (fout) {
      if (!(fout instanceof ApiFout) || (fout.status !== 404 && fout.status !== 405 && fout.status !== 403)) {
        throw fout
      }
      try {
        await apiRequest(patientPad(`/forms/${encodeURIComponent(id)}`), {
          method: 'POST',
          body,
        })
      } catch (tweede) {
        if (tweede instanceof ApiFout && (tweede.status === 404 || tweede.status === 403 || tweede.status === 405)) {
          throw new ApiFout(
            404,
            'geen-toegang',
            'De vragenlijst kan nog niet worden verzonden. Je antwoorden blijven in deze sessie staan.',
          )
        }
        throw tweede
      }
    }
    vragenlijstConcepten.delete(id)
    vragenlijstenCache = null
    documentenCache = null
    overzichtCache = null
    actiesCache = null
    try {
      await apiDownload(patientPad(`/forms/${encodeURIComponent(id)}/download`))
    } catch {
      // Het ondertekende document kan ook via GET documents binnenkomen.
    }
    const opnieuw = await this.haalVragenlijsten()
    const bijgewerkt = opnieuw.find((lijst) => lijst.id === id)
    if (bijgewerkt?.status !== 'verzonden') {
      throw new ApiFout(
        502,
        'storing',
        'De vragenlijst is nog niet als verzonden bevestigd. Probeer het later opnieuw.',
      )
    }
  },
  async haalMachtigingen() {
    const raw = await apiRequest<unknown>('/api/patient/me/mandates')
    return mapMachtigingen(raw).filter((item) => item.richting !== 'inkomend')
  },
  async nodigMachtigingUit(input) {
    if (input.rechten.includes('financial') && !input.rechten.includes('dossier')) {
      throw new ApiFout(422, 'validatie', 'Financiële gegevens kunnen alleen samen met het dossier worden gedeeld.')
    }
    const raw = await apiRequest<unknown>('/api/patient/me/mandates/invitations', {
      method: 'POST',
      body: {
        sale_id: Number(input.saleId),
        name: input.naam,
        email: input.email,
        purpose: input.doel,
        permissions: input.rechten,
        can_act: input.canAct === true,
        ...(input.geldigTot ? { valid_until: input.geldigTot } : {}),
      },
    })
    const item = mapMachtiging(raw)
    if (!item) throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
    return item
  },
  async werkMachtigingBij(id, rechten) {
    const raw = await apiRequest<unknown>(`/api/patient/me/mandates/${encodeURIComponent(id)}`, {
      method: 'PATCH',
      body: { financial: rechten.includes('financial') },
    })
    const item = mapMachtiging(raw)
    if (!item) throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
    return item
  },
  async trekMachtigingIn(id) {
    await apiRequest(`/api/patient/me/mandates/${encodeURIComponent(id)}/revoke`, { method: 'POST' })
  },
  async annuleerUitnodiging(id) {
    await apiRequest(`/api/patient/me/mandates/invitations/${encodeURIComponent(id)}/cancel`, { method: 'POST' })
  },
  async verstuurUitnodigingOpnieuw(id) {
    await apiRequest(`/api/patient/me/mandates/invitations/${encodeURIComponent(id)}/resend`, { method: 'POST' })
  },
  async haalUitnodiging(token) {
    const raw = await apiRequest<unknown>('/api/patient/me/mandate-invitations/show', {
      method: 'POST',
      body: { token },
    })
    const item = mapUitnodiging(raw)
    if (!item) throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    return item
  },
  async haalDossierContext(saleId) {
    const raw = await apiRequest<unknown>(patientPad(`/sales/${encodeURIComponent(saleId)}/context`))
    const item = mapDossierContext(raw)
    if (!item) throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    return item
  },
  async haalToegang() {
    return mapToegang(await apiRequest<unknown>('/api/patient/me/access'))
  },
  async haalToegangHistorie(filters) {
    const params = new URLSearchParams()
    if (filters?.saleId) params.set('sale_id', filters.saleId)
    if (filters?.van) params.set('from', filters.van)
    if (filters?.tot) params.set('to', filters.tot)
    if (filters?.actor) params.set('actor_category', filters.actor)
    if (filters?.actie) params.set('action', filters.actie)
    if (filters?.uitkomst) params.set('outcome', filters.uitkomst)
    if (filters?.before) params.set('before', filters.before)
    const query = params.toString()
    return mapToegangHistorie(await apiRequest<unknown>(`/api/patient/me/access-history${query ? `?${query}` : ''}`))
  },
  async haalInfokaarten(saleId) {
    const taal = (await this.haalVoorkeuren().catch(() => ({ language: 'nl' }))).language || 'nl'
    const locale = taal === 'en' || taal === 'de' ? taal : 'nl'
    const raw = await apiRequest<unknown>(
      patientPad(`/info-cards?sale_id=${encodeURIComponent(saleId)}&locale=${locale}`),
    )
    return mapInfokaarten(raw)
  },
  async haalInfokaart(saleId, cardId) {
    const taal = (await this.haalVoorkeuren().catch(() => ({ language: 'nl' }))).language || 'nl'
    const locale = taal === 'en' || taal === 'de' ? taal : 'nl'
    const raw = await apiRequest<unknown>(
      patientPad(
        `/info-cards/${encodeURIComponent(cardId)}?sale_id=${encodeURIComponent(saleId)}&locale=${locale}`,
      ),
    )
    const item = mapInfokaart(raw)
    if (!item) throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    return item
  },
  async downloadInfokaart(saleId, cardId) {
    const taal = (await this.haalVoorkeuren().catch(() => ({ language: 'nl' }))).language || 'nl'
    const locale = taal === 'en' || taal === 'de' ? taal : 'nl'
    return apiDownload(
      patientPad(
        `/info-cards/${encodeURIComponent(cardId)}/pdf?sale_id=${encodeURIComponent(saleId)}&locale=${locale}`,
      ),
    )
  },
  async markeerInfokaartGelezen(saleId, cardId, versieId) {
    eisHandelen()
    const taal = (await this.haalVoorkeuren().catch(() => ({ language: 'nl' }))).language || 'nl'
    const locale = taal === 'en' || taal === 'de' ? taal : 'nl'
    const raw = await apiRequest<unknown>(patientPad(`/info-cards/${encodeURIComponent(cardId)}/read`), {
      method: 'POST',
      body: { sale_id: Number(saleId), locale, version_id: Number(versieId) },
    })
    const item = mapInfokaart(raw)
    if (!item) throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
    return item
  },
  async haalEmailWijziging() {
    try {
      return mapEmailWijziging(await apiRequest<unknown>('/api/patient/me/email-change-requests/current'))
    } catch (fout) {
      if (fout instanceof ApiFout && fout.status === 404) return null
      throw fout
    }
  },
  async startEmailWijziging(nieuwEmail, huidigWachtwoord) {
    const item = mapEmailWijziging(
      await apiRequest<unknown>('/api/patient/me/email-change-requests', {
        method: 'POST',
        body: { new_email: nieuwEmail, current_password: huidigWachtwoord },
      }),
    )
    if (!item) throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
    return item
  },
  async bevestigEmailWijziging(token) {
    await apiRequest('/api/patient/me/email-change-requests/verify', {
      method: 'POST',
      body: { token },
    })
  },
  async annuleerEmailWijziging(id) {
    await apiRequest(`/api/patient/me/email-change-requests/${encodeURIComponent(id)}/cancel`, {
      method: 'POST',
    })
  },
  async vraagDeelcode(token) {
    await apiRequest('/api/share-links/code', { method: 'POST', body: { token }, s2s: true })
  },
  async controleerDeelcode(token, code) {
    const raw = await apiRequest<{ data?: { access_token?: string; access_expires_at?: string } }>(
      '/api/share-links/verify',
      { method: 'POST', body: { token, code }, s2s: true },
    )
    const access = raw?.data?.access_token?.trim() ?? ''
    if (!access) throw new ApiFout(422, 'validatie', 'De code is onjuist, al gebruikt of verlopen.')
    const einde = Date.parse(raw.data?.access_expires_at ?? '')
    gedeeldeToegang = { token: access, tot: Number.isFinite(einde) ? einde : Date.now() + 30 * 60_000 }
  },
  async downloadGedeeldDocument(id, soort) {
    if (!gedeeldeToegang || Date.now() > gedeeldeToegang.tot) {
      throw new ApiFout(401, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    return apiS2sBestand(`/api/share-links/documents/${encodeURIComponent(id)}/${soort}`, {
      access_token: gedeeldeToegang.token,
    })
  },
  async haalAdresboek() {
    try {
      const raw = await apiRequest<unknown>(patientPad('/address-book'))
      return leesAdresboekLijst(raw)
    } catch (fout) {
      if (adresboekRouteOntbreekt(fout)) nogNietBeschikbaar()
      throw fout
    }
  },
  async bewaarAdresboekContact(contact) {
    const naam = contact.naam.trim()
    const email = contact.email.trim()
    const body = adresboekBody({ naam, email })
    try {
      if (contact.id) {
        const raw = await apiRequest<unknown>(
          patientPad(`/address-book/${encodeURIComponent(contact.id)}`),
          { method: 'PATCH', body },
        )
        return contactNaSchrijven(raw, { id: contact.id, naam, email }, () => this.haalAdresboek())
      }
      const raw = await apiRequest<unknown>(patientPad('/address-book'), {
        method: 'POST',
        body,
      })
      return contactNaSchrijven(raw, { naam, email }, () => this.haalAdresboek())
    } catch (fout) {
      if (!contact.id && adresboekRouteOntbreekt(fout)) nogNietBeschikbaar()
      throw fout
    }
  },
  async verwijderAdresboekContact(id) {
    await apiRequest(patientPad(`/address-book/${encodeURIComponent(id)}`), {
      method: 'DELETE',
    })
  },
  async haalDeelHistorie() {
    return mapDelen(await apiRequest<unknown>('/api/patient/me/shares'))
  },
  async deelDocumenten(input) {
    const documenten = await this.haalDocumenten()
    const gekozen = input.documentIds.map((id) => documenten.find((doc) => doc.id === id))
    if (gekozen.some((doc) => !doc?.deelbaar)) {
      throw new ApiFout(422, 'validatie', 'Alleen deelbare documenten kunnen worden gedeeld.')
    }
    if (input.opslaanInAdresboek) {
      await this.bewaarAdresboekContact({ naam: input.ontvangerNaam, email: input.ontvangerEmail }).catch(() => undefined)
    }
    const raw = await apiRequest<unknown>('/api/patient/me/shares', {
      method: 'POST',
      body: {
        document_ids: input.documentIds.map((id) => Number(id)),
        name: input.ontvangerNaam,
        email: input.ontvangerEmail,
        purpose: (input.doel || 'Delen van documenten').trim(),
        actions: input.downloaden === false ? ['view'] : ['view', 'download'],
        confirmed: true,
      },
    })
    const item = mapDeel(raw)
    if (!item) throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
    return item
  },
  async trekDeellinkIn(id) {
    await apiRequest(`/api/patient/me/shares/${encodeURIComponent(id)}/revoke`, { method: 'POST' })
  },
  async haalGedeeldeDocumentenExtern() {
    if (!gedeeldeToegang || Date.now() > gedeeldeToegang.tot) {
      throw new ApiFout(401, 'geen-toegang', GEEN_TOEGANG_MELDING)
    }
    const raw = await apiRequest<unknown>('/api/share-links/documents', {
      method: 'POST',
      body: { access_token: gedeeldeToegang.token },
      s2s: true,
    })
    return mapGedeeldeDocumenten(raw).map((doc) => ({
      id: doc.id,
      titel: doc.titel,
      type: 'Document',
      categorie: 'algemeen' as const,
      datum: '',
      downloadbaar: true,
      bestandsnaam: doc.bestandsnaam,
    }))
  },

  async registreerAudit() {
    /* Geen CRM audit-schrijf-API; no-op zonder PII. */
  },

  async onboardingAfgerond() {
    veiligSchrijven('pp.onboarding.klaar', '1')
    const iso = new Date().toISOString()
    try {
      await this.zetVoorkeuren({ onboardingCompletedAt: iso })
    } catch {
      /* lokaal blijft staan */
    }
  },

  async wijzigWachtwoord(huidig, nieuw) {
    await apiRequest(patientPad('/password'), {
      method: 'PUT',
      body: {
        current_password: huidig,
        password: nieuw,
        password_confirmation: nieuw,
      },
    })
  },

  async wachtwoordVergeten(email) {
    await apiRequest('/api/patient/forgot-password', {
      method: 'POST',
      body: { email },
      s2s: true,
    })
  },

  async resetWachtwoord(input) {
    if (!/^[A-Za-z0-9._-]{1,128}$/.test(input.keycloakUserId)) {
      throw new ApiFout(400, 'validatie', 'Activatielink is onvolledig. Gebruik de link uit de e-mail.')
    }
    const id = encodeURIComponent(input.keycloakUserId)
    await apiRequest(`/api/patient/${id}/password/reset`, {
      method: 'POST',
      body: {
        email: input.email,
        reset_token: input.resetToken,
        password: input.password,
        password_confirmation: input.password,
      },
      s2s: true,
    })
  },

  async activeerAccount(token, wachtwoord, meta) {
    if (!meta?.email || !meta.keycloakUserId) {
      throw new ApiFout(
        400,
        'validatie',
        'Activatielink is onvolledig. Gebruik de link uit de e-mail.',
      )
    }
    await this.resetWachtwoord({
      keycloakUserId: meta.keycloakUserId,
      email: meta.email,
      resetToken: token,
      password: wachtwoord,
    })
  },

  async accepteerMachtigingUitnodiging(token) {
    await apiRequest('/api/patient/me/mandate-invitations/accept', {
      method: 'POST',
      body: { token },
    })
  },
  async wijsMachtigingUitnodigingAf(token) {
    await apiRequest('/api/patient/me/mandate-invitations/decline', {
      method: 'POST',
      body: { token },
    })
  },
}
