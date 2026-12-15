# Plan: BSN en APP_KEY veilig beheren (CRM en forms)

- **Status:** gebouwd, nog niet gecommit, niet uitgerold (2026-12-01). Repo's `krayin-laravel-crm` en `privateforms`, branch `development`.
  - Gedaan: stappen 1–5. CRM-testset 2466 geslaagd, 11 overgeslagen; forms `MedicalDataEncryptionTest` 11 geslaagd; rotatiescript 14 scenario's op nagemaakte env-bestanden (niet op een server, geen echte containers).
  - Aanpassing (2026-12-01): het logboek toont bij een BSN-wijziging de laatste 3 tekens (`******345` → `******299`); portaalwachtwoord blijft "verborgen". Al gewiste regels blijven "verborgen".
  - Lokaal: migraties gedraaid; 1046 logregels gewist, geen ciphertext meer in `activities`.
  - Afwijking: de omzetmigratie faalt alleen als er leesbare waarden overblijven, niet op waarden van een andere sleutel (anders blijft ze voor altijd openstaan).
  - Bevinding: lokaal zijn 16 + 7 BSN's en 1141 portaalwachtwoorden niet te ontsleutelen met de lokale CRM-sleutel (vermoedelijk uit een andere omgeving geïmporteerd). Controleer acc en prod met `crm:encrypt-data --dry-run`.
  - Open: Keeper-record `CRM STACK APP_KEY` vullen en controleren; documentatie niet gerenderd; portaalwachtwoorden omkeerbaar bewaren apart bespreken.

## Context

Het BSN blijft bewaard. Er zijn drie zwakke plekken (logboek, stille fout bij verkeerde sleutel, geen omzetcommando). Daarnaast gaan de `APP_KEY`'s van CRM en forms in **Keeper**, moet het rotatiescript voorzichtig met die sleutels omgaan, is er per app een commando om van oude naar nieuwe sleutel te gaan, en komt de instructie in de documentatie.

Wat nu van de sleutel afhangt (lokaal gescand):
- **CRM:** `persons.national_identification_number` (16), `leads.national_identification_number` (7), `persons.password` (1142), `ai_summary_generations.raw_response` (13), `gvl_form_answers.answers` (1043).
- **Forms:** `form_field_responses.value` en de bestanden op disk `documents`.
- Het logboek (`activities`) bevat versleutelde BSN's (33) en portaalwachtwoorden (1013), deels als dubbel gecodeerde JSON.

## 1. Logboek zonder waarden (CRM)

- `app/Casts/EncryptedString.php` implementeert `ComparesCastableAttributes`: gelijke ontsleutelde waarde is geen wijziging.
- `packages/Webkul/Activity/src/Traits/LogsActivity.php`: model-eigenschap `$activityMaskedColumns`; voor die kolommen worden `old`/`new` zonder waarde vastgelegd (label "verborgen"). Instellen op `Person` (`national_identification_number`, `password`) en `Lead` (BSN), met titels "BSN" en "Portaalwachtwoord" via `$activityColumnLabels`.
- Migratie die in bestaande regels alleen de oude en nieuwe waarde van die velden wist (akkoord gegeven, niet terug te draaien). Wie, wanneer en veld blijven staan. Verwerkt ook de dubbel gecodeerde regels; logt alleen het aantal.

## 2. Cast veilig bij verkeerde sleutel (CRM)

`EncryptedString`:
- versleutelde waarde die niet te ontsleutelen is: lezen geeft `null` en een waarschuwing in de log (zonder waarde);
- opslaan met een leeg veld laat zo'n waarde staan; ciphertext wordt nooit nog eens versleuteld; een nieuw ingevoerd BSN overschrijft wel;
- oude leesbare waarden blijven leesbaar tot overal is omgezet.

`LeadValidationService` (en de persoonsvalidatie): BSN `max:20` in plaats van 255, want langere invoer past versleuteld niet in de kolom.

## 3. Omzetcommando's en migratie

**CRM, nieuw:** `crm:encrypt-data {--dry-run} {--reencrypt} {--force}`, naar het voorbeeld van `privateforms/app/Console/Commands/EncryptMedicalDataCommand.php`.
- `app/Support/EncryptedColumns.php`: de vijf kolommen hierboven als enige lijst.
- Zonder opties: leesbare waarden versleutelen. `--reencrypt`: alles ontsleutelen (huidige of `APP_PREVIOUS_KEYS`) en met de huidige sleutel opnieuw versleutelen.
- Per rij via de query builder, met voorwaarde op de oude waarde, eerst controleren dan schrijven. Niet te ontsleutelen: melden en laten staan.
- Tabel met per kolom: leesbaar, versleuteld, **alleen met oude sleutel**, geschreven, mislukt. Logt alleen aantallen.
- Migratie die het commando eenmalig draait: overslaan zonder gegevens, falen bij mislukkingen (draait dan opnieuw).
- Test die faalt als een model een versleutelde cast heeft die niet in `EncryptedColumns` staat.

**Forms:** `forms:encrypt-data --reencrypt` bestaat al en doet precies dit. Alleen de kolom **alleen met oude sleutel** toevoegen (ontsleutelen met uitsluitend de huidige sleutel). Pas als die 0 is, mag `APP_PREVIOUS_KEYS` weg.

## 4. `scripts/rotatie_password.sh`

- Nieuwe key `CRM_APP_KEY` (`APP_KEY` in `.env`); `FORMS_APP_KEY` blijft.
- Alle meldingen en vragen verwijzen naar Keeper-record **`CRM STACK APP_KEY`**, met per app een eigen veld: `CRM` en `forms` (de sleutels van deze omgeving; acc en prod verschillen). Het script noemt bij elke stap record en veld.
- Beide **niet** meer in de standaardronde: alleen als je ze uitdrukkelijk noemt (nu roteert een kale aanroep ook de forms-sleutel).
- Voor het wijzigen, zonder echo op het scherm:
  1. plak de **huidige** sleutel uit Keeper; moet gelijk zijn aan die op de server;
  2. het script toont eenmalig de nieuwe sleutel; zet hem in Keeper en plak hem terug.
  Klopt iets niet of is de invoer leeg: stoppen zonder wijziging.
- Weigeren als `APP_PREVIOUS_KEYS` nog gevuld is (vorige rotatie niet afgerond).
- Oude sleutel naar `APP_PREVIOUS_KEYS`; backups met rechten 600.
- `--controle-keeper CRM_APP_KEY|FORMS_APP_KEY`: alleen vergelijken, niets wijzigen.
- Eindmelding met de volgorde: containers recreaten, `--reencrypt`, `--dry-run` (oude sleutel 0), `APP_PREVIOUS_KEYS` verwijderen, recreaten, Keeper bijwerken, backups verwijderen.

## 5. Documentatie

- `docs/modules/support/pages/support.adoc`: sectie "APP_KEY en Keeper" bij de bestaande Keeper-tekst (je nog niet gecommitte TLS-sectie blijft staan): wat van de sleutel afhangt, Keeper-record `CRM STACK APP_KEY` (velden `CRM` en `forms`, per omgeving), eerste keer vastleggen en controleren, rotatie stap voor stap, herstel na verlies of vergissing, hersteltest, nooit `key:generate` op acc/prod.
- `docs/modules/Development/pages/dev.adoc`: waarschuwing bij het advies om `key:generate` te draaien.
- `privateforms/docs/modules/support/pages/support.adoc`: korte verwijzing met het forms-commando.
- Dit plan als ticket in `tickets/bsn-en-app-key.md`, met status.

## Audit trail

Niveau 3 (BSN, gezondheidsgegevens). Logboek zonder waarden, omzetten en wissen gelogd met aantallen. Inzagelogging valt buiten dit plan.

## Buiten scope

`APP_KEY` van clinic-portal, automatische koppeling met de Keeper-API, het omkeerbaar bewaren van portaalwachtwoorden (apart bespreken), inzagelogging.

## Verificatie

- Pest in CRM: logboek (zelfde waarde, echte wijziging, geen waarden), cast bij verkeerde sleutel, commando (versleutelen, rotatie met en zonder oude sleutel, proefdraai, herhaalbaar), migraties.
- Pest in forms: nieuwe kolom (`tests/Feature/MedicalDataEncryptionTest.php`, met `DB_CONNECTION=sqlite`).
- Script op nagemaakte env-bestanden in de scratchpad: goede invoer, foute huidige sleutel, lege invoer, openstaande `APP_PREVIOUS_KEYS`, standaardronde zonder APP-sleutels.
- Lokaal: `crm:encrypt-data --dry-run`, daarna de migraties, daarna weer `--dry-run`. Geen echte sleutelrotatie op je lokale omgeving.
- `vendor/bin/duster fix --dirty`.

## Uitrol (acc, dan prod)

1. Huidige sleutels in Keeper en controleren met `--controle-keeper`.
2. Backup van database en forms-bestanden.
3. Uitrollen; migraties draaien mee.
4. `crm:encrypt-data --dry-run`: leesbaar en mislukt 0.
