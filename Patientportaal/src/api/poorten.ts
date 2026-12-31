/**
 * CRM-poorten: de enige manier waarop schermen data ophalen of inzenden.
 * Implementatie: CRM-client (Bearer via Keycloak).
 */

import type {
  AdresboekContact,
  Afspraak,
  Bericht,
  BerichtBijlage,
  BerichtConversatie,
  DeelRegistratie,
  DocumentItem,
  Machtiging,
  Notificatie,
  OverzichtData,
  PatientContext,
  Profiel,
  Toestemming,
  ToestemmingHistorie,
  Infokaart,
  ToegangHistorieItem,
  ToegangOverzicht,
  Vragenlijst,
  Zorgtraject,
  TijdlijnItem,
  Overeenkomst,
  OpenActie,
  TrajectSale,
  Betaling,
} from './types'

export interface AuditEvent {
  actie: string
  objectType?: string
  objectId?: string
  uitkomst: 'ok' | 'geweigerd' | 'fout'
}

export interface PortalCounters {
  berichten: number
  afspraken: number
  documenten: number
  formulieren?: number
  acties?: number
}

export interface PortalVoorkeuren {
  emailNotificationsEnabled: boolean
  language: string
  onboardingCompletedAt?: string
  termsAcceptedVersion?: string
}

export interface DocumentTypeOptie {
  id: string
  label: string
  key?: string | null
}

export interface BerichtCategorieOptie {
  id: string
  label: string
}

export interface CrmPoorten {
  haalPatientContexten(): Promise<PatientContext[]>
  haalOverzicht(): Promise<OverzichtData>
  haalCounters(): Promise<PortalCounters>
  haalAfspraken(filter?: 'aankomend' | 'eerder' | 'alle'): Promise<Afspraak[]>
  haalAfspraak(id: string): Promise<Afspraak>
  vraagAfspraakVerzoek(
    id: string,
    input: { type: 'change' | 'cancel'; reason: string },
  ): Promise<void>
  haalTrajecten(): Promise<Zorgtraject[]>
  haalTraject(id: string): Promise<Zorgtraject>
  haalSales(): Promise<TrajectSale[]>
  haalActies(): Promise<Array<{
    id?: string | number | null
    type?: string | null
    label?: string | null
    due_at?: string | null
    sale?: { id?: string | number | null; label?: string | null } | null
    target?: { id?: string | number | null; label?: string | null } | null
  }>>
  haalTrajectTaken(): Promise<OpenActie[]>
  bouwOvereenkomstGegevens(trajectId: string): Promise<Overeenkomst>
  haalOvereenkomst(trajectId: string): Promise<Overeenkomst>
  haalBetaling(trajectId: string): Promise<Betaling>
  zorgOvereenkomstAan(trajectId: string): Promise<void>
  ondertekenOvereenkomst(trajectId: string, handtekening: string): Promise<Overeenkomst>
  haalDossier(filters?: {
    trajectId?: string
    type?: string
    audit?: boolean
  }): Promise<TijdlijnItem[]>
  haalDocumenten(filters?: { categorie?: string; trajectId?: string }): Promise<DocumentItem[]>
  haalDocument(id: string): Promise<DocumentItem>
  haalDocumentTypes(): Promise<DocumentTypeOptie[]>
  downloadDocument(id: string): Promise<Blob>
  /** Markeert een document als gelezen (CRM `is_read` + lokale UI). */
  markeerDocumentGelezen(id: string): Promise<void>
  uploadDocument(meta: {
    titel: string
    type: string
    documentTypeId?: string
    trajectId?: string
    bestandNaam: string
    omvang: number
    file?: File
    description?: string
    onVoortgang?: (percentage: number) => void
    signal?: AbortSignal
  }): Promise<DocumentItem>
  haalConversaties(): Promise<BerichtConversatie[]>
  haalBerichten(conversatieId: string): Promise<Bericht[]>
  haalBerichtCategorieen(): Promise<BerichtCategorieOptie[]>
  verzendBericht(input: {
    conversatieId?: string
    onderwerp?: string
    categorie: string
    trajectId?: string
    tekst: string
    bijlagen?: File[]
  }): Promise<Bericht>
  downloadBerichtBijlage(berichtId: string, bijlage: BerichtBijlage): Promise<Blob>
  markeerBerichtenGelezen(): Promise<void>
  haalNotificaties(): Promise<Notificatie[]>
  haalOpenNotificaties(): Promise<Notificatie[]>
  markeerNotificatieGelezen(id: string): Promise<void>
  haalProfiel(): Promise<Profiel>
  werkContactBij(patch: Partial<Profiel>): Promise<Profiel>
  haalVoorkeuren(): Promise<PortalVoorkeuren>
  zetVoorkeuren(patch: Partial<PortalVoorkeuren>): Promise<PortalVoorkeuren>
  haalToestemmingen(): Promise<Toestemming[]>
  haalToestemmingHistorie(): Promise<ToestemmingHistorie[]>
  zetToestemming(categorie: string, actief: boolean): Promise<Toestemming>
  haalVragenlijsten(): Promise<Vragenlijst[]>
  haalVragenlijst(id: string): Promise<Vragenlijst>
  bewaarVragenlijstAntwoorden(
    id: string,
    antwoorden: Record<string, string>,
  ): Promise<void>
  verzendVragenlijst(
    id: string,
    antwoorden: Record<string, string>,
    handtekening?: string,
  ): Promise<void>
  haalMachtigingen(): Promise<Machtiging[]>
  nodigMachtigingUit(input: {
    naam: string
    email: string
    doel: string
    bericht?: string
    rechten: string[]
    saleId: string
    canAct?: boolean
    geldigTot?: string
  }): Promise<Machtiging>
  werkMachtigingBij(id: string, rechten: string[]): Promise<Machtiging>
  trekMachtigingIn(id: string): Promise<void>
  annuleerUitnodiging(id: string): Promise<void>
  verstuurUitnodigingOpnieuw(id: string): Promise<void>
  haalUitnodiging(token: string): Promise<{
    naam: string
    doel: string
    rechten: string[]
    canAct: boolean
    status: string
  }>
  haalDossierContext(saleId: string): Promise<import('./mappers/acc').DossierContext>
  haalToegang(): Promise<ToegangOverzicht[]>
  haalToegangHistorie(filters?: {
    saleId?: string
    van?: string
    tot?: string
    actor?: string
    actie?: string
    uitkomst?: string
    before?: string
  }): Promise<{ items: ToegangHistorieItem[]; volgende: string | null }>
  haalInfokaarten(saleId: string): Promise<Infokaart[]>
  haalInfokaart(saleId: string, cardId: string): Promise<Infokaart>
  downloadInfokaart(saleId: string, cardId: string): Promise<Blob>
  markeerInfokaartGelezen(saleId: string, cardId: string, versieId: string): Promise<Infokaart>
  haalEmailWijziging(): Promise<import('./mappers/acc').EmailWijziging | null>
  startEmailWijziging(nieuwEmail: string, huidigWachtwoord: string): Promise<import('./mappers/acc').EmailWijziging>
  bevestigEmailWijziging(token: string): Promise<void>
  annuleerEmailWijziging(id: string): Promise<void>
  vraagDeelcode(token: string): Promise<void>
  controleerDeelcode(token: string, code: string): Promise<void>
  downloadGedeeldDocument(id: string, soort: 'view' | 'download'): Promise<Blob>
  haalAdresboek(): Promise<AdresboekContact[]>
  bewaarAdresboekContact(contact: Omit<AdresboekContact, 'id'> & { id?: string }): Promise<AdresboekContact>
  verwijderAdresboekContact(id: string): Promise<void>
  haalDeelHistorie(): Promise<DeelRegistratie[]>
  deelDocumenten(input: {
    documentIds: string[]
    ontvangerNaam: string
    ontvangerEmail: string
    opslaanInAdresboek?: boolean
    doel?: string
    downloaden?: boolean
  }): Promise<DeelRegistratie>
  trekDeellinkIn(id: string): Promise<void>
  haalGedeeldeDocumentenExtern(token: string): Promise<DocumentItem[]>
  registreerAudit(event: AuditEvent): Promise<void>
  onboardingAfgerond(): Promise<void>
  wijzigWachtwoord(huidig: string, nieuw: string): Promise<void>
  wachtwoordVergeten(email: string): Promise<void>
  resetWachtwoord(input: {
    keycloakUserId: string
    email: string
    resetToken: string
    password: string
  }): Promise<void>
  /** Activeert account via one-time token (max 24u server-side). */
  activeerAccount(
    token: string,
    wachtwoord: string,
    meta?: { email: string; keycloakUserId: string },
  ): Promise<void>
  /** Accepteert machtigingsuitnodiging via token (geen dossiertoegang vóór acceptatie). */
  accepteerMachtigingUitnodiging(token: string): Promise<void>
  /** Wijst machtigingsuitnodiging af via token. */
  wijsMachtigingUitnodigingAf(token: string): Promise<void>
}
