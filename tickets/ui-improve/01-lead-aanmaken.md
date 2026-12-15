# UI-verbetering: Lead aanmaken

- **Status:** nog niet opgepakt (2026-11-26). Alleen review gedaan op branch `development` (`5294f0f52`); geen code aangepast.

Scherm: `/admin/leads/create`. Bekeken op desktop en tablet. Mobiel valt buiten scope.

## Conclusie

Verbeteren. Geen nieuwe visuele stijl nodig: kleuren en componenten blijven. Het probleem zit in een paar fouten en in de volgorde van het formulier. Geen animaties toevoegen; dit is een invulscherm waar snelheid telt.

## Betrokken bestanden

- `packages/Webkul/Admin/src/Resources/views/leads/create.blade.php`
- `packages/Webkul/Admin/src/Http/Controllers/Lead/LeadController.php` (`store`, `storeLead`)
- `resources/views/adminc/components/{emails,phones,yes-no}.blade.php`
- `packages/Webkul/Admin/src/Resources/views/leads/common/` (gedeeld met het bewerkscherm)

## 1. Fouten (eerst)

Punten 1–3 en 5 komen uit de code en zijn niet nagespeeld door op te slaan. Punt 4 is in de browser bevestigd.

| # | Probleem | Gevolg | Waar |
|---|---|---|---|
| 1 | Anamnese, lengte en gewicht worden alleen bewaard als er een persoon gekoppeld is. "Persoon aanmaken" staat standaard uit. | Zonder suggestie of schakelaar verdwijnt de invoer zonder melding. | `LeadController.php:657` |
| 2 | Metalen, claustrofobie en allergieën staan voorgevuld op "Nee". | Met een gekoppelde persoon wordt "Nee" vastgelegd zonder dat het gevraagd is. Risico bij MRI. | `yes-no.blade.php` (`value => 0`), `create.blade.php:348` |
| 3 | Bij een validatiefout toont de melding alleen `response.data.message`. | Niet zichtbaar welke velden fout zijn. | `create.blade.php:1040` |
| 4 | Labelkeuze bij e-mail en telefoon is leeg: `defaultLabel` wordt in `data()` gebruikt voordat het bestaat. | Ziet er kapot uit; server slaat alsnog "Eigen" op. Raakt ook andere schermen met deze componenten. | `emails.blade.php:157`, `phones.blade.php:147` |
| 5 | "Minimaal e-mail of telefoon" is verplicht maar staat nergens. De `*` bij anamnese wordt juist niet afgedwongen. | Verrassing bij opslaan. | `LeadValidationService.php` |

**Voorstel voor 1 en 2 (nog te bevestigen):** geen voorgeselecteerd antwoord, en een persoon verplicht (koppelen of aanmaken) zodra er anamnese is ingevuld. Let op: `(int) null === 0`, dus `yes-no` moet `null` apart behandelen.

## 2. Indeling

Nu: één kolom van ruim drie schermen hoog, rechts een lege derde tot er suggesties zijn. Afdeling (verplicht), kanaal en bron staan onderaan.

```
┌ Lead aanmaken ─────────────────────────── [Annuleren] [Opslaan] ┐
├──────────────────────────────────────┬──────────────────────────┤
│ Persoon                              │ Mogelijke matches        │
│ [Aanhef] [Initialen] [Voornaam     ] │  (leeg: "Vul naam, mail  │
│ [Tussenv.] [Achternaam *           ] │   of telefoon in")       │
│ [Tussenv.] [Aangetrouwde naam      ] │                          │
│ [Geboortedatum] [Geslacht] [BSN    ] ├──────────────────────────┤
│                                      │ Aanvraag                 │
│ Contact (e-mail of telefoon *)       │ Afdeling *               │
│ [Telefoon] [Label]                   │ Type                     │
│ [E-mail  ] [Label]                   │ Kanaal                   │
│                                      │ Bron                     │
│ Adres                                │ Toegewezen aan           │
│ [Postcode] [Nr] [Toev.] [Opzoeken]   │ Beschrijving             │
│ [Straat           ] [Plaats        ] │                          │
│                                      │                          │
│ Anamnese                             │                          │
│ Metalen?          ( ) Ja  ( ) Nee    │                          │
│ ▸ Contactpersoon, organisatie, MRI   │                          │
└──────────────────────────────────────┴──────────────────────────┘
```

- Matches bovenaan rechts, zodat dubbele personen tijdens het typen opvallen.
- Tablet staand: matches boven het formulier, "Aanvraag" eronder.
- Eerst bij een gebruiker controleren of MRI-status en organisatie ingeklapt mogen.
- Het bewerkscherm deelt onderdelen en moet mee gecontroleerd worden.

## 3. Opruimen

- Label boven elk veld; placeholders niet als label (nu twee keer "Tussenvoegsel" zonder verschil na invullen). Veel velden missen een gekoppeld label.
- "Diagnoseformulier aanwezig?" weghalen bij aanmaken (altijd "Nee").
- E-mail/telefoon: "Default" → "Standaard"; verwijderknop rustig en pas bij twee regels.
- Ongebruikt component `v-multiple-persons-component` uit `create.blade.php` verwijderen (±170 regels).
- Knop "Annuleren" toevoegen.

## Volgorde

1. Fouten 1–5
2. Opruimen
3. Indeling

## Testen

Pest-tests voor fout 1, 2 en 5 (zie `tests/Feature/Leads/LeadCreatePersonFromLeadTest.php`); schermcontrole op desktop en tablet.
