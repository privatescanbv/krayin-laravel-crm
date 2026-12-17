<?php

/*
|--------------------------------------------------------------------------
| Patient portal
|--------------------------------------------------------------------------
|
*/

return [
    // Endpoints that still return fixed example data (sales, forms, actions, appointment requests, Forms callbacks)
    // answer 501 unless this is on. Only for local/acceptance, never in production.
    'stubs_enabled' => (bool) env('PATIENT_PORTAL_STUBS', false),

    // Contact block on the portal dashboard (ticket 16). TODO: fill in the real contact details.
    'contact' => [
        'phone'         => null,
        'email'         => null,
        'opening_hours' => null,
    ],
];
