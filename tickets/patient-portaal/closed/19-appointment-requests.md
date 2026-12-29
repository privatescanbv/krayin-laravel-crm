# 19 — Afspraakverzoek wijzigen/annuleren

- **Status:** gedaan (29-12-2026). Getest in oplevering #96, gemerged in `development` (3cd619e9e).
  - `POST appointments/{id}/requests` maakt een open taak op de order, idempotent per afspraak; niet meer achter `patient.stub`.
  - Criterium 10: `created_at` volgt de bestaande conventie van `activities` (lokale tijd), op advies van de Architect;
    PO past de eerste helft van criterium 10 aan. Platformbreed naar UTC is een apart ticket (Architecture Mode).

**Trello:** https://trello.com/c/VYUlG5zO
**Trello-label:** `NOT_READY`

**Afhankelijk van:** [portaal/02](../../portaal/02-appointment-detail.md)  ·  **Grootte:** S  ·  **Prio:** S  ·  **Bron:** APPT-004

## Scope

- `POST patient/{id}/appointments/{appointmentId}/requests`: `type=change|cancel`, `reason`, `preference`.
- Maakt een taak-activiteit op de order (werkvoorraad).
- Idempotent per afspraak zolang er een open verzoek is: een tweede verzoek geeft het bestaande terug.

## Acceptatie

- Verzoek op een afspraak van een ander geeft 404.
- Tweede verzoek maakt geen tweede taak.

## Overdracht — DEV → TESTER/Architect (2026-12-29)

- **Oplevering / tickets:** `tickets/patient-portaal/closed/19-appointment-requests.md`.
- **Fase / volgende rol:** gebouwd en getest → TESTER. PO: tekst criterium 10 aanpassen volgens Architect-advies.
- **Waar:** branch `factory/96-patient-portaal`.
- **Gedaan:**
  - `POST api/patient/{id}/appointments/{appointmentId}/requests` (`PatientAppointmentController::storeRequest`) met
    Form Request `PatientAppointmentRequestStoreRequest` en service `PatientPortal\AppointmentChangeRequestService`.
    Afspraak oplossen via `AppointmentDetailService::resolve` (404 bij een ander); sleutel `AppointmentReference::encode`,
    dus boekings-id en legacy `order-{id}` geven dezelfde afspraak.
  - In één transactie: rij-lock op de order, open verzoek zoeken (taak, niet afgerond, `additional.source = patient_portal`
    en `additional.appointment_id`), anders taak aanmaken via `CreateActivityForOrderAction` (afdelingsgroep van de order).
    Die action kreeg `checkDuplicate: false`: de dubbelcheck per order+titel zou een tweede afspraak op dezelfde order
    (bijv. partner) blokkeren. Bestaand open verzoek → 200 met hetzelfde id, type en `created_at`.
  - Taak: titel `Verzoek afspraak wijzigen`/`Verzoek afspraak annuleren`, persoon, tekst `Afspraak: dd-mm-jjjj uu:mm`
    (app-tijdzone Europe/Amsterdam), `Reden:`, `Voorkeur:` (of `geen`); `additional` = source, appointment_id, request_type.
  - Fout bij opslaan → rollback, 500 met "Je verzoek kon niet worden opgeslagen. Probeer het later opnieuw."; in de log
    alleen order-id en exceptieklasse (een query-exceptie bevat anders de reden).
  - `reason` en `preference` in `api-http-log.redact_input_keys`.
  - Activiteitenlijst: commentaar met `additional.source = patient_portal` wordt als platte tekst getoond
    (`activityCommentText`). `activitySummaryText` gebruikt nu een inerte `DOMParser` in plaats van `innerHTML` op een
    element van de pagina: daar werd `<img onerror=…>` uit een commentaar uitgevoerd.
  - Handleiding werkbakken (`docs/manual/werkbakken/chapters/02-de-werkbakken.adoc`) en projectkennis in `AGENTS.md`.
- **Afwijkend van ticket (Architect-besluit):** criterium 10, eerste helft: `created_at` staat in de database in lokale
  tijd (`app.timezone` = Europe/Amsterdam, zoals alle activiteiten). Advies Architect: bestaande conventie aanhouden,
  anders toont en sorteert het CRM deze taak een of twee uur verkeerd (strijdig met criterium 3); de API geeft ISO 8601
  met Amsterdamse offset. Platformbreed naar UTC: apart ticket, ter beslissing door de opdrachtgever.
- **Aannames:** één open verzoek per afspraak ongeacht type (PO); de `additional`-check gebeurt in PHP over de open
  verzoektaken van één order (geen JSON-query: ongeldige JSON in andere rijen breekt MySQL niet).
- **Zo controleer je het:** `php artisan test tests/Feature/Api/patient/PatientAppointmentRequestsTest.php`;
  MySQL: zie kop van `tests/Mysql/PatientAppointmentRequestConcurrencyTest.php`. Handmatig: `POST` met `X-API-KEY` op
  een afspraak-id uit `GET api/patient/{id}/appointments`, daarna `/admin/orders/view/{orderId}` en
  `/admin/operational-dashboard` → Onze openstaande taken.
- **Bewijs:**
  1. 404 ander/onbekend, geen taak: "answers 404 for an appointment of another patient…" (boekings-id, `order-{id}`,
     onzin-id, onbekende patiënt), geslaagd, SQLite. 403 kliniekaccount: `PatientApiClinicRoleAccessTest`, geslaagd, SQLite.
  2. Idempotent: "returns the open request for a second request…" (eerst boekings-id/change, daarna `order-{id}`/cancel
     met andere tekst → 200, exact dezelfde data, 1 taak), geslaagd, SQLite. Gelijktijdig:
     `tests/Mysql/PatientAppointmentRequestConcurrencyTest.php`, 6 rondes × 2 processen (boekings-id en `order-{id}`)
     → telkens 1 taak, beide antwoorden hetzelfde id, één `created`; geslaagd op MySQL 8.0-wegwerpcontainer.
     Zonder de rij-lock faalt dezelfde test (2 taken).
  3. Goed pad: "creates an open task on the order for a change request" (exacte JSON, `created_at`
     `2027-01-12T09:15:00+01:00`, id = lijst-id, titel, persoon, groep Privatescan, tekst) en "titles a cancel request…";
     zichtbaar: "shows the task on the order and in the queue of open tasks" (activiteiten-endpoint van de orderpagina en
     werkbak `our-tasks`), geslaagd, SQLite. De orderpagina zelf niet in de test: lokaal ontbreekt het Vite-manifest
     (bestaande orderpagina-tests falen hier om dezelfde reden); TESTER bevestigt met screenshot.
  4. Na afronden nieuw verzoek → 201 nieuw id: "accepts a new request once the task is done", geslaagd, SQLite.
  5. Validatie: dataset "rejects invalid input on the right field…" (zonder type, `move`, lege reason, 2001 reason,
     2001 preference → 422 alleen dat veld, tekst niet in antwoord, geen taak) en "accepts exactly 2000 characters…",
     geslaagd, SQLite.
  6. Stubs uit → 201: `PatientPortalStubsTest` aangepast (201 + taak in plaats van 501; de oude stub-test is vervangen
     door `PatientAppointmentRequestsTest`), geslaagd, SQLite.
  7. Log: "keeps reason and preference out of the api log and the application log" (`"reason":"[REDACTED]"`,
     `"preference":"[REDACTED]"`, `Testreden-XYZ` nergens in een logregel), geslaagd, SQLite. Meldingen: het antwoord
     bevat de tekst niet (criterium 5-test).
  8. Escaping: "stores markup in the reason as literal text…" (commentaar letterlijk, `additional.source`), geslaagd,
     SQLite. De weergave zelf (Vue-interpolatie via `activityCommentText`) is niet in een browser getest; TESTER.
  9. Transactie: rij-lock bewezen met de MySQL-test; fout: "leaves no task and answers with an error…" (exceptie na
     insert → 500, geen taak, reden niet in de log), geslaagd, SQLite.
  10. Afspraakdatum in Europe/Amsterdam: getest (`Afspraak: 20-01-2027 10:30`), SQLite. `created_at` in de API als
      ISO 8601 met Amsterdamse offset: getest (goed-pad-test), SQLite. Opslag volgens bestaande conventie (lokale
      tijd), op advies van de Architect; niet UTC.
  11. Audit niveau 1: taak met order, persoon, `additional` (source, appointment_id, request_type), `created_by` null
      (geen medewerker; actor = de patiënt via `person_id` + `source`), geen extra system-regel: getest in de goed-pad-test.
  - Regressie: `tests/Feature/Api/patient`, `CreateActivityForOrderActionTest`, `ActivityHierarchyTest`,
    `OurTasksDepartmentFilterTest`, `ApiHttpTrafficLoggingTest`, `FormCallbackTest`: 264 geslaagd; `tests/Unit`: 291 geslaagd.
    Duster en PHPStan schoon op de gewijzigde bestanden.
- **Hercontrole (29-12-2026, na herstart):** `PatientAppointmentRequestsTest` + `PatientPortalStubsTest` 18 geslaagd
  (SQLite); MySQL-gelijktijdigheidstest opnieuw geslaagd op MySQL 8.0-wegwerpcontainer (36 asserties); regressie
  `tests/Feature/Api/patient`, `CreateActivityForOrderActionTest`, `ActivityHierarchyTest`,
  `OurTasksDepartmentFilterTest`, `ApiHttpTrafficLoggingTest`: 269 geslaagd (SQLite).
- **Risico's:** `activitySummaryText` (alle activiteiten) parst nu met `DOMParser`; de tekstuitkomst is gelijk, maar
  even kijken bij e-mail-activiteiten in de lijst. Bestaand, buiten scope: `activities.comment` niet versleuteld;
  `message` van berichten en correctieverzoeken staat nog volledig in de API-log (EXTRA TICKETs van PO).
- **Herstel bevinding Architect (29-12-2026, op 77eeef6):** vrije tekst van de patiënt werd op het taakscherm als
  Vue-template uitgevoerd (`{{ … }}` binnen `#app`). `v-pre` op titel, opmerking en "Extra gegevens" in
  `activities/edit.blade.php` (het scherm waar `admin.activities.view` naartoe stuurt; titel kan een onderwerp uit
  het portaal zijn) en in `activities/view.blade.php`; zelfde soort fout hersteld in de personen- en
  documenttypekeuze van "Document opvragen" (ticket 15, x-template). Tests: `expectTextNotCompiledByVue` (tests/Pest.php),
  `ActivityVueTemplateTextTest`, criterium 8 uitgebreid in `PatientAppointmentRequestsTest` (`{{ 7*7 }}` en
  `_openBlock.constructor(...)` in reden/voorkeur), `SalesLeadDocumentRequestTest`; rood zonder herstel, groen met (SQLite).
  Bestaand, buiten deze oplevering: o.a. persoonsnaam in de personenkaart op het saleschermpje staat zonder `v-pre`
  (voorstel: platformbreed nalopen).
