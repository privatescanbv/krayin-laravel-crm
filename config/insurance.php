<?php

return [

    /*
    | Key of the hash chain of the insurance history. Empty: derived from APP_KEY. Set it
    | (and keep it) when APP_KEY is rotated, otherwise the chain no longer verifies.
    */
    'chain_key' => env('INSURANCE_CHAIN_KEY'),

    /*
    | Retention (bewaartermijnen) in years, counted from the date of the record. Basis: the privacy register
    | (docs/modules/privacy/pages/avg-gegevensgebruik.adoc): patient data 15 years (WGBO), financial data 7 years
    | (fiscal retention duty). The audit log follows the longest term of the data it protects. The legal basis
    | and these terms must be confirmed by the privacy officer before go-live; change them here, not in code.
    | `crm:purge-insurance-history` removes expired rows and keeps every remaining chain verifiable. The audit log
    | is kept as restricted system activities (`additional.audit = insurance`); `audit_log` is their retention.
    */
    'retention_years' => [
        'person_history' => (int) env('INSURANCE_RETENTION_PERSON_YEARS', 15),
        'order_history'  => (int) env('INSURANCE_RETENTION_ORDER_YEARS', 7),
        'audit_log'      => (int) env('INSURANCE_RETENTION_AUDIT_YEARS', 15),
    ],

];
