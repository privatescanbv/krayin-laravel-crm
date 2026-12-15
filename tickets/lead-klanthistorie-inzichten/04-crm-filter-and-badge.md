# 04 — Filter, kolom en badge in CRM

**Afhankelijk van:** 02, 03  ·  **Grootte:** S

## Doel

Klanttype zichtbaar en filterbaar maken in het CRM zelf.

## Scope

- `packages/Webkul/Admin/src/DataGrids/Lead/LeadDataGrid.php`: kolom "Klanttype" (label via
  `CustomerType::label()`), filterbaar als dropdown. Idem kolom "Contact gehad" (ja/nee) voor verloren leads.
- Lead-detailpagina (`leads/view.blade.php`): kleine badge naast de titel, bv.
  "Bestaande klant · 2 aankopen" of "Terugkerend · nooit gekocht (3 eerdere leads)".
  Gebruik de opgeslagen kolommen, geen extra queries.
- Vertalingen in de bestaande `nl` lang-bestanden.

## Niet in scope

- Kanban-weergave: pas toevoegen als sales erom vraagt.

## Acceptatiecriteria

- Filter op klanttype in de lead-lijst werkt en combineert met bestaande filters.
- Badge toont niets bij leads zonder `customer_type` (nog niet gebackfilld).

## Tests (Pest)

- Datagrid-filter retourneert alleen leads van het gekozen type.
- Lead view rendert badge voor elk type.

---

## Status: geïmplementeerd (2026-10-08)

- `LeadDataGrid`: kolommen "Klanttype" en "Contact gehad", beide sorteerbaar en filterbaar (dropdown).
  Filters gecontroleerd tegen lokale MySQL na volledige backfill: aantallen identiek aan een directe
  telling (eerder gekocht 1.170, nieuw 62.613, nooit contact 32.600 in de standaardpipeline).
- `leads/view.blade.php`: badge onder de leadkaart:
  - eerder gekocht → "Bestaande klant · 2 aankopen, laatste 14-02-2026"
  - nooit gekocht → "Terugkerend · nooit gekocht (3 eerdere leads)"
  - nieuw → "Nieuwe lead"
  - verloren zonder contact → extra badge "Nooit contact gehad"
  - nog niet geclassificeerd → geen badge
- Vertalingen `customer-type` / `had-contact` in `nl` en `en`.
- `tests/Feature/Leads/LeadCustomerTypeDisplayTest.php` (6 tests). De datagrid-query zelf gebruikt
  MySQL-functies (`GROUP_CONCAT … SEPARATOR`, `DATEDIFF`) en draait niet op de SQLite-testdatabase;
  de tests dekken daarom kolomdefinitie, filteropties en weergave, niet de SQL.

Gevonden, niet opgelost (bestaand, buiten scope):
- Kolom "Verlopen lead" leest `stage_is_won`/`stage_is_lost`, die niet in de select staan →
  PHP-warning per rij en gewonnen/verloren leads kunnen ten onrechte als verlopen worden getoond.
