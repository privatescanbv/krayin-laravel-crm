<?php

use App\Models\Anamnesis;
use Illuminate\Support\Facades\Blade;
use Webkul\Contact\Models\Person;

test('anamnesis card shows the note of a reported condition in a tooltip', function () {
    $anamnesis = Anamnesis::factory()->create([
        'person_id'      => Person::factory()->create()->id,
        'metals'         => true,
        'metals_notes'   => 'Schroef in {{ knie }}',
        'smoking'        => false,
        'smoking_notes'  => 'Gestopt in 2010',
    ]);

    $html = Blade::render('<x-adminc::anamnesis.card :anamnesis="$anamnesis" />', ['anamnesis' => $anamnesis]);

    expect($html)
        ->toContain("v-tooltip='\"Schroef in {{ knie }}\"'")
        ->toContain('<span class="sr-only" v-pre>: Schroef in {{ knie }}</span>')
        ->not->toContain('Gestopt in 2010');
});
