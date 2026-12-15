<?php

use App\Enums\PatientMessageSenderType;
use App\Enums\PipelineStage;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\PatientMessage;
use App\Models\SalesLead;
use App\Services\FormService;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);

    // Mock FormService so tests don't make real HTTP calls to the forms API.
    $this->mock(FormService::class, function ($mock) {
        $mock->shouldReceive('getOpenForms')->andReturn(0);
    });

    // Disable Activity events to prevent automatic creation of extra PatientMessage
    // records via observers, which would interfere with message counter assertions.
    Activity::unsetEventDispatcher();
});

// ─── Helpers ──────────────────────────────────────────────────────────────

function countersUrl(string $keycloakUserId): string
{
    return "/api/patient/{$keycloakUserId}/counters";
}

// ─── Response shape ────────────────────────────────────────────────────────

test('counters endpoint returns expected keys', function () {
    $keycloakUserId = (string) Str::uuid();
    Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $response = $this->getJson(countersUrl($keycloakUserId), ['X-API-KEY' => 'test-api-key']);

    $response->assertOk();
    $response->assertJsonStructure([
        'new_messages_count',
        'new_appointments_count',
        'new_docs_count',
    ]);
    $response->assertJson([
        'new_messages_count'     => 0,
        'new_appointments_count' => 0,
        'new_docs_count'         => 0,
    ]);
});

test('unknown keycloak id returns 404', function () {
    $response = $this->getJson(
        countersUrl('non-existent-uuid'),
        ['X-API-KEY' => 'test-api-key']
    );

    $response->assertNotFound();
});

// ─── Messages ─────────────────────────────────────────────────────────────

test('new_messages_count counts unread staff and system messages', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    // Unread from staff — should be counted
    PatientMessage::factory()->create([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::STAFF,
        'is_read'     => false,
    ]);

    // Unread from system — should be counted
    PatientMessage::factory()->create([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::SYSTEM,
        'is_read'     => false,
    ]);

    // Already read — must not be counted
    PatientMessage::factory()->create([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::STAFF,
        'is_read'     => true,
    ]);

    // Unread message sent BY the patient — must not be counted
    PatientMessage::factory()->create([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::PATIENT,
        'is_read'     => false,
    ]);

    $response = $this->getJson(countersUrl($keycloakUserId), ['X-API-KEY' => 'test-api-key']);

    $response->assertOk();
    $response->assertJsonPath('new_messages_count', 2);
});

// ─── Appointments ─────────────────────────────────────────────────────────

test('new_appointments_count counts future orders', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $salesLead = SalesLead::factory()->create();
    $salesLead->persons()->attach($person->id);

    // Future eligible order — should be counted
    $futureOrder = Order::factory()->create([
        'sales_lead_id'        => $salesLead->id,
        'order_number'         => 'ORD-FUTURE-1',
        'pipeline_stage_id'    => PipelineStage::ORDER_BEVESTIGD->id(),
        'first_examination_at' => now()->addDay(),
    ]);
    $futureOrder->refresh()->update(['pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id()]);

    // Past order — must not be counted
    $pastOrder = Order::factory()->create([
        'sales_lead_id'        => $salesLead->id,
        'order_number'         => 'ORD-PAST-1',
        'pipeline_stage_id'    => PipelineStage::ORDER_BEVESTIGD->id(),
        'first_examination_at' => now()->subDay(),
    ]);
    $pastOrder->refresh()->update(['pipeline_stage_id' => PipelineStage::ORDER_GEWONNEN->id()]);

    // Not-eligible stage — must not be counted
    Order::factory()->create([
        'sales_lead_id'        => $salesLead->id,
        'order_number'         => 'ORD-NOT-ELIGIBLE-1',
        'pipeline_stage_id'    => PipelineStage::ORDER_CONFIRM->id(),
        'first_examination_at' => now()->addDay(),
    ]);

    $response = $this->getJson(countersUrl($keycloakUserId), ['X-API-KEY' => 'test-api-key']);

    $response->assertOk();
    $response->assertJsonPath('new_appointments_count', 1);
});

// ─── Combined ─────────────────────────────────────────────────────────────

test('counters combines messages and appointments independently', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $salesLead = SalesLead::factory()->create();
    $salesLead->persons()->attach($person->id);

    // 2 unread messages
    PatientMessage::factory()->count(2)->create([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::STAFF,
        'is_read'     => false,
    ]);

    // 1 future appointment
    $order = Order::factory()->create([
        'sales_lead_id'        => $salesLead->id,
        'order_number'         => 'ORD-FUTURE-2',
        'pipeline_stage_id'    => PipelineStage::ORDER_BEVESTIGD->id(),
        'first_examination_at' => now()->addDay(),
    ]);
    $order->refresh()->update(['pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id()]);

    $response = $this->getJson(countersUrl($keycloakUserId), ['X-API-KEY' => 'test-api-key']);

    $response->assertOk();
    $response->assertJson([
        'new_messages_count'     => 2,
        'new_appointments_count' => 1,
    ]);
});

// ─── Forms API failure ────────────────────────────────────────────────────

test('counters falls back to -1 docs when the forms api fails', function () {
    $this->mock(FormService::class, function ($mock) {
        $mock->shouldReceive('getOpenForms')->andThrow(new Exception('Forms API kon niet worden bereikt'));
    });

    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);
    PatientMessage::factory()->create([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::STAFF,
        'is_read'     => false,
    ]);

    $this->getJson(countersUrl($keycloakUserId), ['X-API-KEY' => 'test-api-key'])
        ->assertOk()
        ->assertJson(['new_messages_count' => 1, 'new_docs_count' => -1]);
});

// ─── Dashboard (ticket PatientPortaal 16) ───────────────────────────

test('counters keep exactly the three keys of the current portal', function () {
    $keycloakUserId = (string) Str::uuid();
    Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $json = $this->getJson(countersUrl($keycloakUserId), ['X-API-KEY' => 'test-api-key'])->assertOk()->json();

    expect(array_keys($json))->toBe(['new_messages_count', 'new_appointments_count', 'new_docs_count']);
});

test('dashboard returns the new fields, without example data while stubs are off', function () {
    $keycloakUserId = (string) Str::uuid();
    Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $this->getJson("/api/patient/{$keycloakUserId}/dashboard", ['X-API-KEY' => 'test-api-key'])
        ->assertOk()
        ->assertExactJson(['data' => [
            'unread_messages'  => 0,
            'open_forms'       => 0,
            'unread_documents' => 0,
            'next_appointment' => null,
            'open_actions'     => null,
            'sales'            => null,
            'contact'          => config('patient_portal.contact'),
        ]]);
});

test('dashboard fills open_actions and sales with example data when stubs are on', function () {
    config(['patient_portal.stubs_enabled' => true]);
    $keycloakUserId = (string) Str::uuid();
    Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $this->getJson("/api/patient/{$keycloakUserId}/dashboard", ['X-API-KEY' => 'test-api-key'])
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'open_actions' => ['count', 'items' => [['id', 'type', 'label', 'sale', 'due_at', 'target']]],
            'sales'        => [['id', 'label', 'status' => ['id', 'label']]],
        ]]);
});

test('unread_documents counts published documents the patient has not read', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);

    $makeDocument = function () use ($person): Activity {
        $activity = Activity::query()->create(['title' => 'Uitslag', 'type' => 'file', 'is_done' => 1, 'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id]);
        $activity->portalPersons()->attach($person->id);
        $activity->files()->create(['name' => 'uitslag.pdf', 'path' => "activities/{$activity->id}/uitslag.pdf"]);

        return $activity;
    };

    $makeDocument();
    $seen = $makeDocument();
    $seen->portalPersons()->updateExistingPivot($person->id, ['seen_at' => now()]);

    $this->getJson("/api/patient/{$keycloakUserId}/dashboard", ['X-API-KEY' => 'test-api-key'])
        ->assertJsonPath('data.unread_documents', 1);
});

test('next_appointment is the first future appointment', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);
    $salesLead = SalesLead::factory()->create();
    $salesLead->persons()->attach($person->id);

    $later = Order::factory()->create(['order_number' => 'ORD-NEXT-LATER', 'sales_lead_id' => $salesLead->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => now()->addDays(10)]);
    $sooner = Order::factory()->create(['order_number' => 'ORD-NEXT-SOONER', 'sales_lead_id' => $salesLead->id, 'pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => now()->addDays(2)]);

    $this->getJson("/api/patient/{$keycloakUserId}/dashboard", ['X-API-KEY' => 'test-api-key'])
        ->assertJsonPath('data.next_appointment.id', 'order-'.$sooner->id)
        ->assertJsonPath('data.next_appointment.start_at', $sooner->firstExaminationCarbon()->toIso8601String());

    expect($later->id)->not->toBe($sooner->id);
});
