# 01 — Ongebruikte routes en views verwijderen

- **Status:** gedaan (2026-12-29) — geaccepteerd door Mark Bulthuis op 1c59a55, branch factory/104-maintenance-ongebruikte-routes-en-views-verwijdere (auto merge)

Branch `factory/104-maintenance-ongebruikte-routes-en-views-verwijdere`. 18 routes, 32 views (31 + de demo-view) en
de bijbehorende controller-methodes zijn weg. Afwijkend van "Nu": `syncLeadToPerson(Update)` en de geërfde
`SimpleEntityController::create/search/destroy` blijven (gebruikt door andere routes). Oude URL's: 404, behalve
DELETE op de vier bulk-delete-paden en GET `/admin/order-items/create` (405, zelfde pad met een andere methode) en
GET `/admin/configuration/search` (302 naar Instellingen via de generieke configuratieroute). Om `/admin/activities/views`
en `/admin/settings/document-types/search` een 404 te geven in plaats van 405, accepteren `DELETE activities/{id}` en
`DELETE settings/document-types/{id}` alleen nog een numeriek id. Bewijs: `tests/Feature/RemovedAdminRoutesTest.php`.
Tests verplaatst naar de routes van de schermen (monitor-boeking, monitor-orderbeschikbaarheid, `admin.leads.sync-lead-to-person*`).
Vervolgpunten staan in [02](../02-onderzoek-dode-code.md).

**Epic:** [Onderhoud — dode code opruimen](../00-plan.md)
**Hangt af van:** —

**Als** ontwikkelaar
**wil ik** dat routes en views die nergens gebruikt worden weg zijn
**zodat** ik bij zoeken, reviews en beveiligingswerk alleen code zie die echt draait.

## Nu

Onderzocht op 29-12-2026 (zie [00-plan](../00-plan.md), "Hoe gezocht"). Van alles hieronder is vastgesteld dat
het nergens in de applicatie wordt aangeroepen; alleen soms nog in een test.

### Routes (18)

| Route | Actie | Opmerking |
|---|---|---|
| `admin.activities.views` | `ActivityController@getViews` | |
| `admin.anamnesis.gvl-form.status` | `AnamnesisController@getGvlFormStatus` | |
| `admin.configuration.search` | `ConfigurationController@search` | Alleen in `tests/Feature/Settings/ImportRunCrudTest.php` |
| `admin.configuration.download` | `ConfigurationController@download` | |
| `admin.contacts.persons.match_breakdown` | `PersonController@matchScoreBreakdown` | Alleen in `tests/Feature/Persons/PersonControllerSearchByLeadTest.php` |
| `admin.contacts.persons.sync_lead_to_person` | `PersonController@syncLeadToPerson` | Schermen gebruiken `/admin/leads/sync-lead-to-person/…`; test: `tests/Feature/Insurance/InsuranceRepairTest.php` |
| `admin.contacts.persons.sync_lead_to_person_update` | `PersonController@syncLeadToPersonUpdate` | Idem |
| `admin.demo.entity-selector` | Closure in `packages/Webkul/Admin/src/Routes/Admin/rest-routes.php` | Demo; view `adminc/components/entity-selector-demo` gaat mee |
| `admin.leads.kanban.look_up` | `LeadController@kanbanLookup` | Filter gebruikt `admin.datagrid.look_up` |
| `admin.order_items.create` | `OrderItemController@create` | |
| `admin.orders.confirmation.templates` | `OrderConfirmationController@getConfirmationTemplates` | |
| `admin.planning.order_item.availability` | `OrderItemPlanningController@availability` | Monitor gebruikt `admin.planning.monitor.order_item.*`; tests: `tests/Feature/Planning/AvailabilityExpansionTest.php` |
| `admin.planning.order_item.book` | `OrderItemPlanningController@book` | Idem; tests: `BookingAvailabilityValidationTest.php`, `PartnerProductBookingValidationTest.php` |
| `admin.clinic_departments.bulk_delete` | `ClinicDepartmentController@destroy` | Alleen de route; `destroy` blijft voor enkel verwijderen |
| `admin.settings.document_types.bulk_delete` | `DocumentTypeController@destroy` | Idem |
| `admin.settings.product_types.bulk_delete` | `ProductTypeController@destroy` | Idem |
| `admin.settings.resource_types.bulk_delete` | `ResourceTypeController@destroy` | Idem |
| `admin.settings.document_types.search` | `DocumentTypeController@search` | |

### Views (31)

Onder `packages/Webkul/Admin/src/Resources/views/`:

- `activities/view` (route `admin.activities.view` stuurt door naar het bewerkscherm), `activities/datagrid/is-done`,
  `activities/partials/task-comments`
- `contacts/persons/edit-with-lead`
- `dashboard/index/over-all`, `dashboard/index/revenue`
- `emails/users/forget-password`
- `leads/common/contact`
- `orders/index` (de orderlijst gebruikt `adminc/orders/index`)
- `products/view/attributes`, `products/view/inventory`
- `quotes/create`, `quotes/edit`
- `sessions/keycloak-logout`
- `settings/marketing/campaigns/index`
- `components/example`, `components/email-combobox`, `components/charts/line`, `components/media/videos`,
  `components/tabs/index`, `components/tabs/item`, `components/layouts/tabs`, `components/product-lookup/index`,
  `components/activities/status-bar`, `components/datagrid/export/temp`

Onder `resources/views/adminc/`:

- `anamnesis/diagnosis-forms-list`
- `clinics/partials/attributes`, `clinics/partials/audit-trail`
- `components/entity-source-link`, `components/lead-link`, `components/lookup`

## Acceptatie

- **Gegeven** de lijst hierboven, **als** het ticket af is, **dan** bestaan deze routes, controller-methodes
  (behalve de gedeelde `destroy`-methodes) en views niet meer.
- **Gegeven** een verwijderde route, **als** een gebruiker de oude URL opent, **dan** krijgt hij een 404, geen 500.
- **Gegeven** een route met alleen tests (`planning.order_item.*`, `sync_lead_to_person*`,
  `match_breakdown`, `configuration.search`), **als** de route weg is, **dan** test de test het gedrag via
  de route die het scherm wel gebruikt (bijv. `admin.planning.monitor.order_item.*`), of verdwijnt hij als
  dat gedrag er niet meer is. Er gaat geen dekking van bestaand gedrag verloren.
- Foutpad: verwijst iets na het opruimen nog naar een verwijderde view of route, dan faalt de volledige
  testsuite of PHPStan; beide zijn groen.
- ACL-regels (`packages/Webkul/Admin/src/Config/acl.php`) en menu-items naar verwijderde routes zijn
  bijgewerkt.

## Technisch

- Per route eerst `git grep` op naam en URL, ook in tests, en controleer of de controller-methode niet door
  een andere route gebruikt wordt.
- Vertalingen die alleen door verwijderde views gebruikt werden mogen mee; niet verplicht (zie ticket 02).
- Audit-niveau 0: geen gedrag of gegevens veranderen.

## Tests

- Volledige suite en PHPStan groen.
- Een test per verwijderde route is niet nodig; de bestaande route-tests (bijv. `AdminUrlStatusTest`) moeten
  blijven slagen.

## Buiten scope

- `patient.reset-password` en `patient.reset-password.store` (blijven staan).
- Alles uit [02](../02-onderzoek-dode-code.md).
