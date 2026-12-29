<?php

use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Enums\PipelineStage;
use App\Mail\PatientMandateInvitationMail;
use App\Models\DocumentType;
use App\Models\PatientAddressBookContact;
use App\Models\PatientMandate;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;
use Webkul\Contact\Repositories\PersonRepository;

/*
 * Tickets PatientPortaal 23 (mandates) and 24 (address book). Full middleware stack, Socialite mocked; fictitious data.
 * P is the patient, D the delegate, X an unrelated patient.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    Mail::fake();
    Storage::fake('local');

    $person = fn (string $key) => Person::factory()->create([
        'keycloak_user_id' => "kc-{$key}",
        'date_of_birth'    => '1980-01-01',
        'emails'           => [['value' => "{$key}@example.com", 'label' => 'eigen', 'is_default' => true]],
    ]);
    $this->patient = $person('p');
    $this->delegate = $person('d');
    $this->other = $person('x');

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => strtoupper($token).'@example.com']);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->sale = mandateSale($this->patient);
    $this->secondSale = mandateSale($this->patient);
});

function mandateSale(Person $person): SalesLead
{
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function mandateCall(string $as, string $method, string $path, array $data = []): TestResponse
{
    return test()->json($method, "/api/patient/me/{$path}", $data, ['Authorization' => "Bearer {$as}"]);
}

function invitePayload(array $overrides = []): array
{
    return $overrides + [
        'sale_id'     => test()->sale->id,
        'name'        => 'Fictieve Gemachtigde',
        'email'       => 'd@example.com',
        'purpose'     => 'Meekijken na de operatie',
        'permissions' => ['dossier', 'documents'],
    ];
}

/**
 * The token of the last invitation mail.
 */
function mailedToken(): string
{
    preg_match('/token=([A-Za-z0-9]+)/', Mail::sent(PatientMandateInvitationMail::class)->last()->renderedHtml, $match);

    return $match[1];
}

function activeMandate(array $attributes = []): PatientMandate
{
    return PatientMandate::factory()->active(test()->delegate)->create($attributes + [
        'person_id'       => test()->patient->id,
        'sales_lead_id'   => test()->sale->id,
        'recipient_email' => 'd@example.com',
    ]);
}

function mandateDocument(SalesLead $sale): ActivityFile
{
    $activity = Activity::query()->create([
        'title'            => 'Uitslag', 'type' => 'file', 'is_done' => 1, 'person_id' => test()->patient->id, 'sales_lead_id' => $sale->id,
        'document_type_id' => DocumentType::factory()->create(['show_in_patient_portal' => true])->id,
    ]);
    $activity->portalPersons()->attach(test()->patient->id);
    $file = ActivityFile::query()->create(['name' => 'uitslag.pdf', 'path' => "activities/{$activity->id}/uitslag.pdf", 'activity_id' => $activity->id]);
    Storage::disk('local')->put($file->path, 'fictief');

    return $file;
}

function mandateConversation(SalesLead $sale): Activity
{
    $conversation = Activity::query()->create(['type' => ActivityType::PATIENT_MESSAGE->value, 'title' => 'Vraag', 'person_id' => test()->patient->id, 'sales_lead_id' => $sale->id]);
    PatientMessage::factory()->create(['person_id' => test()->patient->id, 'activity_id' => $conversation->id, 'sales_lead_id' => $sale->id, 'body' => "Bericht {$sale->id}"]);

    return $conversation;
}

/**
 * Titles of the mandate records in the logbook of the patient.
 *
 * @return list<string>
 */
function mandateLog(): array
{
    return Activity::query()->where('type', ActivityType::SYSTEM->value)->where('person_id', test()->patient->id)
        ->where('title', 'like', 'Machtiging %')->orderBy('id')->pluck('title')->all();
}

// ── Inviting and accepting ─────────────────────────────────────────────────────

it('gives access only after the invited person accepts, and stops at once after a revoke', function () {
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->json('data.id');
    $context = "mandates/{$id}/sales/{$this->sale->id}/context";
    $token = mailedToken();

    mandateCall('d', 'GET', $context)->assertNotFound();
    mandateCall('d', 'GET', 'mandates?direction=incoming')->assertOk()->assertJsonCount(0, 'data');

    mandateCall('d', 'POST', 'mandate-invitations/show', ['token' => $token])->assertOk()
        ->assertJsonPath('data.purpose', 'Meekijken na de operatie')->assertJsonMissingPath('data.sale');
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertOk()->assertJsonPath('data.status', 'active');
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertOk()->assertJsonPath('data.id', $id);

    mandateCall('d', 'GET', $context)->assertOk()
        ->assertJsonPath('data.access', ['relation' => 'delegate', 'scopes' => ['dossier', 'documents']])
        ->assertJsonPath('data.actions', []);
    mandateCall('d', 'GET', 'mandates?direction=incoming')->assertOk()->assertJsonPath('data.0.name', $this->patient->name)->assertJsonPath('data.0.email', null);

    mandateCall('p', 'POST', "mandates/{$id}/revoke")->assertOk()->assertJsonPath('data.status', 'revoked');
    mandateCall('p', 'POST', "mandates/{$id}/revoke")->assertOk();
    mandateCall('d', 'GET', $context)->assertNotFound();
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertNotFound();

    expect(mandateLog())->toBe([
        'Machtiging Fictieve Gemachtigde: uitnodiging verstuurd',
        'Machtiging Fictieve Gemachtigde: geaccepteerd',
        'Machtiging Fictieve Gemachtigde: ingetrokken',
    ]);
});

it('mails a neutral invitation and stores neither the token nor the purpose in plain text', function () {
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['name' => '<b>Naam</b>']))->assertCreated();

    Mail::assertSent(PatientMandateInvitationMail::class, fn ($mail) => $mail->hasTo('d@example.com')
        && ! str_contains($mail->renderedHtml, 'operatie')
        && ! str_contains($mail->renderedHtml, '<b>Naam</b>'));

    $row = (array) DB::table('patient_mandates')->first();
    expect($row['token_hash'])->toBe(hash('sha256', mailedToken()))
        ->and($row['purpose'])->not->toContain('operatie')
        ->and(json_encode(Activity::query()->where('title', 'like', 'Machtiging %')->pluck('additional')))->not->toContain('operatie');
});

it('refuses a token for another account, and gives one 404 for unknown, lapsed and cancelled tokens', function () {
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->json('data.id');
    $token = mailedToken();

    mandateCall('x', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertForbidden();
    mandateCall('p', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertForbidden();
    expect(PatientMandate::query()->find($id)->accepted_at)->toBeNull();

    $unknown = mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => 'onbekend'])->assertNotFound()->json('message');

    $this->travel(8)->days();
    expect(mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertNotFound()->json('message'))->toBe($unknown);
    $this->travelBack();

    mandateCall('p', 'POST', "mandates/invitations/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertNotFound()->json('message'))->toBe($unknown);
});

it('replaces the link on resend, also after it lapsed', function () {
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->json('data.id');
    $first = mailedToken();
    $this->travel(8)->days();

    mandateCall('p', 'POST', "mandates/invitations/{$id}/resend")->assertOk()->assertJsonPath('data.status', 'pending');

    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $first])->assertNotFound();
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk();
    mandateCall('p', 'POST', "mandates/invitations/{$id}/resend")->assertConflict();
    mandateCall('p', 'POST', "mandates/invitations/{$id}/cancel")->assertConflict();
});

it('lets the invited person decline once', function () {
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload());
    $token = mailedToken();

    mandateCall('d', 'POST', 'mandate-invitations/decline', ['token' => $token])->assertNoContent();
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertNotFound();
    mandateCall('p', 'GET', 'mandates')->assertJsonPath('data.0.status', 'declined');
});

it('returns the open invitation for the same request and 409 for other rights', function () {
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->json('data.id');

    mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['email' => 'D@example.com', 'permissions' => ['documents', 'dossier']]))
        ->assertOk()->assertJsonPath('data.id', $id);
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['can_act' => true]))->assertConflict();

    Mail::assertSentCount(1);
    expect(PatientMandate::query()->count())->toBe(1);
});

it('refuses an invalid invitation without creating or mailing anything', function (array $overrides, string $field) {
    if (($overrides['sale_id'] ?? null) === 'other') {
        $overrides['sale_id'] = mandateSale($this->other)->id;
    }

    mandateCall('p', 'POST', 'mandates/invitations', invitePayload($overrides))->assertUnprocessable()->assertJsonValidationErrors($field);

    Mail::assertNothingSent();
    expect(PatientMandate::query()->count())->toBe(0);
})->with([
    'sale of another patient' => [['sale_id' => 'other'], 'sale_id'],
    'own address'             => [['email' => 'P@example.com'], 'email'],
    'unknown permission'      => [['permissions' => ['wachtwoord']], 'permissions.0'],
    'no permission'           => [['permissions' => []], 'permissions'],
    'longer than the maximum' => [['valid_until' => '2099-01-01'], 'valid_until'],
    'in the past'             => [['valid_until' => '2020-01-01'], 'valid_until'],
]);

it('refuses minors and an unknown date of birth, for the patient and for the recipient', function (?string $dateOfBirth) {
    $this->patient->update(['date_of_birth' => $dateOfBirth]);
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertUnprocessable()->assertJsonValidationErrors('person');

    $this->patient->update(['date_of_birth' => '1980-01-01']);
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertCreated();
    $this->delegate->update(['date_of_birth' => $dateOfBirth]);
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertUnprocessable()->assertJsonValidationErrors('person');
})->with(['minor' => [fn () => now()->subYears(17)->toDateString()], 'unknown' => [null]]);

it('limits the invitations per day', function () {
    config(['patient_portal.mandates.max_invitations_per_day' => 1]);

    mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertCreated();
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['email' => 'nieuw@example.com']))->assertTooManyRequests();
});

it('shows and changes a mandate only for its two parties, never with the API key', function () {
    $mandate = activeMandate();

    foreach ([['GET', "mandates/{$mandate->id}"], ['POST', "mandates/{$mandate->id}/revoke"], ['POST', "mandates/invitations/{$mandate->id}/cancel"], ['POST', "mandates/invitations/{$mandate->id}/resend"], ['GET', 'mandates/onbekend']] as [$method, $path]) {
        mandateCall('x', $method, $path)->assertNotFound();
    }
    $this->getJson('/api/patient/me/mandates', ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();
    $this->getJson("/api/patient/me/mandates/{$mandate->id}/documents", ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();

    mandateCall('d', 'POST', "mandates/invitations/{$mandate->id}/cancel")->assertNotFound();
    mandateCall('d', 'POST', "mandates/{$mandate->id}/revoke")->assertOk()->assertJsonPath('data.status', 'revoked');
});

// ── Access of the delegate ─────────────────────────────────────────────────────

it('shows the delegate only the sale of the mandate', function () {
    $mandate = activeMandate();
    $base = "mandates/{$mandate->id}";
    $document = mandateDocument($this->sale);
    $hidden = mandateDocument($this->secondSale);
    $conversation = mandateConversation($this->sale);
    $hiddenConversation = mandateConversation($this->secondSale);

    mandateCall('d', 'GET', "{$base}/sales/{$this->sale->id}")->assertOk()->assertJsonPath('data.counts.documents', 1);
    foreach (['', '/timeline', '/context'] as $suffix) {
        mandateCall('d', 'GET', "{$base}/sales/{$this->secondSale->id}{$suffix}")->assertNotFound();
    }

    // A sale_id of the client is ignored.
    $documents = mandateCall('d', 'GET', "{$base}/documents?sale_id={$this->secondSale->id}")->assertOk()->assertJsonCount(1, 'data');
    expect($documents->json('data.0.download_url'))->toEndWith("/api/patient/me/{$base}/documents/{$document->id}/download")
        ->and($documents->getContent())->not->toContain('kc-p');
    mandateCall('d', 'GET', "{$base}/documents/{$document->id}/download")->assertOk();
    mandateCall('d', 'GET', "{$base}/documents/{$hidden->id}/download")->assertNotFound();

    mandateCall('d', 'GET', "{$base}/conversations")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $conversation->id);
    mandateCall('d', 'GET', "{$base}/messages")->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.sender');
    mandateCall('d', 'GET', "{$base}/messages?conversation_id={$hiddenConversation->id}")->assertNotFound();
    foreach (['appointments', 'forms', 'actions'] as $path) {
        mandateCall('d', 'GET', "{$base}/{$path}")->assertOk();
    }

    // The delegate's own portal still shows nothing of the patient.
    mandateCall('d', 'GET', 'sales')->assertOk()->assertJsonCount(0, 'data');
    mandateCall('d', 'GET', "sales/{$this->sale->id}")->assertNotFound();
});

it('gives links in the context that work for the delegate', function () {
    $mandate = activeMandate(['can_act' => true]);
    $data = mandateCall('d', 'GET', "mandates/{$mandate->id}/sales/{$this->sale->id}/context")->assertOk()->json('data');

    expect(array_column($data['actions'], 'id'))->toBe(['upload_document', 'start_conversation']);
    foreach (array_filter(array_column($data['modules'], 'endpoint')) as $endpoint) {
        expect($endpoint)->toStartWith("/api/patient/me/mandates/{$mandate->id}/");
        $this->getJson($endpoint, ['Authorization' => 'Bearer d'])->assertOk();
    }
});

it('closes every delegate route for a mandate that gives no access', function (Closure $state) {
    $mandate = activeMandate($state());

    if ($mandate->purpose === 'off-sale') {
        $this->sale->persons()->detach($this->patient->id);
    }

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'api.patient.me.mandate-access.'));
    expect($routes)->toHaveCount(14);

    foreach ($routes as $route) {
        $path = strtr(substr($route->uri(), strlen('api/patient/me/')), ['{mandateId}' => $mandate->id, '{saleId}' => $this->sale->id, '{documentId}' => 1, '{appointmentId}' => 1]);
        mandateCall('d', $route->methods()[0], $path)->assertNotFound();
    }
})->with([
    'not accepted'                  => [fn () => ['accepted_at' => null, 'recipient_person_id' => null]],
    'revoked'                       => [fn () => ['revoked_at' => now()]],
    'expired'                       => [fn () => ['valid_until' => now()->subMinute()]],
    'of another delegate'           => [fn () => ['recipient_person_id' => test()->other->id]],
    'patient no longer on the sale' => [fn () => ['purpose' => 'off-sale']],
]);

it('keeps a delegate within the scopes and out of actions without can_act', function () {
    $dossierOnly = activeMandate(['permissions' => ['dossier']]);
    mandateDocument($this->sale);

    foreach (['documents', 'documents/1/download', 'conversations', 'messages'] as $path) {
        mandateCall('d', 'GET', "mandates/{$dossierOnly->id}/{$path}")->assertForbidden();
    }
    mandateCall('d', 'GET', "mandates/{$dossierOnly->id}/sales/{$this->sale->id}")->assertOk()->assertJsonPath('data.counts.documents', null);
    expect(array_column(mandateCall('d', 'GET', "mandates/{$dossierOnly->id}/sales/{$this->sale->id}/timeline")->assertOk()->json('data'), 'kind'))->not->toContain('result');

    $documentsOnly = activeMandate(['permissions' => ['documents']]);
    foreach (["sales/{$this->sale->id}", "sales/{$this->sale->id}/timeline", 'appointments', 'appointments/1', 'forms', 'actions'] as $path) {
        mandateCall('d', 'GET', "mandates/{$documentsOnly->id}/{$path}")->assertForbidden();
    }

    $readOnly = activeMandate();
    foreach (['documents', 'conversations', 'messages'] as $path) {
        mandateCall('d', 'POST', "mandates/{$readOnly->id}/{$path}")->assertForbidden();
    }
});

it('records the delegate as the sender and uploader', function () {
    $mandate = activeMandate(['can_act' => true]);
    $base = "/api/patient/me/mandates/{$mandate->id}";
    $headers = ['Authorization' => 'Bearer d', 'Accept' => 'application/json'];

    $conversationId = $this->postJson("{$base}/conversations", [
        'subject' => 'Vraag', 'category' => PatientMessageCategory::query()->where('is_active', true)->value('id'), 'body' => 'Hoe laat?', 'sale_id' => $this->secondSale->id,
    ], $headers)->assertCreated()->assertJsonPath('data.sale.id', (string) $this->sale->id)->json('data.id');
    $this->postJson("{$base}/messages", ['conversation_id' => $conversationId, 'body' => 'En waar?'], $headers)
        ->assertCreated()->assertJsonPath('data.sender_name', "{$this->delegate->name} (gemachtigde)");
    $this->postJson("{$base}/messages", ['conversation_id' => mandateConversation($this->secondSale)->id, 'body' => 'x'], $headers)->assertNotFound();
    $this->post("{$base}/documents", ['name' => 'Brief', 'file' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')], $headers)->assertCreated();

    $messages = PatientMessage::query()->where('activity_id', $conversationId)->get();
    expect($messages)->toHaveCount(2)
        ->and($messages->pluck('delegate_person_id')->unique()->all())->toBe([$this->delegate->id])
        ->and($messages->every(fn ($message) => $message->sender_type === PatientMessageSenderType::PATIENT))->toBeTrue()
        ->and(mandateLog())->toHaveCount(3)
        ->and(Activity::query()->where('title', 'like', 'Machtiging %')->get()->every(fn ($log) => $log->additional['actor']['person_id'] === $this->delegate->id))->toBeTrue();
});

it('moves the mandates and contacts of a merged person', function () {
    $duplicate = Person::factory()->create();
    $mandate = PatientMandate::factory()->create(['person_id' => $duplicate->id, 'sales_lead_id' => $this->sale->id]);
    $contact = PatientAddressBookContact::query()->create(['person_id' => $duplicate->id, 'name' => 'A', 'email' => 'a@example.com']);

    app(PersonRepository::class)->transferPersonRelations($this->patient->id, $duplicate->id);

    expect($mandate->refresh()->person_id)->toBe($this->patient->id)
        ->and($contact->refresh()->person_id)->toBe($this->patient->id);
});

// ── Address book ───────────────────────────────────────────────────────────────

it('manages only the own address book', function () {
    $id = mandateCall('p', 'POST', 'address-book', ['name' => 'Fictieve Zus', 'email' => 'D@Example.com'])
        ->assertCreated()->assertJsonPath('data.email', 'd@example.com')->assertJsonPath('data.mandates', [])->json('data.id');

    mandateCall('p', 'POST', 'address-book', ['name' => 'Dubbel', 'email' => 'd@example.com'])->assertUnprocessable()->assertJsonValidationErrors('email');
    mandateCall('p', 'POST', 'address-book', ['name' => 'Fout', 'email' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('email');
    mandateCall('x', 'POST', 'address-book', ['name' => 'Eigen', 'email' => 'd@example.com'])->assertCreated();

    mandateCall('x', 'PATCH', "address-book/{$id}", ['name' => 'Gekaapt'])->assertNotFound();
    mandateCall('x', 'DELETE', "address-book/{$id}")->assertNotFound();
    mandateCall('x', 'POST', 'mandates/invitations', ['contact_id' => $id, 'sale_id' => mandateSale($this->other)->id, 'purpose' => 'x', 'permissions' => ['dossier']])
        ->assertUnprocessable()->assertJsonValidationErrors('contact_id');

    mandateCall('p', 'PATCH', "address-book/{$id}", ['name' => 'Zus', 'email' => 'd@example.com'])->assertOk()->assertJsonPath('data.name', 'Zus');
    mandateCall('p', 'GET', 'address-book')->assertOk()->assertJsonCount(1, 'data');
    mandateCall('p', 'DELETE', "address-book/{$id}")->assertNoContent();
    mandateCall('p', 'GET', 'address-book')->assertJsonCount(0, 'data');

    Mail::assertNothingSent();
    expect(PatientMandate::query()->count())->toBe(0);
});

it('keeps access with the invited person when the contact changes or is deleted', function () {
    $contactId = mandateCall('p', 'POST', 'address-book', ['name' => 'Fictieve Zus', 'email' => 'd@example.com'])->json('data.id');
    $payload = ['contact_id' => $contactId, 'sale_id' => $this->sale->id, 'purpose' => 'Meekijken', 'permissions' => ['dossier']];
    mandateCall('p', 'POST', 'mandates/invitations', $payload + ['email' => 'x@example.com'])->assertUnprocessable();
    $mandateId = mandateCall('p', 'POST', 'mandates/invitations', $payload)->assertCreated()->assertJsonPath('data.name', 'Fictieve Zus')->json('data.id');
    $token = mailedToken();

    mandateCall('p', 'PATCH', "address-book/{$contactId}", ['email' => 'x@example.com'])->assertOk()
        ->assertJsonPath('data.mandates.0.email', 'd@example.com')->assertJsonPath('data.mandates.0.permissions', ['dossier']);
    mandateCall('x', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertForbidden();
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertOk();

    mandateCall('p', 'DELETE', "address-book/{$contactId}")->assertNoContent();
    mandateCall('d', 'GET', "mandates/{$mandateId}/sales/{$this->sale->id}")->assertOk();
    mandateCall('p', 'GET', "mandates/{$mandateId}")->assertJsonPath('data.status', 'active')->assertJsonPath('data.contact_id', null);
});
