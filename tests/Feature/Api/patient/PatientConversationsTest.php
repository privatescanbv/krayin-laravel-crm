<?php

use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Models\Department;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Testing\TestResponse;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/*
 * Patient portal chat: a conversation (PATIENT_MESSAGE activity) has a subject, a required category and an optional sale.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-conversations']);
    $this->sale = SalesLead::factory()->create(['department_id' => Department::findPrivateScanId()]);
    $this->sale->persons()->attach($this->person->id);
    $this->preparation = PatientMessageCategory::query()->where('name', 'Voorbereiding')->firstOrFail();
});

function startConversation(array $payload): TestResponse
{
    return test()->postJson('/api/patient/kc-conversations/conversations', $payload, test()->headers);
}

it('starts a conversation with subject, category, sale and the first message', function () {
    $response = startConversation([
        'subject'  => 'Moet ik nuchter komen?',
        'category' => $this->preparation->id,
        'sale_id'  => $this->sale->id,
        'body'     => 'Graag hoor ik of ik nuchter moet komen.',
    ])->assertCreated()
        ->assertJsonPath('data.subject', 'Moet ik nuchter komen?')
        ->assertJsonPath('data.category', ['id' => $this->preparation->id, 'label' => 'Voorbereiding'])
        ->assertJsonPath('data.sale.id', (string) $this->sale->id)
        ->assertJsonPath('data.status', 'open');

    $conversation = Activity::query()->findOrFail($response->json('data.id'));
    $message = PatientMessage::query()->sole();

    expect($conversation->type)->toBe(ActivityType::PATIENT_MESSAGE)
        ->and($conversation->person_id)->toBe($this->person->id)
        ->and($conversation->sales_lead_id)->toBe($this->sale->id)
        ->and($conversation->patient_message_category_id)->toBe($this->preparation->id)
        ->and($message->activity_id)->toBe($conversation->id)
        ->and($message->sender_type)->toBe(PatientMessageSenderType::PATIENT)
        ->and($message->body)->toBe('Graag hoor ik of ik nuchter moet komen.');
});

it('starts a conversation without a sale', function () {
    startConversation(['subject' => 'Algemene vraag', 'category' => $this->preparation->id, 'body' => 'Hoi'])
        ->assertCreated()
        ->assertJsonPath('data.sale', null);
});

it('requires a subject, a body and an active category, and refuses a sale of another patient', function () {
    $inactive = PatientMessageCategory::factory()->create(['is_active' => false]);
    $foreignSale = SalesLead::factory()->create();

    startConversation(['body' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['subject', 'category']);
    startConversation(['subject' => 'x', 'category' => $this->preparation->id])->assertUnprocessable()->assertJsonValidationErrors('body');
    startConversation(['subject' => 'x', 'category' => $inactive->id, 'body' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('category');
    startConversation(['subject' => 'x', 'category' => $this->preparation->id, 'sale_id' => $foreignSale->id, 'body' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('sale_id');

    expect(Activity::query()->where('type', ActivityType::PATIENT_MESSAGE->value)->exists())->toBeFalse()
        ->and(PatientMessage::query()->exists())->toBeFalse();
});

it('lists only the own conversations, latest message first, with unread team messages', function () {
    $older = startConversation(['subject' => 'Eerste', 'category' => $this->preparation->id, 'body' => 'a'])->json('data.id');
    $newer = startConversation(['subject' => 'Tweede', 'category' => $this->preparation->id, 'body' => 'b'])->json('data.id');
    $this->travel(2)->minutes();
    PatientMessage::query()->create([
        'person_id' => $this->person->id, 'sender_type' => PatientMessageSenderType::STAFF->value, 'body' => 'Antwoord', 'activity_id' => $older,
    ]);

    $other = Person::factory()->create(['keycloak_user_id' => 'kc-other']);
    $this->postJson('/api/patient/kc-other/conversations', ['subject' => 'Niet van mij', 'category' => $this->preparation->id, 'body' => 'x'], $this->headers)
        ->assertCreated();

    $this->getJson('/api/patient/kc-conversations/conversations', $this->headers)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $older)
        ->assertJsonPath('data.0.unread_count', 1)
        ->assertJsonPath('data.1.id', $newer)
        ->assertJsonPath('data.1.unread_count', 0);
});
