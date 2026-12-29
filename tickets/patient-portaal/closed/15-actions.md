# 15 — Patiëntacties (`actions`)

- **Status:** gedaan (29-12-2026). Getest in oplevering #96, gemerged in `development` (3cd619e9e). Beperkte scope: alleen `document_request`.
  - `GET actions` geeft echte data zonder `patient.stub` (`PatientActionService`); dashboard `open_actions` uit dezelfde bron.
  - CRM: knop **Document opvragen** op de sale (`POST admin/sales-leads/{id}/document-requests`).
  - Upload met `request_id` alleen voor een open verzoek van die persoon (anders 422).
  - Nog niet: `form` (na 14), `payment` (na 17), `appointment_confirm` (apart ticket: bevestigstatus ontbreekt).

**Trello:** https://trello.com/c/Kb8zGR49
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 09, 14  ·  **Grootte:** M  ·  **Prio:** M  ·  **Bron:** api-voorstel §4.2, DASH-002

## Doel

"Door jou te doen": één lijst met alles wat de patiënt nog moet doen, per sale.

## Scope

- `GET patient/{id}/actions?sale_id=`: voegt bestaande bronnen samen, geen nieuwe tabel.

  | Type | Bron | Klaar wanneer |
  |---|---|---|
  | `form` | ticket 14 | formulier definitief verzonden |
  | `document_request` | `Activity type=task` met `additional.requested_document_type`, gepubliceerd naar de patiënt | upload met dat `request_id` (ticket 09) |
  | `payment` | ticket 17 | betaald |
  | `appointment_confirm` | `OrderPersonConfirmation` | bevestigd |

- Per actie: `type`, `label`, `sale: {id, label}`, `due_at`, `target: {id, label}` (waar de actie wordt gedaan).
- CRM-admin: een document opvragen bij de patiënt (taak aanmaken + publiceren).

## Acceptatie

- Een afgeronde actie verdwijnt uit de lijst.
- Acties van een andere persoon zijn nooit zichtbaar.

## Overdracht — DEV → TESTER (2026-12-29)

- **Oplevering / tickets:** `tickets/patient-portaal/closed/15-actions.md` (beperkte scope van de PO: alleen `document_request`).
- **Waar:** branch `factory/96-patient-portaal`.
- **Gedaan:**
  - `GET api/patient/{id}/actions?sale_id=&page=&per_page=`: open documentverzoeken (taak, `additional.requested_document_type`,
    gepubliceerd naar de persoon, op een sale van de persoon, niet afgerond, geen eigen upload met dat `request_id`).
    Afgerond wordt bij het lezen afgeleid; een GET wijzigt niets. Sortering `due_at` oplopend, zonder deadline achteraan.
  - Dashboard `open_actions` = `{count, items}` met de eerste 3 van dezelfde lijst, ook als stubs aan staan.
  - `POST documents` met `request_id`: check en opslaan in één transactie; geen open verzoek van deze persoon → 422 op `request_id`.
  - CRM: knop **Document opvragen** op `/admin/sales-leads/view/{id}` (persoon van de sale, documenttype, uiterste datum).
    Taak en publicatie in één transactie (`PatientDocumentRequestService::request`). Deadline = 23:59 lokale datum, opgeslagen in UTC.
    Geen vrij-tekstveld; er wordt niets gelogd.
- **Niet gedaan:** `form`, `payment`, `appointment_confirm` (buiten scope volgens PO). Geen handleidingpagina (project heeft geen `docs/handleiding`).
- **Aannames:** "documenttype van een andere sale" bestaat niet in het model (documenttypes zijn globaal): getest als onbekend id en `to_migrate` → 422.
  Recht "sale zien" = `sales-leads.view`, net als de sale-pagina zelf.
- **Zo controleer je het:** `php artisan test tests/Feature/Api/patient/PatientActionsTest.php tests/Feature/Sales/SalesLeadDocumentRequestTest.php`.
  Handmatig: als admin een sale met een persoon openen, **Document opvragen**, daarna `GET api/patient/{keycloak-id}/actions`.
- **Risico's:** `schedule_to` van deze taken staat in UTC (eis 4), terwijl de rest van het CRM `schedule_to` als lokale tijd leest:
  in het CRM-activiteitenoverzicht staat de deadline daardoor als 22:59 (winter) / 21:59 (zomer) op dezelfde datum.
