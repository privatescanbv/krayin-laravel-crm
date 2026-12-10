<?php

use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Webkul\Contact\Models\Person;

uses(RefreshDatabase::class);

it('creates one reset link per five minutes for a patient', function () {
    config([
        'api.keys'                          => ['valid-api-key-123'],
        'services.portal.patient.api_url'   => 'https://patient-portal.test',
        'services.portal.patient.api_token' => 'patient-api-key',
    ]);
    $this->seed(EmailTemplateSeeder::class);
    Mail::fake();
    Http::fake(['patient-portal.test/*' => Http::response(['reset_url' => 'https://patient-portal.test/reset', 'valid_hours' => 24], 201)]);
    Person::withoutEvents(fn () => Person::factory()->create([
        'emails'           => [['value' => 'patient@example.com', 'label' => 'work', 'is_default' => true]],
        'keycloak_user_id' => 'kc-patient-1',
    ]));
    $request = fn () => $this->withHeader('X-API-KEY', 'valid-api-key-123')
        ->postJson(route('api.patient.forgot-password'), ['email' => 'patient@example.com']);

    $request()->assertSuccessful();
    $request()->assertSuccessful();
    Http::assertSentCount(1);

    $this->travel(6)->minutes();
    $request()->assertSuccessful();
    Http::assertSentCount(2);
});
