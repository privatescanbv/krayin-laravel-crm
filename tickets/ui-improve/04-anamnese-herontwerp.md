# UI-verbetering: herontwerp tab Anamnese

- **Status:** gebouwd, nog controle op staande tablet en touchscreen (2026-11-26). Branch `development`; stap 1 en 2 in commit `b110b5a28`, stap 3 nog niet gecommit.
  - Gebouwd: `Anamnesis::findings()` en `isConfirmedByGvl()`, component `adminc/anamnesis/person-panel.blade.php` op order, sales, lead en persoon; `card.blade.php` en `AnamnesisCardTest.php` verwijderd (testgeval verplaatst naar `AnamnesisPersonPanelTest.php`).
  - Bevestigd = de getoonde anamnese heeft zelf een voltooide GVL- of narcosevragenlijst.
  - Afwijkingen: formulieren als regels die afbreken, geen tabel met kolomkoppen; Geen ⋯-menu: "Meer acties" vond de opdrachtgever rommelig; alle acties staan nu in één knoppenrij onder de herkomstregel. Alle aandachtspunten hebben dezelfde kleur. Op persoon één regel per dossier met datum.
  - Bekend: na koppelen of ontkoppelen herlaadt de pagina en klapt het blok weer dicht.
  - Bestaand gedrag, nog te beoordelen: "Lichamelijk actief" telt als aandachtspunt.
  - Tests: `tests/Feature/Anamnesis`, `Leads`, `Orders/OrderCrudTest`, `SalesLeadCrudTest`, `AdminUrlStatusTest`: 367 geslaagd. Browser: order 1180 en 1440px; sales, lead en persoon 1440px. Niet: staande tablet, echt touchscreen, acties daadwerkelijk uitvoeren.

## Probleem

- Lange pagina: bij drie personen ±2300px.
- Onduidelijk waar een persoon begint en eindigt: kaders drie à vier diep.
- Naam staat twee keer per persoon.
- Formulieren zijn er later bovenop gezet: tabel, keuzelijst en primaire knop staan vóór de medische informatie.
- Dezelfde herkomst staat drie keer: badge "Overgenomen van Lead", "Gekoppeld aan: Lead" en de koppelkolom in de formulierregel.

## Doel van het scherm

Een medewerker controleert vóór het onderzoek per persoon: is de vragenlijst ingevuld, en is er iets om op te letten?

## Ontwerp

Uitgangspunt (van de opdrachtgever): per persoon **compact een samenvatting van de anamnese en een kort overzicht van alle formulieren met status**; uitklappen geeft alle functies.

### Dichtgeklapt (maximaal drie à vier regels per persoon)

```
Anamnese                                    3 personen · 2 formulieren open

▸ Persoon A                                              187 cm · 86 kg
  Metaal · Medicatie · Operaties · Hart-/vaatziekten
  "Bestaande klant, rapportages vergelijken…"
  ✓ GVL voltooid 03-11    ○ Narcose nieuw
──────────────────────────────────────────────────────────────────────────
▸ Persoon B                                              180 cm · 105 kg
  Operaties · Hart-/vaatziekten · Rookt
  ✓ GVL voltooid 24-11    +1 ouder
──────────────────────────────────────────────────────────────────────────
▸ Persoon C                                              186 cm · 97 kg
  Niet bevestigd
  ○ GVL nieuw
```

### Uitgeklapt (alle functies)

```
▾ Persoon A                                              187 cm · 86 kg
  Metaal                <toelichting>
  Medicatie             <toelichting>
  Operaties             <toelichting>
  Hart-/vaatziekten     <toelichting>
  Opmerking voor kliniek: <volledige tekst>

  Formulier   Status      Aangemaakt   Voltooid
  GVL         Voltooid    29-10        03-11      Bekijken  Ontkoppel
  Narcose     Nieuw       29-10        —          Bekijken  Ontkoppel
  ▸ Oudere formulieren (1)                        + Formulier toevoegen

  Uit lead · gewijzigd 03-11-2026                       [Bewerken]  [⋯]
```

### Regels

| Onderdeel | Keuze |
|---|---|
| Openen | Eén persoon: open. Meerdere: dicht. |
| Samenvatting | Altijd alle namen van de aandachtspunten (nooit afkappen, wel afbreken), lengte en gewicht, opmerking op één regel. |
| Formulieren, dicht | Alle actuele formulieren met status en datum; oudere als aantal. Geen links of knoppen. |
| Naam | Eén keer, in de kop van de persoon. |
| Toelichting | Uitgeklapt zichtbaar naast het punt. Dicht: tooltip op het punt, zoals nu. |
| Herkomst | Eén keer, onderaan uitgeklapt ("Uit lead", "Uit sales", "Alleen deze order"). |
| Functies | Allemaal uitgeklapt: bekijken, ontkoppelen, formulier toevoegen, overnemen van een eerder formulier, bewerken. In ⋯: synchroniseren, overschrijven/terugzetten (met de huidige uitlegteksten). |
| Waarschuwingen over formulieren | Dubbel formulier of "overnemen?": dicht als korte markering, uitgeklapt met de knop. |
| Zonder portaalaccount | Melding op de plek van "+ Formulier toevoegen". |

### Toestanden in de samenvatting

| Situatie | Aandachtspunten | Formulierregel |
|---|---|---|
| GVL voltooid, punten | namen | ✓ GVL + datum |
| GVL voltooid, geen punten | Niets gemeld | ✓ GVL + datum |
| GVL open of bezig | wat er al is, anders "Niet bevestigd" | ○ GVL niet ingevuld / stap n |
| Geen vragenlijst | wat er al is, anders "Niet bevestigd" | Geen vragenlijst |
| Geen anamnese | Geen anamnese | — |

"Niets gemeld" verschijnt dus alleen na een voltooide vragenlijst (fout 1 uit ticket 03).

### Visueel

Bestaande kleuren en lettertype; geen nieuwe stijl. Kleur alleen voor status (altijd met tekst erbij): groen voltooid, amber open of niet bevestigd, rood alleen bij punten die het onderzoek kunnen blokkeren. Eén kader om de lijst, personen gescheiden door een lijn; geen kaders binnen een persoon. Geen animaties.

Bewust niet: tabs per persoon (je kunt niet vergelijken en mist een persoon met aandachtspunten), tegels of rode badges voor elk antwoord.

## Techniek

- Eén Blade-component `adminc/anamnesis/person-panel.blade.php` met native `<details>`/`<summary>`; geen nieuwe JavaScript. Knoppen niet in `<summary>` zetten.
- Aandachtspunten uit de view halen naar `Anamnesis::findings()` (label en toelichting), en de status bepalen uit `AnamnesisFormsOverviewBuilder::buildForPerson`.
- `forms-overview.blade.php` compacter; de bestaande JS (delegatie op `document`) blijft werken.
- Gebruikt op vier schermen: order en sales (`leads/view/anamnese-with-override.blade.php`), lead (`leads/view/anamnese.blade.php`) en persoon (`anamnesis/index.blade.php`, daar gegroepeerd per dossier in plaats van per persoon).
- `card.blade.php` vervalt zodra alle vier om zijn.

## Stappen

1. `findings()` en statusbepaling, met Pest-tests voor de toestanden hierboven.
2. `person-panel` op order en sales.
3. Lead en persoon omzetten; `card.blade.php` verwijderen.
4. Schermcontrole op 820, 1180 en 1440px.

Op 1180px is de middelste kolom nu erg smal; fout 1 uit `02-view-order.md` eerst of tegelijk oplossen.

## Nog te beslissen

1. Welke antwoorden kunnen het onderzoek blokkeren (bijv. metaal, implantaat, claustrofobie, allergie)? Door een medewerker laten bevestigen.
2. Hoe tonen we een anamnese die handmatig is ingevuld zonder vragenlijst? Voorstel: "Niet bevestigd".
