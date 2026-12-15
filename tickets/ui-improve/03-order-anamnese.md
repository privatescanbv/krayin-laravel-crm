# UI-verbetering: Order, tab Anamnese

- **Status:** deels (2026-11-26). Fouten 2, 3 en 5 gebouwd op branch `development`, nog niet gecommit. Fouten 1 en 4, indeling en opruimen nog open.
  - Fout 2: toelichting in tooltip op de badge (gestippeld onderstreept, ook als tekst voor schermlezers). Wijkt af van de voorgestelde indeling met zichtbare toelichting. Test: `tests/Feature/Anamnesis/AnamnesisCardTest.php`.
  - Fout 3: formulierregel breekt af over meerdere regels in plaats van vaste kolommen.
  - Fout 5: kop van de anamnesekaart breekt af.
  - Fout 1 (en op order/sales ook fout 2 met zichtbare toelichting) opgelost bij stap 1 en 2 van `04-anamnese-herontwerp.md`. Fout 4 is verholpen in commit `da23a66c6` (alleen toegestane typen in de keuzelijst).
  - Extra: tooltip met uitleg op "Synchroniseer met oudere Anamneses".
  - Nieuw gezien (uit de code, niet nagespeeld): die knop werkt altijd op de nieuwste anamnese van de persoon (`syncLatestWithOlder`), ook als de kaart een oudere toont.
  - Gecontroleerd in de browser op 1180px (tests `tests/Feature/Anamnesis`: 82 geslaagd). Niet bekeken: lead- en salesscherm, tooltip op een echt touchscreen. Horizontaal scrollen van het orderscherm blijft (zie `02-view-order.md`, fout 1).

Scherm: `/admin/orders/view/{id}#anamnese`. Bekeken met lokale order 12642 (3 personen) op 1440×900 en 1180×820; staande tablet niet bekeken. Overlappende kolommen van het hele orderscherm: zie `02-view-order.md`.

## Conclusie

Verbeteren, met voorrang op de andere UI-tickets: het scherm kan een niet-ingevulde anamnese als "niets bijzonders" tonen en verbergt de toelichtingen.

## Betrokken bestanden

- `resources/views/adminc/anamnesis/card.blade.php`
- `resources/views/adminc/anamnesis/forms-overview.blade.php`
- `resources/views/adminc/anamnesis/partials/forms-overview-row.blade.php`
- `packages/Webkul/Admin/src/Resources/views/leads/view/anamnese-with-override.blade.php`

Deze onderdelen worden ook op lead en sales gebruikt: daar meecontroleren.

## 1. Fouten (eerst)

| # | Probleem | Gevolg | Waar |
|---|---|---|---|
| 1 | "Geen bijzonderheden gemeld" verschijnt zodra geen enkel veld op Ja staat, ongeacht of de GVL is ingevuld. Persoon C: GVL "Nieuw", opmerking "Rest aanvullen na GVL", 18 velden op Nee, scherm meldt geen bijzonderheden. | Een medewerker kan denken dat de patiënt gescreend is. Risico bij MRI. | `card.blade.php` (filter `== 1`) |
| 2 | Toelichtingen (`*_notes`) worden niet getoond. Persoon A heeft ze bij metaal, medicatie, operaties en hart-/vaatziekten. | Je ziet "Metaal", maar niet wat; daarvoor moet je naar bewerken. | `card.blade.php` |
| 3 | Formulierregel heeft vaste kolombreedtes (±630px) en past niet. | Op 1440px vallen "Ontkoppel" en de koppelkolom weg; op 1180px ook voltooiddatum en "Bekijken" (302 van 643px zichtbaar). | `forms-overview-row.blade.php` |
| 4 | Keuzelijst staat voorgeselecteerd op het uitgeschakelde "GVL (al actief)", met actieve knop. | Standaardactie klopt niet; "Narcose" is de enige geldige keuze. Gevolg van klikken niet getest. | `forms-overview.blade.php` (`$selectedFormType`) |
| 5 | Op 1180px schuiven "Synchroniseer met oudere Anamneses" en het potlood onder de AI-kolom. | Bewerken is niet bereikbaar. | `card.blade.php` |

**Uitzoeken bij fout 1:** lokaal hebben 75.416 van 101.030 anamneses `metals`, `glaucoma`, `claustrophobia`, `implant`, `smoking` en `diabetes` alle zes op Nee (15.500 alle zes leeg). Herkomst van die nullen onbekend (import?). Zolang Nee en "niet gevraagd" niet te onderscheiden zijn, moet het scherm op de GVL-status sturen. Hangt samen met fout 2 in `01-lead-aanmaken.md`.

## 2. Indeling

Uitgewerkt in `04-anamnese-herontwerp.md`; dat plan gaat voor.

Nu: per persoon drie à vier kaders in elkaar, de naam twee keer, formulierbeheer bovenaan en de medische informatie eronder. Drie personen is ±2300px.

```
┌ Persoon A · van Lead · GVL voltooid 03-11   [Bewerken] [⋯] ┐
│ Aandachtspunten                                                      │
│   Metaal              <toelichting>                                  │
│   Medicatie           <toelichting>                                  │
│   Operaties           <toelichting>                                  │
│ 187 cm · 86 kg                                                       │
│ Opmerking voor kliniek                                               │
│ ▸ Formulieren (1)                                                    │
└──────────────────────────────────────────────────────────────────────┘
```

- Eén kaart per persoon; medische informatie boven formulierbeheer.
- Drie duidelijke toestanden: aandachtspunten, "niets gemeld (GVL voltooid)" en "GVL nog niet ingevuld".
- Antwoorden die het onderzoek kunnen blokkeren bovenaan en apart. Welke dat zijn (bijv. metaal, implantaat, claustrofobie, allergie) laten bevestigen door een medewerker.
- Bij meerdere personen bovenaan een korte lijst: naam en GVL-status.
- "Synchroniseren" en "Overschrijven voor Order" in het overflowmenu.
- "Koppel formulier" pas tonen na "Formulier toevoegen"; geen drie primaire knoppen onder elkaar.

## 3. Opruimen

- Kolomkoppen of labels bij de twee datums (aangemaakt/voltooid).
- "Gekoppeld aan: Lead" herhaalt de badge "Overgenomen van Lead".
- Native `confirm()` vervangen door de bestaande bevestigingsmodal.
- AI-samenvatting van deze order spreekt zichzelf tegen: "3 bevestigingen open" en "Bevestigingen: 3 van 3". Niet nagegaan welke klopt.

## Volgorde

1. Fouten 1 en 2
2. Fouten 3–5
3. Indeling en opruimen

## Testen

Pest-test voor de drie toestanden en het tonen van toelichtingen; schermcontrole op 1180 en 1440px, ook op lead en sales.
