# 08 — Sales-niveau inzicht (aggregaat) — optioneel

**Afhankelijk van:** 06  ·  **Grootte:** S  ·  **Status:** pas oppakken na evaluatie van 07

## Doel

Story-voorbeeld: *"17% van de verloren leads deze maand betreft bestaande contacten die ook
historisch nooit iets hebben gekocht."*

## Waarom apart

Dit is geen inzicht over één record, dus het hoort niet in het bestaande per-record AI-panel
(lead/persoon/order/saleslead). Er is nu geen subject voor "team" of "maand".

## Voorstel

1. **Eerst:** dit cijfer staat al in het Metabase-dashboard (07, kaart 3/4). Kijk of dat volstaat.
2. **Alleen als sales het in het CRM wil zien:** een vaste maandelijkse samenvatting (scheduled
   command) die de aggregaten uit `analytics.v_lead_klanttype` aan de LLM geeft en het resultaat
   toont op het CRM-dashboard. Dit vraagt een nieuw AI-subject zonder model — eerst afstemmen.

## Acceptatiecriteria

Te bepalen na beslissing over punt 2.

---

## Status: stap 1 gedaan (2026-10-08), stap 2 wacht op besluit

**Stap 1 — dashboard.** Kaart 3 van 07 toonde aantallen, niet het percentage uit de story. Toegevoegd
aan dashboard 12: KPI **"Verloren: bestaand, nooit gekocht"** (kaart 143) =
`existing_non_buyer` / verloren leads met bepaald klanttype, in de gekozen periode (Periode = deze
maand geeft het maandcijfer uit de story). Telt los van contact (anders dan `verloren_categorie`,
waar "Nooit contact gehad" voorgaat). Lokaal vorige 12 maanden: 12,9%, gelijk aan een directe telling
op `leads`.

**Stap 2 — maandelijkse AI-samenvatting in het CRM:** niet gebouwd. Vraagt een AI-subject zonder
model, een scheduled command en een plek op het CRM-dashboard; eerst afstemmen of sales dit naast het
dashboard wil.
