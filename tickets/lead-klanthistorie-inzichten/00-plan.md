# Plan: Lead-klanthistorie & inzichten

## Story

> Als gebruiker wil ik inzicht krijgen in de relatie tussen leads, bestaande klanten en eerdere
> aankopen, zodat we kunnen zien waar salesinspanning daadwerkelijk tot omzet leidt en waar
> structureel tijd verloren gaat.

## Kern van de aanpak

1. **Eén plek die de historie van een persoon berekent** (`CustomerHistoryService`). Alles
   (lead-kenmerken, AI-panel, analytics) gebruikt dezelfde definities, zodat het AI-panel,
   het filter en Metabase nooit uit elkaar lopen.
2. **Klanttype als snapshot op de lead in de productiedatabase.** Het type wordt vastgelegd op
   het moment dat de lead binnenkomt (`leads.customer_type` + kengetallen). Een snapshot is nodig:
   als de persoon later koopt, moet de oude lead nog steeds "bestaande klant, nooit gekocht"
   blijven, anders verschuiven historische dashboards met terugwerkende kracht.
3. **Contactcategorie wordt vastgelegd zodra de lead verloren gaat** (`leads.lost_contact_category`).
4. **Het AI-panel krijgt kant-en-klare feiten** in de context-payload (blok `customer_history`).
   De AI hoeft niets uit te rekenen, alleen samen te vatten.
5. **Analytics/Metabase** neemt de kolommen 1-op-1 over in `analytics.fact_leads` en bouwt
   daarop een dashboard.

## Datamodel (huidige situatie, belangrijk voor definities)

```
Lead ──(lead_persons)──▶ Person
Lead ◀──(salesleads.lead_id)── SalesLead ──▶ Order ──▶ OrderItem (person_id)
Activities hangen aan lead_id en/of sales_lead_id; call_statuses.status = spoken|voicemail_left|not_reachable
```

## Definities (voorstel, te bevestigen, zie open vragen)

| Begrip | Definitie |
|---|---|
| **Aankoop** | Order waarvan de fase `is_won` is (of die een onderzoek heeft gehad), met minimaal één niet-verloren orderregel voor deze persoon (`order_items.person_id`). Verloren orders tellen niet mee. |
| **Eerdere lead** | Een andere lead van dezelfde persoon (`lead_persons`), aangemaakt vóór deze lead. |
| **Nieuwe lead** (`new`) | Geen eerdere lead en geen eerdere aankoop. |
| **Bestaande klant, eerder gekocht** (`existing_buyer`) | ≥ 1 aankoop vóór aanmaak van deze lead. |
| **Bestaande klant, nooit gekocht** (`existing_non_buyer`) | ≥ 1 eerdere lead, 0 aankopen. |
| **Salesactiviteit** | Activity van type call/email/task/meeting op de lead of de saleslead(s) van de lead. Systeemactiviteiten (logboek) tellen niet mee. |
| **Contact gehad** | Minimaal één call met `call_statuses.status = spoken`, of een inkomende e-mail van de persoon op de lead/saleslead. |

## Tickets

| # | Ticket | Afhankelijk van | Grootte |
|---|---|---|---|
| 01 | [Klanthistorie-service + definities](01-customer-history-service.md) | – | M |
| 02 | [Klanttype & kengetallen op lead opslaan + backfill](02-lead-customer-type-snapshot.md) | 01 | M |
| 03 | [Contactcategorie bij verloren lead](03-lost-contact-category.md) | 01, 02 | S |
| 04 | [Filter, kolom en badge in CRM](04-crm-filter-and-badge.md) | 02, 03 | S |
| 05 | [AI-samenvatting: klanthistorie in rechterpaneel](05-ai-summary-customer-history.md) | 01, 02 | M |
| 06 | [Analytics: kolommen in fact_leads + sync](06-analytics-fact-leads.md) | 02, 03 | S |
| 07 | [Metabase dashboard "Salesinspanning & conversie"](07-metabase-dashboard.md) | 06 | M |
| 08 | [Sales-niveau inzicht (aggregaat) — optioneel](08-sales-level-insight.md) | 06 | S |

Volgorde: 01 → 02 → 03 → (04, 05, 06 parallel) → 07 → 08.

## Open vragen (vóór start beantwoorden)

1. **Wat telt als aankoop?** `is_won` order, of pas na uitgevoerd onderzoek (`first_examination_at` in
   het verleden, zoals `PersonContextBuilder` nu `lifetime_value` berekent)? Voorstel: gewonnen order.
2. **Lead met meerdere personen** (`lead_persons`): classificeren op de hoofdpersoon (`Lead::person()`)
   of de "beste" categorie over alle personen? Voorstel: hoofdpersoon.
3. **Terugkijkperiode**: altijd volledige historie, of beperkt (story noemt "afgelopen 18 maanden")?
   Voorstel: classificatie over volledige historie, kengetallen in AI-tekst over 18 maanden
   (configureerbaar).
4. **Verloren leads vs. verloren salesleads**: story spreekt over "verloren leads". Voorstel:
   classificatie op `leads`, rapportage via `fact_leads` (saleslead-grain, join op `lead_id`).
5. **Duplicaten**: personen die dubbel in het CRM staan worden als "nieuw" gezien. Accepteren we dat,
   of eerst duplicaat-merge (bestaande duplicaatdetectie) als randvoorwaarde?
