# 01 — Klanthistorie-service + definities

**Afhankelijk van:** –  ·  **Grootte:** M

## Doel

Eén service die voor een persoon (eventueel "per peildatum") de historie berekent. Dit is de enige
plek waar de definities uit [00-plan](00-plan.md) in code staan; tickets 02, 03, 05 en 06 gebruiken deze.

## Scope

- `app/Enums/CustomerType.php`: `new`, `existing_buyer`, `existing_non_buyer` met Nederlandse `label()`
  (zelfde patroon als `App\Enums\LostReason`).
- `app/Services/CustomerHistoryService.php` met:
  - `forPerson(Person $person, ?CarbonInterface $asOf = null, ?int $excludeLeadId = null): CustomerHistory`
  - `CustomerHistory` (readonly value object of array) met:
    - `customerType`
    - `priorLeadCount`, `priorLostLeadCount`
    - `purchaseCount`, `firstPurchaseAt`, `lastPurchaseAt`, `revenueTotal`
    - `salesActivityCount` (over eerdere leads + bijbehorende salesleads)
    - `hadContact` (bool, alleen relevant voor een specifieke lead, zie 03)
- Queries als aggregaten (count/sum/max) in de database, geen collecties van modellen laden.
- Terugkijkperiode voor kengetallen als config-waarde (`config('customer_history.lookback_months', 18)`)
  — alleen als open vraag 3 zo beantwoord wordt; anders weglaten.

## Niet in scope

- Opslaan op de lead (02), AI (05), analytics (06).

## Acceptatiecriteria

- Persoon zonder leads/orders → `new`.
- Persoon met eerdere lead, geen gewonnen order → `existing_non_buyer`.
- Persoon met gewonnen order vóór peildatum → `existing_buyer`; order ná peildatum telt niet.
- Verloren orders en verloren orderregels tellen niet als aankoop.
- Order waar de persoon alleen als orderregel-persoon (`order_items.person_id`) in zit telt mee.
- De lead zelf (`excludeLeadId`) telt niet mee als eerdere lead.
- Soft-deleted leads/persons tellen niet mee.

## Tests (Pest)

`tests/Feature/CustomerHistoryServiceTest.php` met factories, één test per acceptatiecriterium.

---

## Status: geïmplementeerd (2026-10-08)

- `app/Enums/CustomerType.php`
- `app/Services/CustomerHistory/CustomerHistoryService.php` + `CustomerHistory.php` (readonly value object)
- `database/migrations/2026_10_08_120000_add_contact_person_id_index_to_leads_table.php`:
  `leads.contact_person_id` had geen index → 134 ms per persoon, nu ~8 ms (lokale data).
  Ook winst voor `AiContextBuilder::scopeForPersons()`.
- `tests/Feature/CustomerHistoryServiceTest.php` (12 tests)

Gekozen standaarden (open vragen 00-plan, nog te bevestigen):
- Aankoop = niet-verloren orderregel van de persoon (`order_items.person_id`) op een order in een
  `is_won`-fase, gedateerd op `COALESCE(orders.closed_at, orders.created_at)`.
- Lead van persoon = `leads.contact_person_id` óf `lead_persons`.
- Salesactiviteit = activity `call`/`task` + door ons verzonden e-mail (`emails.user_type = 'user'`).
- Contact = call met `call_statuses.status = spoken` óf e-mail van de persoon (`user_type = 'person'`).

Afwijkingen van de scope:
- `hadContact` is een aparte methode `hadContact(Lead)`, niet een veld op `CustomerHistory`:
  het gaat over één lead, niet over de persoonshistorie.
- Geen lookback-config: volledige historie (open vraag 3). Toevoegen zodra die beantwoord is.
