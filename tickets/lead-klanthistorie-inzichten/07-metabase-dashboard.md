# 07 — Metabase dashboard "Salesinspanning & conversie"

**Afhankelijk van:** 06  ·  **Grootte:** M

## Doel

Eén dashboard dat laat zien waar salesinspanning tot omzet leidt en waar tijd verloren gaat.

## Aanpak

Bouwen via de bestaande Metabase API-client (`MetabaseEnvironments` / `MetabaseClient`, zie skill
`metabase-dashboards`), lokaal op `reports.local.privatescan.nl`, daarna naar ACC/PROD.

## Kaarten

| # | Kaart | Bron | Visualisatie |
|---|---|---|---|
| 1 | Conversie per klanttype (% gewonnen) | `v_lead_klanttype` | staafdiagram |
| 2 | Aantal leads per klanttype per maand | `v_lead_klanttype` | gestapelde staaf |
| 3 | Verloren leads per categorie (nooit contact / bestaand gekocht / bestaand nooit gekocht / nieuw) | `v_lead_klanttype` | gestapelde staaf per maand |
| 4 | Aandeel terugkerende leads dat nooit koopt | `v_lead_klanttype` | KPI |
| 5 | Gemiddeld aantal salesactiviteiten per lead, gewonnen vs. verloren, per klanttype | `v_lead_klanttype` | tabel |
| 6 | Omzet nieuwe vs. bestaande klanten | `v_lead_klanttype` + `fact_orders` | staaf per maand |
| 7 | Top personen met veel inspanning zonder omzet (≥ 2 leads, 0 aankopen, gesorteerd op activiteiten) | `v_lead_klanttype` | tabel met click-through naar CRM-persoon |

## Filters

Periode (aanmaakdatum), afdeling, verkoper, bron/campagne. Alle kaarten gekoppeld.

## Acceptatiecriteria

- Dashboard bestaat lokaal en op ACC; cijfers gecontroleerd tegen een steekproef in het CRM.
- Kaart 7 linkt door naar de persoon in het CRM.
- Klanttype-labels zijn Nederlands (niet de ruwe codes).

---

## Status: lokaal gebouwd (2026-10-08), ACC nog niet

Dashboard **12 "Salesinspanning & conversie"** (lokaal), kaarten 136–142, bron `analytics.v_lead_klanttype`
(aanvraag-grain, zie 06). In het CRM onder Rapportages → Leads (`config/metabase_dashboards.php`,
`METABASE_DASHBOARD_SALESINSPANNING_CONVERSIE`, default 12).

| # | Kaart | Invulling |
|---|---|---|
| 1 | Conversie per klanttype | gewonnen / (gewonnen + verloren); open leads tellen niet mee |
| 2 | Leads per klanttype per maand | gestapeld, maand van binnenkomst |
| 3 | Verloren leads per categorie | `verloren_categorie`, gestapeld per maand van binnenkomst |
| 4 | Terugkerend, nooit gekocht | `existing_non_buyer` / (`existing_buyer` + `existing_non_buyer`) |
| 5 | Salesactiviteiten per lead | gem. bij gewonnen / bij verloren, per klanttype |
| 6 | Omzet nieuwe vs. bestaande klanten | `fact_aanvragen.omzet` per maand van binnenkomst (geen join op `fact_orders` nodig) |
| 7 | Veel inspanning, geen omzet | per persoon: ≥ 2 leads, omzet 0, nooit `existing_buyer`; naam linkt naar `/admin/contacts/persons/view/{id}` |

Filters (alle kaarten): Periode (`aangemaakt_datum_sk`, default vorige 12 maanden), Afdeling, Verkoper,
Bron, Campagne. Daarvoor kreeg `fact_aanvragen` er `persoon_sk`, `persoon_naam`, `bron`, `campagne` bij en
de view `verkoper` (via `dim_user`).

Gecontroleerd: alle kaarten draaien met en zonder filters; steekproef persoon 6658 (7 leads, 14
salesactiviteiten, geen omzet in de laatste 12 maanden) komt overeen met de ruwe CRM-tabellen;
doorklik-URL klopt; labels zijn Nederlands.

Naar ACC/PROD, in deze volgorde:
1. Deploy met de analytics-wijzigingen uit 06/07, dan `php artisan analytics:setup --force`.
2. `php artisan leads:backfill-customer-type` (anders veel "Nog niet bepaald"; lokaal vanaf juli 2026).
3. `php artisan metabase:sync-dashboard` voor dashboard 12; CRM-URL in de doorklik wordt per omgeving
   herschreven. Daarna `METABASE_DASHBOARD_SALESINSPANNING_CONVERSIE` op het nieuwe id zetten.
