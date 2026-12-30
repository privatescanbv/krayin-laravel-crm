<?php

return [

    'enabled' => env('API_HTTP_LOG_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Log channel for api_http records
    |--------------------------------------------------------------------------
    |
    | Defaults to LOG_CHANNEL so traffic logs follow the same sinks as the rest
    | of the app (e.g. LOG_CHANNEL=stack → stderr JSON for Loki/Grafana).
    | Set API_HTTP_LOG_CHANNEL=api_http only if you want a separate daily file
    | at storage/logs/api-http.log.
    |
    */
    'channel' => filled(env('API_HTTP_LOG_CHANNEL'))
        ? env('API_HTTP_LOG_CHANNEL')
        : env('LOG_CHANNEL', 'stack'),

    'max_request_body_bytes' => (int) env('API_HTTP_LOG_MAX_REQUEST_BODY', 8192),

    'max_response_body_bytes' => (int) env('API_HTTP_LOG_MAX_RESPONSE_BODY', 8192),

    'log_response_headers' => env('API_HTTP_LOG_RESPONSE_HEADERS', true),

    /*
    |--------------------------------------------------------------------------
    | Header names (case-insensitive) replaced with [REDACTED] in logs.
    |--------------------------------------------------------------------------
    */
    'redact_headers' => [
        'authorization',
        'x-api-key',
        'cookie',
        'set-cookie',
    ],

    /*
    |--------------------------------------------------------------------------
    | Request input / JSON body / query keys (case-insensitive, nested via dot
    | flatten). Also used for request data in exception logs (LogRedactor).
    |--------------------------------------------------------------------------
    */
    'redact_input_keys' => [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'reset_token',
        'access_token',
        'refresh_token',
        'secret',
        'api_key',
        'x-api-key',
        'signature',
        'credentials',
        // Free text of a patient appointment request (ticket PatientPortaal 19).
        'reason',
        'preference',
    ],

    /*
    |--------------------------------------------------------------------------
    | Extra keys per route name, for fields that are only sensitive there.
    |--------------------------------------------------------------------------
    | Forms alerts: title, message and alert key can describe an answer (health data).
    | Patient sale detail: payment status and outstanding amount are financial (also redacted in the response body).
    */
    'redact_input_keys_by_route' => [
        'api.forms.alerts.store'    => ['alert_key', 'title', 'message'],
        'api.patient.sales.show'    => ['payment_status', 'outstanding_amount'],
        'api.patient.me.sales.show' => ['payment_status', 'outstanding_amount'],
        // Mandates and address book: data of third parties and free text.
        'api.patient.me.mandate-access.sales.show'           => ['payment_status', 'outstanding_amount'],
        'api.patient.me.mandates.index'                      => ['name', 'email', 'purpose'],
        'api.patient.me.mandates.show'                       => ['name', 'email', 'purpose'],
        'api.patient.me.mandates.update'                     => ['name', 'email', 'purpose'],
        'api.patient.me.mandates.revoke'                     => ['name', 'email', 'purpose'],
        'api.patient.me.mandates.invitations.store'          => ['name', 'email', 'purpose'],
        'api.patient.me.mandates.invitations.resend'         => ['name', 'email', 'purpose'],
        'api.patient.me.mandates.invitations.cancel'         => ['name', 'email', 'purpose'],
        'api.patient.me.mandate-invitations.show'            => ['name', 'email', 'purpose'],
        'api.patient.me.mandate-invitations.accept'          => ['name', 'email', 'purpose'],
        'api.patient.me.mandate-invitations.decline'         => ['name', 'email', 'purpose'],
        'api.patient.me.address-book.index'                  => ['name', 'email'],
        'api.patient.me.address-book.store'                  => ['name', 'email'],
        'api.patient.me.address-book.update'                 => ['name', 'email'],
        // Shares (ticket 26): recipient, purpose, document titles, link token, code and access token.
        'api.patient.me.shares.index'                        => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.patient.me.shares.store'                        => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.patient.me.shares.show'                         => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.patient.me.shares.revoke'                       => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.share-links.code'                               => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.share-links.verify'                             => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.share-links.documents.index'                    => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.share-links.documents.view'                     => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        'api.share-links.documents.download'                 => ['name', 'email', 'purpose', 'label', 'title', 'file_name', 'code', 'access_token', 'token'],
        // Info cards (ticket #789): card name and content are product/health information tied to the patient's sale.
        'api.patient.me.info-cards.index'                    => ['name', 'content'],
        'api.patient.me.info-cards.show'                     => ['name', 'content'],
        'api.patient.me.info-cards.pdf'                      => ['name', 'content'],
        'api.patient.me.info-cards.read'                     => ['name', 'content'],
        'api.patient.info-cards.index'                       => ['name', 'content'],
        'api.patient.info-cards.show'                        => ['name', 'content'],
        'api.patient.info-cards.pdf'                         => ['name', 'content'],
        'api.patient.info-cards.read'                        => ['name', 'content'],
        'api.patient.me.mandate-access.info-cards.index'     => ['name', 'content'],
        'api.patient.me.mandate-access.info-cards.show'      => ['name', 'content'],
        'api.patient.me.mandate-access.info-cards.pdf'       => ['name', 'content'],
        'api.patient.me.mandate-access.info-cards.read'      => ['name', 'content'],
        // Login address change (ticket 30): the new address; token and password are redacted everywhere.
        'api.patient.me.email-change-requests.store'         => ['new_email'],
        'api.patient.me.email-change-requests.current'       => ['new_email'],
        'api.patient.me.email-change-requests.verify'        => ['new_email'],
        'api.patient.me.email-change-requests.cancel'        => ['new_email'],
        'api.patient.email-change-requests.store'            => ['new_email'],
        'api.patient.email-change-requests.current'          => ['new_email'],
        'api.patient.email-change-requests.verify'           => ['new_email'],
        'api.patient.email-change-requests.cancel'           => ['new_email'],
    ],
];
