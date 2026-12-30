<?php

/*
 * Info cards (ticket #282).
 *
 * terms_url: the general terms on the website (decision 29-12-2026: link, no pdf, no versions in the CRM). The one
 * place for this URL: info cards, the order confirmation mail and the mail layout all read it here.
 *
 * templates.*.contact: contact lines in the footer of a card. Not verified yet; fill in per environment at rollout.
 * An empty value removes the line.
 */
return [
    'terms_url' => env('INFO_CARDS_TERMS_URL', 'https://www.privatescan.nl/algemene-voorwaarden/'),

    'templates' => [
        'privatescan' => [
            'contact' => [
                'phone'   => env('INFO_CARDS_PRIVATESCAN_PHONE', ''),
                'email'   => env('INFO_CARDS_PRIVATESCAN_EMAIL', ''),
                'website' => env('INFO_CARDS_PRIVATESCAN_WEBSITE', ''),
            ],
        ],
        'herniapoli' => [
            'contact' => [
                'phone'   => env('INFO_CARDS_HERNIAPOLI_PHONE', ''),
                'email'   => env('INFO_CARDS_HERNIAPOLI_EMAIL', ''),
                'website' => env('INFO_CARDS_HERNIAPOLI_WEBSITE', ''),
            ],
        ],
    ],
];
