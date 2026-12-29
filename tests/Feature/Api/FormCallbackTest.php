<?php

use App\Enums\ActivityType;
use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Department;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\FormService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

/*
 * Forms -> CRM callbacks (ticket PatientPortaal 14): PUT forms/{id}/status (FORM-004) and POST forms/{id}/alerts
 * (FORM-006). API-key only.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Queue::fake();
    config(['api.keys' => ['test-api-key'], 'services.portal.patient.web_url' => 'https://forms.test']);
    $this->headers = ['X-API-KEY' => 'test-api-key'];

    $this->person = Person::factory()->create();
    $this->sale = SalesLead::factory()->create();
    $this->sale->persons()->attach($this->person->id);
    $this->order = Order::factory()->create(['sales_lead_id' => $this->sale->id]);
    $anamnesis = Anamnesis::factory()->create(['lead_id' => null, 'sales_id' => null, 'order_id' => $this->order->id, 'person_id' => $this->person->id]);
    $this->form = AnamnesisGvlForm::create(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '5501', 'gvl_form_type' => FormType::PrivateScan]);

    $this->reviewTasks = fn () => Activity::query()->where('type', ActivityType::TASK)->where('title', 'GVL controleren')->count();
    $this->completedLines = fn () => Activity::query()->where('type', ActivityType::SYSTEM)->where('title', 'like', 'GVL afgerond:%')->count();
});

// ─── PUT forms/{id}/status ───────────────────────────────────────────────

it('marks a form submitted like the webhook, with one review task and one logbook line', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 10:00:00', 'UTC'));

    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $this->headers)
        ->assertOk()
        ->assertExactJson(['data' => ['id' => '5501', 'status' => 'submitted', 'version' => 1, 'read_only' => true]]);

    $form = $this->form->fresh();
    expect($form->gvl_form_status)->toBe(FormStatus::Completed)
        ->and($form->completed_at->eq(now()))->toBeTrue()
        ->and(($this->reviewTasks)())->toBe(1)
        ->and(($this->completedLines)())->toBe(1);

    // The webhook arrives as well, and the callback is retried: still one task and one logbook line.
    $this->putJson('/api/webhooks/event', [
        'entity_type' => 'forms', 'id' => '5501', 'action' => 'STATUS_UPDATE', 'status' => 'completed',
        'url'         => 'https://forms.test/x', 'person_id' => $this->person->id, 'form_type' => 'privatescan',
    ], $this->headers)->assertOk();
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 2], $this->headers)->assertOk();

    expect(($this->reviewTasks)())->toBe(1)
        ->and(($this->completedLines)())->toBe(1);

    $line = Activity::query()->where('type', ActivityType::SYSTEM)->where('title', 'like', 'GVL afgerond:%')->first();
    expect($line->order_id)->toBe($this->order->id)
        ->and($line->additional['actor'])->toBe(['type' => 'api']);
});

it('keeps a submitted form submitted when a later step arrives', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 10:00:00', 'UTC'));
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $this->headers)->assertOk();
    $completedAt = $this->form->fresh()->completed_at;
    $this->travel(2)->hours();

    $this->putJson('/api/forms/5501/status', ['status' => 'step2', 'version' => 1], $this->headers)->assertUnprocessable();
    $this->putJson('/api/webhooks/event', [
        'entity_type' => 'forms', 'id' => '5501', 'action' => 'STATUS_UPDATE', 'status' => 'step2',
        'url'         => 'https://forms.test/x', 'person_id' => $this->person->id, 'form_type' => 'privatescan',
    ], $this->headers)->assertOk();

    $this->mock(FormService::class, function ($mock) {
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('getFormStatusAsString')->andReturn(FormStatus::Step2_completed);
    });
    $this->artisan('forms:sync-anamnesis-status')->assertSuccessful();

    $form = $this->form->fresh();
    expect($form->gvl_form_status)->toBe(FormStatus::Completed)
        ->and($form->completed_at->eq($completedAt))->toBeTrue()
        ->and(Activity::query()->where('title', 'like', 'GVL status gewijzigd:%')->count())->toBe(0);
});

it('answers 404 for an unknown form and 422 for an invalid status report', function () {
    $this->putJson('/api/forms/9999/status', ['status' => 'submitted', 'version' => 1], $this->headers)->assertNotFound();
    $this->putJson('/api/forms/5501/status', ['status' => 'open', 'version' => 1], $this->headers)->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->putJson('/api/forms/5501/status', ['status' => 'submitted'], $this->headers)->assertUnprocessable()->assertJsonValidationErrors('version');

    expect($this->form->fresh()->gvl_form_status)->toBe(FormStatus::New);
});

it('refuses the callbacks without API key, also with a Keycloak patient token', function () {
    Socialite::shouldReceive('driver')->never();

    foreach ([[], ['Authorization' => 'Bearer patient-token']] as $headers) {
        $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $headers)->assertUnauthorized();
        $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Melding'], $headers)->assertUnauthorized();
    }

    expect($this->form->fresh()->gvl_form_status)->toBe(FormStatus::New)
        ->and(Activity::query()->where('type', ActivityType::TASK)->count())->toBe(0);
});

it('answers without stubs enabled', function () {
    config(['patient_portal.stubs_enabled' => false]);

    $this->putJson('/api/forms/5501/status', ['status' => 'submitted', 'version' => 1], $this->headers)->assertOk();
    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Melding'], $this->headers)->assertCreated();
});

// ─── POST forms/{id}/alerts ──────────────────────────────────────────────

it('creates one task per alert key on the sale', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 10:00:00', 'UTC'));

    $first = $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Melding'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.alert_key', 'k1')
        ->assertJsonPath('data.created', true);
    $taskId = $first->json('data.task_id');

    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => 'Melding'], $this->headers)
        ->assertOk()
        ->assertExactJson(['data' => ['task_id' => $taskId, 'alert_key' => 'k1', 'created' => false]]);

    $other = $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k2', 'title' => 'Melding'], $this->headers)->assertCreated();
    expect($other->json('data.task_id'))->not->toBe($taskId);

    $tasks = Activity::query()->where('additional->source', 'forms-alert')->get();
    expect($tasks)->toHaveCount(2);

    $task = $tasks->firstWhere('id', (int) $taskId);
    expect($task->type)->toBe(ActivityType::TASK)
        ->and($task->sales_lead_id)->toBe($this->sale->id)
        ->and($task->group_id)->toBe(Department::getGroupIdForDepartmentId($this->sale->getDepartment()->id))
        ->and($task->schedule_to->eq(now()))->toBeTrue()
        ->and($task->is_done)->toBeFalsy()
        ->and($task->title)->toBe('Formuliermelding GVL controleren')
        ->and($task->additional)->toMatchArray([
            'source'   => 'forms-alert',
            'form_id'  => '5501',
            'form_url' => 'https://forms.test/patient/forms/5501/step/1',
            'actor'    => ['type' => 'api-client', 'name' => 'forms'],
        ]);
});

it('puts the alert task on the lead when the form has no sale', function () {
    $lead = Lead::factory()->create();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'sales_id' => null, 'order_id' => null, 'person_id' => Person::factory()->create()->id]);
    AnamnesisGvlForm::create(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '6601', 'gvl_form_type' => FormType::HerniaNarcoseForm]);

    $taskId = $this->postJson('/api/forms/6601/alerts', ['alert_key' => 'k1', 'title' => 'Melding'], $this->headers)
        ->assertCreated()
        ->json('data.task_id');

    $task = Activity::find($taskId);
    expect($task->lead_id)->toBe($lead->id)
        ->and($task->sales_lead_id)->toBeNull()
        ->and($task->group_id)->toBe(Department::getGroupIdForLead($lead));
});

it('validates an alert and creates no task for an unknown form', function (array $body, ?string $field) {
    $response = $this->postJson('/api/forms/'.($field === null ? '9999' : '5501').'/alerts', $body, $this->headers);

    $field === null ? $response->assertNotFound() : $response->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(Activity::query()->where('type', ActivityType::TASK)->count())->toBe(0);
})->with([
    'unknown form'      => [['alert_key' => 'k1', 'title' => 'Melding'], null],
    'empty alert_key'   => [['alert_key' => '', 'title' => 'Melding'], 'alert_key'],
    'empty title'       => [['alert_key' => 'k1', 'title' => '  '], 'title'],
    'title too long'    => [['alert_key' => 'k1', 'title' => str_repeat('a', 256)], 'title'],
    'message too long'  => [['alert_key' => 'k1', 'title' => 'Melding', 'message' => str_repeat('a', 2001)], 'message'],
]);

it('accepts the maximum title and message length', function () {
    $this->postJson('/api/forms/5501/alerts', ['alert_key' => 'k1', 'title' => str_repeat('a', 255), 'message' => str_repeat('b', 2000)], $this->headers)
        ->assertCreated();
});

it('keeps title, message and alert key out of activities and logs', function () {
    config(['api-http-log.enabled' => true]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context]);
    });

    $secrets = ['alert_key' => 'allergie-contrast-q12', 'title' => 'Allergie voor contrastvloeistof', 'message' => 'Patient meldt anafylaxie'];
    $this->postJson('/api/forms/5501/alerts', $secrets, $this->headers)->assertCreated();
    $this->post('/api/forms/5501/alerts', $secrets, $this->headers + ['Accept' => 'application/json'])->assertOk();

    $stored = json_encode(Activity::query()->get()->map->getAttributes());
    $apiHttp = collect($logged)->filter(fn (string $line) => str_contains($line, '"api_http"'));

    expect($apiHttp)->toHaveCount(2)
        ->and($apiHttp->every(fn (string $line) => str_contains($line, '[REDACTED]')))->toBeTrue();

    foreach ($secrets as $secret) {
        expect($stored)->not->toContain($secret)
            ->and(implode("\n", $logged))->not->toContain($secret);
    }
});
