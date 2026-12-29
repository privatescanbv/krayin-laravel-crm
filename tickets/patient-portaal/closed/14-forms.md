# 14 — Formulieren per sale

- **Status:** gedaan (29-12-2026). Getest in oplevering #96, gemerged in `development` (3cd619e9e).
  - `GET patient/{id}/forms` leest uit het CRM (`PatientFormListService`), zonder Forms-aanroep. `patient.stub` is eraf op de drie routes.
  - `PUT api/forms/{id}/status` loopt via dezelfde ingang als de webhook en de uurlijkse sync (`FormStatusReceiver`); een voltooid formulier gaat niet meer terug naar een eerdere stap.
  - `POST api/forms/{id}/alerts` maakt een taak op de sale (anders de lead), idempotent via de unieke kolom `activities.idempotency_key`.

**Trello:** https://trello.com/c/BV59ul2C
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 02  ·  **Grootte:** M  ·  **Prio:** M  ·  **Bron:** FORM-001, 004, 005, 006

De formulieren zelf leven in Forms. Dit ticket is alleen de CRM-kant.

## Scope

- `GET patient/{id}/forms?status=open|submitted&sale_id=`: toewijzing, status, deadline, geschatte duur,
  `sale: {id, label}`, open-url naar Forms. Bron: Anamnesis/GVL + `FormService`.
- `FormService::getOpenForms()` telt nu alleen per persoon. Nagaan of Forms een filter per sale kan geven;
  anders de koppeling sale ↔ formulier in het CRM bepalen (Anamnesis heeft `sales_id`).
- FORM-004: `PUT api/forms/{id}/status` (API-key, Forms → CRM) zet `submitted` + versie; daarna in het CRM
  alleen-lezen. Eerst nagaan of `leads/{id}/forms` dit al dekt.
- FORM-006: `POST api/forms/{id}/alerts` (API-key, Forms → CRM) maakt een taak met hoge prioriteit op de sale,
  idempotent op `alert_key`.

## Acceptatie

- Lijst per sale toont alleen formulieren van die sale.
- Alert met dezelfde `alert_key` maakt geen tweede taak.

## Overdracht — DEV → TESTER (2026-12-29)

- **Waar:** repo krayin-laravel-crm, branch `factory/96-patient-portaal`.
- **Gedaan:**
  - Lijst: alle niet-ingetrokken formulieren van de patiënt met een Forms-id en een type uit `FormType::patientPortalValues()` (rijen zonder type tellen als GVL, net als in de sync). Eén item per Forms-id, ook als het formulier op meer niveaus hangt. Sale: de sale van de anamnese of van de order van de anamnese. Een formulier op de lead hoort bij elke sale van die lead; zonder filter staat de sale er alleen als de lead precies één sale van de patiënt heeft. Volgorde: eerst nog in te vullen formulieren, dan de rest, nieuwste eerst. `deadline_at` en `submitted_at` in `app.timezone` (Europe/Amsterdam), `estimated_minutes` null.
  - Status: `FormStatusReceiver` vergrendelt de formulierrijen, zodat webhook, callback en sync de controletaak en de logboekregel "afgerond" maar één keer maken. `GvlFormService::updateStatus` slaat een voltooid formulier over bij een melding van een eerdere stap.
  - Alert: taak `Formuliermelding <type> controleren` met een vaste tekst, `schedule_to` = nu, groep van de afdeling, `additional` = `source: forms-alert`, `form_id`, `form_url`, `gvl_form_type`, `actor: {type: api-client, name: forms}`. Opslag: alleen een HMAC van formulier + alert_key in `idempotency_key`. Titel, bericht en sleutel worden niet opgeslagen of gelogd.
  - api_http-log: per route extra te maskeren velden (`redact_input_keys_by_route`; voor alerts: `alert_key`, `title`, `message`, ook in de response). Een form-encoded body wordt nu gemaskeerd gelogd in plaats van als ruwe tekst.
- **Audit:** statuswijziging niveau 2 via het bestaande logboek (`GvlAuditLogger`, actor `api`/`webhook`/`console`); alert-taak niveau 1, de taak zelf is het record, herkomst in `additional`. Geen nieuw mechanisme.
- **Zo controleer je het:** `php artisan test --compact tests/Feature/Api/patient/PatientFormsTest.php tests/Feature/Api/FormCallbackTest.php`. Handmatig: `GET /api/patient/{keycloakId}/forms?sale_id=…`, `PUT /api/forms/{formId}/status {"status":"submitted","version":1}`, `POST /api/forms/{formId}/alerts {"alert_key":"…","title":"…"}`, allemaal met `X-API-KEY`.
- **Bewijs per criterium (SQLite in het geheugen, tenzij anders vermeld):**
  1. Filter per sale: getest (`PatientFormsTest` "shows per sale only…", "on the lead without a sale…"), geslaagd.
  2. Idempotente alert: getest (`FormCallbackTest` "creates one task per alert key…": 201, dan 200 met hetzelfde task_id, andere sleutel geeft een tweede taak), geslaagd. MySQL 8 (wegwerpcontainer, `php artisan serve` met 10 workers): 10 parallelle verzoeken met dezelfde sleutel gaven één 201 en negen 200 met hetzelfde task_id, en precies één taak.
  3. Itemformaat: getest ("lists the own forms in the portal format…", met 2027-01-05 22:59 UTC → `2027-01-05T23:59:00+01:00`) en paginering ("filters on status and paginates"), geslaagd.
  4. Alleen eigen formulieren en het statusfilter: getest (ingetrokken, herniapoli, zonder Forms-id en van een andere patiënt komen niet in de lijst; `status=open`/`submitted`), geslaagd.
  5. 403/404/422: getest (token van een andere patiënt 403, onbekende patiënt 404, `sale_id=abc` en `status=x` 422; kliniekaccount 403 in `PatientApiClinicRoleAccessTest`), geslaagd.
  6. Geen 501 zonder stubs: getest (`PatientPortalStubsTest` aangepast, "answers without stubs enabled"), geslaagd.
  7. PUT status: getest ("marks a form submitted like the webhook…": completed + completed_at, één controletaak en één logboekregel, ook na de webhook en een herhaalde callback; 404 en 422), geslaagd. MySQL: 5 callbacks en 5 webhooks parallel gaven één controletaak en één regel "afgerond".
  8. Niet terugzetten: getest (step2 via PUT 422, via de webhook en via `forms:sync-anamnesis-status` laat status en completed_at staan), geslaagd. Valt om als de guard eruit gaat (gecontroleerd).
  9. 401 zonder API-key, ook met Bearer-token, met de volledige middleware: getest, geslaagd.
  10. Taak op sale/lead, type, tijd, groep en additional: getest (sale via order en lead zonder sale), geslaagd.
  11. 404 zonder taak, lege velden en maximale lengtes: getest (255/2000 geaccepteerd, 256/2001 geven 422 bij het juiste veld), geslaagd.
  12. Niet leesbaar in activities en logs: getest (JSON- en form-encoded verzoek; api_http met `[REDACTED]`, geen tekst in een logregel), geslaagd. Op MySQL bevat de api_http-log ook `[REDACTED]`. Valt om zonder de routeconfiguratie (gecontroleerd).
  13. System activity en actor: getest (regel "afgerond" op de order met actor `api`, taak met `source` en `actor`), geslaagd.
- **Migratie:** `2026_12_29_100000_add_idempotency_key_to_activities_table` gedraaid, teruggedraaid en opnieuw gedraaid op MySQL 8 (schema-dump + openstaande migraties). Nullable kolom + unieke index op `activities`: online DDL op MySQL 8, maar op een grote tabel duurt de index-opbouw even.
- **Regressie:** 241 tests geslaagd (patiënt-API, webhook, sync, api_http-log, GVL-audit en resolver). Acht tests in `tests/Feature/Anamnesis` (beheerschermen geven lokaal een 500) falen ook al op de basiscommit; niet door deze wijziging.
- **Aannames (uit de PO-stap, niet bevestigd):** status loopt hoogstens een uur achter; `version` gecontroleerd, niet opgeslagen; hoge prioriteit = `schedule_to` nu; diagnoseformulieren en oudere voltooide formulieren zijn zichtbaar voor de patiënt; type-label diagnose "Diagnosevragenlijst" en status-label in_progress "Bezig" zijn door DEV gekozen.
- **Risico's / bekende grenzen:**
  - Een alert-taak die een medewerker verwijdert, neemt de sleutel mee: dezelfde alert maakt dan opnieuw een taak.
  - Na rotatie van `APP_KEY` verandert de HMAC: een herhaalde alert van vóór de rotatie maakt een tweede taak.
  - Een webhook "completed" met een niet-bestaande `person_id` gaf eerst de status door en dan 404; nu 404 zonder statuswijziging (`person_id` wordt al gevalideerd met `exists`, dus alleen bij een race).
  - Statusverwerking en controletaak staan nu in één transactie: faalt het aanmaken van de taak, dan wordt ook de status niet opgeslagen en probeert Forms het opnieuw.
- **Bestaand, apart oppakken:** `FormService.php` logt formulierantwoorden (zie PO-stap); `ApiKeyAuth` logt bij een ongeldige sleutel de volledige aangeboden sleutel (`provided_api_key`); `completed_at` wordt (zoals bestaand) in lokale tijd opgeslagen, niet in UTC.
- **Volgende:** Forms moet de nieuwe aanroepen doen (de webhook blijft werken). Tickets 15 en 16 bouwen hierop.

