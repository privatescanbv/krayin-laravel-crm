# 20 — Tijdlijn per sale

- **Status:** gedaan (29-12-2026). Getest in oplevering #96, gemerged in `development` (3cd619e9e).
  - `GET sales/{id}/timeline` afgeleid uit "Status gewijzigd"-activities, afspraken en gepubliceerde "Verslagen"
    (`PatientSaleTimelineService`); stub en `patient.stub` op deze route verwijderd.
  - "Verslagen" heeft nu de systeemsleutel `report` (migratie `2026_12_29_110000`); daardoor niet meer te verwijderen.

**Trello:** https://trello.com/c/BUXtvUcx
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 01, [portaal/02](../../portaal/02-appointment-detail.md)  ·  **Grootte:** M  ·  **Prio:** S  ·  **Bron:** TRJ-005

## Scope

- `GET patient/{id}/sales/{saleId}/timeline`, afgeleid (geen nieuwe tabel):
  - wissels van de patiëntstatus (ticket 01), uit de "Status gewijzigd"-activiteiten in het Wijzigingslogboek
    (zelfde bron als `SalesLead::scopeWithStageEnteredAt`); alleen als de patiëntstatus verandert;
  - afspraken ([portaal/02](../../portaal/02-appointment-detail.md));
  - gepubliceerde uitslagen ([portaal/01](../../portaal/01-document-type.md), type "verslag", mits zichtbaar voor de patiënt).
- Per item: `at`, `label`, `kind`, `target: {id, label}`. Alleen mijlpalen, nooit interne fases.

## Acceptatie

- Twee interne fasewissels binnen dezelfde patiëntstatus geven één tijdlijnitem.
