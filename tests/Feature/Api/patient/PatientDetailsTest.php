<?php

use Database\Seeders\TestSeeder;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 13: GET/PATCH details with a whitelist, and correction requests for core data.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create([
        'keycloak_user_id'          => 'kc-details',
        'first_name'                => 'Jan',
        'general_practitioner_name' => 'Dr. de Vries',
    ]);
});

it('shows the details with general practitioner, emergency contact and editable fields', function () {
    $this->getJson('/api/patient/kc-details/details', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.first_name', 'Jan')
        ->assertJsonPath('data.general_practitioner.name', 'Dr. de Vries')
        ->assertJsonPath('data.emergency_contact', ['name' => null, 'relationship' => null, 'phone' => null])
        ->assertJsonPath('data.editable_fields', ['phones', 'emails', 'address', 'general_practitioner', 'emergency_contact'])
        ->assertJsonStructure(['data' => ['updated_at']]);
});

it('updates contact details and the emergency contact, and logs the change', function () {
    $systemLogs = fn () => Activity::query()->where('type', 'system')->where('person_id', $this->person->id)->count();
    $logsBefore = $systemLogs();

    $this->patchJson('/api/patient/kc-details/details', [
        'phones'            => [['value' => '+31612345678', 'label' => 'eigen', 'is_default' => true]],
        'emergency_contact' => ['name' => 'Anna', 'relationship' => 'Partner', 'phone' => '+31687654321'],
    ], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.phones.0.value', '+31612345678')
        ->assertJsonPath('data.emergency_contact', ['name' => 'Anna', 'relationship' => 'Partner', 'phone' => '+31687654321'])
        ->assertJsonPath('data.general_practitioner.name', 'Dr. de Vries');

    expect($systemLogs())->toBeGreaterThan($logsBefore);
});

it('logs adding and changing the address of the logged-in patient, with the old and new address', function () {
    $headers = asKeycloakPatient('kc-details');
    $addressLogs = fn () => Activity::query()
        ->where('type', 'system')
        ->where('person_id', $this->person->id)
        ->where('additional->attribute', 'Adres')
        ->orderBy('id')
        ->get();

    $this->patchJson('/api/patient/kc-details/details', [
        'address' => ['street' => 'Dorpsstraat', 'house_number' => '1', 'postal_code' => '1234AB', 'city' => 'Utrecht'],
    ], $headers)->assertOk();

    expect($addressLogs())->toHaveCount(1)
        ->and($addressLogs()->last()->additional['new']['label'])->toContain('Dorpsstraat 1')->toContain('Utrecht');

    $this->patchJson('/api/patient/kc-details/details', [
        'address' => ['street' => 'Kerkweg', 'house_number' => '22', 'postal_code' => '9999ZZ', 'city' => 'Zwolle'],
    ], $headers)->assertOk();

    $change = $addressLogs()->last();
    expect($addressLogs())->toHaveCount(2)
        ->and($change->additional['old']['label'])->toContain('Dorpsstraat 1')->toContain('Utrecht')
        ->and($change->additional['new']['label'])->toContain('Kerkweg 22')->toContain('Zwolle');
});

it('does not log an address PATCH that changes nothing', function () {
    $headers = asKeycloakPatient('kc-details');
    $address = ['street' => 'Dorpsstraat', 'house_number' => '1', 'postal_code' => '1234AB', 'city' => 'Utrecht'];
    $this->patchJson('/api/patient/kc-details/details', ['address' => $address], $headers)->assertOk();
    $count = Activity::query()->where('person_id', $this->person->id)->where('additional->attribute', 'Adres')->count();

    $this->patchJson('/api/patient/kc-details/details', ['address' => $address], $headers)->assertOk();

    expect(Activity::query()->where('person_id', $this->person->id)->where('additional->attribute', 'Adres')->count())->toBe($count);
});

it('refuses core fields in PATCH', function () {
    $this->patchJson('/api/patient/kc-details/details', ['first_name' => 'Piet'], $this->headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('first_name');

    expect($this->person->refresh()->first_name)->toBe('Jan');
});

it('creates exactly one task for a correction request', function () {
    $this->postJson('/api/patient/kc-details/details/correction-requests', [
        'fields'  => ['last_name'],
        'message' => 'Mijn achternaam is Bergh, met h.',
    ], $this->headers)->assertCreated();

    $tasks = Activity::query()->where('type', 'task')->where('person_id', $this->person->id)->get();
    expect($tasks)->toHaveCount(1)
        ->and($tasks->first()->comment)->toContain('last_name')
        ->and($tasks->first()->is_done)->toBeFalsy();

    $this->postJson('/api/patient/kc-details/details/correction-requests', ['fields' => ['phones'], 'message' => 'x'], $this->headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fields.0');
});
