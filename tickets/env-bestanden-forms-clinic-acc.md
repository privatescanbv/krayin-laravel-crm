# Eigen env-bestanden voor forms en clinic-portal (acc en prod)

- **Status:** deels (2026-11-10). Lokale fix in `krayin-laravel-crm`, branch `development`, nog niet gecommit: `clinic-portal` krijgt in `docker-compose-acc.yml` en `docker-compose-prod.yml` nu ook `KEYCLOAK_REALM_PUBLIC_KEY` uit de CRM-`.env`. De token-login vereist deze sleutel voor RS256-handtekeningcontrole; ontbreekt hij, dan volgt een 401. Nog uitrollen en impersonation op acc echt verifiëren; de oorzaak van de gemelde 401 is daarmee nog niet op de server bevestigd. Gebruiker meldt dat de productie-DB-verbinding van forms weer werkt. Overige open punten hieronder blijven gelden.
- **Status:** deels (2026-11-05). Uitgerold op acc; clinic-portal werkt daar (na het aanmaken van de MySQL-gebruiker, zie Inzichten). Staat in de werkmap van `krayin-laravel-crm` (branch `development`), nog niet gecommit: `docker-compose-acc.yml`, `docker-compose-prod.yml`, `.gitignore`, `.env.example` en `scripts/rotatie_password.sh` zijn gewijzigd.
- **Open op acc:** impersonation naar het patiëntportaal werkte na de uitrol niet. Oorzaak waarschijnlijk ontbrekende variabelen in forms; fix staat in de compose (`KEYCLOAK_REALM_PUBLIC_KEY`) en in `.env.forms.example` (`MAIL_*`, `SPRYNG_*`), maar is nog niet op acc bevestigd. De controle op ontbrekende variabelen voor `clinic-portal` is nog niet gedraaid.
- **Prod:** `docker-compose-prod.yml` is op dezelfde manier omgezet (2026-11-05, nog niet gecommit, niet uitgerold). Verschil: de Sentry-DSN van forms in prod is `…@bugs.mbsoftware.nl/5` (acc: `/2`). `.env.example` is bijgewerkt (`CLINIC_APP_KEY` en `CLINIC_SENTRY_LARAVEL_DSN` weg; `CLINIC_DB_PASSWORD` blijft voor de lokale MySQL-init).
- **Nog te doen:** impersonation, mail en sms op acc bevestigen; ontbrekende variabelen van `clinic-portal` controleren; daarna prod uitrollen volgens onderstaande instructie (inclusief de MySQL-gebruiker en de controle op ontbrekende variabelen).
- **Rotatiescript:** `scripts/rotatie_password.sh` is aangepast (2026-11-05, nog niet gecommit). Alleen met tijdelijke bestanden getest, niet op een server.

## Doel

`forms` en `clinic-portal` laadden de volledige CRM-`.env` (`env_file: .env`) en hadden daarnaast een groot `environment:`-blok. Daardoor kregen ze alle CRM-secrets mee (voor Sentry moest dat zelfs overschreven worden) en was de compose lang. Nu heeft elke service een eigen env-bestand op de server, zoals `keycloak` (`.env.keycloak`) en `ai-agent` (`.env.ai`) al hebben.

## Wat er veranderd is

- `docker-compose-acc.yml`: `env_file` wijst naar `.env.forms` en `.env.clinic`. Het `environment:`-blok is klein en bevat alleen waarden die uit de CRM-`.env` komen of die buiten de container nodig zijn:
  - `KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_SECRET`; bij forms ook `KEYCLOAK_REALM_PUBLIC_KEY`
  - `CRM_API_KEY` (uit `API_KEY_1`), `CRM_API_URL`
  - `APP_URL`, `ASSET_URL` (en `KEYCLOAK_CALLBACK_URL` bij clinic)
  - forms: `API_KEY_1` (uit `FORMS_API_KEY`)
  - `HEALTH_REPORT_TOKEN`
- `.env.forms` en `.env.clinic` bevatten alleen wat de container zelf nodig heeft: `APP_KEY`, `API_KEY` (zelfde waarde als `CLINIC_API_KEY` in de CRM-`.env`, waarmee de CRM clinic-portal aanroept), `DB_*` (incl. `DB_PASSWORD`), `SENTRY_LARAVEL_DSN`, bij forms ook `MAIL_MAILER`, `MAIL_FROM_ADDRESS` en `SPRYNG_*`, en constante instellingen (`APP_DEBUG`, `LOG_LEVEL`, `SESSION_*`, enzovoort).
- `.gitignore`: `.env.forms` en `.env.clinic`.
- Voorbeeldbestanden `.env.forms.example` en `.env.clinic.example` staan bewust niet in git (lokaal uitgesloten via `.git/info/exclude`). Kopieer ze naar de server.

## Afwijkingen en aandachtspunten

- `FORMS_APP_KEY`, `CLINIC_APP_KEY`, `FORMS_DB_PASSWORD` en `CLINIC_DB_PASSWORD` verhuizen van de CRM-`.env` naar de nieuwe bestanden.
- **`scripts/rotatie_password.sh`**: `FORMS_APP_KEY` wordt nu als `APP_KEY` in `.env.forms` gezet (pad via `FORMS_ENV_FILE`, standaard `.env.forms`), met een eigen backup. Het script stopt vóór de backup als dat bestand ontbreekt. De recreate-melding noemt nu ook `clinic-portal`. De DB-wachtwoorden van forms en clinic en `CLINIC_APP_KEY` zaten al niet in de rotatie en nog steeds niet.
- `.docker/mysql/init-forms.sh` (lokale MySQL-init) leest `FORMS_DB_PASSWORD` en `CLINIC_DB_PASSWORD` nog uit de CRM-`.env`; lokaal blijven die daar staan.
- De `:?`-controles op `CLINIC_APP_KEY` en `CLINIC_DB_PASSWORD` vervallen: een ontbrekende waarde merk je pas als de app start. Er blijft geen `:?`-controle over.
- `CRM_API_KEY` staat maar op één plek (`API_KEY_1` in de CRM-`.env`), dus een rotatie daarvan werkt door naar beide services.

## Inzichten (geleerd bij acc)

- **`env_file: .env` leverde stilletjes variabelen die nergens in de compose stonden.** De forms-app las meer uit de CRM-`.env` dan het oude `environment:`-blok noemde. Na de omzetting ontbraken die. Bevonden zich in de CRM-`.env` en werden door forms gelezen:
  - `KEYCLOAK_REALM_PUBLIC_KEY`: forms valideert hiermee het token van de CRM bij impersonation. Zonder werkt impersonation niet. Gedeeld met de CRM, daarom in de compose gezet.
  - `MAIL_MAILER`, `MAIL_FROM_ADDRESS`: zonder `MAIL_MAILER` valt Laravel terug op de `log`-mailer, dus er gaat geen mail uit (2FA e.d.). Zonder fout in de logs.
  - `SPRYNG_API_KEY`, `SPRYNG_ACCOUNT_REFERENCE`, `SPRYNG_ORIGINATOR`: sms.
  - Bewust niet overgenomen: `AWS_*` (`FILESYSTEM_DISK=local`) en `REDIS_*` (cache, queue en sessie staan op database/file). Pas toevoegen als een fout erom vraagt.
- **De MySQL-gebruiker `clinicadmin` en de database `clinic` bestonden niet op acc.** `.docker/mysql/init-forms.sh` draait alleen in de lokale MySQL-container bij een lege database. Acc heeft een native MySQL, dus daar moet je de gebruiker met de hand aanmaken (zie stap 1b). Zonder: `Access denied for user 'clinicadmin'`.
- **`API_KEY` van clinic-portal staat in `.env.clinic`.** De compose dwingt hem niet meer af. De CRM leest zijn eigen `CLINIC_API_KEY` uit de `.env`; beide waarden moeten gelijk blijven, anders faalt de forgot-password-aanroep zonder foutmelding bij `compose up`.
- **Start nooit met `docker compose down` en let op de map.** Compose leest de `.env` uit de map waar je het commando draait. Gebruik `-f docker-compose-<omgeving>.yml` en `up -d forms clinic-portal`. Een kale `down` stopt de hele stack en geeft ook foutmeldingen over variabelen die uit een andere `.env` komen.
- **Voorbeeldbestanden zijn voorbeelden.** `.env.*.example` bevat alleen placeholders. Een echt wachtwoord er per ongeluk in laten staan is een risico.

## Uitrolinstructie (acc-server; prod identiek, met `docker-compose-prod.yml`)

1. **Bestanden klaarzetten.** Zet de nieuwe `docker-compose-acc.yml` en de twee example-bestanden in de map met de compose en de `.env`.
   ```
   cp .env.forms.example .env.forms
   cp .env.clinic.example .env.clinic
   ```
1b. **MySQL-gebruiker en database (alleen als ze nog niet bestaan).** Controleer met `SELECT user,host FROM mysql.user WHERE user IN ('formadmin','clinicadmin');`. Ontbreekt `clinicadmin`, draai dan in phpMyAdmin (tabblad SQL) of via `sudo mysql`, met het wachtwoord uit `.env.clinic`:
   ```sql
   CREATE DATABASE IF NOT EXISTS `clinic` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER IF NOT EXISTS 'clinicadmin'@'%' IDENTIFIED BY 'WACHTWOORD';
   ALTER USER 'clinicadmin'@'%' IDENTIFIED BY 'WACHTWOORD';
   GRANT ALL PRIVILEGES ON `clinic`.* TO 'clinicadmin'@'%';
   FLUSH PRIVILEGES;
   ```
   Daarna, na de uitrol: `docker exec clinic-portal php artisan migrate --force`.
2. **Waarden overnemen.** Toon de huidige waarden:
   ```
   grep -E '^(FORMS_APP_KEY|FORMS_DB_PASSWORD|CLINIC_APP_KEY|CLINIC_DB_PASSWORD|CLINIC_SENTRY_LARAVEL_DSN)=' .env
   ```
   Vul daarmee de placeholders in:
   - `.env.forms`: `APP_KEY`, `DB_PASSWORD`, `SENTRY_LARAVEL_DSN` (acc `/2`, prod `/5`), `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `SPRYNG_API_KEY`, `SPRYNG_ACCOUNT_REFERENCE`, `SPRYNG_ORIGINATOR` (laatste vijf uit de CRM-`.env`)
   - `.env.clinic`: `APP_KEY`, `DB_PASSWORD`, `API_KEY` (= `CLINIC_API_KEY` uit de CRM-`.env`), `SENTRY_LARAVEL_DSN` (leeg laten als er geen DSN is)

   Heeft een waarde een `$` of `#`, zet die dan tussen enkele quotes.
3. **Beveiligen.**
   ```
   chmod 600 .env.forms .env.clinic
   ```
4. **Controleren.**
   ```
   docker compose -f docker-compose-acc.yml config -q
   ```
   Geen uitvoer is goed. Een melding over een ontbrekend env-bestand wijst op een gemiste stap.
5. **Uitrollen.**
   ```
   docker compose -f docker-compose-acc.yml up -d forms clinic-portal
   ```
6. **Verifiëren.**
   - `docker compose -f docker-compose-acc.yml ps`: beide `healthy`.
   - `docker exec forms env | grep DB_DATABASE` geeft `forms`; `docker exec clinic-portal env | grep DB_DATABASE` geeft `clinic`.
   - Inloggen op patient. en clinic.; bij clinic ook de forgot-password-mail testen.
   - `docker exec clinic-portal env | grep -c APP_KEY` mag niet de CRM-key opleveren (de containers krijgen de CRM-`.env` niet meer).
   - **Ontbrekende variabelen.** Per service (`forms`, `clinic-portal`):
     ```
     docker exec <service> sh -c "grep -rhoE \"env\('[A-Z0-9_]+'\" config app 2>/dev/null | sed -E \"s/env\('//; s/'//\" | sort -u" > /tmp/used.txt
     docker exec <service> env | cut -d= -f1 | sort -u > /tmp/set.txt
     comm -23 /tmp/used.txt /tmp/set.txt > /tmp/missing.txt
     cut -d= -f1 .env | sort -u | comm -12 - /tmp/missing.txt
     ```
     De laatste regel toont variabelen die de app leest, nu niet krijgt, en die wél in de CRM-`.env` staan. Beoordeel ze (zie Inzichten) en zet ze in het env-bestand of de compose.
   - Test impersonation vanuit de CRM naar het patiëntportaal, en dat 2FA-mail en -sms aankomen.
7. **Opruimen.** Pas als stap 6 goed is: maak een kopie van de CRM-`.env` en haal daarna `FORMS_APP_KEY`, `FORMS_DB_PASSWORD`, `CLINIC_APP_KEY`, `CLINIC_DB_PASSWORD` en `CLINIC_SENTRY_LARAVEL_DSN` eruit.

## Terugdraaien

Zet de oude `docker-compose-acc.yml` terug en draai `docker compose -f docker-compose-acc.yml up -d forms clinic-portal`. Dit werkt zolang de oude waarden nog in de CRM-`.env` staan (daarom is opruimen de laatste stap).
