<?php

use App\Actions\Patient\StartPatientConversationAction;
use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Models\Department;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;

/*
 * Patient portal conversations in the CRM: start one from the person view, see them with category and sale,
 * and open a conversation that shows only its own messages.
 */

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
    $this->person = Person::factory()->create();
    $this->sale = SalesLead::factory()->create(['name' => 'Fictieve sales', 'department_id' => Department::findPrivateScanId()]);
    $this->sale->persons()->attach($this->person->id);
    $this->category = PatientMessageCategory::query()->where('name', 'Uitslag')->firstOrFail();
});

test('an employee starts a conversation with subject, category, sale and a first message', function () {
    $this->post(route('admin.contacts.persons.activities.store', $this->person->id), [
        'subject'  => 'Uw uitslag staat klaar',
        'category' => $this->category->id,
        'sale_id'  => $this->sale->id,
        'body'     => 'De uitslag is binnen.',
    ])->assertSessionHasNoErrors();

    $conversation = Activity::query()->where('title', 'Uw uitslag staat klaar')->sole();
    $message = PatientMessage::query()->sole();

    expect($conversation->patient_message_category_id)->toBe($this->category->id)
        ->and($conversation->sales_lead_id)->toBe($this->sale->id)
        ->and($conversation->person_id)->toBe($this->person->id)
        ->and($message->activity_id)->toBe($conversation->id)
        ->and($message->sender_type)->toBe(PatientMessageSenderType::STAFF)
        ->and($message->sender_id)->toBe($this->admin->id);
});

test('a conversation needs a subject and an active category, and a sale of this person', function () {
    $foreignSale = SalesLead::factory()->create();

    $this->post(route('admin.contacts.persons.activities.store', $this->person->id), ['sale_id' => $this->sale->id])
        ->assertSessionHasErrors(['subject', 'category']);
    $this->post(route('admin.contacts.persons.activities.store', $this->person->id), [
        'subject' => 'x', 'category' => $this->category->id, 'sale_id' => $foreignSale->id,
    ])->assertSessionHasErrors('sale_id');

    expect(Activity::query()->where('person_id', $this->person->id)->where('type', ActivityType::PATIENT_MESSAGE->value)->exists())->toBeFalse();
});

test('the person view lists the conversations and a conversation shows only its own messages', function () {
    $start = app(StartPatientConversationAction::class);
    $withSale = $start->handle($this->person, 'Vraag over uitslag', $this->category->id, $this->sale->id, 'Bericht in gesprek één');
    $start->handle($this->person, 'Andere vraag', PatientMessageCategory::query()->where('name', 'Overig')->value('id'), null, 'Bericht in gesprek twee');

    $this->get(route('admin.contacts.persons.view', $this->person->id))
        ->assertOk()
        ->assertSeeInOrder(['Andere vraag', 'Overig'])
        ->assertSee('Vraag over uitslag')
        ->assertSee('Fictieve sales')
        ->assertSee('Nieuw gesprek');

    $this->followingRedirects()->get(route('admin.activities.view', $withSale->id))
        ->assertOk()
        ->assertSee('Bericht in gesprek één')
        ->assertDontSee('Bericht in gesprek twee')
        ->assertSee('Uitslag')
        ->assertSee('Fictieve sales');
});

test('a conversation is always published to the portal, without the publish checkbox', function () {
    $conversation = app(StartPatientConversationAction::class)->handle($this->person, 'Vraag', $this->category->id, null, 'Hallo');
    $file = Activity::query()->create([
        'type'          => ActivityType::FILE->value, 'title' => 'Verslag', 'person_id' => $this->person->id,
        'schedule_from' => now(), 'schedule_to' => now(), 'is_done' => 0,
    ]);

    $this->get(route('admin.activities.edit', $conversation->id))->assertOk()->assertDontSee('Publiceren in patiëntportaal');
    $this->get(route('admin.activities.edit', $file->id))->assertOk()->assertSee('Publiceren in patiëntportaal');

    $this->put(route('admin.activities.update', $conversation->id), ['title' => 'Vraag (bijgewerkt)'])->assertRedirect();

    expect($conversation->fresh()->isPublishedToPortal())->toBeTrue()
        ->and($file->isPublishedToPortal())->toBeFalse();
});
