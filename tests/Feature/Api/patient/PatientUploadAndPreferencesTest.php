<?php

use App\Models\DocumentType;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Database\Seeders\TestSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 09 (upload with sale, request and processing status), 21 (preferences per channel)
 * and 05 K17 (rate limit on the patient routes).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Storage::fake();
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-upload']);
    $this->sale = SalesLead::factory()->create();
    $this->sale->persons()->attach($this->person->id);
});

it('stores an upload with sale, request and status received, and lists it under source=own', function () {
    $requestId = app(PatientDocumentRequestService::class)->request($this->sale, $this->person, DocumentType::factory()->create(), now()->addWeek()->toDateString(), null)->id;

    $this->post('/api/patient/kc-upload/documents', [
        'name'       => 'Verwijsbrief',
        'file'       => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        'sale_id'    => $this->sale->id,
        'request_id' => $requestId,
    ], $this->headers)
        ->assertCreated()
        ->assertJsonPath('processing_status', ['id' => 'received', 'label' => 'Ontvangen']);

    $activity = Activity::query()->where('person_id', $this->person->id)->where('type', 'file')->sole();
    expect($activity->sales_lead_id)->toBe($this->sale->id)
        ->and($activity->additional)->toBe(['processing_status' => 'received', 'request_id' => $requestId]);

    $this->getJson('/api/patient/kc-upload/documents?source=own', $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.processing_status.id', 'received')
        ->assertJsonPath('data.0.type.label', $activity->documentType->name);
});

it('still accepts the upload of the current portal without sale or request', function () {
    $this->post('/api/patient/kc-upload/documents', [
        'name' => 'Foto',
        'file' => UploadedFile::fake()->image('foto.jpg'),
    ], $this->headers)->assertCreated();
});

it('rejects an upload with a sale of another patient', function () {
    $this->post('/api/patient/kc-upload/documents', [
        'name'    => 'Brief',
        'file'    => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        'sale_id' => SalesLead::factory()->create()->id,
    ], $this->headers + ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sale_id');
});

it('returns and updates preferences per channel', function () {
    $this->getJson('/api/patient/kc-upload/preferences', $this->headers)
        ->assertJsonPath('preferences.email_notifications_enabled.value', true)
        ->assertJsonPath('preferences.sms_notifications_enabled', ['value' => false, 'is_system_managed' => false])
        ->assertJsonPath('preferences.push_notifications_enabled.value', false);

    $this->putJson('/api/patient/kc-upload/preferences', ['preferences' => ['sms_notifications_enabled' => true]], $this->headers)
        ->assertOk()
        ->assertJsonPath('preferences.sms_notifications_enabled.value', true)
        ->assertJsonPath('preferences.email_notifications_enabled.value', true);

    $this->putJson('/api/patient/kc-upload/preferences', ['preferences' => ['push_notifications_enabled' => 'ja']], $this->headers)
        ->assertUnprocessable();
});

it('limits the patient routes per patient', function () {
    for ($i = 0; $i < 120; $i++) {
        $this->getJson('/api/patient/kc-upload/message-categories', $this->headers)->assertOk();
    }

    $this->getJson('/api/patient/kc-upload/message-categories', $this->headers)->assertTooManyRequests();
});
