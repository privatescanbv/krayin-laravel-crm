# Patiëntenportaal: API-contractmatrix (releaseacceptatie)

Ticket #792. Dit is het overdrachtsdocument voor de externe leverancier van het patiëntenportaal (web en app) en de PO.
Het beschrijft wat de CRM-API levert, waar het vandaan komt en hoe het getest is. Schermen, navigatie en presentatie
zijn van de leverancier; de API bepaalt rechten en toegestane acties.

| | |
|---|---|
| Contractversie (`info.version`) | **2026.12.30** |
| Contractcommit | `bdb5d9ef5` (laatste contractwijziging, branch `factory/111-crm-patientportaal-31-api-releaseacceptatie-echte`); na de merge vervangen door de merge-commit op `development`, samen met de uitgerolde versie (een squash-merge maakt werkbranch-hashes ongeldig) |
| Contract | [`storage/app/scribe/openapi.yaml`](../../storage/app/scribe/openapi.yaml) (OpenAPI 3.0.3) en [`collection.json`](../../storage/app/scribe/collection.json) (Postman); als pagina op `/admin/apidocs` |
| Contracttest | [`tests/fixtures/patient-portal-api/contract.json`](../../tests/fixtures/patient-portal-api/contract.json): velden per Must-endpoint |
| Testomgeving | acceptatie, met alleen de synthetische dataset (§7); nooit echte patiëntgegevens |
| Uitgerolde versie | nog niet uitgerold: na merge en uitrol naar acceptatie hier de versie/commit van acceptatie invullen |

Het contract wordt gegenereerd met `php artisan api-contract:generate` (niet direct `scribe:generate`). CI genereert het
opnieuw en faalt als `storage/app/scribe` dan afwijkt. Bij elke contractwijziging: `info.version` in `config/scribe.php`,
`contract_version` in de contracttest en de versie hierboven samen ophogen.

## 1. Akkoord

**Geen livegang zolang een akkoordveld leeg is of een kritieke externe afhankelijkheid (§4) onbevestigd is.**

| Rol | Naam | Datum | Akkoord op contractversie | Opmerkingen |
|---|---|---|---|---|
| Leverancier patiëntenportaal | | | | |
| Product owner | | | | |

## 2. Must-flows: end-to-end op API-niveau

Elke flow draait in `tests/Feature/Api/patient/PatientPortalReleaseAcceptanceTest.php` op de synthetische dataset, met de
echte services en de volledige middleware; alleen Keycloak (Socialite) en mail zijn nagebootst. Omgeving: SQLite in het
geheugen (CI: dezelfde suite).

| Flow (PRD) | Calls (`patient/me`, Bearer) | Test |
|---|---|---|
| Mijn zorgtrajecten (TRJ-001/002/003, FIN-002, DASH) | `GET sales`, `sales/{id}`, `sales/{id}/context`, `sales/{id}/timeline`, `dashboard` | "lets patient A follow the own sale, appointment and report end to end" |
| Afspraken (APPT-001/002) | `GET appointments?sale_id`, `appointments/{id}` (iCalendar maakt de client uit het detail, APPT-003) | idem |
| Documenten (DOC-001/004, DASH-003) | `GET documents?sale_id`, `POST documents/{id}/read` (herhaalbaar), `GET documents/{id}/download` | idem |
| Profiel, formulieren, acties, meldingen, voorkeuren | `GET details`, `forms`, `actions`, `notifications`, `preferences`, `document-types`, `access` | idem |
| Berichten (MSG-001/002) | `POST conversations`, `GET conversations`, `GET messages` | "lets patient A start a conversation about the own sale" |
| Gemachtigde (machtiging, zie §3) | `GET mandates?direction=incoming`, `mandates/{m}/sales/{id}/context`, `…/documents`, `…/documents/{id}/download` | "lets delegate B open the sale of A within the mandate" |
| Ontvanger van een share | `POST share-links/code`, `verify`, `documents`, `documents/{id}/download` | "lets the share recipient open and download the shared report" |

Formulieren invullen, bewaren, conditionals en indienen gebeuren in Forms (privateforms); het CRM levert de lijst
(`GET forms`, met open-url) en ontvangt status en signaleringen via de callbacks in §4. Correcties van kerngegevens lopen
via `POST details/correction-requests` (taak in de werkvoorraad). Meldingen: `GET notifications` leest zonder zijwerking,
lezen en verbergen via `POST notifications/read` en `notifications/{id}/dismiss`.

## 3. Should, uitgesteld en open besluiten

| Item | Besluit | Gevolg voor de leverancier |
|---|---|---|
| APPT-005 zelf inplannen (`availability`) | Uitgesteld (C), pas na het kliniekportaal (G-4) | Geen endpoint; niet bouwen |
| TRJ-006 toestemmingen (`consents`) | Uitgesteld (C); toestemming geeft geen portaaltoegang | Geen endpoint; niet bouwen |
| FIN-003 betalen starten (`payments` + webhook) | Uitgesteld (S): betaalprovider nog niet gekozen | Alleen betaalstatus en openstaand bedrag lezen (`sales/{id}`) |
| DOC-006 links in de documentlijst | Uitgesteld (C) | Geen `kind=link` |
| FIN-001/004 facturen en offertes | Gebouwd zonder eigen route (ticket 29): offerte is de order, factuur een gepubliceerd document van type Financieel | `GET documents?sale_id&type` |
| #19 afspraakverzoek wijzigen/annuleren (APPT-004) | Gebouwd, maar buiten MVP volgens B04 | Endpoint bestaat; alleen gebruiken na besluit PO |
| Machtigingen (tickets 23–25): MVP of roadmap | **Open besluit opdrachtgever.** De PRD noemt machtigingen in de MVP én op de roadmap. De API is gebouwd en getest (deze matrix); er is geen schakelaar om ze uit te zetten. Een gemachtigde komt alleen binnen na uitnodiging en acceptatie. | Leverancier bouwt de machtigingsschermen pas na dit besluit. Zonder besluit: niet in de MVP. |
| Delen (ticket 26) | Should; alleen type Verslagen (`config('patient_portal.shares.document_types')`) | Gebruik `share-links/*` vanaf de portaalserver met API-key |

## 4. Externe afhankelijkheden (privateforms en Keycloak)

Deze contracten liggen buiten deze repository. Ze zijn hier vastgelegd, niet gewijzigd. **Kritiek en onbevestigd =
geen livegang.**

| # | Contract | Richting | Waar | Status | Kritiek |
|---|---|---|---|---|---|
| E1 | `PUT api/forms/{formId}/status` (status `submitted` + versie) | Forms → CRM, API-key | `routes/api.php` (FormCallbackController) | gebouwd en getest (`FormCallbackTest`); bevestiging privateforms dat zij dit aanroepen: **onbevestigd** | ja |
| E2 | `POST api/forms/{formId}/alerts` (signalering, idempotent op `alert_key`) | Forms → CRM, API-key | `routes/api.php` (FormCallbackController) | gebouwd en getest (`FormCallbackTest`); bevestiging privateforms: **onbevestigd** | ja |
| E3 | Keycloak-accesstoken van de patiënt (`Authorization: Bearer`), gecontroleerd via userinfo; subject = `persons.keycloak_user_id` | Portaal → CRM | `ApiKeyAuth`, `ResolvePatientPerson` | gebouwd en getest met nagebootste Keycloak; testaccount op acceptatie (realm, client, twee patiënten): **onbevestigd** | ja |
| E4 | Documentdownload van het huidige portaal met API-key (`patient/{id}/documents/{id}/download`) | privateforms → CRM | `routes/api/patient.php` | blijft tot privateforms met het token downloadt (ticket 04); daarna API-key op patiëntroutes intrekken | nee (alleen huidig portaal) |
| E5 | Forms open-url in `GET forms` | CRM → portaal | `PatientFormListService` | gebouwd; url-formaat bevestigen door privateforms: **onbevestigd** | ja |

## 5. Autorisatie, audit en foutmodel

| Scenario | Verwacht | Test |
|---|---|---|
| Sale, afspraak of document van een andere patiënt | 404 (ook lijst met andermans `sale_id`: leeg) | "answers 404 for a sale, appointment or document of another patient" |
| Bearer van A op `patient/{idB}` | 403 | idem |
| API-key, geen of ongeldig token op `patient/me/*` | 401 | "refuses an API key on patient/me with 401…" |
| CRM-gebruiker zonder patiëntrecord | 403 | idem; ook `PatientApiClinicRoleAccessTest` |
| Gemachtigde buiten scope / andere sale / machtiging van een ander | 403 / 404 / 404 | "refuses delegate B outside the scope…" |
| Gemachtigde na intrekken of einddatum | 404 | "refuses delegate B after the mandate is revoked or has ended" |
| Share-ontvanger na intrekken of einde | 404 (code-aanvraag 202 zonder mail) | "refuses the share recipient after the share is revoked or has ended" |
| Niet-numeriek document- of melding-id | 404, nooit 500 | "answers 404 (not 500) for a non-numeric document or notification id" |
| Foutlichamen 401/403/404/422/429 | zoals in de OpenAPI-inleiding; de `message`-tekst is vertaald, de client stuurt op de statuscode. Alle tests in dit bestand draaien met `APP_DEBUG=false`, zoals op acceptatie en productie (een 429 werd daar eerder een 500) | "answers with the documented error bodies…", `AdminExceptionHandlerClientErrorTest` |
| Inzage door gemachtigde | afgeschermde audit `mandate_access` (viewed/downloaded/denied) | "records delegate and share access as restricted audit…" |
| Inzage door share-ontvanger | afgeschermde audit `share_access` | idem |
| Eigen inzage door de patiënt | geen audit | idem |

Paginering, filters, idempotentie en sessies staan in de inleiding van het contract (`info.description`). Auth per
routegroep staat per operatie onder `security`: `patient/me/*` alleen Bearer, `patient/{id}/*` Bearer of API-key,
`share-links/*` alleen API-key.

## 6. Herkomst: PRD en feedback → tickets

| Bron | Punt | Opgelost in |
|---|---|---|
| PRD §8/9/13, `design/api-voorstel.md` §4.4 | Requirements per route | tickets 01–30 (`tickets/patient-portaal/closed/`), routetabel §8 |
| #776 | Stubs op productieroutes | Alle stubs vervangen (tickets 02, 14, 15, 19, 20); de `patient.stub`-schakelaar is verwijderd (#792), `PatientPortalStubsTest` bewaakt dat geen API-route hem heeft |
| #776 | Auth-gaten | `patient/me/*` met alleen Bearer (04), securityfixes (05), wachtwoord alleen Keycloak (06), objectautorisatie §5 |
| Acceptatie-errortracking | TypeError (500) bij documentdownload met niet-numeriek id | `whereNumber` op document- en melding-id's (#792) |
| Review #792 | Ongeldige API-key volledig in de log | Alleen het pad wordt gelogd (#792, `ApiKeyAuthTest`) |

Commits per ticket: 04 `f6a0247c6`, 06 `a944dfa3e`, 14 `28905083e`, 15 `c4825b649`, 16 `469d44167`, 17 `1ccb02a03`,
18 `48e83da59`, 19 `a2fa0c47d`, 20 `059c6be3e`, 21 `bd0987d04`, 22 `adfb44ecc`, 23/24 `943dc7f66` en `4db627bea`,
25 `321a33130`, 26 `9010d1e49`, 28 `be03fac39`, 29 `5133bf565`, 30 `66ee130a1`. Overige tickets: zie de statusregel in
het ticketbestand. Alles zit in de contractcommit hierboven.

## 7. Synthetische dataset

```bash
php artisan patient-portal:synthetic-dataset \
  --patient-a-keycloak=<subject testaccount A> --patient-b-keycloak=<subject testaccount B>
```

Maakt (of hergebruikt) patiënt A met een Privatescan-sale, een ingeplande afspraak (orderregel MRI-scan voor A, geboekt
over twee weken in een fictieve kliniek met adres en meldinstructie, dus detail met tijd, type, kliniek en regel) en een
gepubliceerd verslag; patiënt B met een Herniapoli-sale; beide sales komen uit een gewonnen lead (zonder webhook of
AI-samenvatting); een actieve machtiging van A voor B (dossier + documenten) en een share van het verslag. Alles fictief
(`@example.com`), geen Keycloak- of mailaanroep. Weigert in productie; nogmaals draaien verandert niets (alleen de
Keycloak-subjects als die worden meegegeven). Het link-token van de share wordt alleen bij aanmaken getoond.

## 8. Routes

Alle routes onder `api/patient/*` en `api/share-links/*`. Elke `patient/me/X` bestaat ook als `patient/{id}/X` (zelfde
controller en antwoord; Bearer met subject `{id}` of API-key), behalve de machtiging-, adresboek-, toegang- en
deelroutes. `patient/{id}/*` is er alleen voor het huidige portaal; nieuwe clients gebruiken `patient/me/*`.
`ReleaseAcceptance` = `PatientPortalReleaseAcceptanceTest`. Prio `M*`: zie het open besluit over machtigingen in §3.

| # | Methode en pad | Auth | Eis | Prio | Ticket | Bron (service) | Test | Status |
|---|---|---|---|---|---|---|---|---|
| 1 | `POST api/patient/forgot-password` | Bearer of API-key | Wachtwoord vergeten (zonder login) | M | 05 | PatientForgotPasswordController | PatientPasswordResetTest | gebouwd |
| 2 | `GET api/patient/me/naw` | Bearer | Huidig portaal: NAW (opvolger: details) | M (bestaand) | 13 | PatientNawController | PatientNawTest | gebouwd |
| 3 | `PUT api/patient/me/naw` | Bearer | Huidig portaal: NAW (opvolger: details) | M (bestaand) | 13 | PatientNawController | PatientNawTest | gebouwd |
| 4 | `POST api/patient/password/reset` | Bearer of API-key | Wachtwoord resetten met token | M | 05, 06 | PatientPortalPasswordResetTokenVerifier | PatientPasswordResetTest | gebouwd |
| 5 | `PUT api/patient/me/password` | Bearer | Wachtwoord (alleen Keycloak) | M | 06 | PatientPortalPasswordService | PatientPasswordTest | gebouwd |
| 6 | `POST api/patient/{id}/password/reset` | Bearer of API-key | Huidig portaal: reset (opvolger patient/password/reset) | M (bestaand) | 05 | PatientPasswordController | PatientPasswordResetTest | gebouwd |
| 7 | `GET api/patient/me/access` | Bearer | Toegang en toegangshistorie (AVG art. 15) | M | 25 | PatientAccessHistoryService | PatientAccessHistoryTest | gebouwd |
| 8 | `GET api/patient/me/access-history` | Bearer | Toegang en toegangshistorie (AVG art. 15) | M | 25 | PatientAccessHistoryService | PatientAccessHistoryTest | gebouwd |
| 9 | `GET api/patient/me/mandates/{mandateId}/actions` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 10 | `GET api/patient/me/actions` | Bearer | DASH-002 acties | M | 15 | PatientActionService | PatientActionsTest | gebouwd |
| 11 | `GET api/patient/me/address-book` | Bearer | Adresboek voor machtiging/delen | S | 24 | PatientAddressBookController | PatientMandateTest | gebouwd |
| 12 | `POST api/patient/me/address-book` | Bearer | Adresboek voor machtiging/delen | S | 24 | PatientAddressBookController | PatientMandateTest | gebouwd |
| 13 | `PATCH api/patient/me/address-book/{contactId}` | Bearer | Adresboek voor machtiging/delen | S | 24 | PatientAddressBookController | PatientMandateTest | gebouwd |
| 14 | `DELETE api/patient/me/address-book/{contactId}` | Bearer | Adresboek voor machtiging/delen | S | 24 | PatientAddressBookController | PatientMandateTest | gebouwd |
| 15 | `GET api/patient/me/mandates/{mandateId}/appointments` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 16 | `GET api/patient/me/mandates/{mandateId}/appointments/{appointmentId}` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 17 | `GET api/patient/me/appointments` | Bearer | APPT-001/002 (APPT-003 .ics door client) | M | 03, portaal/02 | AppointmentDetailService, OrderRepository | PatientAppointmentsApiTest, PatientAppointmentDetailApiTest, ReleaseAcceptance | gebouwd |
| 18 | `GET api/patient/me/appointments/{appointmentId}` | Bearer | APPT-001/002 (APPT-003 .ics door client) | M | 03, portaal/02 | AppointmentDetailService, OrderRepository | PatientAppointmentsApiTest, PatientAppointmentDetailApiTest, ReleaseAcceptance | gebouwd |
| 19 | `POST api/patient/me/appointments/{appointmentId}/requests` | Bearer | APPT-004 afspraakverzoek | S | 19 | AppointmentChangeRequestService | PatientAppointmentRequestsTest | gebouwd |
| 20 | `GET api/patient/me/counters` | Bearer | Huidig portaal: menubadges | M (bestaand) | – | PatientCounterController | PatientCountersTest | gebouwd |
| 21 | `GET api/patient/me/dashboard` | Bearer | DASH-001…005 | M | 16 | PatientCounterController (dashboard) | PatientDashboardTest, ReleaseAcceptance | gebouwd |
| 22 | `GET api/patient/me/details` | Bearer | DATA-001…004 | M/S | 13 | PatientNawController (details) | PatientDetailsTest | gebouwd |
| 23 | `PATCH api/patient/me/details` | Bearer | DATA-001…004 | M/S | 13 | PatientNawController (details) | PatientDetailsTest | gebouwd |
| 24 | `POST api/patient/me/details/correction-requests` | Bearer | DATA-001…004 | M/S | 13 | PatientNawController (details) | PatientDetailsTest | gebouwd |
| 25 | `GET api/patient/me/mandates/{mandateId}/documents` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 26 | `POST api/patient/me/mandates/{mandateId}/documents` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 27 | `GET api/patient/me/mandates/{mandateId}/documents/{documentId}/download` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 28 | `GET api/patient/me/documents` | Bearer | DOC-001/004/005, TRJ-004 (GET); DOC-002/003 upload (POST) | M | 08, 09, 29 | PatientDocumentController, PatientOwnUploadService | PatientDocumentsTest, PatientFinancialDocumentsTest, PatientUploadAndPreferencesTest, ReleaseAcceptance | gebouwd |
| 29 | `POST api/patient/me/documents` | Bearer | DOC-001/004/005, TRJ-004 (GET); DOC-002/003 upload (POST) | M | 08, 09, 29 | PatientDocumentController, PatientOwnUploadService | PatientDocumentsTest, PatientFinancialDocumentsTest, PatientUploadAndPreferencesTest, ReleaseAcceptance | gebouwd |
| 30 | `POST api/patient/me/documents/{documentId}/read` | Bearer | DASH-003 gelezen | M | 08 | PatientDocumentController | PatientDocumentsTest, ReleaseAcceptance | gebouwd |
| 31 | `GET api/patient/me/documents/{documentId}/download` | Bearer | DOC-001 download | M | 05, 08, 29 | PatientDocumentController | PatientDocumentsTest, ReleaseAcceptance | gebouwd |
| 32 | `GET api/patient/me/document-types` | Bearer | DOC-005 filter | S | portaal/01 | DocumentType | PatientDocumentsTest | gebouwd |
| 33 | `GET api/patient/me/mandates/{mandateId}/forms` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 34 | `GET api/patient/me/forms` | Bearer | FORM-001/005 | M | 14 | PatientFormListService | PatientFormsTest | gebouwd |
| 35 | `GET api/patient/me/mandates/{mandateId}/info-cards` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 36 | `GET api/patient/me/mandates/{mandateId}/info-cards/{cardId}` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 37 | `GET api/patient/me/mandates/{mandateId}/info-cards/{cardId}/pdf` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 38 | `POST api/patient/me/mandates/{mandateId}/info-cards/{cardId}/read` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 39 | `GET api/patient/me/info-cards` | Bearer | Infokaarten met versie en leesstatus | M | 28 (#789) | PatientInfoCardService, InfoCardSource | PatientInfoCardsTest | gebouwd |
| 40 | `GET api/patient/me/info-cards/{cardId}` | Bearer | Infokaarten met versie en leesstatus | M | 28 (#789) | PatientInfoCardService, InfoCardSource | PatientInfoCardsTest | gebouwd |
| 41 | `GET api/patient/me/info-cards/{cardId}/pdf` | Bearer | Infokaarten met versie en leesstatus | M | 28 (#789) | PatientInfoCardService, InfoCardSource | PatientInfoCardsTest | gebouwd |
| 42 | `POST api/patient/me/info-cards/{cardId}/read` | Bearer | Infokaarten met versie en leesstatus | M | 28 (#789) | PatientInfoCardService, InfoCardSource | PatientInfoCardsTest | gebouwd |
| 43 | `POST api/patient/me/email-change-requests` | Bearer | Loginadres wijzigen | S | 30 | PatientEmailChangeService | PatientEmailChangeTest | gebouwd |
| 44 | `GET api/patient/me/email-change-requests/current` | Bearer | Loginadres wijzigen | S | 30 | PatientEmailChangeService | PatientEmailChangeTest | gebouwd |
| 45 | `POST api/patient/me/email-change-requests/verify` | Bearer | Loginadres wijzigen | S | 30 | PatientEmailChangeService | PatientEmailChangeTest | gebouwd |
| 46 | `POST api/patient/me/email-change-requests/{requestId}/cancel` | Bearer | Loginadres wijzigen | S | 30 | PatientEmailChangeService | PatientEmailChangeTest | gebouwd |
| 47 | `GET api/patient/me/mandates` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 48 | `POST api/patient/me/mandates/invitations` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 49 | `POST api/patient/me/mandates/invitations/{mandateId}/resend` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 50 | `POST api/patient/me/mandates/invitations/{mandateId}/cancel` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 51 | `GET api/patient/me/mandates/{mandateId}` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 52 | `PATCH api/patient/me/mandates/{mandateId}` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 53 | `POST api/patient/me/mandates/{mandateId}/revoke` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 54 | `POST api/patient/me/mandate-invitations/show` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 55 | `POST api/patient/me/mandate-invitations/accept` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 56 | `POST api/patient/me/mandate-invitations/decline` | Bearer | Machtigingen beheren (PRD-conflict, zie §3) | M* | 23 | PatientMandateService | PatientMandateTest | gebouwd |
| 57 | `GET api/patient/me/mandates/{mandateId}/conversations` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 58 | `POST api/patient/me/mandates/{mandateId}/conversations` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 59 | `GET api/patient/me/mandates/{mandateId}/messages` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 60 | `POST api/patient/me/mandates/{mandateId}/messages` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 61 | `GET api/patient/me/messages` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 62 | `POST api/patient/me/messages` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 63 | `PUT api/patient/me/messages/mark_as_read` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 64 | `POST api/patient/me/messages/read` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 65 | `GET api/patient/me/message-categories` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 66 | `GET api/patient/me/conversations` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 67 | `POST api/patient/me/conversations` | Bearer | MSG-001/002/004/006 | M | 11 | PatientMessageService | PatientConversationsTest, PatientMessagesPortalTest, ReleaseAcceptance | gebouwd |
| 68 | `GET api/patient/me/notifications` | Bearer | NOT-001/002 | M | 12 | PatientNotificationController | PatientNotificationsTest | gebouwd |
| 69 | `POST api/patient/me/notifications/read` | Bearer | NOT-001/002 | M | 12 | PatientNotificationController | PatientNotificationsTest | gebouwd |
| 70 | `POST api/patient/me/notifications/{notificationId}/dismiss` | Bearer | NOT-001/002 | M | 12 | PatientNotificationController | PatientNotificationsTest | gebouwd |
| 71 | `POST api/patient/me/notifications/{notificationId}/read` | Bearer | NOT-001/002 | M | 12 | PatientNotificationController | PatientNotificationsTest | gebouwd |
| 72 | `GET api/patient/me/preferences` | Bearer | NOT-003/004 | S | 21 | PatientPreferenceController | PatientPreferencesTest, PatientPreferencesPerChannelTest | gebouwd |
| 73 | `PUT api/patient/me/preferences` | Bearer | NOT-003/004 | S | 21 | PatientPreferenceController | PatientPreferencesTest, PatientPreferencesPerChannelTest | gebouwd |
| 74 | `GET api/patient/me/mandates/{mandateId}/sales/{saleId}/context` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 75 | `GET api/patient/me/mandates/{mandateId}/sales/{saleId}` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 76 | `GET api/patient/me/mandates/{mandateId}/sales/{saleId}/timeline` | Bearer | Machtiging: gemachtigde binnen scope | M* | 23, 25 | AuthorizePatientMandate + PatientMandateService | PatientMandateTest, ReleaseAcceptance | gebouwd |
| 77 | `GET api/patient/me/sales` | Bearer | TRJ-001/002/003, FIN-002 | M | 01, 02, 17, 18 | PatientSaleService | PatientSalesTest, ReleaseAcceptance | gebouwd |
| 78 | `GET api/patient/me/sales/{saleId}` | Bearer | TRJ-001/002/003, FIN-002 | M | 01, 02, 17, 18 | PatientSaleService | PatientSalesTest, ReleaseAcceptance | gebouwd |
| 79 | `GET api/patient/me/sales/{saleId}/timeline` | Bearer | TRJ-005 tijdlijn | S | 20 | PatientSaleTimelineService | PatientSaleTimelineTest | gebouwd |
| 80 | `GET api/patient/me/sales/{saleId}/context` | Bearer | Dossiercontext: rechten, modules, acties | M | 22 | PatientSaleContextService | PatientSaleContextTest, ReleaseAcceptance | gebouwd |
| 81 | `POST api/share-links/code` | API-key | Ontvanger van een share | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 82 | `POST api/share-links/verify` | API-key | Ontvanger van een share | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 83 | `POST api/share-links/documents` | API-key | Ontvanger van een share | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 84 | `POST api/share-links/documents/{documentId}/view` | API-key | Ontvanger van een share | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 85 | `POST api/share-links/documents/{documentId}/download` | API-key | Ontvanger van een share | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 86 | `GET api/patient/me/shares` | Bearer | Verslag delen met ontvanger | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 87 | `POST api/patient/me/shares` | Bearer | Verslag delen met ontvanger | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 88 | `GET api/patient/me/shares/{shareId}` | Bearer | Verslag delen met ontvanger | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
| 89 | `POST api/patient/me/shares/{shareId}/revoke` | Bearer | Verslag delen met ontvanger | S | 26 | PatientShareService | PatientShareTest, ReleaseAcceptance | gebouwd |
