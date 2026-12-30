<?php

use App\Actions\Persons\DeletePortalAccountAction;
use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Enums\PipelineStage;
use App\Enums\PortalRevocationReason;
use App\Mail\PatientMandateInvitationMail;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\PatientAddressBookContact;
use App\Models\PatientMandate;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Models\SalesLead;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Email\Mails\Email as EmailMailable;
use Webkul\Email\Models\Email as EmailModel;

/*
 * Tickets PatientPortaal 23 (mandates) and 24 (address book). Full middleware stack, Socialite mocked; fictitious data.
 * P is the patient, D the delegate, X an unrelated patient.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config([
        'api.keys'                            => ['test-api-key'],
        'services.keycloak.client_id'         => 'crm-app',
        'services.keycloak.admin_password'    => 'fictief-admin',
        'services.keycloak.realm'             => 'patients',
        'services.keycloak.base_url_internal' => 'http://keycloak.test',
        'services.portal.patient.api_url'     => 'http://portaal-api.test',
        'services.portal.patient.api_token'   => 'fictief-portaal-token',
        'services.portal.patient.web_url'     => 'https://portaal.example.test',
    ]);
    Mail::fake();
    Storage::fake('local');

    // Keycloak and the portal behind Http::fake (no stray requests). `users`: Keycloak id => address.
    $this->keycloak = $keycloak = (object) [
        'reachable'      => true,
        'setupLinkFails' => false,
        'users'          => ['kc-p' => 'p@example.com', 'kc-d' => 'd@example.com', 'kc-x' => 'x@example.com'],
        'creates'        => 0,
        'unverified'     => [],
    ];
    Http::preventStrayRequests();
    Http::fake(fn (HttpRequest $request) => mandateFakeKeycloak($keycloak, $request));

    $person = fn (string $key) => Person::factory()->create([
        'keycloak_user_id' => "kc-{$key}",
        'date_of_birth'    => '1980-01-01',
        'emails'           => [['value' => "{$key}@example.com", 'label' => 'eigen', 'is_default' => true]],
    ]);
    $this->patient = $person('p');
    $this->delegate = $person('d');
    $this->other = $person('x');

    // The account address in the userinfo is the Keycloak address; `unverified` tokens carry email_verified=false.
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) use ($keycloak) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"] + (in_array($token, $keycloak->unverified, true) ? ['email_verified' => false] : []));

        return $user->map(['id' => "kc-{$token}", 'email' => strtoupper($keycloak->users["kc-{$token}"] ?? "{$token}@example.com")]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->sale = mandateSale($this->patient);
    $this->secondSale = mandateSale($this->patient);
});

/**
 * Keycloak admin API and the activation-link endpoint of the portal, as far as the invitation uses them.
 */
function mandateFakeKeycloak(object $kc, HttpRequest $request)
{
    if (! $kc->reachable) {
        return Http::failedConnection();
    }

    $path = parse_url($request->url(), PHP_URL_PATH) ?? '';
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

    if ($path === '/realms/master/protocol/openid-connect/token') {
        return Http::response(['access_token' => 'fictief-admin-token']);
    }

    if ($path === '/admin/realms/patients/users' && $request->method() === 'GET') {
        $address = strtolower((string) ($query['email'] ?? $query['username'] ?? ''));

        return Http::response(collect($kc->users)->filter(fn (string $email) => $email === $address)->keys()->map(fn (string $id) => ['id' => $id])->values()->all());
    }

    if ($path === '/admin/realms/patients/users' && $request->method() === 'POST') {
        $id = 'kc-nieuw-'.(++$kc->creates);
        $kc->users[$id] = strtolower((string) $request['email']);

        return Http::response(null, 201, ['Location' => "http://keycloak.test/admin/realms/patients/users/{$id}"]);
    }

    if ($path === '/api/patient/password-reset-link') {
        return $kc->setupLinkFails
            ? Http::response(['message' => 'fout'], 500)
            : Http::response(['reset_url' => 'https://portaal.example.test/activeren?code=fictieve-activatiecode-'.$request['keycloak_user_id']]);
    }

    // Password, role, role mapping, update and delete of a user.
    return Http::response(['id' => 'rol-patient', 'name' => 'patient']);
}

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
    $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00', 'Europe/Amsterdam'));

    if (($overrides['sale_id'] ?? null) === 'other') {
        $overrides['sale_id'] = mandateSale($this->other)->id;
    }

    mandateCall('p', 'POST', 'mandates/invitations', invitePayload($overrides))->assertUnprocessable()->assertJsonValidationErrors($field);

    Mail::assertNothingSent();
    expect(PatientMandate::query()->count())->toBe(0);
})->with([
    'sale of another patient'       => [['sale_id' => 'other'], 'sale_id'],
    'own address'                   => [['email' => 'P@example.com'], 'email'],
    'unknown permission'            => [['permissions' => ['wachtwoord']], 'permissions.0'],
    'no permission'                 => [['permissions' => []], 'permissions'],
    'end today'                     => [['valid_until' => '2026-12-30'], 'valid_until'],
    'in the past'                   => [['valid_until' => '2020-01-01'], 'valid_until'],
    'another date format'           => [['valid_until' => '31-12-2027'], 'valid_until'],
    'financial without dossier'     => [['permissions' => ['financial']], 'permissions'],
    'financial with documents only' => [['permissions' => ['documents', 'financial']], 'permissions'],
]);

it('lets a patient of any age or without a date of birth invite, and such a recipient accept (A1)', function (?string $dateOfBirth) {
    $this->patient->update(['date_of_birth' => $dateOfBirth]);
    $this->delegate->update(['date_of_birth' => $dateOfBirth]);

    mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertCreated();
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk()->assertJsonPath('data.status', 'active');
})->with(['16 years old' => [fn () => now()->subYears(16)->toDateString()], 'unknown date of birth' => [null]]);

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
    expect($routes)->toHaveCount(18);

    foreach ($routes as $route) {
        $path = strtr(substr($route->uri(), strlen('api/patient/me/')), ['{mandateId}' => $mandate->id, '{saleId}' => $this->sale->id, '{documentId}' => 1, '{appointmentId}' => 1, '{cardId}' => 1]);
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

// ── Decisions of 29-12: end, reminder, account, financial right, account revocation ──

/**
 * A document of type "Financieel" (invoice, order confirmation) published to the patient on the sale.
 */
function financialDocument(SalesLead $sale): ActivityFile
{
    $file = mandateDocument($sale);
    $file->activity->update(['document_type_id' => DocumentType::idForKey(DocumentType::KEY_FINANCIAL)]);

    return $file;
}

function newAccountPayload(array $overrides = []): array
{
    return invitePayload($overrides + ['name' => 'Nieuwe Gemachtigde', 'email' => 'nieuw@example.com']);
}

/**
 * @return Collection<int, Activity>
 */
function delegateDownloads(): Collection
{
    return Activity::query()->where('additional->audit', Activity::AUDIT_MANDATE_ACCESS)->get()
        ->filter(fn (Activity $row) => $row->additional['event'] === 'downloaded' && $row->additional['outcome'] === 'success')->values();
}

function runReminders(string $localDay): void
{
    test()->travelTo(CarbonImmutable::parse("{$localDay} 09:00", 'Europe/Amsterdam'));
    test()->artisan('patient-portal:mandate-reminders')->assertSuccessful();
}

function reminderMails(): Collection
{
    return EmailModel::query()->where('subject', 'Herinnering: wie kan meekijken in uw patiëntportaal')->orderBy('id')->get();
}

it('runs a mandate without an end until it is revoked (B2)', function () {
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertCreated()->assertJsonPath('data.valid_until', null)->json('data.id');
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk()->assertJsonPath('data.valid_until', null);
    $context = "mandates/{$id}/sales/{$this->sale->id}/context";

    $this->travel(5)->years();
    mandateCall('d', 'GET', $context)->assertOk();
    mandateCall('p', 'GET', "mandates/{$id}")->assertJsonPath('data.status', 'active');

    mandateCall('p', 'POST', "mandates/{$id}/revoke")->assertOk();
    mandateCall('d', 'GET', $context)->assertNotFound();
});

it('ends a mandate with an end date at the end of that day in the app timezone, stored in UTC, without a maximum (B3)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00', 'Europe/Amsterdam'));
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['valid_until' => '2029-12-30']))->assertCreated()
        ->assertJsonPath('data.valid_until', '2029-12-30T23:59:59+01:00')->json('data.id');
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk();
    $context = "mandates/{$id}/sales/{$this->sale->id}/context";

    expect(DB::table('patient_mandates')->value('valid_until'))->toBe('2029-12-30 22:59:59');

    $this->travelTo(CarbonImmutable::parse('2029-12-30 23:59:00', 'Europe/Amsterdam'));
    mandateCall('d', 'GET', $context)->assertOk();
    $this->travelTo(CarbonImmutable::parse('2029-12-31 00:00:01', 'Europe/Amsterdam'));
    mandateCall('d', 'GET', $context)->assertNotFound();
    mandateCall('p', 'GET', "mandates/{$id}")->assertJsonPath('data.status', 'expired');
});

it('keeps the end of existing mandates through the migration and back, and works on the old data (B5)', function () {
    $migration = require database_path('migrations/2026_12_30_120000_make_patient_mandates_open_ended.php');
    $old = activeMandate(['valid_until' => CarbonImmutable::parse('2027-06-30 23:59:59', 'Europe/Amsterdam')]);
    $open = activeMandate(['recipient_email' => 'ander@example.com']);

    $migration->down();
    expect(DB::table('patient_mandates')->where('id', $old->id)->value('valid_until'))->toBe('2027-06-30 23:59:59')
        ->and(DB::table('patient_mandates')->where('id', $open->id)->value('valid_until'))->not->toBeNull()
        ->and(Schema::hasColumn('patient_mandates', 'last_reminded_at'))->toBeFalse()
        ->and(DB::table('email_templates')->where('code', 'patient-mandate-reminder')->exists())->toBeFalse();

    $migration->up();
    expect(DB::table('patient_mandates')->where('id', $old->id)->value('valid_until'))->toBe('2027-06-30 21:59:59')
        ->and($old->fresh()->valid_until->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i'))->toBe('2027-06-30 23:59')
        ->and($old->fresh()->status()->value)->toBe('active')
        ->and(DB::table('email_templates')->where('code', 'patient-mandate-reminder')->count())->toBe(1)
        ->and(config('patient_portal.mandates'))->not->toHaveKey('max_months')
        ->and(config('patient_portal.mandates.invitation_valid_days'))->toBe(7);
    mandateCall('d', 'GET', "mandates/{$old->id}/sales/{$this->sale->id}/context")->assertOk();
});

it('reminds the patient once per term after acceptance, also after a missed term (C6, C7)', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 10:00', 'Europe/Amsterdam'));
    activeMandate(['accepted_at' => now()]);
    expect(config('patient_portal.mandates.reminder_interval_months'))->toBe(6);

    runReminders('2027-07-14');
    expect(reminderMails())->toHaveCount(0);
    runReminders('2027-07-15');
    expect(reminderMails())->toHaveCount(1);
    runReminders('2027-07-15');
    runReminders('2027-07-16');
    expect(reminderMails())->toHaveCount(1);
    runReminders('2028-01-15');
    expect(reminderMails())->toHaveCount(2);

    // Missed terms (scheduler down for a year): one mail, not one per term.
    runReminders('2029-02-01');
    runReminders('2029-02-02');
    expect(reminderMails())->toHaveCount(3);
});

it('uses the configured term for the reminder (C6)', function () {
    config(['patient_portal.mandates.reminder_interval_months' => 3]);
    $this->travelTo(CarbonImmutable::parse('2027-01-15 10:00', 'Europe/Amsterdam'));
    activeMandate(['accepted_at' => now()]);

    runReminders('2027-04-14');
    expect(reminderMails())->toHaveCount(0);
    runReminders('2027-04-15');
    expect(reminderMails())->toHaveCount(1);
});

it('sends no reminder for a mandate that is not active, also not after a revoke before the term (C8)', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 10:00', 'Europe/Amsterdam'));
    $revokedLater = activeMandate(['accepted_at' => now()]);
    activeMandate(['accepted_at' => now(), 'recipient_email' => 'a@example.com', 'revoked_at' => now()]);
    activeMandate(['accepted_at' => now(), 'recipient_email' => 'b@example.com', 'valid_until' => now()->addMonths(5)]);
    PatientMandate::factory()->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'invitation_expires_at' => now()->addYears(2)]);
    PatientMandate::factory()->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'cancelled_at' => now()]);
    PatientMandate::factory()->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'declined_at' => now()]);

    $this->travelTo(CarbonImmutable::parse('2027-06-15 10:00', 'Europe/Amsterdam'));
    mandateCall('p', 'POST', "mandates/{$revokedLater->id}/revoke")->assertOk();

    runReminders('2027-07-15');
    expect(reminderMails())->toHaveCount(0);
});

it('writes a neutral reminder with the name escaped, and logs only the person id without an address (C9)', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 10:00', 'Europe/Amsterdam'));
    activeMandate(['accepted_at' => now(), 'recipient_name' => '<a href="https://example.com">Naam</a><script>x</script>']);

    runReminders('2027-07-15');
    $html = reminderMails()->sole()->reply;
    expect($html)->toContain('15-01-2027')->toContain('&lt;script&gt;')->toContain('https://portaal.example.test/machtigingen')
        ->not->toContain('<script>')->not->toContain('<a href="https://example.com">')
        ->not->toContain('Meekijken')->not->toContain((string) $this->sale->id.'"')->not->toContain('Bodyscan');
    Mail::assertQueued(EmailMailable::class, 1);

    // Without an address: no mail, a log line with the person id only.
    $this->patient->forceFill(['emails' => []])->saveQuietly();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context]);
    });
    runReminders('2028-01-15');
    expect(reminderMails())->toHaveCount(1)
        ->and(implode("\n", $logged))->toContain((string) $this->patient->id)->not->toContain('@example.com');
});

it('sends the normal invitation to an address with an account and creates nothing (D10)', function () {
    $persons = Person::query()->count();
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertCreated();

    expect(Person::query()->count())->toBe($persons)
        ->and($this->keycloak->creates)->toBe(0);
    Mail::assertSent(PatientMandateInvitationMail::class, fn ($mail) => $mail->hasTo('d@example.com') && ! str_contains($mail->renderedHtml, 'activeren'));
});

it('creates an account without sales for a new address, with one mail with both links, and access only after acceptance (D11, D13)', function () {
    $persons = Person::query()->count();
    $id = mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertCreated()->json('data.id');

    $recipient = Person::query()->where('keycloak_user_id', 'kc-nieuw-1')->sole();
    expect(Person::query()->count())->toBe($persons + 1)
        ->and($recipient->last_name)->toBe('Nieuwe Gemachtigde')
        ->and($recipient->findDefaultEmail())->toBe('nieuw@example.com')
        ->and(Activity::query()->where('type', ActivityType::SYSTEM->value)->where('person_id', $recipient->id)->where('additional->category', 'Machtiging')->sole()->additional)
        ->toMatchArray(['invited_for_mandate' => $id, 'invited_by_person_id' => $this->patient->id, 'actor' => ['type' => 'system', 'name' => 'Systeem']]);
    Mail::assertSentCount(1);
    Mail::assertSent(PatientMandateInvitationMail::class, fn ($mail) => $mail->hasTo('nieuw@example.com')
        && str_contains($mail->renderedHtml, 'fictieve-activatiecode-kc-nieuw-1') && str_contains($mail->renderedHtml, 'token='));

    // Activated and logged in, not accepted yet: nothing of the patient.
    mandateCall('nieuw-1', 'GET', 'sales')->assertOk()->assertJsonCount(0, 'data');
    mandateCall('nieuw-1', 'GET', 'mandates?direction=incoming')->assertOk()->assertJsonCount(0, 'data');
    mandateCall('nieuw-1', 'GET', "mandates/{$id}/sales/{$this->sale->id}/context")->assertNotFound();

    mandateCall('nieuw-1', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk()->assertJsonPath('data.status', 'active');
    mandateCall('nieuw-1', 'GET', "mandates/{$id}/sales/{$this->sale->id}/context")->assertOk();
    mandateCall('nieuw-1', 'GET', "mandates/{$id}/sales/{$this->secondSale->id}/context")->assertNotFound();
    mandateCall('nieuw-1', 'GET', 'sales')->assertOk()->assertJsonCount(0, 'data');
});

it('gives the same answer with and without an existing account (D12)', function () {
    $this->freezeSecond();

    $existing = mandateCall('p', 'POST', 'mandates/invitations', invitePayload());
    $new = mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload(['name' => 'Fictieve Gemachtigde']));

    expect($new->status())->toBe($existing->status())->toBe(201)
        ->and(Arr::except($new->json('data'), ['id', 'email']))->toBe(Arr::except($existing->json('data'), ['id', 'email']));
});

it('reuses a person with the address and without an account, but not one of two (D11)', function () {
    $single = Person::factory()->create(['is_active' => true, 'emails' => [['value' => 'nieuw@example.com', 'label' => 'eigen', 'is_default' => true]]]);
    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertCreated();
    expect($single->fresh()->keycloak_user_id)->toBe('kc-nieuw-1');

    Person::factory()->count(2)->create(['is_active' => true, 'emails' => [['value' => 'twee@example.com', 'label' => 'eigen', 'is_default' => true]]]);
    $persons = Person::query()->count();
    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload(['email' => 'twee@example.com']))->assertCreated();
    expect(Person::query()->count())->toBe($persons + 1)
        ->and(Person::query()->where('keycloak_user_id', 'kc-nieuw-2')->sole()->last_name)->toBe('Nieuwe Gemachtigde');
});

it('never reactivates or gives an account to a person staff deactivated or took the portal account from (D11)', function (string $staffDecision) {
    $sale = mandateSale($held = Person::factory()->create([
        'is_active' => true,
        'emails'    => [['value' => 'nieuw@example.com', 'label' => 'eigen', 'is_default' => true]],
    ]));
    $this->actingAs(getDefaultAdmin(), 'user');

    if ($staffDecision !== 'inactive without account') {
        $held->forceFill(['keycloak_user_id' => 'kc-ingetrokken'])->saveQuietly();
    }

    match ($staffDecision) {
        'inactive without account'          => $held->forceFill(['is_active' => false])->saveQuietly(),
        'deactivated with account'          => $held->fresh()->update(['is_active' => false]),
        'account revoked, person active'    => app(DeletePortalAccountAction::class)->execute($held->fresh(), PortalRevocationReason::NoLongerPatient, deactivatePerson: false),
        'account revoked and deactivated'   => app(DeletePortalAccountAction::class)->execute($held->fresh(), PortalRevocationReason::NoLongerPatient),
    };
    $before = $held->fresh()->only(['is_active', 'keycloak_user_id']);
    expect($before['keycloak_user_id'])->toBeNull()
        ->and($before['is_active'])->toBe($staffDecision === 'account revoked, person active' ? true : false);
    $persons = Person::query()->count();

    $id = mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertCreated()->json('data.id');

    // The held person stays as staff left it; the account lands on a new person without sales.
    expect($held->fresh()->only(['is_active', 'keycloak_user_id']))->toBe($before)
        ->and(Person::query()->count())->toBe($persons + 1);
    $recipient = Person::query()->where('keycloak_user_id', 'kc-nieuw-1')->sole();
    expect($recipient->id)->not->toBe($held->id)
        ->and(SalesLead::query()->whereHas('persons', fn ($persons) => $persons->whereKey($recipient->id))->exists())->toBeFalse();
    mandateCall('nieuw-1', 'GET', 'sales')->assertOk()->assertJsonCount(0, 'data');

    // Also after accepting: only the sale of the mandate, never the dossier of the held person.
    mandateCall('nieuw-1', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk();
    mandateCall('nieuw-1', 'GET', 'sales')->assertOk()->assertJsonCount(0, 'data');
    mandateCall('nieuw-1', 'GET', "mandates/{$id}/sales/{$sale->id}/context")->assertNotFound();
})->with(['inactive without account', 'deactivated with account', 'account revoked, person active', 'account revoked and deactivated']);

it('refuses an account with an unverified address (D14)', function () {
    $this->keycloak->unverified = ['d'];
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->json('data.id');

    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertForbidden();
    expect(PatientMandate::query()->find($id)->accepted_at)->toBeNull();
});

it('creates one account and one mandate for a repeated invitation, also after a failure behind Keycloak (D15)', function () {
    $persons = Person::query()->count();
    $first = mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertCreated()->json('data.id');
    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertOk()->assertJsonPath('data.id', $first);
    expect(Person::query()->count())->toBe($persons + 1)->and($this->keycloak->creates)->toBe(1);
    Mail::assertSentCount(1);

    // The activation link fails after the Keycloak account was made: nothing stored, the retry reuses the account.
    $this->keycloak->setupLinkFails = true;
    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload(['email' => 'later@example.com']))->assertStatus(503);
    expect(PatientMandate::query()->count())->toBe(1)
        ->and(Person::query()->count())->toBe($persons + 1)
        ->and($this->keycloak->creates)->toBe(2);

    $this->keycloak->setupLinkFails = false;
    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload(['email' => 'later@example.com']))->assertCreated();
    expect($this->keycloak->creates)->toBe(2)
        ->and(Person::query()->count())->toBe($persons + 2)
        ->and(Person::query()->where('keycloak_user_id', 'kc-nieuw-2')->sole()->findDefaultEmail())->toBe('later@example.com');
    Mail::assertSentCount(2);
});

it('answers 503 and stores nothing when Keycloak is unreachable, never as "no account" (D16)', function () {
    $this->keycloak->reachable = false;
    $persons = Person::query()->count();

    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertStatus(503)
        ->assertExactJson(['message' => 'Uitnodigen lukt nu niet. Probeer het later opnieuw.']);
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->assertStatus(503);

    expect(PatientMandate::query()->count())->toBe(0)->and(Person::query()->count())->toBe($persons)->and(mandateLog())->toBe([]);
    Mail::assertNothingSent();
});

it('counts new accounts within the invitations per day (D17)', function () {
    config(['patient_portal.mandates.max_invitations_per_day' => 1]);
    $persons = Person::query()->count();

    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertCreated();
    mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload(['email' => 'elfde@example.com']))->assertTooManyRequests();

    expect($this->keycloak->creates)->toBe(1)->and(Person::query()->count())->toBe($persons + 1);
});

it('gives a delegate without the financial right no amounts, payments or financial documents anywhere (E18, E19, E20, E24)', function () {
    $this->sale->update(['department_id' => Department::findPrivateScanId()]);
    $mandate = activeMandate(['permissions' => ['dossier', 'documents', 'messages']]);
    $base = "mandates/{$mandate->id}";
    mandateDocument($this->sale);
    $invoice = financialDocument($this->sale);
    $conversation = mandateConversation($this->sale);
    PatientMessage::query()->where('activity_id', $conversation->id)->update(['attachment_activity_id' => $invoice->activity_id]);
    $financialTypeId = DocumentType::idForKey(DocumentType::KEY_FINANCIAL);

    // The patient: amounts, payments and financial scope (E24).
    mandateCall('p', 'GET', "sales/{$this->sale->id}")->assertOk()->assertJsonStructure(['data' => ['payment_status', 'outstanding_amount']])
        ->assertJsonPath('data.counts.documents', 2)->assertJsonPath('data.features', ['forms', 'payments', 'results']);
    mandateCall('p', 'GET', "sales/{$this->sale->id}/context")->assertJsonPath('data.access.scopes', ['dossier', 'documents', 'messages', 'financial']);

    mandateCall('d', 'GET', "{$base}/sales/{$this->sale->id}")->assertOk()
        ->assertJsonMissingPath('data.payment_status')->assertJsonMissingPath('data.outstanding_amount')
        ->assertJsonPath('data.counts.documents', 1)->assertJsonPath('data.features', ['forms', 'results']);
    $context = mandateCall('d', 'GET', "{$base}/sales/{$this->sale->id}/context")->assertOk();
    expect(array_column($context->json('data.modules'), 'id'))->not->toContain('payments')
        ->and($context->json('data.access.scopes'))->toBe(['dossier', 'documents', 'messages']);

    mandateCall('d', 'GET', "{$base}/documents")->assertOk()->assertJsonCount(1, 'data')->assertJsonMissing(['id' => $invoice->id]);
    mandateCall('d', 'GET', "{$base}/documents?type={$financialTypeId}")->assertOk()->assertJsonCount(0, 'data');
    mandateCall('d', 'GET', "{$base}/messages")->assertOk()->assertJsonPath('data.0.attachments', []);
    expect(array_column(mandateCall('d', 'GET', "{$base}/sales/{$this->sale->id}/timeline")->json('data'), 'target'))->not->toContain(['id' => (string) $invoice->id]);
    // A direct download is refused with 403 and recorded as denied (ticket PatientPortaal 29).
    mandateCall('d', 'GET', "{$base}/documents/{$invoice->id}/download")->assertForbidden();
    expect(delegateDownloads())->toHaveCount(0)
        ->and(Activity::query()->where('additional->audit', Activity::AUDIT_MANDATE_ACCESS)->get()->filter(fn (Activity $row) => $row->additional['event'] === 'downloaded' && $row->additional['outcome'] === 'denied'))->toHaveCount(1);
});

it('accepts the financial right in an invitation and gives it after acceptance (ticket PatientPortaal 29)', function () {
    $invoice = financialDocument($this->sale);
    $id = mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['permissions' => ['dossier', 'documents', 'financial']]))
        ->assertCreated()->assertJsonPath('data.permissions', ['dossier', 'documents', 'financial'])->json('data.id');
    mandateCall('d', 'POST', 'mandate-invitations/accept', ['token' => mailedToken()])->assertOk();

    mandateCall('d', 'GET', "mandates/{$id}/sales/{$this->sale->id}/context")->assertOk()->assertJsonPath('data.access.scopes', ['dossier', 'documents', 'financial']);
    mandateCall('d', 'GET', "mandates/{$id}/documents")->assertOk()->assertJsonPath('data.0.id', $invoice->id);
    mandateCall('d', 'GET', "mandates/{$id}/documents/{$invoice->id}/download")->assertOk();
});

it('shows amounts and financial documents only with documents and the explicit financial right (E21)', function () {
    $invoice = financialDocument($this->sale);
    $conversation = mandateConversation($this->sale);
    PatientMessage::query()->where('activity_id', $conversation->id)->update(['attachment_activity_id' => $invoice->activity_id]);

    $full = activeMandate(['permissions' => ['dossier', 'documents', 'messages', 'financial']]);
    mandateCall('d', 'GET', "mandates/{$full->id}/sales/{$this->sale->id}")->assertOk()->assertJsonStructure(['data' => ['payment_status', 'outstanding_amount']])
        ->assertJsonPath('data.counts.documents', 1);
    mandateCall('d', 'GET', "mandates/{$full->id}/documents")->assertOk()->assertJsonPath('data.0.id', $invoice->id);
    mandateCall('d', 'GET', "mandates/{$full->id}/messages")->assertOk()->assertJsonPath('data.0.attachments.0.id', $invoice->id);
    mandateCall('d', 'GET', "mandates/{$full->id}/documents/{$invoice->id}/download")->assertOk();
    expect(delegateDownloads())->toHaveCount(1);

    // Financial without documents: the amounts, never the financial documents.
    $noDocuments = activeMandate(['permissions' => ['dossier', 'messages', 'financial'], 'recipient_email' => 'ander@example.com']);
    mandateCall('d', 'GET', "mandates/{$noDocuments->id}/sales/{$this->sale->id}")->assertOk()
        ->assertJsonStructure(['data' => ['payment_status']])->assertJsonPath('data.counts.documents', null);
    mandateCall('d', 'GET', "mandates/{$noDocuments->id}/messages")->assertOk()->assertJsonPath('data.0.attachments', []);
    mandateCall('d', 'GET', "mandates/{$noDocuments->id}/documents/{$invoice->id}/download")->assertForbidden();
});

it('gives the delegate no new write or payment route (E22)', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'api.patient.me.mandate-access.'));

    expect($routes->filter(fn ($route) => $route->methods()[0] !== 'GET')->map(fn ($route) => $route->getName())->values()->all())->toBe([
        'api.patient.me.mandate-access.documents.store',
        'api.patient.me.mandate-access.conversations.store',
        'api.patient.me.mandate-access.messages.store',
        'api.patient.me.mandate-access.info-cards.read',
    ])->and($routes->filter(fn ($route) => str_contains($route->uri(), 'pay'))->all())->toBe([]);
});

it('lets only the patient who gave it switch the financial right, logged with old and new rights (E23)', function () {
    $this->sale->update(['department_id' => Department::findPrivateScanId()]);
    $mandate = activeMandate(['permissions' => ['dossier', 'documents']]);
    $detail = "mandates/{$mandate->id}/sales/{$this->sale->id}";

    mandateCall('d', 'PATCH', "mandates/{$mandate->id}", ['financial' => true])->assertNotFound();
    mandateCall('x', 'PATCH', "mandates/{$mandate->id}", ['financial' => true])->assertNotFound();
    $this->patchJson("/api/patient/me/mandates/{$mandate->id}", ['financial' => true], ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();
    mandateCall('p', 'PATCH', "mandates/{$mandate->id}", [])->assertUnprocessable()->assertJsonValidationErrors('financial');
    expect($mandate->fresh()->permissions)->toBe(['dossier', 'documents']);

    mandateCall('p', 'PATCH', "mandates/{$mandate->id}", ['financial' => true])->assertOk()->assertJsonPath('data.permissions', ['dossier', 'documents', 'financial']);
    mandateCall('p', 'PATCH', "mandates/{$mandate->id}", ['financial' => true])->assertOk();
    mandateCall('d', 'GET', $detail)->assertJsonStructure(['data' => ['payment_status']]);

    mandateCall('p', 'PATCH', "mandates/{$mandate->id}", ['financial' => false])->assertOk()->assertJsonPath('data.permissions', ['dossier', 'documents']);
    mandateCall('d', 'GET', $detail)->assertJsonMissingPath('data.payment_status');

    $changes = Activity::query()->where('additional->event', 'mandate_changed')->orderBy('id')->get();
    expect($changes)->toHaveCount(2)
        ->and($changes[0]->additional)->toMatchArray(['permissions' => ['dossier', 'documents', 'financial'], 'previous_permissions' => ['dossier', 'documents'], 'mandate_id' => $mandate->id])
        ->and($changes[0]->additional['actor'])->toBe(['type' => 'patient', 'person_id' => $this->patient->id, 'name' => (string) $this->patient->name])
        ->and($changes[1]->additional['previous_permissions'])->toBe(['dossier', 'documents', 'financial']);

    // Only for a pending or active mandate that includes the dossier.
    $pending = PatientMandate::factory()->create(['person_id' => $this->patient->id, 'sales_lead_id' => $this->sale->id, 'permissions' => ['dossier']]);
    mandateCall('p', 'PATCH', "mandates/{$pending->id}", ['financial' => true])->assertOk();
    $documentsOnly = activeMandate(['permissions' => ['documents'], 'recipient_email' => 'ander@example.com']);
    mandateCall('p', 'PATCH', "mandates/{$documentsOnly->id}", ['financial' => true])->assertUnprocessable()->assertJsonValidationErrors('financial');
    mandateCall('p', 'POST', "mandates/{$mandate->id}/revoke")->assertOk();
    mandateCall('p', 'PATCH', "mandates/{$mandate->id}", ['financial' => true])->assertConflict();
});

it('ends every mandate of the patient for good when the portal account is revoked by staff (F25, F26)', function () {
    $active = activeMandate();
    mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['email' => 'x@example.com']))->assertCreated();
    $token = mailedToken();
    $this->actingAs($admin = getDefaultAdmin(), 'user');

    expect(app(DeletePortalAccountAction::class)->execute($this->patient->fresh(), PortalRevocationReason::Other, deactivatePerson: false)['success'])->toBeTrue();

    $statuses = PatientMandate::query()->orderBy('id')->get()->map(fn (PatientMandate $mandate) => $mandate->status()->value)->all();
    expect($statuses)->toBe(['revoked', 'cancelled']);
    mandateCall('d', 'GET', "mandates/{$active->id}/sales/{$this->sale->id}/context")->assertNotFound();
    mandateCall('x', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertNotFound();
    expect(Activity::query()->where('title', 'like', '%(portaalaccount ingetrokken)')->get()->pluck('additional.actor')->unique()->values()->all())
        ->toBe([['type' => 'staff', 'user_id' => $admin->id, 'name' => $admin->name]]);

    // A new account for the same person brings nothing back.
    $this->patient->forceFill(['keycloak_user_id' => 'kc-p', 'is_active' => true])->saveQuietly();
    mandateCall('d', 'GET', "mandates/{$active->id}/sales/{$this->sale->id}/context")->assertNotFound();
    mandateCall('x', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertNotFound();
    expect(PatientMandate::query()->orderBy('id')->get()->map(fn (PatientMandate $mandate) => $mandate->status()->value)->all())->toBe($statuses);
});

it('ends the mandates when the person is deactivated, with the system as actor (F25)', function () {
    $active = activeMandate();
    $this->patient->forceFill(['is_active' => true])->saveQuietly();

    $this->patient->update(['is_active' => false]);

    expect($active->fresh()->status()->value)->toBe('revoked')
        ->and(Activity::query()->where('title', 'like', '%(portaalaccount ingetrokken)')->sole()->additional['actor'])->toBe(['type' => 'system', 'name' => 'Systeem']);
    $this->patient->forceFill(['keycloak_user_id' => 'kc-p', 'is_active' => true])->saveQuietly();
    mandateCall('d', 'GET', "mandates/{$active->id}/sales/{$this->sale->id}/context")->assertNotFound();
});

it('logs every change with the actor, mandate, sale and rights, never the token, purpose, address or link (G27, G29)', function () {
    $id = mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->json('data.id');
    $token = mailedToken();
    mandateCall('p', 'POST', "mandates/invitations/{$id}/resend")->assertOk();
    $token = mailedToken();
    mandateCall('nieuw-1', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertOk();
    mandateCall('p', 'PATCH', "mandates/{$id}", ['financial' => true])->assertOk();
    mandateCall('nieuw-1', 'POST', "mandates/{$id}/revoke")->assertOk();
    $declined = mandateCall('p', 'POST', 'mandates/invitations', invitePayload())->json('data.id');
    mandateCall('d', 'POST', 'mandate-invitations/decline', ['token' => mailedToken()])->assertNoContent();
    $cancelled = mandateCall('p', 'POST', 'mandates/invitations', invitePayload(['email' => 'x@example.com']))->json('data.id');
    mandateCall('p', 'POST', "mandates/invitations/{$cancelled}/cancel")->assertOk();

    $rows = Activity::query()->where('type', ActivityType::SYSTEM->value)->where('person_id', $this->patient->id)->where('title', 'like', 'Machtiging %')->orderBy('id')->get();
    expect($rows->map(fn (Activity $row) => [$row->additional['event'], $row->additional['outcome'], $row->additional['actor']['type']])->all())->toBe([
        ['invitation', 'sent', 'patient'], ['invitation', 'resent', 'patient'], ['mandate_granted', 'success', 'delegate'],
        ['mandate_changed', 'success', 'patient'], ['mandate_revoked', 'success', 'delegate'],
        ['invitation', 'sent', 'patient'], ['invitation', 'declined', 'delegate'], ['invitation', 'sent', 'patient'], ['invitation', 'cancelled', 'patient'],
    ]);
    foreach ($rows as $row) {
        expect($row->additional)->toHaveKeys(['mandate_id', 'sales_lead_id', 'permissions', 'recipient_name'])
            ->and($row->additional['actor']['person_id'])->not->toBeNull()
            ->and($row->additional['sales_lead_id'])->toBe($this->sale->id);
    }
    $everything = json_encode(Activity::query()->get(['title', 'additional'])->toArray());
    expect($everything)->not->toContain('Meekijken na de operatie')->not->toContain('@example.com')->not->toContain($token)
        ->not->toContain('fictieve-activatiecode');

    // G29: still readable after the mandate is gone.
    PatientMandate::query()->whereKey($id)->delete();
    expect($rows->first()->fresh()->additional)->toMatchArray(['recipient_name' => 'Nieuwe Gemachtigde', 'permissions' => ['dossier', 'documents'], 'mandate_id' => $id]);
});

it('keeps token, activation link, address and purpose out of the application log and the api log (G28)', function () {
    config(['api-http-log.enabled' => true]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context], JSON_UNESCAPED_SLASHES);
    });

    $id = mandateCall('p', 'POST', 'mandates/invitations', newAccountPayload())->assertCreated()->json('data.id');
    $token = mailedToken();
    mandateCall('nieuw-1', 'POST', 'mandate-invitations/show', ['token' => $token])->assertOk();
    mandateCall('nieuw-1', 'POST', 'mandate-invitations/accept', ['token' => $token])->assertOk();
    mandateCall('p', 'PATCH', "mandates/{$id}", ['financial' => true])->assertOk();

    $all = implode("\n", $logged);
    expect(collect($logged)->filter(fn (string $line) => str_contains($line, 'api_http'))->count())->toBeGreaterThanOrEqual(4)
        ->and($all)->not->toContain($token)->not->toContain('fictieve-activatiecode')->not->toContain('nieuw@example.com')
        ->not->toContain('NIEUW@example.com')->not->toContain('Meekijken na de operatie');
});
