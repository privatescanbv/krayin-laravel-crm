# UI-verbetering: Order bekijken

- **Status:** nog niet opgepakt (2026-11-26). Alleen review gedaan op branch `development` (`5294f0f52`); geen code aangepast.

Scherm: `/admin/orders/view/{id}`. Bekeken met lokale order 11367 (3 personen, 18 regels) op 1440×900, 1180×820 en 820×1180. Mobiel valt buiten scope. Tabs Algemeen (alle drie de formaten), Afletteren, Betalingen en Anamnese (alleen 1440) bekeken; Activiteiten niet.

## Conclusie

Verbeteren. Op tablet liggend is het scherm stuk, en ook op desktop vallen knoppen buiten hun kolom. Daarnaast ontbreekt informatie die er wel is (afgekapte checks). Geen nieuwe visuele stijl nodig.

## Betrokken bestanden

- `packages/Webkul/Admin/src/Resources/views/orders/view.blade.php`
- `packages/Webkul/Admin/src/Resources/views/orders/view/tab-{general,payments,afletteren}.blade.php`
- `packages/Webkul/Admin/src/Resources/views/leads/view/anamnese-with-override.blade.php`

Dezelfde drie-koloms grid (`394px, 1fr, 280px`) staat ook in lead, persoon, sales (`adminc/sales_leads/view.blade.php`) en kliniek. Los het eenmalig op en controleer die schermen mee.

## 1. Fouten (eerst)

| # | Probleem | Gevolg | Waar |
|---|---|---|---|
| 1 | Vaste kolommen van 394px en 280px vanaf 1024px breed. De knoppenrij kan niet afbreken. | Op 1180px schuiven "Bewerk order" en "Order verwijderen" onder de AI-kolom; horizontaal scrollen. Op 1440px overlapt "Order verwijderen" ook al. | `view.blade.php:17`, `tab-general.blade.php:53` |
| 2 | Checknamen worden afgekapt, zonder tooltip. De persoonsnaam staat achteraan. | Alle 12 checks afgekapt; op tablet liggend zien ze er identiek uit ("Partner product rap…"). | `tab-general.blade.php:164` |
| 3 | Betalingentabel past niet, ook niet op 1440px. | Kolom "Acties" half buiten beeld. Ook de tabel met orderregels scrollt horizontaal, waardoor de bewerkknoppen uit beeld vallen. | `tab-payments.blade.php:203`, `tab-general.blade.php:464` |
| 4 | Kruimelpad is verborgen onder 1024px en is de enige plek bovenaan met het ordernummer. | Op tablet staand zie je pas ver naar beneden welke order dit is. | `components/breadcrumbs/index.blade.php:7` |
| 5 | Terug-knop van de browser wijzigt de hash maar niet de tab (geen `hashchange`; uit de code, niet nagespeeld). | Verwarrende navigatie. | `view.blade.php:452` |

## 2. Indeling

```
┌ 202000713 · Gewonnen            [Afspraak] [Planner] [Bewerk]  [⋯] ┐
│ Fasebalk                                                           │
├───────────────┬────────────────────────────────────┬───────────────┤
│ Klantkaart    │ Aandacht: checks per persoon, AFB  │ AI (standaard │
│ Acties        │ Orderregels per persoon + totaal   │ dicht onder   │
│ Tabs          │ Order gegevens                     │ 1536px)       │
│               │ Sales/Lead · Personen              │               │
└───────────────┴────────────────────────────────────┴───────────────┘
```

- Paginakop met ordernummer en status, in plaats van de kaart "Algemene informatie Order" (titel breekt nu over drie regels).
- "Order verwijderen" in een overflowmenu, weg van de dagelijkse knoppen.
- AI-kolom standaard ingeklapt onder `2xl`.
- Tablet staand: klantkaart compact, tabs horizontaal, zodat de inhoud niet onder een heel scherm zijbalk begint.
- Checks: groeperen per persoon, volledige naam tonen. De rondjes lijken klikbaar maar zijn het niet (afvinken kan alleen via bewerken): direct afvinken, of een ander icoon.
- Orderregels hoger en per persoon gegroepeerd, met totaalregel.

## 3. Opruimen

- Bedragen niet laten afbreken (`€` staat nu los boven het getal): `whitespace-nowrap`.
- Eén datumnotatie: nu `01 Mar 2021` (Engels), `2020-11-26` en `dd-mm-jjjj` door elkaar.
- Afletteren: vijf krappe kaarten; "Statussen" en "Inkoop status" tonen hetzelfde.
- Betalingen: native `confirm()`/`alert()` vervangen door de bestaande bevestigingsmodal en meldingen.
- Anamnese: uitgewerkt in `03-order-anamnese.md`.
- "Gekoppelde Sales & Lead": beide links tonen de naam van de contactpersoon van sales, ook de leadlink.
- AI-paneel: kop is te groot voor de kolom en breekt af; "Vernieuwen" valt deels buiten beeld.

## Volgorde

1. Fout 1 (raakt ook de andere viewschermen)
2. Fouten 2–5 en opruimen
3. Indeling

## Testen

Vooral layout: schermcontrole op 1024, 1180, 820 en 1440px, ook op lead-, sales-, persoon- en kliniekscherm. Pest alleen bij gedragswijziging (checks direct afvinken).
