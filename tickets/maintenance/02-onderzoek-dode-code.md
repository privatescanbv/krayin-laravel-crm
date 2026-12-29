# 02 — Twijfelgevallen en niet-onderzochte delen

- **Status:** open (29-12-2026)

**Epic:** [Onderhoud — dode code opruimen](00-plan.md)
**Hangt af van:** [01](closed/01-ongebruikte-routes-en-views.md)

**Als** ontwikkelaar
**wil ik** weten welke code nog meer ongebruikt is
**zodat** we die in een volgend ticket zeker kunnen opruimen.

## Nu

Het onderzoek van 29-12-2026 keek naar klassen in `app/`, Blade-views en `admin/*`/`patient/*`-routes.
Hieronder wat niet zeker genoeg was voor [01](closed/01-ongebruikte-routes-en-views.md), en wat niet onderzocht is.

### Twijfelgevallen

- **Skeletons (shimmer) zonder aanroep**, onder `packages/Webkul/Admin/src/Resources/views/components/shimmer/`:
  `header/mega-search/products`, `header/mega-search/quotes`, `leads/index/kanban/toolbar`,
  `person/view/activities/index`, `person/view/stages`, `person/view/tags`, `quotes/index`, `tinymce/index`.
  De naam komt wel in andere views voor, maar niet als `<x-…>` of `@include`. Nagaan of ze via een
  dynamische naam geladen worden.
- **`leads/index/table`** (Admin) en **`adminc/sales_leads/index/table`**: verwijzen naar elkaar en naar
  `leads/index/view-switcher`, maar geen scherm lijkt de tabelweergave te laden. Nagaan of de
  tabel/kanban-wissel nog bestaat.
- **`admin.keycloak.logout`**: alleen in tests. Nagaan of Keycloak (front-channel logout) of de
  Keycloak-config deze URL gebruikt.
- **Na 01 zonder aanroep** (gevonden bij de bouw van 01, 29-12-2026):
  `OrderItemPlanningController::show` en view `planning/order_item` (show heeft geen route);
  `order_items/create.blade.php` en `OrderItemController::getCreateViewData` (route `admin.order_items.create` is weg);
  `CoreConfigRepository::search` (alleen gebruikt door de verwijderde configuratie-zoekroute).
- **Dubbele boeking in de monitor**: de verwijderde `OrderItemPlanningController::book()` weigerde een overlappende
  boeking op dezelfde resource (409, `lockForUpdate`); `admin.planning.monitor.order_item.book` doet dat niet. Geen
  zichtbare wijziging (de schermen gebruikten alleen de monitor), maar nagaan of de monitor dit moet krijgen.

### Niet onderzocht

- **`api/*`-routes**: welke roepen de portalen (patiënt-, kliniekportaal, oude privateforms) en de Forms-app
  niet meer aan? Alleen te bepalen met de code of logs van die clients (bijv. de API-log `api_http`).
- **Controller- en servicemethodes** die geen route of aanroep hebben (dit onderzoek keek alleen naar hele klassen).
- **Webkul-packages** buiten Admin: hele Krayin-modules die PrivateScan niet gebruikt (offertes/quotes,
  producten-voorraad, marketing, dashboard-widgets).
- **Vertalingen** (`lang/`, `packages/*/Resources/lang`) zonder gebruik.
- **JS/CSS-assets** in `packages/Webkul/Admin/src/Resources/assets` die geen view meer laadt.
- **Config-sleutels** en **database-kolommen** zonder gebruik.

## Acceptatie

- **Gegeven** elk punt hierboven, **als** het onderzocht is, **dan** staat in dit ticket per punt: gebruikt
  (waar) of ongebruikt (hoe vastgesteld).
- Ongebruikte onderdelen komen als nieuw ticket in `tickets/maintenance/` met dezelfde opzet als 01.
- Foutpad: kan iets niet met zekerheid vastgesteld worden (externe aanroep mogelijk), dan staat dat er
  met de reden bij en wordt het niet verwijderd.

## Technisch

- Hergebruik de aanpak uit [00-plan](00-plan.md), "Hoe gezocht".
- Voor `api/*`: de API-log (`config/api-http-log.php`, kanaal `api_http`) laat per route zien of hij in
  productie wordt aangeroepen; neem een periode van minstens een maand.

## Tests

Geen; onderzoek. Verwijderen gebeurt in een volgend ticket.

## Buiten scope

- Het verwijderen zelf.
- `patient.reset-password` en `patient.reset-password.store`.
