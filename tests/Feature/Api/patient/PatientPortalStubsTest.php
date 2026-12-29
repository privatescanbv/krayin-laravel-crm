<?php

use App\Enums\PipelineStage;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Webkul\Contact\Models\Person;

/*
 * Stubs with fixed data in the final format: tickets PatientPortaal 19 (appointment requests) and 20 (sale timeline).
 * Built: forms (14, PatientFormsTest and FormCallbackTest) and actions (15, PatientActionsTest).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    config(['patient_portal.stubs_enabled' => true]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-stubs']);
});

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

    $this->getJson('/api/patient/kc-stubs/sales/101/timeline', $this->headers)->assertStatus(501);

    $this->postJson('/api/patient/kc-stubs/appointments/order-1/requests', ['type' => 'change', 'reason' => 'Vakantie'], $this->headers)->assertStatus(501);

    // Built in tickets 14 and 15: no stub anymore (PatientFormsTest, FormCallbackTest, PatientActionsTest).
    $this->getJson('/api/patient/kc-stubs/forms', $this->headers)->assertOk();
    $this->getJson('/api/patient/kc-stubs/actions', $this->headers)->assertOk()->assertExactJson([
        'data' => [],
        'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 0],
    ]);
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $this->headers)->assertNotFound();
    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Allergie'], $this->headers)->assertNotFound();
});
