<?php

use App\Enums\PipelineStage;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Webkul\Contact\Models\Person;

/*
 * Stubs with fixed data in the final format: tickets PatientPortaal 14 (forms + Forms callbacks),
 * 15 (actions), 19 (appointment requests) and 20 (sale timeline).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    config(['patient_portal.stubs_enabled' => true]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-stubs']);
});

it('lists forms and filters on status and sale', function () {
    $this->getJson('/api/patient/kc-stubs/forms', $this->headers)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['id', 'type' => ['id', 'label'], 'title', 'status' => ['id', 'label'], 'sale', 'deadline_at', 'estimated_minutes', 'open_url', 'submitted_at']], 'meta']);

    $this->getJson('/api/patient/kc-stubs/forms?status=open', $this->headers)->assertJsonCount(1, 'data')->assertJsonPath('data.0.status.id', 'open');
    $this->getJson('/api/patient/kc-stubs/forms?status=submitted', $this->headers)->assertJsonCount(1, 'data')->assertJsonPath('data.0.status.id', 'submitted');
    $this->getJson('/api/patient/kc-stubs/forms?sale_id=999', $this->headers)->assertJsonCount(0, 'data');
});

it('accepts Forms callbacks only with an API key', function () {
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 2], $this->headers)
        ->assertOk()
        ->assertJsonPath('data', ['id' => '5501', 'status' => 'submitted', 'version' => 2, 'read_only' => true]);
    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Allergie'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.alert_key', 'k1');

    $this->putJson('/api/forms/5501/status', ['status' => 'open', 'version' => 1], $this->headers)->assertUnprocessable();
    $this->postJson('/api/forms/5501/alerts', ['title' => 'x'], $this->headers)->assertUnprocessable();
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1])->assertUnauthorized();
});

it('lists actions and filters on sale', function () {
    $this->getJson('/api/patient/kc-stubs/actions', $this->headers)
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'type', 'label', 'sale' => ['id', 'label'], 'due_at', 'target' => ['id', 'label']]]]);
    $this->getJson('/api/patient/kc-stubs/actions?sale_id=999', $this->headers)->assertJsonCount(0, 'data');
});

it('paginates forms and actions like the other lists', function (string $path, int $total) {
    $this->getJson("/api/patient/kc-stubs/{$path}?per_page=1&page=2", $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta', ['current_page' => 2, 'per_page' => 1, 'total' => $total]);
})->with([['forms', 2], ['actions', 3]]);

it('accepts an appointment request only for an appointment of the patient', function () {
    $sale = SalesLead::factory()->create();
    $sale->persons()->attach($this->person->id);
    $order = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => now()->addDay()]);
    $foreignOrder = Order::factory()->create(['sales_lead_id' => SalesLead::factory()->create()->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id()]);

    $this->postJson("/api/patient/kc-stubs/appointments/order-{$order->id}/requests", ['type' => 'change', 'reason' => 'Vakantie'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.appointment_id', "order-{$order->id}")
        ->assertJsonPath('data.status.id', 'open');

    $this->postJson("/api/patient/kc-stubs/appointments/order-{$foreignOrder->id}/requests", ['type' => 'cancel', 'reason' => 'x'], $this->headers)->assertNotFound();
    $this->postJson("/api/patient/kc-stubs/appointments/order-{$order->id}/requests", ['type' => 'move', 'reason' => 'x'], $this->headers)->assertUnprocessable();
});

it('shows the timeline of a sale', function () {
    $this->getJson('/api/patient/kc-stubs/sales/101/timeline', $this->headers)
        ->assertOk()
        ->assertJsonStructure(['data' => [['at', 'label', 'kind', 'target']]]);
    $this->getJson('/api/patient/kc-stubs/sales/999/timeline', $this->headers)->assertNotFound();
});

it('answers 501 on every stub endpoint while stubs are off, so no patient gets example data', function () {
    config(['patient_portal.stubs_enabled' => false]);

    foreach (['sales', 'sales/101', 'sales/101/timeline', 'forms', 'actions'] as $path) {
        $this->getJson("/api/patient/kc-stubs/{$path}", $this->headers)->assertStatus(501);
    }

    $this->postJson('/api/patient/kc-stubs/appointments/order-1/requests', ['type' => 'change', 'reason' => 'Vakantie'], $this->headers)->assertStatus(501);
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $this->headers)->assertStatus(501);
    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Allergie'], $this->headers)->assertStatus(501);
});
