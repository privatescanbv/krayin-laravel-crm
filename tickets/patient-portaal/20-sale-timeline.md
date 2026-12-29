# 20 — Tijdlijn per sale

- **Status:** deels, stub (29-12-2026). Repo krayin-laravel-crm, branch `development`, commit bfc01a9c5.
  - `GET sales/{id}/timeline` geeft vaste data voor vaste sale-id's (`PatientSalesController::timeline()`), achter `patient.stub`.
  - Nog nodig: afleiden uit statuswissels, afspraken en gepubliceerde uitslagen.

**Trello:** https://trello.com/c/BUXtvUcx
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 01, [portaal/02](../portaal/02-appointment-detail.md)  ·  **Grootte:** M  ·  **Prio:** S  ·  **Bron:** TRJ-005

## Scope

- `GET patient/{id}/sales/{saleId}/timeline`, afgeleid (geen nieuwe tabel):
  - wissels van de patiëntstatus (ticket 01), uit de "Status gewijzigd"-activiteiten in het Wijzigingslogboek
    (zelfde bron als `SalesLead::scopeWithStageEnteredAt`); alleen als de patiëntstatus verandert;
  - afspraken ([portaal/02](../portaal/02-appointment-detail.md));
  - gepubliceerde uitslagen ([portaal/01](../portaal/01-document-type.md), type "verslag", mits zichtbaar voor de patiënt).
- Per item: `at`, `label`, `kind`, `target: {id, label}`. Alleen mijlpalen, nooit interne fases.

## Acceptatie

- Twee interne fasewissels binnen dezelfde patiëntstatus geven één tijdlijnitem.
