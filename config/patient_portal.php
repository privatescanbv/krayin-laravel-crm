<?php

/*
|--------------------------------------------------------------------------
| Patient portal
|--------------------------------------------------------------------------
|
| message_categories: what a patient can pick when sending a message (ticket PatientPortaal 11).
| `label` and `expected_response` are shown to the patient.
| TODO (ticket 11): route each category to its group/werkvoorraad once the groups are decided.
|
*/

return [
    // Contact block on the portal dashboard (ticket 16). TODO: fill in the real contact details.
    'contact' => [
        'phone'         => null,
        'email'         => null,
        'opening_hours' => null,
    ],

    'message_categories' => [
        'question'    => ['label' => 'Algemene vraag', 'expected_response' => 'Binnen 2 werkdagen'],
        'appointment' => ['label' => 'Afspraak', 'expected_response' => 'Binnen 1 werkdag'],
        'medical'     => ['label' => 'Medische vraag', 'expected_response' => 'Binnen 2 werkdagen'],
        'invoice'     => ['label' => 'Factuur en betaling', 'expected_response' => 'Binnen 5 werkdagen'],
    ],
];
