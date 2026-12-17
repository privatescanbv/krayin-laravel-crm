<?php

use App\Enums\PatientMessageSenderType;
use App\Models\Department;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 11: categories, sale link, newest-first cursor and read up to an id.
 * The current portal keeps working: ascending list and PUT mark_as_read. A category is required on POST.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-messages']);
    $this->sale = SalesLead::factory()->create(['name' => 'Jan de Vries', 'department_id' => Department::findPrivateScanId()]);
    $this->sale->persons()->attach($this->person->id);
});

function staffMessage(Person $person, array $attributes = []): PatientMessage
{
    return PatientMessage::query()->create(array_merge([
        'person_id'   => $person->id,
        'sender_type' => PatientMessageSenderType::STAFF->value,
        'body'        => 'Bericht van het team',
    ], $attributes));
}

it('lists the active message categories in their order, with the current name', function () {
    PatientMessageCategory::query()->where('name', 'Overig')->update(['is_active' => false]);
    PatientMessageCategory::query()->where('name', 'Uitslag')->update(['name' => 'Uitslag en verslag']);

    $response = $this->getJson('/api/patient/kc-messages/message-categories', $this->headers)->assertOk();

    expect(collect($response->json('data'))->pluck('label')->all())
        ->toBe(['Voorbereiding', 'Afspraak', 'Financiële vraag', 'Uitslag en verslag'])
        ->and($response->json('data.1'))->toBe(['id' => PatientMessageCategory::query()->where('name', 'Afspraak')->value('id'), 'label' => 'Afspraak']);
});

it('stores a message with category and sale, and rejects a message without category', function () {
    $appointment = PatientMessageCategory::query()->where('name', 'Afspraak')->firstOrFail();

    $this->postJson('/api/patient/kc-messages/messages', ['body' => 'Vraag', 'category' => $appointment->id, 'sale_id' => $this->sale->id], $this->headers)
        ->assertCreated();
    $this->postJson('/api/patient/kc-messages/messages', ['body' => 'Zonder categorie'], $this->headers)
        ->assertUnprocessable()->assertJsonValidationErrors('category');

    expect(PatientMessage::query()->where('patient_message_category_id', $appointment->id)->where('sales_lead_id', $this->sale->id)->count())->toBe(1)
        ->and(PatientMessage::query()->where('body', 'Zonder categorie')->exists())->toBeFalse();
});

it('rejects an unknown or inactive category and a sale of another patient', function () {
    $foreignSale = SalesLead::factory()->create();
    $inactive = PatientMessageCategory::factory()->create(['is_active' => false]);

    $this->postJson('/api/patient/kc-messages/messages', ['body' => 'x', 'category' => 999999], $this->headers)
        ->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->postJson('/api/patient/kc-messages/messages', ['body' => 'x', 'category' => $inactive->id], $this->headers)
        ->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->postJson('/api/patient/kc-messages/messages', ['body' => 'x', 'category' => PatientMessageCategory::query()->value('id'), 'sale_id' => $foreignSale->id], $this->headers)
        ->assertUnprocessable()->assertJsonValidationErrors('sale_id');
});

it('lists newest first with a before cursor and a sale filter, and keeps ascending as default', function () {
    $first = staffMessage($this->person, ['created_at' => now()->subDays(2)]);
    $preparation = PatientMessageCategory::query()->where('name', 'Voorbereiding')->firstOrFail();
    $second = staffMessage($this->person, ['created_at' => now()->subDay(), 'sales_lead_id' => $this->sale->id, 'patient_message_category_id' => $preparation->id]);
    $third = staffMessage($this->person, ['created_at' => now()]);

    $this->getJson('/api/patient/kc-messages/messages', $this->headers)->assertJsonPath('data.0.id', $first->id);

    $this->getJson('/api/patient/kc-messages/messages?order=desc&per_page=1', $this->headers)->assertJsonPath('data.0.id', $third->id);
    $this->getJson("/api/patient/kc-messages/messages?order=desc&per_page=1&before={$third->id}", $this->headers)
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.0.sale', ['id' => (string) $this->sale->id, 'label' => 'Privatescan'])
        ->assertJsonPath('data.0.category', ['id' => $preparation->id, 'label' => 'Voorbereiding']);

    $this->getJson("/api/patient/kc-messages/messages?before={$third->id}&page=2", $this->headers)->assertUnprocessable();

    $this->getJson("/api/patient/kc-messages/messages?sale_id={$this->sale->id}", $this->headers)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $second->id);
});

it('marks team messages as read up to an id and leaves newer ones unread', function () {
    $older = staffMessage($this->person);
    $newer = staffMessage($this->person);

    $this->postJson('/api/patient/kc-messages/messages/read', ['up_to_id' => $older->id], $this->headers)
        ->assertOk()
        ->assertExactJson(['data' => ['marked_count' => 1]]);

    expect($older->refresh()->is_read)->toBeTrue()
        ->and($newer->refresh()->is_read)->toBeFalse();

    $this->postJson('/api/patient/kc-messages/messages/read', [], $this->headers)->assertUnprocessable();
});

it('stores attachments as one own-upload document, shows them on the message and lets the patient download them', function () {
    Storage::fake();

    $response = $this->post('/api/patient/kc-messages/messages', [
        'body'        => 'Zie bijlagen',
        'category'    => PatientMessageCategory::query()->value('id'),
        'sale_id'     => $this->sale->id,
        'attachments' => [
            UploadedFile::fake()->create('verwijsbrief.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->image('foto.jpg'),
        ],
    ], $this->headers + ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonCount(2, 'attachments')
        ->assertJsonPath('attachments.0.file_name', 'verwijsbrief.pdf');

    $message = PatientMessage::query()->where('sender_type', PatientMessageSenderType::PATIENT->value)->sole();
    expect($message->attachmentActivity->files)->toHaveCount(2)
        ->and($message->attachmentActivity->sales_lead_id)->toBe($this->sale->id)
        ->and($message->attachmentActivity->additional['processing_status'])->toBe('received');

    $this->getJson('/api/patient/kc-messages/messages?order=asc', $this->headers)
        ->assertJsonPath('data.0.attachments.1.file_name', 'foto.jpg');

    $this->get($response->json('attachments.0.download_url'), $this->headers)->assertOk();

    $this->getJson('/api/patient/kc-messages/documents?source=own', $this->headers)->assertJsonCount(2, 'data');
});

it('rejects more than 5 attachments or a file type that is not allowed', function () {
    Storage::fake();

    $this->post('/api/patient/kc-messages/messages', [
        'body'        => 'x',
        'attachments' => array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 1, 'application/pdf'), range(1, 6)),
    ], $this->headers + ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attachments');

    $this->post('/api/patient/kc-messages/messages', [
        'body'        => 'x',
        'attachments' => [UploadedFile::fake()->create('virus.exe', 1)],
    ], $this->headers + ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attachments.0');

    expect(PatientMessage::query()->count())->toBe(0);
});

it('returns an empty attachments list for a message without attachments', function () {
    staffMessage($this->person);

    $this->getJson('/api/patient/kc-messages/messages', $this->headers)->assertJsonPath('data.0.attachments', []);
});
