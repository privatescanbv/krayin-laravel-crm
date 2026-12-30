# CLAUDE.md

This file provides guidance to Claude Code when working with this repository.

---

# Project Overview

Krayin CRM is a Laravel-based CRM built on a modular architecture using Konekt Concord.
Frontend uses Vue 3, Tailwind CSS and Vite.
This codebase contains PrivateScan-specific customizations.

---

# Development Commands

## Docker Development (Preferred)

```bash
docker-compose up -d
docker-compose exec crm php artisan migrate

# Frontend build (Admin is de enige frontend build)
./build.sh              # production build
./build.sh local        # alleen npm install, geen build

# Of direct:
cd packages/Webkul/Admin && npm install && npm run build
cd packages/Webkul/Admin && npm run dev    # Watch mode
```

### Laravel Sail (Alternative)
```bash
vendor/bin/sail up -d
vendor/bin/sail artisan migrate
vendor/bin/sail artisan test
```

### Testing
```bash
# All tests (Pest framework)
sail artisan test

# Single test file
sail artisan test tests/Feature/ExampleTest.php

# Filter by test name
sail artisan test --filter=testName
```

Tests use SQLite in-memory database. See `tests/Pest.php` for helper functions like `getDefaultAdmin()`, `actingAsSanctumAuthenticatedAdmin()`, and `makeUser()`.

`tests/Mysql/` valt buiten de Unit/Feature-suites: die tests hebben echt MySQL-gedrag nodig
(rijlocks, meerdere gelijktijdige verbindingen) en draaien in CI in een eigen stap. Lokaal:

```bash
MYSQL_TEST_HOST=127.0.0.1 MYSQL_TEST_PORT=3306 MYSQL_TEST_DATABASE=crm_test \
  MYSQL_TEST_USERNAME=root MYSQL_TEST_PASSWORD=... vendor/bin/pest tests/Mysql
```

De database wordt bij elke run met `migrate:fresh` leeggegooid, dus de naam moet op `_test`
eindigen; zonder die variabelen slaan deze tests zichzelf over. Het laden van de schemadump
vereist de `mysql`-client op de PATH.

`packages/Webkul/Admin/tests/js/` bevat Playwright-componenttests die de Vue-component rechtstreeks
uit zijn blade-bestand in een kale pagina monteren: geen Laravel-server, geen database. Ze draaien
in CI in een eigen stap en lokaal met:

```bash
cd packages/Webkul/Admin && npx playwright install chromium && npm test
```

### Code Formatting
```bash
# Use Duster (wraps Pint) - always use Duster, not Pint directly
vendor/bin/duster fix --dirty
```

### Static Analysis
```bash
vendor/bin/larastan analyse
```

## Architecture

### Modular Package System
Core functionality is organized as independent packages in `packages/Webkul/`:

- **Core** - Base utilities and shared functionality
- **Lead** - Lead management, pipeline stages
- **Contact** - Person/organization contacts
- **Activity** - Task tracking, communications
- **Email** - IMAP email sync, Microsoft Graph integration
- **Admin** - Admin panel (Vue 3 + Tailwind CSS, separate Vite build)
- **Attribute** - Custom attributes system
- **DataGrid** - Data grid rendering engine
- **DataTransfer** - Import/export functionality
- **Product** - Product catalog
- **Tag** - Tagging system
- **User** - User management
- **WebForm** - Public form builder
- **Automation** - Workflow automation

Each package contains Controllers, Models, Routes, Migrations, and Config in its `src/` directory.

### Frontend Architecture
Admin UI is volledig Vue 3: `createApp` mount over de hele pagina (`#app`). Interactie bouw je als
Vue-component: `<script type="text/x-template" id="v-...-template">` + `app.component('v-...')` binnen
`@pushOnce('scripts')`. Geen plain JS/Blade-interactie of Alpine binnen `#app`.

Er is **één** Vite build: `packages/Webkul/Admin/vite.config.js` (port 5174).
Output gaat naar `public/admin/build/`.

De root heeft geen `package.json` en geen Vite config — die zijn verwijderd omdat
er niets naar bouwde (`config/krayin-vite.php` heeft alleen de `admin` viter actief,
en geen enkele blade gebruikt `@vite`). `./build.sh` bouwt alleen de Admin package.

`resources/css/email-templates.css` wordt níét gebouwd; die wordt direct van disk
gelezen via `resource_path()` in `EmailTemplateRenderingService`.

### Design: schermformaten
In deze CRM-applicatie is mobiel niet belangrijk: ontwerp en controleer alleen voor **tablet en desktop**.
Dit geldt niet voor de portalen (patiënt- en kliniekportaal).

### Key Patterns
- Repository pattern for data access (`app/Repositories/`)
- Form Request classes for validation (not inline controller validation)
- Eloquent API Resources for API responses
- Eager loading required to prevent N+1 queries
- Use `config()` helper, never `env()` directly in application code

## Laravel Specifics

- Middleware registered in `app/Http/Kernel.php`
- Exception handling in `app/Exceptions/Handler.php`
- Model casts use `protected $casts = []` property (not `casts()` method)

## Testing Requirements

- All changes must be tested with Pest
- Use factories when creating models in tests
- Tests should cover happy paths, failure paths, and edge cases
- Run minimal tests with `--filter` before running full suite

## API Authentication

- API keys via `X-API-KEY` header
- Keycloak OAuth2/SSO support
- Laravel Sanctum for token authentication

## Local Development URLs

- CRM: `crm.local.privatescan.nl`
- SSO: `sso.local.privatescan.nl`
- Admin: `https://crm.local.privatescan.nl/admin/login` (admin@example.com / admin123)

## Key Configuration Files

- `config/concord.php` - Package registration
- `phpunit.xml` - Test configuration (SQLite in-memory)
- `.env` - Environment variables (copy from `.env.example`)

## Domeinrequirements

Houd hier bij elke wijziging rekening mee.

### Actief formulier (GVL / Narcose)

Per order, per patiënt en per formuliertype (GVL, Narcose) is altijd precies **1 formulier actief**.

1. Heeft de order een eigen anamnese, dan tellen alleen de formulieren daarvan. Anders die van de sales en de lead. Formulieren van andere orders tellen nooit.
2. Het actieve formulier is het **laatst ingevulde**: de form status telt dus mee. Een voltooid formulier gaat voor, en daarvan het meest recent voltooide. Is er geen voltooid formulier, dan het meest recent aangemaakte. Een nieuwer, nog niet voltooid formulier verdringt een voltooid formulier dus niet.
3. Overige formulieren blijven zichtbaar onder "Oudere formulieren" en worden niet naar de kliniek gestuurd. Een ingetrokken formulier (`withdrawn_at`, knop "Intrekken" bij een (deels) ingevuld formulier) is nooit actief: de antwoorden blijven bewaard, maar het telt niet mee en blokkeert geen nieuw formulier. Een leeg formulier wordt verwijderd (ook uit de Forms-app).
4. Bij het verzenden naar de kliniek (AFB-mail, kliniekgids) telt de form status: alleen een actief formulier met status voltooid gaat mee. Nieuw of deels ingevuld (stap 1-3) gaat niet mee. Diagnoseformulieren gaan niet mee.
5. Orderscherm, AFB-verzendscherm, AFB-mail en kliniekgids gebruiken dezelfde regel. Die staat op één plek in de code: `AnamnesisGvlFormResolver` (`activeFormsForOrder`, `completedFormsForOrder`). Nieuwe schermen of mails gebruiken die ook en kiezen niet zelf.

### Ouderdom van anamnese en vragenlijsten

Eén instelling voor beide: `config('anamnesis.max_age_months')`, standaard 6. Oudere gegevens geven alleen een waarschuwing, geen blokkade; de medewerker beslist of ze nog bruikbaar zijn. De regel staat in `App\Services\Anamnesis\AnamnesisAge`.

### Patiëntenportaal: dossier en effectieve toegang

Een dossier is een sale (`SalesLead`); er is geen aparte dossieradministratie en geen `dossiers`-route. De context van één dossier komt uit `GET patient/{me|id}/sales/{saleId}/context`. Effectieve toegang van een actor tot een sale (relatie, scopes, modules, acties) staat op één plek: `PatientSaleContextService` met `PatientSaleAccess`. Een aangezette feature (`config('patient_portal.features')`) is geen recht; nieuwe toegangsvormen (bijv. gemachtigde) komen daar bij, niet in losse endpoints.

### Patiëntenportaal: machtigingen

Vier begrippen, niet door elkaar gebruiken: een **uitnodiging** is de fase vóór acceptatie van een **machtiging** (`PatientMandate`: één ontvanger, één sale, beperkte rechten, einddatum); **toestemming** gaat over gegevensuitwisseling en geeft geen portaaltoegang; **delen** gaat over losse documenten. Regels staan in `PatientMandateService`. Een gemachtigde komt alleen binnen via de routegroep `patient/me/mandates/{mandateId}/…` met middleware `patient.mandate` (`AuthorizePatientMandate`), die per aanroep de machtiging, sale en rechten controleert. Een nieuwe patiëntroute is dus dicht voor gemachtigden tot hij daar bewust bij komt; zoekt die route iets op een ander id dan de sale, beperk dan ook die query tot de sale van de machtiging. Een adresboekcontact geeft nooit toegang. Documenten van het type "Financieel" (facturen, orderbevestigingen) vragen voor een gemachtigde zowel `documents` als `financial` (`PatientSaleAccess::allowsFinancialDocuments()`): zonder ontbreken ze in lijst, aantallen en bijlagen en geeft een directe download 403 (`denied`). Facturen en offertes hebben geen eigen routes: een offerte is de order, een factuur een gepubliceerde Financieel-pdf op de order (`GET documents?sale_id&type`). Inkoopfacturen (`inkoop_invoices.activity_id`) zijn nooit zichtbaar voor patiënten (`Activity::scopeVisibleInPatientPortal()`).

### Patiëntenportaal: delen (shares)

Een **share** geeft een zelfgekozen ontvanger zonder account alleen bekijken/downloaden van losse gepubliceerde documenten; geen dossiertoegang. Regels staan in `PatientShareService`; wat deelbaar is staat op één plek (`shareableFiles()`): gepubliceerd aan de patiënt, zichtbaar in het portaal en van een type in de allowlist `config('patient_portal.shares.document_types')` (nu alleen `report`, default deny). Nieuwe types alleen via die config na een productbesluit, geen tweede deellogica. De ontvanger komt binnen via `share-links/*` (alleen API-key, link-token + eenmalige code, alles in de POST-body, alleen gehasht opgeslagen); elke aanroep controleert share, publicatie, type en acties opnieuw. Inzage door de ontvanger is afgeschermde audit `share_access` (altijd vastgelegd, zoals `mandate_access`, via `PatientShareService::recordAccess()`).

### Infokaarten

Een infokaart (`InfoCard`) is een vaste identiteit met naam, template (Privatescan of Herniapoli) en koppelingen aan producten en productgroepen; inhoud, status en versies staan per taal in `InfoCardVariant` (concept) en `InfoCardVersion` (gepubliceerd, nooit te wijzigen). Een kaart telt mee zodra minstens één taal gepubliceerd is; concepten gaan nooit naar een order of patiënt. De keuze per order staat op één plek: `InfoCardSelector` (product, dan productgroep en steeds de bovenliggende groep, stop op het eerste niveau met een gepubliceerde kaart). Een order bewaart alleen de relatie (`order_info_cards`), nooit een versie of taal; automatisch koppelen gebeurt één keer per order bij `OrderMarkedAsSent`. Patiëntportaal-API, leesregistratie en wijzigingsindicatie (#789) gebruiken `InfoCardSource` (laatste publicatie per taal, historie, HTML en pdf) en kiezen niet zelf. De portaalroutes (`info-cards?sale_id`, detail, pdf, `POST …/read`; gemachtigden met scope dossier, lezen ook met act) lopen via `PatientInfoCardService`: alle orders van de sale, taalterugval nl, en, de, geen cache. Leesregistraties (`info_card_reads`, alleen toevoegen) verwijzen naar de vaste versie en de sale, nooit naar `order_info_cards`; leesstatus `unread`/`read`/`updated` per patiënt, sale en taal, alleen een relevante publicatie maakt `updated`. De link naar de algemene voorwaarden staat in één config-sleutel: `config('info_cards.terms_url')` (`GeneralTermsLink`).

### Audit en logboek

Wie wat wanneer wijzigde, staat in het logboek: activities met `type = system` (Activiteiten → Wijzigingslogboek).

1. Nieuwe audit-behoefte gaat altijd hierin. Gebruik `LogsActivity` op het model of `ActivityRepository::createSystem()` voor acties die geen modelwijziging zijn (sjabloon: `App\Services\Anamnesis\GvlAuditLogger`). Bouw geen eigen audit-tabel, historie-tabel, logger of audit-scherm.
2. Afgeschermde auditregels zijn ook system activities, met `additional.audit` (`Activity::RESTRICTED_AUDITS`, nu `lost_reason`, `insurance`, `mandate_access` en `share_access`). Alleen global admins zien ze; ze zijn append-only en worden alleen via `Activity::recordAudit()` aangemaakt. Nieuwe gevoelige audit (bijv. inzage) volgt dit patroon met een nieuwe waarde in `RESTRICTED_AUDITS`, geen eigen tabel. Inzage-records krijgen geen entity-FK (anders loopt het wijzigingslogboek van de persoon of order vol); het onderwerp staat in `additional.subject_type`/`subject_id` (opzoeken via de geïndexeerde kolom `activities.audit_subject`, `"person:123"`). `mandate_access` is inzage, downloads en geweigerde aanroepen door gemachtigden in het patiëntenportaal: anders dan bij andere inzage wordt die altijd vastgelegd, niet alleen tijdens impersonation. De keuze staat alleen in `AuthorizePatientMandate` met `PatientMandateService::recordDelegateAccess()`. Gewone inzage door de patiënt zelf en door medewerkers wordt niet vastgelegd. De patiënt ziet deze regels, de machtigingsregels en de patiëntsessies (impersonation) via `GET patient/me/access-history` (`PatientAccessHistoryService`); medewerkers daar nooit met naam, alleen als "Medewerker Privatescan" of "Medewerker Herniapoli". Machtigingsregels hebben een vaste code in `additional.event`/`outcome` (`PatientAccessEvent`, `PatientAccessOutcome`); oudere regels worden herkend aan de titel.
3. Zorgverzekering: wijzigingen staan in het logboek van de persoon of order zonder waarde ("Zorgverzekeraar gewijzigd", `$activityFieldOnlyColumns`). Uitzondering: de vergoeding op de order toont wel oud en nieuw bedrag (`OrderObserver::logFieldChanges()`). Die logboekregel is het enige record van de wijziging; `InsuranceHistoryRecorder` schrijft geen extra verzekeringsaudit (dubbel). Afgeschermde audit (`additional.audit = insurance`, via `InsuranceAuditLogger`) is alleen voor wat geen logboekregel op een entiteit heeft: zorgverzekeraar-beheer, rechten, opschonen, integriteitscontrole en inzage. Inzage (`viewed`, `history_viewed`) wordt alleen vastgelegd tijdens een impersonation-sessie (`session('impersonating')`); gewone inzage niet, dat geeft veel te veel data. Die keuze staat alleen in `InsuranceAuditLogger::record()`. Alleen de waarden zelf staan apart, in `insurance_histories` (hash-keten, eigen bewaartermijn), omdat die waarden niet in het logboek mogen. Breid die tabel niet uit naar andere gegevens en maak er geen kopie van.
4. Nieuw of gewijzigd veld op een entiteit met een logboek? Zorg dat de wijziging erin komt, ook als de waarden daarnaast apart worden bewaard (zoals in `insurance_histories`). Order gebruikt geen `LogsActivity`: voeg het veld toe aan `OrderObserver::logFieldChanges()` (of een eigen methode daar). Test dat de wijziging als system activity op de entiteit verschijnt.
5. Vraagt een wijziging toch om iets dat het logboek niet kan (bijvoorbeeld manipulatiebestendige opslag voor ander gevoelig gegeven)? Leg het eerst voor; niet zelf bouwen.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `vendor/bin/sail artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== maatwebsite/excel/core rules ===

# Laravel Excel

- Use `maatwebsite/excel` for spreadsheet exports, imports, queued spreadsheet work, CSV handling, and PhpSpreadsheet integration in Laravel applications.
- Prefer explicit export/import classes with package concerns over ad-hoc spreadsheet generation in controllers, jobs, or commands.
- Activate the `laravel-excel` skill when working with `Excel::download()`, `Excel::store()`, `Excel::queue()`, `Excel::raw()`, `Excel::import()`, `Excel::toArray()`, `Excel::toCollection()`, export/import concerns, queued imports/exports, validation, CSV settings, styling, events, formulas, charts, drawings, multiple sheets, mapped cells, macros, config, cache, transactions, temporary files, or `Excel::fake()`.
- For broad docs, all-feature tasks, or missing-feature audits, use the skill's `references/package.md` feature matrix before answering.
- For large datasets, prefer `FromQuery` with queued exports or `WithChunkReading` and `WithBatchInserts` for imports.
- Test spreadsheet behavior with `Excel::fake()` when asserting dispatch/download/store/import intent, and inspect generated files only when cell contents, formatting, sheets, or writer behavior must be proven.

=== tightenco/duster/core rules ===

## Duster Code Formatter

- You must run `vendor/bin/duster fix --dirty` before finalizing changes to ensure your code matches the project's expected style.
- Duster wraps Laravel Pint and other formatters, so never run Pint directly. Always prefer Duster for formatting tasks.

</laravel-boost-guidelines>
