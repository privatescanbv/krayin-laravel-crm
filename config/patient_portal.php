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

    // Mandates (ticket 23): a patient gives another portal user access to one sale, until revoked (or an optional end).
    'mandates' => [
        // The invitation link stays temporary and single use.
        'invitation_valid_days' => 7,
        // Invitation mails (new and resent, also with a new account) per patient per day.
        'max_invitations_per_day' => 10,
        // The patient gets a reminder of each active mandate every this many months after acceptance.
        'reminder_interval_months' => (int) env('PATIENT_PORTAL_MANDATE_REMINDER_MONTHS', 6),
        // Page of the patient portal that handles the invitation; the token is added as query parameter.
        'accept_path' => env('PATIENT_PORTAL_MANDATE_ACCEPT_PATH', '/machtiging-accepteren'),
        // Page of the patient portal with the own mandates, linked from the reminder.
        'overview_path' => env('PATIENT_PORTAL_MANDATE_OVERVIEW_PATH', '/machtigingen'),
    ],

    // Changing the login address of the portal account (ticket 30): only after confirmation from the new address.
    'email_change' => [
        'token_valid_hours' => 24,
        // Requests (POST email-change-requests) per patient per day.
        'max_requests_per_day' => 5,
        // Failed verify calls (unknown, used or lapsed token) per patient per hour.
        'max_failed_verifications_per_hour' => 5,
        // Page of the patient portal that handles the confirmation; the token is added as query parameter.
        'verify_path' => env('PATIENT_PORTAL_EMAIL_CHANGE_VERIFY_PATH', '/e-mailadres-bevestigen'),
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
