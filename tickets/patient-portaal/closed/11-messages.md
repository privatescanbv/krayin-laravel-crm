# 11 — Berichten: categorie, sale, bijlagen, cursor

- **Status:** gedaan (29-12-2026). Repo krayin-laravel-crm, branch `development`, commits 4324df3b6, 5dbe663ac, 095843325, 3a9dc5a5c, 646e32487.
  - `category` en `sale_id` op berichten, bijlagen als eigen upload, `?before=` cursor met nieuwste eerst (oplopend blijft default voor het oude portaal), `POST messages/read` met `up_to_id`. Alle drie acceptatiecriteria getest.
  - Afwijkend: categorieën staan in de tabel `patient_message_categories` met een beheerscherm (Instellingen) in plaats van in `config/patient_portal.php`. Extra: `conversations`-endpoints.
  - Niet nagelopen in deze controle: MSG-005 (inhoud van de meldingsmail).
  - Gecontroleerd op 29-12-2026: `tests/Feature/Api/patient` groen (169 tests).

**Trello:** https://trello.com/c/QN48GAKm
**Trello-label:** `NOT_READY`

**Afhankelijk van:** –  ·  **Grootte:** M  ·  **Prio:** M  ·  **Bron:** K10, K11, MSG-001…006, V-P6

## Scope

- Kolommen `patient_messages.category` en `patient_messages.sales_lead_id` (nullable).
- `config/patient_portal.php`: berichtcategorieën met `expected_response` en de groep/werkvoorraad waar
  een bericht heen gaat.
- `GET patient/{id}/message-categories` uit die config.
- `POST patient/{id}/messages`: `category` verplicht, `sale_id` optioneel (moet van deze persoon zijn),
  bijlagen als file-activiteit (zelfde regels als upload, ticket 09). Routering naar de groep uit de config.
- `GET patient/{id}/messages?sale_id=&before=`: aflopend gesorteerd met cursor-paginering. Elk bericht krijgt
  `sale: {id, label}`.
- `POST patient/{id}/messages/read` met `up_to_id` in plaats van "alles".
- MSG-005: meldingsmail controleren, alleen "je hebt een nieuw bericht" + link, geen inhoud.

## Acceptatie

- Pagina 1 bevat het nieuwste bericht.
- `read` met `up_to_id` laat nieuwere berichten ongelezen.
- Een bericht zonder categorie geeft 422.
