# 21 — Voorkeuren per kanaal en reminder-stop

- **Status:** gedaan (2026-12-29). Gebouwd en getest in oplevering 99 (teamwerk), gemerged in `development`.
  - Voorkeuren per kanaal (`email`, `sms`, `push`) in `PersonPreferenceKey`; e-mail aan, sms uit, push uit (besluit 17-12).
  - NOT-004 alleen als regressietest: er bestaat nog geen reminder-job (extra ticket, zie hieronder).

**Trello:** https://trello.com/c/BiTHnTQc
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 15  ·  **Grootte:** S  ·  **Prio:** S  ·  **Bron:** NOT-003, NOT-004

## Scope

- `PersonPreferenceKey` uitbreiden per kanaal (`email`, `sms`, `push`); `GET/PUT patient/{id}/preferences`
  geeft ze terug met de bestaande defaults en `is_system_managed`.
- NOT-004: de reminder-job vraagt vóór elke verzending de actiestatus op (ticket 15) en stuurt niets voor een
  afgeronde actie.

## Acceptatie

- Reminder voor een afgeronde actie wordt niet verstuurd (test met `Notification::fake()`).

### Scope na PO-besluit (29-12-2026)

NOT-003 vastleggen met tests; NOT-004 als regressietest. Een echte reminder-job is een extra ticket: die vraagt per
actie vóór verzending de status op via `PatientDocumentRequestService::isOpenForPerson` en volgt de kanaalvoorkeuren;
de opdrachtgever kiest moment, frequentie, kanaal en tekst. Sms- en pushverzending buiten scope.

1. GET preferences zonder opgeslagen voorkeuren: e-mail true, sms false, push false, alle drie `is_system_managed` false, `language` en `onboarding_completed_at` aanwezig.
2. PUT `sms_notifications_enabled` true: 200 en sms true; e-mail en push gelijk, ook bij een volgende GET.
3. PUT `push_notifications_enabled` 'ja': 422 met de fout bij `preferences.push_notifications_enabled`, niets opgeslagen.
4. Andere patiënt: GET en PUT 403/404, diens voorkeuren gelijk; kliniekportaal-account 403.
5. E-mail uit + ongelezen melding: `patient:send-notification-email` verstuurt geen mail.
6. NOT-004: documentverzoek afgerond door upload met `request_id` staat niet in GET actions; het commando verstuurt niets (`Mail::fake` en `Notification::fake`).
7. Geen nieuwe logregel met persoonsgegevens of vrije tekst.

## Overdracht — DEV → TESTER (2026-12-29)

- **Oplevering / tickets:** `tickets/patient-portaal/21-preferences-reminders.md`
- **Fase / volgende rol:** test, TESTER
- **Waar:** krayin-laravel-crm, branch `factory/99-patient-portaal`
- **Gedaan:** alleen tests, geen productiecode gewijzigd (gedrag bestond al). Nieuw:
  `tests/Feature/Api/patient/PatientPreferencesPerChannelTest.php` (9 tests, één per criterium plus 404-pad).
- **Niet gedaan / afwijkend van ticket:** geen reminder-job (PO-besluit: extra ticket). Geen handleiding nodig.
- **Aannames:** audit blijft niveau 1 (`HasAuditTrail` op `PersonPreference`), geen nieuw veld; niveau 2 in het
  logboek van de persoon is een aanbeveling voor later.
- **Zo controleer je het:** `php artisan test tests/Feature/Api/patient/PatientPreferencesPerChannelTest.php`
- **Bewijs (alle SQLite in memory, `vendor/bin/pest`, groen):**
  1. `returns the channel defaults without stored preferences, with language and onboarding`
  2. `turns sms on and leaves e-mail and push unchanged, also on the next GET` (controleert ook dat alleen sms is opgeslagen)
  3. `rejects a non-boolean push value on that field and stores nothing` (`assertOnlyJsonValidationErrors`, ook met een geldige sms-waarde in hetzelfde verzoek)
  4. `does not let a patient read or change the preferences of another patient` (Bearer van patiënt A op id van B: 403, voorkeuren B gelijk), `returns 404 for an unknown patient id and stores nothing`, `forbids a clinic-portal account on GET and PUT preferences` (403)
  5. `sends no notification e-mail when the patient turned e-mail off, even with an unread notification due` (`Mail::fake`, geen mail, `last_notified_by_email_at` blijft leeg)
  6. `NOT-004: a document request answered by an upload is not an open action and triggers no mail or notification` (vóór upload 1 actie, erna 0; `isOpenForPerson` false; commando: niets via Mail of Notification)
  7. `adds no log line of its own and logs no personal data when reading or changing preferences` (alleen de bestaande `api_http`-regel per request; naam en e-mail van de patiënt staan er niet in)
  - Regressie: 53 tests in PatientPreferencesTest, PatientUploadAndPreferencesTest, PatientActionsTest, PatientApiClinicRoleAccessTest, SendPatientPortalNotificationEmailsCommandTest, PatientPortalDigestEmailTest groen; smoke `tests/Feature/Api/patient`: 299 groen.
- **Risico's:**
  - De bestaande `api_http`-trafficlog logt de request-body; een ongeldige waarde in een boolean-veld (bv. 'ja') komt daar letterlijk in. Het endpoint heeft geen vrije-tekstveld, dus geen persoonsgegevens; wel goed om te weten.
  - Bestaand gedrag: bij e-mail uit en een al geplande verzamelmail laat `SendPatientPortalEmailJob` `patient_portal_notify_scheduled_at` staan, dus het commando dispatcht de job bij elke run opnieuw (er gaat geen mail uit). Niet in scope; kandidaat voor een los ticket.
