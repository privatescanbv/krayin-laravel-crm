# 17 — Betaalstatus per sale

- **Status:** gedaan (29-12-2026). Getest in oplevering #96, gemerged in `development` (3cd619e9e).
  - `GET patient/{id}/sales/{saleId}` vult `payment_status` en `outstanding_amount` (`PatientSaleService::payment()`,
    `PatientPaymentStatus`); per order `Order::payableTotal()` en `netReceivedAmount()`, openstaand per order (min. 0) opgeteld.
  - Lijst en dashboard ongewijzigd. Beide velden worden in de api_http-log geredigeerd (`config/api-http-log.php`).
  - Tests: `tests/Feature/Api/patient/PatientSalesTest.php`.

**Trello:** https://trello.com/c/hcqJgphl
**Trello-label:** `NOT_READY`

**Afhankelijk van:** 02  ·  **Grootte:** S  ·  **Prio:** M  ·  **Bron:** FIN-002, FIN-005

## Scope

- `payment_status: {id, label}` op de sale-resource (ticket 02): `open`, `partially_paid`, `paid`,
  `refunded`, afgeleid uit `OrderPayment` tegen het orderbedrag van de orders in de sale.
- Alleen de status en het openstaande bedrag; geen inkoopprijzen of interne bedragen (FIN-005).

## Open

- Patiëntfacturen en offertes (FIN-001/004) hebben nog geen bron (V-P5): niet in dit ticket.

## Acceptatie

- Tests voor de vier statussen; sale zonder order geeft `null`.
