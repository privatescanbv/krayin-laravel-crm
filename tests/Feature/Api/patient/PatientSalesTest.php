<?php

use Database\Seeders\TestSeeder;
use Webkul\Contact\Models\Person;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    config(['patient_portal.stubs_enabled' => true]);
    Person::factory()->create(['keycloak_user_id' => 'kc-sales-stub']);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
});

it('lists the sales of a patient with only id, title and description', function () {
    $this->getJson('/api/patient/kc-sales-stub/sales', $this->headers)
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertExactJsonStructure(['data' => [['id', 'label', 'description'], ['id', 'label', 'description']], 'meta' => ['current_page', 'per_page', 'total']]);
});

it('filters sales on active and closed', function (string $status, string $expectedId) {
    $this->getJson("/api/patient/kc-sales-stub/sales?status={$status}", $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $expectedId);
})->with([['active', '101'], ['closed', '87']]);

it('rejects an unknown status filter', function () {
    $this->getJson('/api/patient/kc-sales-stub/sales?status=open', $this->headers)->assertUnprocessable();
});

it('shows one sale and 404s on an unknown sale or patient', function () {
    $this->getJson('/api/patient/kc-sales-stub/sales/101', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.status.id', 'scheduled')
        ->assertJsonPath('data.outstanding_amount', ['amount' => 125000, 'currency' => 'EUR'])
        ->assertJsonStructure(['data' => [
            'id', 'label', 'description', 'department'                                     => ['id', 'label'], 'type' => ['id', 'label'], 'status' => ['id', 'label'],
            'is_closed', 'started_at', 'closed_at', 'clinic', 'next_appointment', 'counts' => ['documents', 'appointments'],
            'payment_status', 'outstanding_amount', 'features',
        ]]);

    $this->getJson('/api/patient/kc-sales-stub/sales/999', $this->headers)->assertNotFound();
    $this->getJson('/api/patient/kc-unknown/sales', $this->headers)->assertNotFound();
});
