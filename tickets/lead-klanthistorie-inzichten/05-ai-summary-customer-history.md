# 05 — AI-samenvatting: klanthistorie in rechterpaneel

**Afhankelijk van:** 01, 02  ·  **Grootte:** M

## Doel

Het AI-samenvattingspanel benoemt klanthistorie-patronen op basis van **door het CRM aangeleverde
feiten**. De AI rekent niets zelf uit.

## Huidige situatie

- Subjects in `config/ai_summaries.php`: `leads`, `persons`, `orders`, `salesleads`.
- Context builders in `app/Services/Ai/Context/`. `PersonContextBuilder::extraBlocks()` levert al een
  `relationship`-blok (lead_count, order_count, lifetime_value, last_examination_at).
- Prompts in `config/ai_prompts.php` (`lead_summary`, `person_summary`, `order_summary`, `sales_lead_summary`).

## Scope

Een gedeelde helper in `AiContextBuilder` (bv. `customerHistoryBlock(Person, ?asOf, ?excludeLeadId)`)
die `CustomerHistoryService` aanroept en een `customer_history`-blok teruggeeft. Per niveau:

| Niveau | Builder | Inhoud blok | Voorbeeldtekst uit story |
|---|---|---|---|
| Lead | `LeadContextBuilder` | `customer_type` (snapshot uit 02), `prior_lead_count` (18 mnd), `prior_purchase_count`, `prior_sales_activity_count` | "Deze persoon heeft in de afgelopen 18 maanden drie eerdere leads gehad, maar nog nooit een aankoop gedaan. Bij eerdere leads zijn in totaal 11 salesactiviteiten geregistreerd." |
| Persoon | `PersonContextBuilder` | bestaande `relationship`-blok uitbreiden met `customer_type` (actueel), `lost_lead_count`, `sales_activity_count`, `revenue_total` | "Terugkerend contact met meerdere salestrajecten, maar tot op heden geen omzet." |
| Saleslead | `SalesLeadContextBuilder` | zelfde als lead (via `salesleads.lead_id`) | – |
| Order | `OrderContextBuilder` | `purchase_sequence` (dit is de n-de aankoop), `previous_purchase_at`, `months_since_previous_purchase` | "Dit is de derde aankoop van deze klant. De vorige aankoop was 8 maanden geleden." |

- Velden met waarde 0/null weglaten (zelfde `array_filter`-patroon als `relationship`).
- Prompts: per use case één instructie toevoegen in de trant van *"Gebruik `customer_history` alleen
  als het opvalt (terugkerend zonder aankoop, veel inspanning zonder omzet, herhaalaankoop). Neem de
  getallen letterlijk over; reken niet zelf."*
- `prompt_version` ophogen voor de vier subjects zodat bestaande samenvattingen ververst worden.
- Het blok komt mee in `auditSnapshot` zodat terug te zien is welke feiten de AI kreeg.

## Niet in scope

- Sales-niveau aggregaat ("17% van de verloren leads deze maand…"): dat is geen per-record panel,
  zie [08](08-sales-level-insight.md).

## Acceptatiecriteria

- Lead-payload bevat `customer_history` met de juiste getallen voor alle drie de typen.
- Order-payload bevat correcte `purchase_sequence` bij 1e, 2e en 3e aankoop.
- Nieuwe lead zonder historie → blok is leeg/weggelaten, AI noemt het niet.
- `php artisan` testcommand (`TestAiSummaryPrompt`) toont het blok voor een voorbeeldlead.

## Tests (Pest)

- Per builder: payload bevat verwachte `customer_history`-velden (geen LLM-call, alleen `build()`).
- Lege historie → geen blok.
