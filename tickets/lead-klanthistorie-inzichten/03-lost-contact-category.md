# 03 — Contactcategorie bij verloren lead

**Afhankelijk van:** 01, 02  ·  **Grootte:** S

## Doel

Bij verloren leads onderscheiden:

- nooit daadwerkelijk contact gehad
- bestaande klant die eerder heeft gekocht
- bestaande klant die nooit heeft gekocht

De laatste twee volgen al uit `customer_type` (02). Er ontbreekt alleen "contact gehad".

## Scope

- Migratie op `leads`: `had_contact` boolean nullable (null = nog niet bepaald / lead niet verloren).
- `LeadObserver::updated()`: bij overgang naar een `is_lost`-fase `had_contact` bepalen via
  `CustomerHistoryService` (definitie "contact gehad" in [00-plan](00-plan.md)) en opslaan met `saveQuietly()`.
  Bij heropenen (uit lost-fase) terug naar `null`.
- Backfill-command uit 02 uitbreiden: voor reeds verloren leads `had_contact` vullen.

Rapportage-categorie voor verloren leads wordt afgeleid, niet opgeslagen:

| `had_contact` | `customer_type` | Categorie |
|---|---|---|
| false | * | Nooit contact gehad |
| true | `existing_buyer` | Bestaande klant, eerder gekocht |
| true | `existing_non_buyer` | Bestaande klant, nooit gekocht |
| true | `new` | Nieuwe lead, wel contact |

## Acceptatiecriteria

- Lead met alleen `not_reachable`/`voicemail_left` calls → `had_contact = false`.
- Lead met een `spoken` call of inkomende e-mail → `had_contact = true`.
- Activities van een saleslead van deze lead tellen mee.
- Heropenen zet `had_contact` terug op `null`.

## Tests (Pest)

Eén test per acceptatiecriterium.

---

## Status: geïmplementeerd (2026-10-08)

- Migratie `2026_10_08_140000_add_had_contact_to_leads_table.php` + boolean-cast op `Lead`
- `App\Actions\Leads\RecordLeadContactAction`: verloren → `CustomerHistoryService::hadContact()`,
  anders `null`. Schrijft via query builder.
- `LeadObserver::updated()`: bij elke faseovergang (`wasChanged('lead_pipeline_stage_id')`); fouten
  worden gerapporteerd en blokkeren de faseovergang niet.
- `leads:backfill-customer-type` vult nu ook `had_contact` (niet in `--dry-run`).
- `tests/Feature/Leads/LeadContactOnLostTest.php` (6 tests); e-mail-als-contact zit in
  `CustomerHistoryServiceTest`.

Bekende grens:
- `PipelineRepository` verplaatst leads rauw naar een andere fase als een fase wordt verwijderd;
  daar wordt `had_contact` niet bijgewerkt. Backfill opnieuw draaien herstelt dat.
- "Contact gehad" wordt vastgelegd op het moment van verliezen. Een call die achteraf nog op
  "gesproken" wordt gezet, telt pas mee na een backfill of een nieuwe faseovergang.
