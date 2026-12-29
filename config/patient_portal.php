<?php

/*
|--------------------------------------------------------------------------
| Patient portal
|--------------------------------------------------------------------------
|
*/

return [
    // Endpoints that still return fixed example data (sale timeline, actions, appointment requests)
    // answer 501 unless this is on. Only for local/acceptance, never in production.
    'stubs_enabled' => (bool) env('PATIENT_PORTAL_STUBS', false),

    // Contact block on the portal dashboard (ticket 16); set per environment, null when not set.
    'contact' => [
        'phone'         => env('PATIENT_PORTAL_CONTACT_PHONE') ?: null,
        'email'         => env('PATIENT_PORTAL_CONTACT_EMAIL') ?: null,
        'opening_hours' => env('PATIENT_PORTAL_CONTACT_OPENING_HOURS') ?: null,
    ],

    // Portal blocks per sale type (ticket 18), per department key (Departments::key()). 'default' applies to every
    // sale of the department; 'types' overrides it per product type, keyed by the App\Enums\ProductType value
    // (e.g. 'mriscan' => ['results']). Allowed values: forms, payments, results, insurance, aftercare; others are ignored.
    'features' => [
        'privatescan' => [
            'default' => ['forms', 'payments', 'results'],
            'types'   => [],
        ],
        'herniapoli' => [
            'default' => ['forms', 'payments', 'results', 'insurance', 'aftercare'],
            'types'   => [],
        ],
    ],
];
