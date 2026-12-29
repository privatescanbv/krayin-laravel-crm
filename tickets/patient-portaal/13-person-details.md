# 13 — Persoonsgegevens: whitelist, huisarts/noodcontact, correctieverzoek

- **Status:** gedaan (29-12-2026). Repo krayin-laravel-crm, branch `development`, commit 4324df3b6.
  - `GET/PATCH details` met `editable_fields`, huisarts en noodcontact; kerngegevens geven 422; wijziging staat als system activity in het logboek (getest); correctieverzoek maakt precies één taak (getest).
  - Afwijkend: `PUT naw` accepteert nog kerngegevens (naam e.d.), omdat het oude portaal die stuurt. De whitelist geldt alleen voor `details`.
  - Gecontroleerd op 29-12-2026: `tests/Feature/Api/patient` groen (169 tests).

**Trello:** https://trello.com/c/p5wS2icO
**Trello-label:** `NOT_READY`

**Afhankelijk van:** –  ·  **Grootte:** M  ·  **Prio:** M/S  ·  **Bron:** K14, DATA-001…004

## Scope

- `GET patient/{id}/details` (opvolger van `naw`): huidige velden + `editable_fields[]` + `updated_at`.
- DATA-003: `general_practitioner{name, practice, phone}` en `emergency_contact{name, relationship, phone}`.
  De velden staan al op `Person` (2026-11-03), alleen nog niet in de patiënt-API.
- `PATCH patient/{id}/details`: alleen contactgegevens, adres, huisarts en noodcontact (whitelist).
  Kerngegevens (naam, geboortedatum, geslacht) weigeren. Audit via `HasAuditTrail`.
- `POST patient/{id}/details/correction-requests`: correctieverzoek voor kerngegevens → taak in de werkvoorraad
  (`Activity type=task` op de persoon).
- Oude `naw`-routes laten werken tot het oude portaal weg is, maar met dezelfde whitelist.

## Acceptatie

- PATCH met `first_name` geeft 422; contactgegevens wijzigen lukt en staat in het Wijzigingslogboek.
- Correctieverzoek maakt precies één taak.
