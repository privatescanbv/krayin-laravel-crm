/**
 * Domeinmodellen van het patiëntenportaal.
 * Bron-ID’s zijn stabiel; interne CRM-statussen horen hier niet in.
 */

export type Merk = 'privatescan' | 'herniapoli'

export type SchermStatus = 'laden' | 'klaar' | 'leeg' | 'fout' | 'geen-toegang'

export interface PatientContext {
  patientId: string
  weergaveNaam: string
  initialen: string
  relatie: 'zelf' | 'gemachtigde' | 'impersonatie'
  mandateId?: string
  saleId?: string
  canAct?: boolean
  scopes?: string[]
}

export interface Afspraak {
  id: string
  titel: string
  status: string
  start: string
  eind?: string
  locatie: string
  trajectId?: string
  trajectLabel?: string
  route?: string
  telefoon?: string
  merk: Merk
  voorbereiding?: string[]
  registratieNote?: string
  /** Orderregels / onderzoeken die bij deze afspraak horen. */
  onderdelen?: string[]
  /** Document-id van de orderbevestiging als de planning daaruit komt. */
  bevestigingId?: string
}

export type ActieChipToon = 'urgent' | 'morgen' | 'dagen' | 'deadline' | 'neutraal'

export interface OpenActie {
  id: string
  titel: string
  nodigVoor?: string
  urgent: boolean
  /** Urgency/status-chip (niet de CTA). */
  chip?: string
  chipToon?: ActieChipToon
  cta: string
  type: 'vragenlijst' | 'upload' | 'bericht' | 'deelvoorstel' | 'betalen' | 'ondertekenen' | 'anders'
  doelPad: string
  /** Externe formulier-URL, alleen gebruikt als het CRM geen invul-API heeft. */
  externeUrl?: string
  merk?: 'privatescan' | 'herniapoli'
  /** Optioneel icoon (override van type-mapping), bv. scan voor MRI-vragenlijst. */
  icoon?: 'calendar' | 'clipboard' | 'mail' | 'files' | 'info' | 'pen' | 'card' | 'scan' | 'share' | 'list'
  /** Sale/traject waar de taak bij hoort. */
  trajectId?: string
  /** CRM-deadline, gebruikt voor de urgentiechip. */
  deadline?: string
  /** Gevraagd document, gebruikt om de uploadmodal vooraf in te vullen. */
  uploadTitel?: string
  uploadTypeId?: string
  uploadTypeLabel?: string
}

/** Zorgtraject zoals het CRM `/sales` teruggeeft. */
export interface TrajectSale {
  id: string
  label: string
  behandeling: string
  merk: Merk
  gesloten: boolean
  statusLabel?: string
  gestartOp?: string
  locatie?: string
  typeLabel?: string
  betaalStatus?: string
  openstaandBedrag?: number
  features?: string[]
}

export interface Betaling {
  trajectId: string
  titel: string
  behandeling: string
  merk: Merk
  bedrag?: number
  bedragTekst?: string
  status?: string
  betaald: boolean
  deadline?: string
  regels: Array<{ label: string }>
  documenten?: Array<{ id: string; titel: string }>
}

export interface Overeenkomst {
  trajectId: string
  titel: string
  behandeling: string
  patientNaam: string
  afspraak?: string
  locatie?: string
  status?: string
  merk: Merk
  ondertekend: boolean
  ondertekendOp?: string
  documentId?: string
}

export interface BerichtConversatie {
  id: string
  titel: string
  categorie: string
  trajectLabel?: string
  laatsteBericht: string
  laatsteOp: string
  ongelezen: boolean
  ongelezenAantal?: number
  merk?: Merk
}

export interface BerichtBijlage {
  id: string
  naam: string
  mime: string
  soort: 'afbeelding' | 'video' | 'audio' | 'bestand'
  downloadPad?: string
}

export interface Bericht {
  id: string
  conversatieId: string
  van: 'patient' | 'zorg'
  afzender?: string
  tekst: string
  verzondenOp: string
  status: 'concept' | 'verzonden'
  /** Eigen berichten: gelezen door het zorgteam (`is_read` uit CRM). */
  gelezen?: boolean
  bijlagen?: BerichtBijlage[]
}

export interface DocumentItem {
  id: string
  titel: string
  type: string
  categorie: 'algemeen' | 'vragenlijst' | 'financieel' | 'mri' | 'infokaart'
  datum: string
  trajectId?: string
  trajectLabel?: string
  versie?: string
  downloadbaar: boolean
  bestandsnaam?: string
  mimeType?: string
  bedrag?: string
  financieelStatus?: string
  mriOnderzoekId?: string
  /** Nog niet bekeken in het portaal (`is_read === false` uit CRM). */
  ongelezen?: boolean
  /** Handtekening die bij deze vragenlijst hoort. */
  handtekeningId?: string
  /** Overige bestanden van dezelfde vragenlijst, inclusief eerdere inzendingen. */
  gerelateerdeIds?: string[]
  /** Bestand staat niet in het CRM en is alleen als placeholder getoond. */
  placeholder?: boolean
  /** Vaste typesleutel uit het CRM, bijvoorbeeld financial of report. */
  typeKey?: string
  /** True als de patiënt dit document mag delen. */
  deelbaar?: boolean
}

export interface Zorgtraject {
  id: string
  titel: string
  merk: Merk
  faseNu: string
  faseTekst: string
  next?: string
  actief: boolean
  afgerondOp?: string
  afspraken: Afspraak[]
  acties: OpenActie[]
  tijdlijn: TijdlijnItem[]
  /** Vragenlijsten die bij dit traject horen, open en verzonden. */
  vragenlijsten?: Vragenlijst[]
  /** Alleen gezet als het traject uit demodata komt, niet uit het CRM. */
  demo?: boolean
  faq?: Array<{ vraag: string; antwoord: string }>
  typeLabel?: string
  betaalStatus?: string
  openstaandBedrag?: number
  features?: string[]
}

export interface TijdlijnItem {
  id: string
  wanneer: string
  titel: string
  sub?: string
  type: string
  tag?: string
  isAudit?: boolean
  objectPad?: string
  /** Optioneel zorgtraject (sale) voor dossierfilters. */
  trajectId?: string
  /** Naam van het zorgtraject, voor de dossierkolom. */
  trajectLabel?: string
}

export interface Notificatie {
  id: string
  titel: string
  metaDatum: string
  pad: string
  icoon?: 'calendar' | 'clipboard' | 'mail' | 'files' | 'info'
  soort?: 'afspraak' | 'bericht' | 'document' | 'vragenlijst' | 'overig'
  gelezen?: boolean
  /** Alleen dismissable notificaties mogen via CRM als gelezen worden gemarkeerd. */
  dismissable?: boolean
}

export interface Profiel {
  aanhef?: string
  voornaam: string
  achternaam: string
  geboortedatum: string
  telefoons: { nummer: string; standaard: boolean }[]
  emails: { adres: string; standaard: boolean; label?: string }[]
  /** Loginadres van het portaalaccount. Alleen wijzigen via e-mailwijziging. */
  loginEmail?: string
  adres: {
    straat: string
    huisnummer: string
    toevoeging?: string
    postcode: string
    stad: string
    land: string
  }
  bijgewerktOp?: string
}

export interface Toestemming {
  categorie: string
  label: string
  actief: boolean
  sinds?: string
}

export interface ToestemmingHistorie {
  id: string
  categorie: string
  actie: 'gegeven' | 'ingetrokken'
  op: string
}

export interface Machtiging {
  id: string
  naam: string
  email: string
  doel: string
  status: 'actief' | 'in-afwachting' | 'afgewezen' | 'ingetrokken' | 'verlopen' | 'geannuleerd'
  rechten: string[]
  sinds?: string
  richting?: 'uitgaand' | 'inkomend'
  canAct?: boolean
  saleId?: string
  saleLabel?: string
  geldigTot?: string
}

export interface Infokaart {
  id: string
  naam: string
  versieId: string
  versie: string
  taal: string
  taalTerugval: boolean
  status: 'unread' | 'read' | 'updated'
  inhoud?: string
  inhoudOnleesbaar?: boolean
  gepubliceerdOp?: string
}

export interface ToegangOverzicht {
  saleId: string
  saleLabel: string
  gemachtigden: Array<{ mandateId: string; naam: string; rechten: string[]; canAct: boolean }>
}

export interface ToegangHistorieItem {
  id: string
  wanneer: string
  actor: string
  actie: string
  uitkomst: string
  dossier?: string
}

export interface AdresboekContact {
  id: string
  naam: string
  email: string
}

export interface DeelRegistratie {
  id: string
  ontvangerNaam: string
  ontvangerEmail: string
  documentIds: string[]
  status: 'verzonden' | 'geopend' | 'bekeken' | 'gedownload' | 'verlopen' | 'ingetrokken'
  gedeeldOp: string
  geldigTot: string
}

export interface Vragenlijst {
  id: string
  titel: string
  status: 'open' | 'concept' | 'verzonden'
  stappen: VragenlijstStap[]
  deadline?: string
  merk?: 'privatescan' | 'herniapoli'
  /** Externe invul-URL van het CRM, alleen https op privatescan.nl. */
  openUrl?: string
  /** Voorinvulling en een eerder bewaard concept in deze sessie. */
  antwoorden?: Record<string, string>
  /** Sale/traject uit het CRM, als het formulier daaraan hangt. */
  trajectId?: string
  trajectLabel?: string
  /** Moment van verzenden, als het CRM of het portaal dat kent. */
  verzondenOp?: string
  /** Ingevulde vragenlijst in Bestanden, als die er is. */
  documentId?: string
}

export interface VragenlijstStap {
  id: string
  titel: string
  vragen: Vraag[]
}

export interface Vraag {
  id: string
  tekst: string
  type: 'ja-nee' | 'tekst' | 'keuze' | 'getal' | 'checkbox' | 'toggle'
  verplicht: boolean
  opties?: string[]
  placeholder?: string
  eenheid?: string
  /** Langere vrije tekst, getoond als tekstvak. */
  meerregels?: boolean
  zichtbaarAls?: { vraagId: string; waarde: string }
}

export interface DashboardContact {
  telefoon?: string
  email?: string
  openingstijden?: string
}

export interface OverzichtData {
  firstName: string
  volgende?: Afspraak
  meerAfspraken: number
  acties: OpenActie[]
  nieuws: Notificatie[]
  trajecten: Zorgtraject[]
  showOnboarding: boolean
  contact?: DashboardContact
}
