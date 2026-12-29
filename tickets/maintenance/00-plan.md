# Onderhoud — dode code opruimen

- **Status:** open (29-12-2026)

## Waarom

Uit de Krayin-basis en eerdere features zijn views, routes en klassen blijven staan die niemand meer
gebruikt. Ze maken zoeken, reviews en beveiligingswerk lastiger: er zijn al wijzigingen gedaan aan views
die nooit getoond worden (`activities/view.blade.php` kreeg `v-pre` in oplevering #96).

Al opgeruimd (29-12-2026, commits `22febd055`, `f6e4b7994`): `KeycloakConfigServiceProvider`, 13 ongebruikte
klassen, `LeadAndSalesService` en de Sugar-importlog (modellen, repositories en de tabellen `import_runs`,
`import_logs`).

## Hoe gezocht

Per Blade-view en per `admin/*`/`patient/*`-route: komt de naam of URL ergens in `app`, `packages`,
`resources`, `routes` of `config` voor (`view('…')`, `@include`, `<x-…>`/`<x:…>`, `route('…')`, in JS
opgebouwde URL's, dynamisch samengestelde namen)? Twijfelgevallen zijn met de hand nagelopen.
`api/*`-routes zijn niet meegenomen: portalen en de Forms-app roepen die van buitenaf aan.

## Tickets

| # | Ticket | Hangt af van | Status |
|---|---|---|---|
| 01 | [Ongebruikte routes en views verwijderen](closed/01-ongebruikte-routes-en-views.md) | – | gebouwd, nog testen (29-12-2026) |
| 02 | [Twijfelgevallen en niet-onderzochte delen](02-onderzoek-dode-code.md) | – | open (29-12-2026) |

## Buiten scope

- `patient.reset-password` en `patient.reset-password.store` blijven staan (besluit 29-12-2026), ook al
  maakt sinds #06 niets in de code die ondertekende links nog aan.
