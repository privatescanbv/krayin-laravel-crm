<?php

return [

    /*
     * Na hoeveel maanden een anamnese of ingevulde vragenlijst als oud geldt.
     * Alleen een waarschuwing: de medewerker beslist of de gegevens nog bruikbaar zijn.
     */
    'max_age_months' => (int) env('ANAMNESIS_MAX_AGE_MONTHS', 6),

];
