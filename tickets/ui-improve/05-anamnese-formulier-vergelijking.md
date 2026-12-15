# Plan: anamnese (medewerker) en formulieren (patiënt) naast elkaar

- **Status:** gebouwd, nog controle van de mapping door een medewerker (2026-11-26). Branch `development`, nog niet gecommit.
  - Stap 1–4 gebouwd: `FormAnswerMap`, `AnamnesisComparison`, tabel `gvl_form_answers`, job en commando's `anamnesis:fetch-form-answers` / `anamnesis:compare-report`, vergelijkingstabel in het persoonsblok.
  - Afwijkingen: de queue draait synchroon, dus de job heeft geen eigen retries; het uurlijkse `anamnesis:fetch-form-answers --days=7` haalt gemiste formulieren opnieuw en ruimt verweesde antwoorden op. "active" staat niet meer bij de aandachtspunten.
  - Lokaal: 1043 formulieren opgehaald, 0 mislukt; 1019 anamneses vergeleken. Verschil het vaakst bij gewicht (180), stil liggen (174), kanker familie (167), operaties (162), hart-/vaatziekten (155); meestal medewerker Nee en patient Ja. Metaal andersom: 89 keer medewerker Ja, patient Nee. "Beweegt regelmatig" 56% verschil, implantaat 33%: mapping nalopen.
  - Tests: Anamnesis, Console, Leads, Persons, Orders, SalesLeadCrud, AdminUrlStatus, webhook: 864 geslaagd, 10 overgeslagen. Browser: leadscherm op 1180 en 1440px.
  - Uitrol: migraties draaien; `2026_12_01_100000_fetch_existing_gvl_form_answers` haalt de historie eenmalig op (2026-12-01). Op acc al handmatig gedaan en werkt; productie nog open.
  - Open: mapping bevestigen; "Hartoperatie" is volgens de vraag een hartkatheterisatie (label niet aangepast); inzagelogging.

## Context

De klant wil GVL en narcose, die deels dezelfde vragen stellen, **bij elkaar zien, vooral waar ze verschillen** met elkaar of met de anamnese van de medewerker. Idealiter zijn de waarden gelijk.

Huidige stand (onderzocht):
- De patiëntantwoorden staan alleen in de forms-app (`privateforms`). Er wordt niets automatisch naar de anamnese gekopieerd.
- De forms-app biedt al `GET /api/forms/{id}` (zelfde id als `gvl_form_id`, bestaande `X-API-KEY`): `fields[key] = [vraag, waarde]`. **Geen wijziging in forms nodig.**
- Waarden: `ja`/`nee`, vrije tekst, en JSON-tabellen (medicatie, metaal). Vraagteksten staan in de taal van de patiënt, dus de CRM toont eigen Nederlandse labels.
- Lokaal hebben 1046 voltooide koppelingen antwoorden om de mapping tegen te toetsen.

## Besluiten (opdrachtgever)

1. Kopie in de CRM, **alleen wat nodig is**.
2. Verschillen **alleen tonen**; aanpassen via "Bewerken".
3. Alleen **anamnesevragen**. Pacemaker e.d. tellen alleen mee via het onderwerp waar ze onder vallen; zwangerschap, huidige klachten en overige narcosevragen blijven in het formulier.

## Mapping

Elke bron heeft een soort, omdat de vragen niet even breed zijn:
- **gelijk**: ja en nee zeggen allebei iets.
- **deel**: smallere vraag; alleen *ja* zegt iets.
- **ruimer**: bredere vraag; alleen *nee* zegt iets.

Eén regel voor "verschil": er is tegelijk bewijs voor ja (medewerker, gelijk of deel) en voor nee (medewerker, gelijk of ruimer).

| Anamneseveld | GVL | Narcose (`step2n_…`) |
|---|---|---|
| metals | `step3_heeft_metaal` | — |
| implant | deel: `step3_heeft_pacemaker`, `_stent`, `_hartkleppen` | ruimer: `implantaten` |
| medications | gelijk: `step2_gebruikt_medicatie`; deel: `step3_gebruikt_metformine` | deel: `medicatie`, `pijnstillers` |
| glaucoma | `step3_glaucoom` | ruimer: `ogen` |
| claustrophobia | `step3_claustrofobisch` | — |
| dormicum | `step3_wil_rustgevend` | — |
| heart_surgery (= hartkatheterisatie) | `step3_gehad_katheterisatie` | — |
| surgeries | `step2_geopereerd` | — |
| heart_problems | — | ruimer: `hart_bloedsomloop` |
| back_problems (ja = kan stil liggen) | `step3_kan_stil_liggen` | — |
| allergies | gelijk: `step2_heeft_allergieen`; deel: `step3_allergisch_jodium` | gelijk: `allergies` |
| digestive_problems | — | `slokdarm_maag_darm` |
| hereditary_vascular | `step2_familie_hartvaat` | — |
| hereditary_tumors | `step2_familie_kanker` | — |
| hereditary_heart | geen bron | geen bron |
| smoking | `step2_rookt` | `rookt` |
| diabetes | `step2_diabetes` | ruimer: `stofwisselingziekte` |
| infectious_disease | `step2_infectieziekte` | ruimer: `infectieziekte` |
| active | — | `regelmatig_sport` |
| height, weight | `lengte`, `gewicht` | `lengte`, `gewicht` |

Toelichtingen (`*_beschrijving`) worden naast elkaar getoond, niet automatisch vergeleken.

**Door een medewerker te bevestigen vóór livegang:** implant, medications, glaucoma, heart_problems, diabetes, infectious_disease, allergies, en of er een bron is voor hereditary_heart.

## Opslag

Nieuwe tabel `gvl_form_answers`: `gvl_form_id` (uniek, want één formulier kan aan meerdere anamneses hangen), `form_type`, `answers` (cast `encrypted:array`), `fetched_at`, timestamps.

- Alleen de sleutels uit de mapping plus hun toelichtingen. Naam, adres, e-mail, telefoon en handtekening worden direct weggegooid.
- De response nooit loggen (`FormService::parseResponse` logt bij fouten een stuk body, dus niet daarvoor gebruiken).
- Verwijderen zodra geen `anamnesis_gvl_forms`-regel meer naar het formulier verwijst.

**Audit trail: niveau 3** (gezondheidsgegevens). In deze stap: versleuteld, geen waarden in logs, ophalen en verwijderen gelogd zonder inhoud, bewaartermijn volgt de koppeling. Inzagelogging bestaat voor de anamnese voor zover onderzocht niet; dat is een apart vraagstuk en valt buiten dit plan.

## Stappen

0. Plan opslaan als `tickets/ui-improve/05-anamnese-formulier-vergelijking.md`.

1. **Mapping en vergelijking** (zonder UI)
   - `app/Support/Anamnesis/FormAnswerMap.php`: bovenstaande tabel als data, met de Nederlandse labels uit `Anamnesis::findings()` (gedeeld, niet dubbel).
   - `app/Services/Anamnesis/AnamnesisComparison.php`: anamnese + antwoorden per type → regels (onderwerp, medewerker, GVL, narcose, verschil, toelichtingen); decodeert de medicatie- en metaaltabellen.
   - Pest: elke soort bron, omgekeerd veld, meerdere sleutels, ontbrekend antwoord, JSON en oude vrije tekst, lengte/gewicht.

2. **Ophalen en bewaren**
   - Migratie en model `GvlFormAnswer`.
   - `FormService::getFormAnswers(int $formId)` (hergebruikt `buildApiUrl`/`makeRequest`).
   - Queued job `FetchGvlFormAnswers`, gedispatcht na commit vanuit `GvlFormService::updateStatus` bij `Completed`; webhook en uursync lopen daar al langs. Idempotent, met retries.
   - Command `anamnesis:fetch-form-answers` (`--dry-run`) voor bestaande en gemiste formulieren.
   - Opruimen bij ontkoppelen.
   - Pest met `Http::fake`: alleen toegestane sleutels bewaard, fout of timeout, geen waarden in log, opruimen.

3. **Mapping toetsen op echte data**
   - Command `anamnesis:compare-report`: per onderwerp aantallen gelijk / verschil / geen bron, **alleen tellingen**.
   - Rapport en mapping met een medewerker doornemen. Onderwerpen met opvallend veel verschillen eerst nalopen.

4. **Scherm** (`resources/views/adminc/anamnesis/person-panel.blade.php`)
   - Formulieren: de actuele, voltooide GVL en narcose uit `AnamnesisFormsOverviewBuilder::buildForPerson` (`active_forms`), met datum in de kolomkop.
   - Dicht: extra markering "⚠ Verschil: Metaal, Rookt".
   - Uitgeklapt, vervangt de lijst met aandachtspunten zodra er antwoorden zijn:

```
Onderwerp        Medewerker   GVL 03-11   Narcose 05-11
⚠ Metaal         Nee          Ja          —
    GVL: 3 stents (2021)
⚠ Rookt          Nee          Ja          Nee
  Medicatie      Ja           Ja          Ja
▸ Toon alle vragen (14)
```

   - Volgorde: verschillen, dan ja-antwoorden; de rest achter "Toon alle vragen" (native `<details>`).
   - Alle antwoordtekst met `v-pre` (patiëntinvoer binnen de Vue-root).
   - Zonder opgeslagen antwoorden blijft het scherm zoals nu, met "Antwoorden nog niet opgehaald" als het formulier wel voltooid is.

## Buiten scope

Overnemen of automatisch invullen, vragen zonder anamneseveld, AFB-document, wijzigingen in de forms-app.

## Los punt

`active` betekent "Beweegt u regelmatig?" maar staat nu tussen de rode aandachtspunten. Voorstel: uit `findings()` halen en alleen in de vergelijking tonen.

## Verificatie

- `vendor/bin/sail artisan test --compact tests/Feature/Anamnesis`
- Lokaal: `anamnesis:fetch-form-answers` tegen de lokale forms-app, daarna `anamnesis:compare-report`.
- Browser op 1180 en 1440px met een persoon die zowel GVL als narcose heeft.
- `vendor/bin/duster fix --dirty`.
