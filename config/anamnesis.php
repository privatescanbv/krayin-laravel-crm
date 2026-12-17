<?php

return [

    /*
     * Na hoeveel maanden een anamnese of ingevulde vragenlijst als oud geldt.
     * Alleen een waarschuwing: de medewerker beslist of de gegevens nog bruikbaar zijn.
     */
    'max_age_months' => (int) env('ANAMNESIS_MAX_AGE_MONTHS', 6),

    /*
     * Bewaartermijn (jaren) per categorie van de afgeschermde formulier-auditregels (#732), opgeschoond door
     * `crm:purge-form-audit`. Deadline per formulier (patiëntgebonden): zo lang als het medisch dossier (WGBO,
     * 20 jaar). Instelling per formuliertype (configuratie): 7 jaar. Inzage tijdens impersonation (formulierenlijsten
     * en deadlinehistorie, NEN 7513): 5 jaar. Voorlopige projectwaarden: de privacy officer bevestigt ze vóór
     * livegang, ook die voor de configuratie; wijzig ze hier, niet in de code. Minimaal 1 jaar.
     */
    'audit_retention_years' => [
        'form_deadline'         => (int) env('FORM_AUDIT_RETENTION_DEADLINE_YEARS', 20),
        'form_deadline_setting' => (int) env('FORM_AUDIT_RETENTION_SETTING_YEARS', 7),
        'forms'                 => (int) env('FORM_AUDIT_RETENTION_VIEWED_YEARS', 5),
    ],

    /*
     * Sleutel van de hashketen van de formulier-auditregels (HMAC-SHA256, App\Services\Anamnesis\FormAuditChain).
     * Leeg: afgeleid van APP_KEY. Zet hem bij het roteren van APP_KEY op de oude APP_KEY, anders klopt de keten niet
     * meer (crm:verify-form-audit-integrity). Staat buiten de database.
     */
    'audit_chain_key' => env('FORM_AUDIT_CHAIN_KEY'),

];
