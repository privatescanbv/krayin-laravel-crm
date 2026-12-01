<?php

use App\Models\Anamnesis;
use App\Services\Anamnesis\AnamnesisComparison;

/**
 * @return array<string, array<string, mixed>>
 */
function compareRows(array $anamnesis, array $answers): array
{
    $model = new Anamnesis;
    $model->forceFill($anamnesis);

    return collect((new AnamnesisComparison)->compare($model, $answers))->keyBy('field')->all();
}

test('a source only proves the answers its question covers', function (string $field, bool $employee, array $answers, bool $differs) {
    $row = compareRows([$field => $employee], $answers)[$field];

    expect($row['differs'])->toBe($differs);
})->with([
    'same question disagrees'                    => ['smoking', false, ['privatescan' => ['step2_rookt' => 'ja']], true],
    'same question agrees'                       => ['smoking', true, ['privatescan' => ['step2_rookt' => 'ja']], false],
    'narrow yes contradicts employee no'         => ['implant', false, ['privatescan' => ['step3_heeft_stent' => 'ja']], true],
    'narrow no says nothing'                     => ['implant', true, ['privatescan' => ['step3_heeft_stent' => 'nee']], false],
    'broad yes says nothing'                     => ['glaucoma', false, ['hernianarcose' => ['step2n_ogen' => 'ja']], false],
    'broad no contradicts employee yes'          => ['glaucoma', true, ['hernianarcose' => ['step2n_ogen' => 'nee']], true],
    'the two forms disagree'                     => ['smoking', true, ['privatescan' => ['step2_rookt' => 'ja'], 'hernianarcose' => ['step2n_rookt' => 'nee']], true],
    'one form contradicts itself via a sub item' => ['medications', true, ['privatescan' => ['step2_gebruikt_medicatie' => 'nee', 'step3_gebruikt_metformine' => 'ja']], true],
    'back question keeps its polarity'           => ['back_problems', true, ['privatescan' => ['step3_kan_stil_liggen' => 'nee']], true],
    'missing answer is no difference'            => ['smoking', true, ['privatescan' => []], false],
]);

test('rows carry the shown value, whether it counts and whether it needs attention', function () {
    $rows = compareRows(
        ['glaucoma' => false, 'back_problems' => true, 'active' => true],
        ['hernianarcose' => ['step2n_ogen' => 'ja', 'step2n_regelmatig_sport' => 'ja'], 'privatescan' => ['step3_kan_stil_liggen' => 'nee']],
    );

    expect($rows['glaucoma']['forms']['hernianarcose'])->toBe(['value' => true, 'counts' => false, 'note' => ''])
        ->and($rows['glaucoma']['notable'])->toBeTrue()
        ->and($rows['back_problems']['notable'])->toBeTrue()
        ->and($rows['active']['notable'])->toBeFalse()
        ->and($rows['hereditary_heart']['forms']['privatescan']['value'])->toBeNull();
});

test('notes from tables and free text are made readable', function (string $stored, string $expected) {
    $rows = compareRows([], ['privatescan' => ['step3_heeft_metaal' => 'ja', 'step3_metaal_beschrijving' => $stored]]);

    expect($rows['metals']['forms']['privatescan']['note'])->toBe($expected);
})->with([
    'metal table'  => ['{"freestyle_libre":{"aanwezig":"nee"},"stents":{"aanwezig":"ja","wanneer":"2021"},"marker_borst":{"aanwezig":"ja","wanneer":""},"overige":"plaatje"}', 'Stents (2021); Marker borst; Overige: plaatje'],
    'row table'    => ['[{"naam":"Ibuprofen","hoeveelheid":"400 mg","gebruik":"dagelijks"}]', 'Ibuprofen, 400 mg, dagelijks'],
    'legacy text'  => [' Schroef in knie ', 'Schroef in knie'],
]);

test('height and weight differ only when two filled values disagree', function () {
    $rows = compareRows(['height' => 180, 'weight' => 80], ['privatescan' => ['lengte' => '1,80', 'gewicht' => '84']]);

    expect($rows['height']['differs'])->toBeFalse()
        ->and($rows['weight']['differs'])->toBeTrue()
        ->and($rows['weight']['forms']['privatescan']['value'])->toBe(84);
});
