# 19 — Afspraakverzoek wijzigen/annuleren

- **Status:** deels, stub (29-12-2026). Repo krayin-laravel-crm, branch `development`, commit bfc01a9c5.
  - `POST appointments/{id}/requests` valideert en geeft 404 voor een afspraak van een ander, maar maakt nog geen taak (vast antwoord). Achter `patient.stub`.
  - Nog nodig: taak op de order en idempotentie per open verzoek.

**Trello:** https://trello.com/c/VYUlG5zO
**Trello-label:** `NOT_READY`

**Afhankelijk van:** [portaal/02](../portaal/02-appointment-detail.md)  ·  **Grootte:** S  ·  **Prio:** S  ·  **Bron:** APPT-004

## Scope

- `POST patient/{id}/appointments/{appointmentId}/requests`: `type=change|cancel`, `reason`, `preference`.
- Maakt een taak-activiteit op de order (werkvoorraad).
- Idempotent per afspraak zolang er een open verzoek is: een tweede verzoek geeft het bestaande terug.

## Acceptatie

- Verzoek op een afspraak van een ander geeft 404.
- Tweede verzoek maakt geen tweede taak.
