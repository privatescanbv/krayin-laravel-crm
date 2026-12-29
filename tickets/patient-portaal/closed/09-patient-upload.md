# 09 — Patiënt-upload: soort, sale en verwerkingsstatus

- **Status:** gedaan (29-12-2026). Repo krayin-laravel-crm, branch `development`, commit 3a44d2cbe "upload status".
  - API gebouwd: `PatientFileUploadRequest` met `sale_id` (andere persoon geeft 422, getest) en `request_id`; `processing_status` start op `received`; type is altijd "Extern aangeleverd" (`DocumentType::KEY_OWN_UPLOAD`); `?source=own` (getest). Upload zonder sale/request van het huidige portaal werkt nog.
  - CRM-admin: vervallen. V-P7 besloten op 29-12-2026: patiënt-uploads worden niet beoordeeld. Een upload maakt een activiteit aan die medewerkers in het CRM laat zien dat er een nieuwe upload is; de medewerker bepaalt zelf of er iets mee moet. `processing_status` blijft `received`.

**Trello:** https://trello.com/c/IcTxdf8D
**Trello-label:** `NOT_READY`

**Afhankelijk van:** portaal/01  ·  **Grootte:** M  ·  **Prio:** M  ·  **Bron:** K13, DOC-002, DOC-003, V-P7

## Scope

- `POST patient/{id}/documents`: extra velden `sale_id` (moet van deze persoon zijn) en optioneel
  `request_id` (gevraagd document, ticket 15).
- De lege closure-validatie in `PatientFileUploadController` weg; validatie in een Form Request.
- `additional.processing_status` op de file-activiteit: `received` → `in_review` → `accepted` | `rejected`,
  met een patiëntvriendelijke `rejection_reason`.
- CRM-admin: status zetten op een patiënt-upload (alleen nodig als V-P7 "goedkeuren" wordt).
- Een patiënt-upload krijgt altijd het systeemtype "Extern aangeleverd" (`key = own_upload`,
  [portaal/01](../../portaal/01-document-type.md)); `document_type_id` uit de request is dus niet nodig. De
  medewerker kan het type later omzetten in de CRM-admin.
- `GET patient/{id}/documents?source=own`: eigen uploads met `processing_status`, ook zonder publicatie.

## Acceptatie

- Upload met een `sale_id` van een andere persoon geeft 422.
- Eigen upload staat met status `received` in `?source=own`, en heeft het type "Extern aangeleverd".
