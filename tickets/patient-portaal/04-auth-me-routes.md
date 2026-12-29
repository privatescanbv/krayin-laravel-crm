# 04 — Auth: `patient/me/*` en Person in de middleware

- **Status:** gebouwd (29-12-2026), klaar voor TESTER. `patient/me/*` en middleware `patient.person` staan; controllers resolven niet meer zelf. Architect-advies rate limit bearer (optie a) verwerkt.

## Besluiten (29-12-2026)

- **V-P1 beantwoord:** het oude portaal (`privateforms`, `portal-shared` `CrmClient`) haalt alle patiëntdata op met het patiënttoken. De API-key gebruikt het alleen voor forgot-password, wachtwoord-reset, 2FA, failed-jobs en de documentdownload.
- **`patient/me/*` accepteert alleen een bearer-token, nooit de API-key.** Scopes per API-key (K3) zijn daardoor niet nodig.
- **CRM-user zonder person: overal 403**, in de nieuwe middleware, voor `me/*` én `{id}/*`.
- **API-key op `patient/{id}/*`:** blijft voorlopig werken, want het oude portaal downloadt documenten met alleen `X-API-KEY` (`CrmService::downloadDocument()`). Daarmee kan de key elk document downloaden. Vervolg, buiten dit ticket: het portaal downloadt met het patiënttoken (`privateforms`), daarna weigert het CRM de API-key op `patient/{id}/*`, behalve op de routes zonder ingelogde patiënt (`forgot-password`, `password/reset`).

**Trello:** https://trello.com/c/VXYr9V4D
**Trello-label:** `NOT_READY`

**Afhankelijk van:** –  ·  **Grootte:** M  ·  **Prio:** M  ·  **Bron:** api-voorstel K1, K2, K3

Architecture Mode: raakt auth en publieke contracten. Eerst bespreken, dan bouwen.

## Doel

Een bearer-caller hoeft zijn Keycloak-id niet meer in de URL te zetten, en controllers krijgen een `Person`
in plaats van zelf te resolven.

## Scope

- Nieuwe middleware (bijv. `patient.person`) die de `Person` op de request zet:
  - bearer → `sub` → `Person` via `KeycloakService::resolvePersonOrUser()`;
  - API-key → `{id}` uit het pad (alleen voor service-to-service).
  - CRM-user zonder person: één gedrag voor alle routes (advies: 403). Nu wisselt het per controller
    (lege lijst, 404, 200 met log).
- Routegroep `patient/me/*` naast `patient/{id}/*`, met dezelfde controllers. De oude routes blijven tot het
  oude portaal weg is.
- Bestaande `Patient*`-controllers: `resolvePersonOrUser()` eruit, `Person` uit de request.
- K3 (API-key mag elk dossier): afhankelijk van V-P1. Óf scopes per API-key (`patient:read` / `patient:write`),
  óf `patient/me/*` alleen voor bearer.

## Acceptatie

- Elke bestaande patiënt-test draait ook tegen `patient/me/*` met een bearer (gemockte Socialite, patroon
  `PatientDocumentsTest`).
- Bearer van patiënt A kan nooit bij data van B, ook niet via `{id}`.
- CRM-user zonder person krijgt overal hetzelfde antwoord.

## Overdracht — DEV → Architect / TESTER (2026-12-29)

- **Oplevering / tickets:** `tickets/patient-portaal/04-auth-me-routes.md`
- **Fase / volgende rol:** gebouwd, Architect-advies (rate limit bearer, optie a) verwerkt; volgende rol TESTER.
- **Waar:** branch `factory/100-patient-portaal-auth-patientme-en-person-in-de-mid`, commit met "patient/me" in het onderwerp.
- **Gedaan:**
  - `routes/api/patient.php`: één routedefinitie, twee keer geregistreerd: `patient/me/*` (`api.patient.me.*`, middleware
    `patient.person`, `patient.throttle`) vóór `patient/{id}/*` (`api.patient.*`, plus `patient.self:id`). `password/reset`
    alleen onder `{id}`. Vier routes zonder naam kregen er een (`messages.index`, `messages.store`, `messages.mark-as-read`,
    `appointments.index`); bestaande namen ongewijzigd.
  - `ResolvePatientPerson` (`patient.person`): bearer → `keycloak_token_sub`, anders `{id}`; geen van beide (API-key op
    `me/*`, of bearer naast API-key op `me/*`) → 401 JSON. CRM-user zonder person 403, onbekend 404
    (`resolvePatientOrFail`). Haalt `{id}` uit de routeparameters zodat controllers op beide routes dezelfde parameters krijgen.
  - Alle `Patient*`-controllers en `PersonActivityController`: `ResolvePatientPerson::person($request)`; alleen
    `resetByToken` zoekt nog zelf op. `{id}/password/reset` geeft nu 403 voor een CRM-user (was 404).
  - `ThrottlePatientRequests` (`patient.throttle`): `throttle:patient` per opgezochte patiënt, ná de authenticatie.
    Een gewone `throttle:patient` zette Laravel (middleware-prioriteit) vóór `api.key`: hij telde op het ongecontroleerde
    `{id}` en kende op `me/*` de patiënt niet.
  - Download-URL's (documenten, bijlagen van berichten) komen uit de Person, altijd via `patient/{id}`: `me/*` en `{id}/*`
    geven dezelfde body.
  - `config/api-http-log.php`: `api.patient.me.sales.show` ook in `redact_input_keys_by_route` (bedragen niet in de log).
  - `RouteServiceProvider` (`throttle:api`, Architect-advies optie a): een verzoek zonder geldige API-key op `api/patient/*`
    met een `Authorization: Bearer`-header krijgt 1000/min per IP in een eigen emmer (`patient-bearer-ip:<ip>`), alleen
    als bescherming van Keycloak; de grens per patiënt (120/min) blijft `patient.throttle`. API-key-tak ongewijzigd
    (1000/min per key); al het andere (zonder authenticatie, bearer op `keycloak/persons` en `clinic/*`) blijft 60/min per IP.
  - Projectkennis in `AGENTS.md` (API Authentication).
- **Niet gedaan / afwijkend van ticket:** zie vraag. Rate-limitsleutel is de opgezochte patiënt (person id) in plaats van
  `keycloak_token_sub`/`{id}` uit de PO-aanname: zelfde emmer per patiënt, maar pas na authenticatie.
- **Aannames:** audit niveau 0 (geen dataverandering, geen inzage-logging buiten impersonation); handleiding verandert niet.
- **Vraag (Architect), beantwoord:** `throttle:api` gaf een bearer 60/min per IP vóór alles; opgelost met optie (a), zie Gedaan.
- **Zo controleer je het:** `vendor/bin/pest tests/Feature/Api/patient` (SQLite); `php artisan route:list --path=api/patient/me`.
- **Bewijs (alle tests SQLite in-memory, lokaal, Pest):**
  1. Bearer-tests ook tegen `me/*` via dataset `patient routes` / `patientUrl()`: ClinicRoleAccess, Documents, Forms,
     Password (2), PreferencesPerChannel (2), Sales (3), SaleTimeline (2), Actions (2), Dashboard; API-key-tests op `{id}`.
     `tests/Feature/Api/patient`: groen. Niet op `me`: PatientPasswordResetTest (bearer+API-key op `{id}/password/reset`; geen `me`-variant).
  2. PatientMeRoutesTest "never lets the bearer of patient A reach the sales of B": groen.
  3. PatientApiClinicRoleAccessTest: bearer op elk `{id}/*` en `me/*` (2 rollen), API-key op elk `{id}/*` plus
     `{id}/password/reset` (geldig resettoken), bearer op `{id}/password/reset`: 403, groen.
  4. "answers 401 JSON to a valid API key on patient/me" (ook met een Person met keycloak id `me`): groen.
  5. "counts a bearer next to an API key as bearer": groen.
  6. "answers 404 for a token subject without a patient or user": groen.
  7. "answers 401 without a token or with an invalid token": groen.
  8. "keeps the document download with only the API key on patient/{id}" (200; ander dossier 404): groen.
  9. "gives the same responses on patient/me as on patient/{id}" voor 10 endpoints (API-key `{id}`, bearer `{id}`, bearer
     `me`); alleen paginatielinks wijzen naar de aangeroepen route. PatientPortalContractTest en fixtures ongewijzigd, groen.
  10. "limits per patient" (API-key: A 429 na 120, B 200), "counts patient/me per patient, in the same bucket" en
      "limits a bearer per patient, not per IP" (bearer A vanaf één IP: 60x `me/*` + 60x `{id}/*`, daarna 429 op beide;
      bearer B vanaf hetzelfde IP 200 op beide): groen. Faalt zonder de limiter-wijziging (gecontroleerd). "keeps 60 per IP
      for a bearer outside api/patient" (`keycloak/persons`, 61e: 429) en "keeps 60 per IP for a call on api/patient without
      authentication" (61e: 429, bearer daarna 200): groen. API-key-tests (WebhookEventApiTest 1000/key, ongeldige key 60/IP): groen.
  11. `rg resolvePatientOrFail|resolvePersonOrUser` in de patiënt-controllers: alleen `resetByToken`.
  12. "caches the routes" en "registers every patient/{id} route under patient/me except the password reset"; handmatig
      `route:cache` geslaagd, `route:list`: 34 `me`-routes, 35 `{id}`-routes.
  13. `tests/Feature/Api/clinic` en `tests/Feature/Keycloak/KeycloakPersonApiTest.php`: groen, behalve
      ClinicSalesLeadsTest "downloads a do…" (faalt ook op de uitgangscommit: HTML-404 geeft lokaal 500 zonder Vite-build).
  14. "writes no token or API key to the log": groen.
  - Regressie: tests/Feature/Api, Patients, PersonActivityController, ActivityPatientMessage, OrderPersonConfirmation
    groen; tests/Unit 291 groen; larastan op gewijzigde bestanden geen fouten. Al bestaand lokaal rood (ook zonder deze
    wijziging): DiagnosisFormForSalesTest (3), SessionControllerKeycloakTest (1), ClinicSalesLeadsTest (1).
- **Risico's:** per IP is zo betrouwbaar als de proxyketen (`TrustProxies` `*`, meest rechtse `X-Forwarded-For`; bestond al);
  zonder doorgestuurd client-IP heeft een portaal ~1000/min voor al zijn patiënten samen (Keycloak-bescherming, ruim voor
  het volume). Vervolgticket: bearer op `clinic/*` (kliniekportaal) zit nog op 60/min per IP. Volgorde `me` vóór `{id}` is nodig; `ResolvePatientPerson::person()` gooit een LogicException op een route
  zonder `patient.person`. Bestaande gaten (niet aangepakt): `ApiKeyAuth.php:45` logt een ongeldige API-key volledig;
  getrackte restbestanden `tests/Feature/Api/patient/*.php-E`.

