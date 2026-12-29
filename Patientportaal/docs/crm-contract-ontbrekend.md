# CRM-contract: ontbrekende patiëntportaal-API’s

Dit document beschrijft de endpoints die het patiëntenportaal nodig heeft volgens FO v0.8, maar die in de huidige patient-API nog ontbreken. De portal-repo bouwt de CRM-server niet. Tot een endpoint live is, blijft `crmClient` `501` / `API onderdeel moet nog worden gebouwd.` teruggeven. Geen mockdata in productie.

Bestaande conventies (blijven gelden):

- Auth: `Authorization: Bearer <Keycloak access token>`
- Patiënt-id in het pad: Keycloak `sub` (`{id}`)
- Basis: `/api/patient/{id}/…`
- Fouten: HTTP-status + JSON `{ "message": "…" }` zonder medische inhoud in logs
- 401: sessie ongeldig; 403: geen toegang tot dit dossier; 404: object bestaat niet of hoort niet bij deze context
- Pagineren waar lijsten groeien: `?page=&per_page=` plus `{ data, meta }`

Autorisatie: elke call geldt voor de actieve patiëntcontext van de ingelogde gebruiker. Een gemachtigde ziet alleen objecten binnen zijn rechten. Impersonatie gebruikt nooit het account van een gemachtigde.

---

## 1. Preferences (uitbreiding bestaand)

`GET/PUT /api/patient/{id}/preferences` bestaat al voor `email_notifications_enabled`, `language`, `onboarding_completed_at`.

Aanvulling:

| Sleutel | Type | Doel |
|---|---|---|
| `terms_accepted_version` | string | Versie van de gebruikersvoorwaarden die de patiënt heeft geaccepteerd (AUTH-005/006) |
| `language` | `nl` \| `en` | Portaltaal; Duits pas na B-02 |

PUT mag onbekende sleutels negeren of 422 geven; het portaal valt terug op lokale opslag tot de sleutel bestaat.

---

## 2. Patiëntcontexten (AUTH-009, MGT-009)

`GET /api/patient/{id}/contexts`

Response:

```json
{
  "data": [
    {
      "patient_id": "…",
      "display_name": "…",
      "relation": "zelf" | "gemachtigde",
      "mandate_id": null
    }
  ]
}
```

Zolang dit ontbreekt toont het portaal één context uit NAW.

`PUT /api/patient/{id}/contexts/active` body `{ "patient_id": "…" }` — optioneel als de Bearer al de actieve context bepaalt.

---

## 3. Machtigingen (MGT-001 t/m MGT-019)

| Methode | Pad | Doel |
|---|---|---|
| GET | `/mandates` | Lijst machtigingen van de patiënt |
| POST | `/mandates/invitations` | Uitnodigen |
| GET | `/mandates/{mandateId}` | Detail |
| PUT | `/mandates/{mandateId}` | Rechten wijzigen |
| POST | `/mandates/{mandateId}/revoke` | Intrekken |
| POST | `/mandates/invitations/{invitationId}/cancel` | Uitnodiging annuleren |
| POST | `/api/patient/mandate-invitations/accept` | Uitnodiging accepteren (token, nog geen dossiertoegang vóór acceptatie) |
| POST | `/api/patient/mandate-invitations/reject` | Uitnodiging afwijzen |

Machtiging-object:

```json
{
  "id": "…",
  "name": "…",
  "email": "…",
  "purpose": "…",
  "status": "actief|in-afwachting|afgewezen|ingetrokken|verlopen|geannuleerd",
  "permissions": ["dossier", "bestanden", "berichten"],
  "since": "ISO-8601"
}
```

POST uitnodiging body: `{ name, email, purpose, message?, permissions[] }`.

Uitnodiging-token is eenmalig, tijdgebonden, en geeft vóór acceptatie geen inzage.

B-04 (herinnering) blijft open; geen herinnerings-endpoint tot besluit.

---

## 4. Toestemmingen gegevensdeling (CONS-001 t/m CONS-006)

| Methode | Pad |
|---|---|
| GET | `/consents` |
| GET | `/consents/history` |
| PUT | `/consents/{category}` body `{ "active": true\|false }` |

Toestemming is iets anders dan een machtiging. Wijzigingen altijd in historie.

```json
{ "category": "huisarts", "label": "Huisarts", "active": true, "since": "ISO-8601" }
```

---

## 5. Adresboek (ADR-001 t/m ADR-003)

| Methode | Pad |
|---|---|
| GET | `/address-book` |
| POST | `/address-book` |
| PUT | `/address-book/{contactId}` |
| DELETE | `/address-book/{contactId}` |

```json
{ "id": "…", "name": "…", "email": "…" }
```

---

## 6. Documenten delen (SHR; FO INT-007: delen geen MVP, schermen bestaan)

Delen blijft geblokkeerd tot machtigingen én toestemmingen live zijn.

| Methode | Pad |
|---|---|
| GET | `/shares` |
| POST | `/shares` |
| POST | `/shares/{shareId}/revoke` |
| GET | `/api/patient/shares/external/{token}` | Externe ontvanger, geen patiëntsessie |

POST body: `{ document_ids[], recipient_name, recipient_email, save_to_address_book? }`

Share-object: `{ id, recipient_name, recipient_email, document_ids, status, shared_at, valid_until }`

B-05 (vervaltermijn deelvoorstel) blijft open.

Deelvoorstel medewerker (S-21): `GET /shares/proposals`, `POST /shares/proposals/{id}/accept|reject`. Pas bouwen als CRM dit levert.

---

## 7. Audit (DOS-005 t/m DOS-007, SEC-003/004)

| Methode | Pad |
|---|---|
| GET | `/audit?from=&to=&type=` |
| POST | `/audit` |

Lezen: tijdlijnregels met `is_audit: true`. Schrijven: `{ action, object_type?, object_id?, outcome: "ok"|"geweigerd"|"fout" }` zonder extra PII.

Zolang dit ontbreekt toont het dossier geen verzonnen auditregels. Client-`registreerAudit` blijft no-op.

---

## 8. Impersonatie (AUTH-011)

`POST /api/patient/impersonation/session` — alleen voor bevoegde CRM-medewerkers, via een kortlevend token uit het CRM, niet via de URL van een gemachtigde.

Body: `{ "token": "…" }`  
Response: zelfde tokenvorm als een patiëntsessie, plus `impersonation: true` en `patient_id`.

Het portaal accepteert nu geen impersonatie-token.

---

## 9. Forms draft/submit (FORM-003/004)

Huidig: GVL wordt als tekstbestand geüpload; andere lijsten hebben `open_url`.

Gewenst:

| Methode | Pad |
|---|---|
| GET | `/forms/{formId}` inclusief vragen/stappen |
| PUT | `/forms/{formId}/draft` body `{ answers }` |
| POST | `/forms/{formId}/submit` body `{ answers, signature? }` |

Status `submitted` / `submitted_at` is de enige reden om de open actie in het portaal te laten verdwijnen. Upload van een document is geen submit.

`open_url` blijft alleen https op `*.privatescan.nl`.

---

## 10. MRI-series (MRI-004)

`GET /documents/{id}/mri` of `/mri/{studyId}/series` met series/slices.

Wacht ook op B-09 (viewerleverancier). Tot die tijd blijft de viewer een placeholder zonder echte beelddata.

---

## 11. Upload-bevestiging (DOC-006, bestaand pad)

`POST /documents` bestaat. Aanvulling zodat type en traject server-side meekomen:

- `document_type_id` (uit `GET /document-types`)
- `sale_id` of `order_id` (zorgtraject)

Afwijzing (type, malware, validatie) met begrijpelijke `message`. Status na succes: ontvangen.

---

## 12. Overzicht: vorige aanmelding

Optioneel veld op NAW of preferences: `last_login_at` (ISO-8601). Zolang het ontbreekt toont het overzicht geen tijdstip.

---

## Acceptatie voor koppelen

Een endpoint is “live” als:

1. Het pad bestaat (geen 404 op de route zelf)
2. Auth 401 zonder token, 200/403 met geldige patiënt-Bearer
3. Responsevelden mappen 1-op-1 op de poorten in `portal/src/api/poorten.ts`

Pas dan verdwijnt `nogNietBeschikbaar()` voor die poort.
