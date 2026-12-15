# 06 — Analytics: kolommen in fact_leads + sync

**Afhankelijk van:** 02, 03  ·  **Grootte:** S

## Doel

De opgeslagen kenmerken beschikbaar maken in het analytics-schema voor Metabase.

## Scope

- `database/analytics/001_schema.sql`, `analytics.fact_leads` uitbreiden met:
  - `klanttype` VARCHAR(30) — `leads.customer_type` (ruwe code; label-vertaling in dashboard, zelfde
    afspraak als `lost_reason`)
  - `eerdere_leads` INT, `eerdere_aankopen` INT — uit de snapshot
  - `contact_gehad` BOOLEAN NULL — `leads.had_contact`
  - `aantal_salesactiviteiten` INT — activities (call/email/task/meeting) op lead + saleslead
  - `omzet` DECIMAL(12,2) — som `verkoopprijs` van gewonnen orders van deze saleslead (of via join op
    `fact_orders` in view; kies wat het sync-patroon het simpelst houdt)
- `database/analytics/003_sync_procedure.sql`: vullen via `salesleads.lead_id → leads`.
- `database/analytics/005_views.sql`: view `analytics.v_lead_klanttype` met afgeleide
  `verloren_categorie` (tabel uit [03](03-lost-contact-category.md)) en NL-labels.
- `database/analytics/006_initieel.sql` controleren / bijwerken voor de initiële load.

## Let op

- In de working tree staan al ongecommitte wijzigingen in `001_schema.sql` en `003_sync_procedure.sql`;
  eerst committen of meenemen.

## Acceptatiecriteria

- Na sync heeft elke `fact_leads`-rij met een gebackfillde lead een `klanttype`.
- `v_lead_klanttype` geeft per verloren lead precies één `verloren_categorie`.

## Test

Sync-procedure lokaal draaien en steekproef: aantallen per klanttype in `fact_leads` = aantallen in
`leads` (via `salesleads.lead_id`).

---

## Status: geïmplementeerd (2026-10-08)

**Afwijking: kolommen op `fact_aanvragen`, niet op `fact_leads`.** `fact_leads` is saleslead-grain
(lokaal 12k rijen), terwijl klanttype en `had_contact` op Krayin-leads staan (97k). De meeste verloren
leads worden nooit een sale en zouden in `fact_leads` ontbreken. `fact_aanvragen` (Krayin-lead-grain,
uit de doorlooptijd-commit) is de juiste plek; vanuit `fact_leads` is het te joinen via `lead_id = aanvraag_sk`.

- `001_schema.sql`: `fact_aanvragen` + `klanttype`, `eerdere_leads`, `eerdere_aankopen`, `contact_gehad`,
  `aantal_salesactiviteiten`, `omzet` (+ index op `klanttype`).
- `003_sync_procedure.sql`: snapshotkolommen 1-op-1 uit `leads`; salesactiviteiten = calls/taken + door
  ons verstuurde e-mails op lead of haar sales (definitie `CustomerHistoryService`); omzet = som
  `fact_orders.verkoopprijs` van gewonnen orders van de sales van de lead.
- `005_views.sql`: `v_lead_klanttype` met `klanttype_label` en `verloren_categorie`
  (tabel uit 03, plus "Onbekend (nog niet bepaald)" zolang snapshot/contact ontbreekt).
- `006_initieel.sql`: controle klanttype-aantallen fact vs. `leads` en verdeling verloren categorieën.

Lokaal gecontroleerd: aantallen per klanttype in `fact_aanvragen` = `leads.customer_type` (alle vier
de waarden incl. NULL); 70.036 verloren aanvragen hebben elk precies één categorie; omzet sluit aan op
de gewonnen orders met een sale (€ 21.697.245).

Uitrol: schemawijziging → `php artisan analytics:setup --force`. Daarna `leads:backfill-customer-type`
volledig draaien, anders blijft een groot deel "Onbekend (nog niet bepaald)" (lokaal 27k).
