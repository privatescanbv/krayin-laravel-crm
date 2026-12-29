<?php

/**
 * Kopieer dit bestand op de server naar: server-config.php
 * (zelfde map als index.html). Wordt door .htaccess geblokkeerd voor HTTP.
 *
 * Nooit committen met echte secrets. Alleen nodig voor public_html-test;
 * Docker gebruikt env-vars i.p.v. dit bestand.
 */
declare(strict_types=1);

return [
    // CRM upstream zonder trailing slash (zelfde host als VITE_CRM_API_URL).
    'crm_upstream' => 'https://newcrm.dev.privatescan.nl',

    // Alleen server-side — nooit in VITE_ / JS.
    'crm_api_key' => '',

    // Keycloak (voor /auth/sessie/vernieuw).
    'keycloak_url'       => 'https://sso.dev.privatescan.nl',
    'keycloak_realm'     => 'crm',
    'keycloak_client_id' => 'patient-portal',

    // Alleen server-side, om de realm-wachtwoordpolicy te lezen. Nooit in VITE_ / JS.
    'keycloak_admin'          => '',
    'keycloak_admin_password' => '',

    // Optioneel: forceer Secure-cookie (aanbevolen op HTTPS-test).
    'force_secure_cookie' => true,

    // HMAC voor de 2FA-cookie. Leeg = portal maakt een geheim in php/data (niet via HTTP).
    'auth_sessie_secret' => '',
];
