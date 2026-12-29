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
];
