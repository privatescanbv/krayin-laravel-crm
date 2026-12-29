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

    // Mandates (ticket 23): a patient gives another portal user access to one sale.
    'mandates' => [
        'invitation_valid_days' => 7,
        // Longest and default duration of a mandate.
        'max_months' => 12,
        // Invitation mails (new and resent) per patient per day.
        'max_invitations_per_day' => 10,
        // Page of the patient portal that handles the invitation; the token is added as query parameter.
        'accept_path' => env('PATIENT_PORTAL_MANDATE_ACCEPT_PATH', '/machtiging-accepteren'),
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
