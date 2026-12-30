<?php

use App\Enums\PipelineStage;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\Route;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/*
 * No patient endpoint is a stub anymore. Built: forms (14, PatientFormsTest and FormCallbackTest), actions (15,
 * PatientActionsTest), appointment requests (19, PatientAppointmentRequestsTest) and the sale timeline (20,
 * PatientSaleTimelineTest). This file guards that they answer with real data, and (ticket #792) that the stub switch
 * itself is gone: no `patient.stub` alias, middleware or config, and no API route behind it.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-stubs']);
});

it('no longer answers the former example sale ids of the timeline stub', function () {
    $this->getJson('/api/patient/kc-stubs/sales/101/timeline', $this->headers)->assertNotFound();
    $this->getJson('/api/patient/kc-stubs/sales/87/timeline', $this->headers)->assertNotFound();
});

it('answers with real data on the former stub endpoints', function () {
    $ownSale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $ownSale->persons()->attach($this->person->id);
    $this->getJson("/api/patient/kc-stubs/sales/{$ownSale->id}/timeline", $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kind', 'status');

    // Built in tickets 14, 15 and 19: no stub anymore (PatientFormsTest, FormCallbackTest, PatientActionsTest,
    // PatientAppointmentRequestsTest). An appointment request is real work now: 201 with a task, not 501.
    $sale = SalesLead::factory()->create();
    $sale->persons()->attach($this->person->id);
    $order = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => now()->addDay()]);
    $this->postJson("/api/patient/kc-stubs/appointments/order-{$order->id}/requests", ['type' => 'change', 'reason' => 'Vakantie'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.appointment_id', "order-{$order->id}");
    expect(Activity::query()->where('order_id', $order->id)->where('title', 'Verzoek afspraak wijzigen')->count())->toBe(1);

    $this->getJson('/api/patient/kc-stubs/forms', $this->headers)->assertOk();
    $this->getJson('/api/patient/kc-stubs/actions', $this->headers)->assertOk()->assertExactJson([
        'data' => [],
        'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 0],
    ]);
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $this->headers)->assertNotFound();
    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Allergie'], $this->headers)->assertNotFound();
});

it('has no stub switch anymore: no alias, middleware class or config, and no api route behind it', function () {
    expect(app('router')->getMiddleware())->not->toHaveKey('patient.stub')
        ->and(class_exists('App\\Http\\Middleware\\PatientPortalStub'))->toBeFalse()
        ->and(config('patient_portal'))->not->toHaveKey('stubs_enabled');

    $withStub = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'))
        ->filter(fn ($route) => collect($route->gatherMiddleware())->contains(fn ($middleware) => is_string($middleware) && str_contains(strtolower($middleware), 'stub')))
        ->map(fn ($route) => $route->methods()[0].' '.$route->uri())
        ->values()
        ->all();

    expect($withStub)->toBe([]);
});
