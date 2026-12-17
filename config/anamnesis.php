<?php

return [

    /*
     * Na hoeveel maanden een anamnese of ingevulde vragenlijst als oud geldt.
     * Alleen een waarschuwing: de medewerker beslist of de gegevens nog bruikbaar zijn.
     */
    'max_age_months' => (int) env('ANAMNESIS_MAX_AGE_MONTHS', 6),

    /*
     * Bewaartermijn (jaren) van de afgeschermde formulier-auditregels (#732), opgeschoond door
     * `crm:purge-form-audit`. Deadlinehistorie (instelling en per formulier): zo lang als het medisch dossier
     * (WGBO, 20 jaar). Inzage tijdens impersonation (NEN 7513): 5 jaar. De termijnen moeten vóór livegang door de
     * privacy officer worden bevestigd; wijzig ze hier, niet in de code. Minimaal 1 jaar.
     */
    'audit_retention_years' => [
        'form_deadline' => (int) env('FORM_AUDIT_RETENTION_DEADLINE_YEARS', 20),
        'forms'         => (int) env('FORM_AUDIT_RETENTION_VIEWED_YEARS', 5),
    ],

];
