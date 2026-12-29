# 06 — Wachtwoord alleen in Keycloak

- **Status:** open, klaar om te bouwen (29-12-2026). Niet gebouwd: `Person::getDecryptedPassword()` wordt nog gelezen in `PatientPasswordController` (regel 48) en `PersonKeycloakService` (regels 42 en 183); het CRM bewaart dus nog een terug te ontsleutelen wachtwoord.
  - Gat: `PatientPasswordController:50` controleert `current_password` alleen als er een opgeslagen wachtwoord is. Zonder opgeslagen wachtwoord kan een bearer het wachtwoord wijzigen zonder het huidige te kennen. Dit ticket dicht dat.

## Besluiten (29-12-2026)

1. **`current_password` controleren via Keycloak:** password grant op de client `patient-app` (`KeyCloakClient::PATIENT`, secret `PATIENT_PORTAL_KEYCLOAK_CLIENT_SECRET`) met de gebruikersnaam van de patiënt. Token gekregen = juist, anders 422. Zo doet het portaal het ook (`CrmClient::verifyCurrentPassword()` in `portal-shared`), dus password grant staat op die client al aan. Foute pogingen tellen mee in de bruteforce-detectie van Keycloak; `throttle:patient` blijft.
2. **Medewerkers zetten geen patiëntwachtwoord meer.** Elke plek waar het CRM een wachtwoord op `Person` zet of doorzet naar Keycloak vervalt (o.a. `PersonKeycloakService::update()` bij een gewijzigd `password`). In plaats daarvan: de patiënt een link sturen om zelf een wachtwoord in te stellen (bestaand: `PatientPortalPasswordSetupLinkService`, `SendForgotPasswordMailAction`). Een nieuw account krijgt een gegenereerd tijdelijk wachtwoord dat alleen naar Keycloak gaat, niet naar `Person`.
3. **Migratie maakt `persons.password` leeg**, pas nadat geen code de waarde meer leest. Onomkeerbaar: daarna is geen wachtwoord meer terug te lezen.

Test ook: wachtwoord wijzigen zonder opgeslagen wachtwoord en met een fout `current_password` geeft 422 (Keycloak-client gefaked).

**Trello:** https://trello.com/c/U9cv1QGn
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 05  ·  **Grootte:** M  ·  **Prio:** M  ·  **Bron:** api-voorstel K5, V-P2

Security-ticket. Architecture Mode: raakt Person, User en Keycloak-sync.

## Doel

Het CRM slaat geen (terug te ontsleutelen) patiëntwachtwoord meer op.

## Scope

- `PatientPasswordController` zet het wachtwoord alleen via de Keycloak admin-API; niet meer op `Person` of
  `User`.
- `getDecryptedPassword()` en de opgeslagen versleutelde wachtwoorden uitfaseren. Eerst alle gebruikers
  van deze waarde vinden (grep) en vervangen.
- Migratie die de kolom(men) leegmaakt, pas nadat niets er meer van leest.

## Acceptatie

- Test: wachtwoord wijzigen roept de Keycloak-client aan (fake) en schrijft niets naar de database.
- Geen code leest nog een patiëntwachtwoord terug.
