# 02 — Klanttype & kengetallen op lead opslaan + backfill

**Afhankelijk van:** 01  ·  **Grootte:** M

## Doel

Bij het aanmaken van een lead wordt de klanthistorie van de persoon als **snapshot** in de
productiedatabase opgeslagen. Zo kunnen filters, datagrid en Metabase er direct op draaien en
verandert het type van een oude lead niet als de persoon later alsnog koopt.

## Scope

- Migratie op `leads`:
  - `customer_type` varchar(30) nullable, index
  - `prior_lead_count` unsigned smallint nullable
  - `prior_purchase_count` unsigned smallint nullable
  - `last_purchase_at` date nullable
  - `customer_type_determined_at` datetime nullable
- Casts in `Webkul\Lead\Models\Lead` (`protected $casts`), `customer_type` → `CustomerType` enum.
- `LeadObserver::created()`: classificatie zetten via `CustomerHistoryService` met
  `asOf = $lead->created_at`. Met `saveQuietly()` zodat er geen extra observers/AI-refresh afgaan.
- Als de persoon van een lead later wordt gewijzigd (andere persoon gekoppeld): herberekenen.
  Patroon: `getRawOriginal()` in `updated()` (zie memory observers).
- Artisan command `leads:backfill-customer-type {--chunk=500} {--dry-run}` die alle bestaande leads
  classificeert met `asOf = leads.created_at`. Idempotent, chunked.

## Niet in scope

- UI (04), contactcategorie (03).

## Acceptatiecriteria

- Nieuwe lead krijgt direct een `customer_type`.
- Bestaande lead wijzigt niet als de persoon daarna een order wint.
- Backfill classificeert historische leads alsof het de dag van aanmaak was.
- Backfill draait op productievolume zonder memory-problemen (chunked, aggregaat-queries).

## Tests (Pest)

- Observer zet type bij create (alle drie de typen).
- Latere aankoop verandert snapshot niet.
- Persoonwissel herberekent.
- Backfill command: dry-run schrijft niets, echte run vult alle leads.

## Uitrol

1. Deploy migratie + code.
2. `php artisan leads:backfill-customer-type --dry-run` → aantallen per type controleren met sales.
3. Echte run.

---

## Status: geïmplementeerd (2026-10-08)

- Migratie `2026_10_08_130000_add_customer_type_snapshot_to_leads_table.php` (kolommen zoals hierboven)
- Casts op `Webkul\Lead\Models\Lead`
- `CustomerHistoryService::forLead(Lead)` — snapshot per lead, peildatum `leads.created_at`
- `App\Actions\Leads\SnapshotLeadCustomerTypeAction` — schrijft via query builder (geen observers,
  geen AI-refresh, geen `updated_at`)
- `leads:backfill-customer-type {--chunk=500} {--missing} {--dry-run}`
- `tests/Feature/Leads/LeadCustomerTypeSnapshotTest.php` (12 tests)

Afwijkingen van de scope:
- **Trigger zit op `LeadPerson` (pivot) `created`/`deleted`, niet op `LeadObserver::created()`.**
  Personen worden ná het aanmaken van de lead gekoppeld (99,8% van de leads via `lead_persons`,
  `contact_person_id` wordt nauwelijks gebruikt). Omdat de peildatum altijd `leads.created_at` is,
  geeft herberekenen bij een persoonwissel hetzelfde resultaat als op de dag van binnenkomst.
- Twee plekken verwijderen `lead_persons` rauw (zonder pivot-events) en roepen de action expliciet aan:
  `Lead::syncPersons([])` en `LeadController::detachPerson()`.
- **Meerdere personen:** er is geen betrouwbare hoofdpersoon (pivot heeft geen volgorde), dus het
  sterkste type wint (eerder gekocht > nooit gekocht > nieuw). Antwoord op open vraag 2.
- Lead zonder gekoppelde persoon → `customer_type = null`.

- Personen samenvoegen (`PersonRepository::mergePersons`) en leads samenvoegen
  (`LeadRepository::mergeLeads`) verplaatsen `lead_persons`/`order_items` rauw. Na de commit worden
  alle leads van de betrokken personen opnieuw berekend (`SnapshotLeadCustomerTypeAction::executeForPersons`).

Bekende grenzen:
- Andere directe DB-wijzigingen op `lead_persons` (imports, handmatige SQL) werken de snapshot niet bij.
  `leads:backfill-customer-type` opnieuw draaien herstelt dat (idempotent).
- Twee leads van dezelfde persoon die in dezelfde seconde zijn aangemaakt tellen elkaar niet als
  eerdere lead (`created_at <` peildatum).

Performance backfill (lokaal, ~97k leads):
- Eerste run: één commit per update → ~140 ms per lead (fsync per commit; `innodb_flush_log_at_trx_commit=1`,
  `sync_binlog=1`), zou 6+ uur duren. Nu één transactie per chunk → ~15 ms per lead, ~25 min totaal.
- Een chunk (500 leads) houdt ~8 s row-locks op die leads. Op productie bij voorkeur buiten kantooruren
  draaien, of `--chunk=100`.
- Afgebroken run? `--missing` hervat (idempotent).
