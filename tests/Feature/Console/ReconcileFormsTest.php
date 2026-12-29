<?php

namespace Tests\Feature\Console;

use App\Enums\FormStatus;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\Http;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    $this->seed(TestSeeder::class);

    config([
        'services.portal.patient.api_url'   => 'http://forms',
        'services.portal.patient.api_token' => 'test-token',
    ]);
});

test('reconcile reports a withdrawn form the patient still sees, and not a withdrawn form next to a new one', function () {
    $anamnesis = Anamnesis::factory()->create(['lead_id' => Lead::factory(), 'sales_id' => null]);
    $link = fn (string $formId, FormStatus $status, array $extra = []) => AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => $formId,
        'gvl_form_status' => $status,
    ])->forceFill($extra)->save();
    $link('1', FormStatus::Step1_completed, ['withdrawn_at' => now(), 'duplicate_seq' => 1]);
    $link('2', FormStatus::Step1_completed, ['withdrawn_at' => now(), 'duplicate_seq' => 2]);
    $link('3', FormStatus::New);

    $person = (string) $anamnesis->person_id;
    Http::fake(['http://forms/api/forms*' => Http::response(['data' => [
        ['id' => 1, 'user_crm_id' => $person, 'form_type' => 'privatescan', 'status' => 'step1', 'withdrawn' => false],
        ['id' => 2, 'user_crm_id' => $person, 'form_type' => 'privatescan', 'status' => 'step1', 'withdrawn' => true],
        ['id' => 3, 'user_crm_id' => $person, 'form_type' => 'privatescan', 'status' => 'new', 'withdrawn' => false],
    ], 'next_after_id' => null])]);

    $this->artisan('forms:reconcile')
        ->expectsOutput('ingetrokken, patient ziet het nog (1): 1')
        ->expectsOutput('twee open per patient (2): 1, 3')
        ->assertSuccessful();
});
