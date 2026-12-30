<?php

use App\Enums\RoleCode;
use App\Mail\TwoFactorCodeMail;
use App\Models\PatientMandate;
use App\Models\PatientMessageCategory;
use App\Models\PatientShare;
use App\Services\PatientPortal\SyntheticPatientPortalDataset;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket #792: release acceptance of the patient-portal API on the synthetic dataset (`patient-portal:synthetic-dataset`),
 * with real services and the full middleware stack (no withoutMiddleware); only Keycloak (Socialite) and mail are faked.
 *
 * - criterion 3: the Must-flows end to end on patient/me with a Bearer token, also for a delegate and a share recipient;
 * - criterion 4: the contract per Must-endpoint (tests/fixtures/patient-portal-api/contract.json): a field gone is red;
 * - criterion 5: negative object authorization (other patient, API key on me, CRM user without person, delegate outside
 *   scope/sale and after revoke/expiry, share after revoke/end);
 * - criterion 6: mandate_access and share_access are recorded, the patient's own access is not;
 * - criterion 7: the documented error model, and a non-numeric id is 404, never 500.
 *
 * "Now" is Monday 2027-01-04 10:00 Europe/Amsterdam. APP_DEBUG is off, as on acceptance and production: the error model
 * (criterion 7) must hold there, not only with the debug rendering.
 */

beforeEach(function () {
    config(['app.debug' => false]);
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key'], 'services.portal.patient.web_url' => 'https://portaal.example.test']);
    Storage::fake('local');
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00:00', 'UTC'));

    $this->set = app(SyntheticPatientPortalDataset::class)->build();
    $this->saleA = (string) $this->set['sale_a']->id;
    $this->saleB = (string) $this->set['sale_b']->id;
    $this->appointment = (string) $this->set['booking']->id;
    $this->report = $this->set['report']->id;
    $this->mandate = $this->set['mandate']->id;

    // Bearer "a" is patient A, "b" patient B (delegate of A), "crm" a CRM user without person record.
    $subjects = ['a' => SyntheticPatientPortalDataset::PATIENT_A, 'b' => SyntheticPatientPortalDataset::PATIENT_B, 'crm' => 'synthetic-792-crm-user'];
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) use ($subjects) {
        $subject = $subjects[$token] ?? throw new RuntimeException('Invalid token');
        $user = new SocialiteUser;
        $user->setRaw(['sub' => $subject, 'email_verified' => true]);

        return $user->map(['id' => $subject, 'email' => "{$token}.synthetisch@example.com"]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
});

function asPatient(string $as, string $method, string $path, array $data = []): TestResponse
{
    return test()->json($method, "/api/patient/me/{$path}", $data, ['Authorization' => "Bearer {$as}"]);
}

function asDelegate(string $path, array $data = [], string $method = 'GET'): TestResponse
{
    return asPatient('b', $method, 'mandates/'.test()->mandate.'/'.$path, $data);
}

function asShareRecipient(string $path, array $data): TestResponse
{
    return test()->postJson("/api/share-links/{$path}", $data, ['X-API-KEY' => 'test-api-key']);
}

/**
 * Link token of the synthetic share, one-time code from the (faked) mail, then the access token.
 */
function openSyntheticShare(): string
{
    $token = test()->set['share_token'];
    asShareRecipient('code', ['token' => $token])->assertStatus(202);
    $mail = Mail::sent(TwoFactorCodeMail::class)->last();
    preg_match('/>(\d{6})</', $mail->renderedHtml, $match);

    return asShareRecipient('verify', ['token' => $token, 'code' => $match[1]])->assertOk()->json('data.access_token');
}

/**
 * @return array<int, string>
 */
function restrictedAudits(string $audit): array
{
    return Activity::query()->where('additional->audit', $audit)->orderBy('id')->get()
        ->map(fn (Activity $activity) => $activity->additional['event'].':'.$activity->additional['outcome'])
        ->all();
}

function crmUserWithoutPerson(): User
{
    return User::withoutEvents(fn () => User::factory()->create([
        'keycloak_user_id' => 'synthetic-792-crm-user',
        'role_id'          => Role::query()->where('code', RoleCode::ARTS->value)->value('id') ?? Role::factory()->create(['code' => RoleCode::ARTS->value])->id,
        'status'           => 1,
        'password'         => Hash::make('Fictief-wachtwoord1!'),
    ]));
}

/**
 * Dotted field paths of a JSON response, list indexes as `*`: the shape the supplier's client reads.
 *
 * @return list<string>
 */
function contractFields(array $json): array
{
    return collect(Arr::dot($json))->keys()
        ->map(fn (string $key) => preg_replace('/(^|\.)\d+(?=\.|$)/', '$1*', $key))
        ->unique()->sort()->values()->all();
}

// ─── Criterion 3: Must-flows end to end on patient/me ───────────────────────────────────────────────────────────────

it('lets patient A follow the own sale, appointment and report end to end on patient/me', function () {
    asPatient('a', 'GET', 'sales')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->saleA);
    asPatient('a', 'GET', "sales/{$this->saleA}")->assertOk()->assertJsonPath('data.id', $this->saleA);
    asPatient('a', 'GET', "sales/{$this->saleA}/context")->assertOk()->assertJsonPath('data.access.relation', 'self');
    asPatient('a', 'GET', "sales/{$this->saleA}/timeline")->assertOk();

    $start = $this->set['booking']->from->toIso8601String();
    asPatient('a', 'GET', "appointments?sale_id={$this->saleA}")->assertOk()
        ->assertJsonPath('data.0.id', $this->appointment)
        ->assertJsonPath('data.0.start_at', $start);

    // The detail carries everything the client needs for the appointment and its iCalendar (APPT-002/003).
    $detail = fn (string $id) => asPatient('a', 'GET', "appointments/{$id}")->assertOk()
        ->assertJsonPath('data.id', $this->appointment)
        ->assertJsonPath('data.start_at', $start)
        ->assertJsonPath('data.end_at', $this->set['booking']->to->toIso8601String())
        ->assertJsonPath('data.type.label', 'MRI scan')
        ->assertJsonPath('data.clinic.label', 'Synthetische kliniek (fictief)')
        ->assertJsonPath('data.clinic.address', fn (?string $address) => str_contains((string) $address, 'Synthetische Laan'))
        ->assertJsonPath('data.registration_note', 'Meld u bij de balie van Radiologie (fictief).')
        ->assertJsonPath('data.items.0.label', 'MRI-scan (fictief) — Anna Synthetisch')
        ->assertJsonPath('data.sale.label', 'Synthetisch dossier A (fictief) (Anna Synthetisch)');
    $detail($this->appointment);
    $detail('order-'.$this->set['appointment']->id);

    asPatient('a', 'GET', "documents?sale_id={$this->saleA}")->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->report)
        ->assertJsonPath('data.0.is_read', false);
    asPatient('a', 'POST', "documents/{$this->report}/read")->assertNoContent();
    asPatient('a', 'POST', "documents/{$this->report}/read")->assertNoContent();
    asPatient('a', 'GET', "documents?sale_id={$this->saleA}")->assertJsonPath('data.0.is_read', true);
    expect(asPatient('a', 'GET', "documents/{$this->report}/download")->assertOk()->streamedContent())->toContain('Fictief verslag');

    asPatient('a', 'GET', 'dashboard')->assertOk()->assertJsonPath('data.sales.0.id', $this->saleA);
    foreach (['details', 'forms', 'actions', 'notifications', 'preferences', 'document-types', 'access', 'mandates?direction=outgoing'] as $path) {
        asPatient('a', 'GET', $path)->assertOk();
    }
});

it('lets patient A start a conversation about the own sale and read it back', function () {
    $category = PatientMessageCategory::query()->where('is_active', true)->value('id') ?? PatientMessageCategory::factory()->create()->id;

    $conversation = asPatient('a', 'POST', 'conversations', [
        'subject'  => 'Vraag over de voorbereiding (fictief)',
        'category' => $category,
        'sale_id'  => $this->saleA,
        'body'     => 'Moet ik nuchter komen? (fictief)',
    ])->assertCreated()->assertJsonPath('data.sale.id', $this->saleA)->json('data.id');

    asPatient('a', 'GET', 'conversations')->assertOk()->assertJsonPath('data.0.id', $conversation);
    asPatient('a', 'GET', 'messages')->assertOk()->assertJsonPath('data.0.body', 'Moet ik nuchter komen? (fictief)');
    asPatient('b', 'GET', 'conversations')->assertOk()->assertJsonCount(0, 'data');
});

it('lets delegate B open the sale of A within the mandate, and nothing of A outside it', function () {
    asPatient('b', 'GET', 'mandates?direction=incoming')->assertOk()->assertJsonPath('data.0.id', $this->mandate);
    asDelegate("sales/{$this->saleA}/context")->assertOk()->assertJsonPath('data.access.relation', 'delegate');
    asDelegate("sales/{$this->saleA}")->assertOk()->assertJsonPath('data.id', $this->saleA);
    asDelegate('appointments')->assertOk()->assertJsonPath('data.0.id', $this->appointment);
    asDelegate('documents')->assertOk()->assertJsonPath('data.0.id', $this->report);
    asDelegate("documents/{$this->report}/download")->assertOk();

    // On the own routes B sees only the own sale.
    asPatient('b', 'GET', 'sales')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->saleB);
});

it('lets the share recipient open and download the shared report with link token and one-time code', function () {
    $access = openSyntheticShare();

    asShareRecipient('documents', ['access_token' => $access])->assertOk()->assertJsonPath('data.0.id', $this->report);
    expect(asShareRecipient("documents/{$this->report}/download", ['access_token' => $access])->assertOk()->streamedContent())
        ->toContain('Fictief verslag');
});

// ─── Criterion 4: contract per Must-endpoint ──────────────────────────────────────────────────────────────────────────

it('still sends every field of the contract on each Must-endpoint', function () {
    $category = PatientMessageCategory::query()->where('is_active', true)->value('id') ?? PatientMessageCategory::factory()->create()->id;
    asPatient('a', 'POST', 'conversations', ['subject' => 'Vraag (fictief)', 'category' => $category, 'sale_id' => $this->saleA, 'body' => 'Bericht (fictief)'])->assertCreated();
    $access = openSyntheticShare();

    $contract = json_decode(file_get_contents(base_path('tests/fixtures/patient-portal-api/contract.json')), true);
    $placeholders = ['{saleA}' => $this->saleA, '{appointment}' => $this->appointment, '{report}' => $this->report, '{mandate}' => $this->mandate];

    foreach ($contract['endpoints'] as $endpoint => $fields) {
        [$method, $path] = explode(' ', strtr($endpoint, $placeholders), 2);
        $response = match (true) {
            str_starts_with($path, 'share-links/') => asShareRecipient(Str::after($path, 'share-links/'), ['access_token' => $access]),
            str_starts_with($path, 'delegate/')    => asDelegate(Str::after($path, 'delegate/'), [], $method),
            default                                => asPatient('a', $method, $path),
        };
        $response->assertSuccessful();

        $missing = array_values(array_diff($fields, contractFields($response->json())));
        expect($missing)->toBe([], "{$endpoint} no longer sends these contract fields: ".implode(', ', $missing));
    }
});

// ─── Criterion 5: negative object authorization ──────────────────────────────────────────────────────────────────────

it('answers 404 for a sale, appointment or document of another patient, also on patient/{id}', function () {
    foreach (["sales/{$this->saleB}", "sales/{$this->saleB}/context", "sales/{$this->saleB}/timeline"] as $path) {
        asPatient('a', 'GET', $path)->assertNotFound();
    }
    asPatient('b', 'GET', "appointments/{$this->appointment}")->assertNotFound();
    asPatient('b', 'GET', "documents/{$this->report}/download")->assertNotFound();
    asPatient('b', 'POST', "documents/{$this->report}/read")->assertNotFound();
    asPatient('b', 'GET', "documents?sale_id={$this->saleA}")->assertJsonCount(0, 'data');

    // The Bearer of A on the {id} route of B: refused before anything is looked up.
    $this->getJson('/api/patient/'.SyntheticPatientPortalDataset::PATIENT_B.'/sales', ['Authorization' => 'Bearer a'])->assertForbidden();
});

it('refuses an API key on patient/me with 401, and a CRM user without person record with 403', function () {
    $this->getJson('/api/patient/me/sales', ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();
    $this->getJson('/api/patient/me/sales')->assertUnauthorized();
    $this->getJson('/api/patient/me/sales', ['Authorization' => 'Bearer ongeldig'])->assertUnauthorized();

    crmUserWithoutPerson();
    asPatient('crm', 'GET', 'sales')->assertForbidden();
    asPatient('crm', 'GET', "documents/{$this->report}/download")->assertForbidden();
});

it('refuses delegate B outside the scope, outside the sale and for a mandate of someone else', function () {
    asDelegate('conversations')->assertForbidden();
    asDelegate('messages', ['body' => 'fictief'], 'POST')->assertForbidden();
    asDelegate("sales/{$this->saleB}/context")->assertNotFound();
    asPatient('a', 'GET', "mandates/{$this->mandate}/sales/{$this->saleA}/context")->assertNotFound();
});

it('refuses delegate B after the mandate is revoked or has ended', function (string $end) {
    $end === 'revoked'
        ? asPatient('a', 'POST', "mandates/{$this->mandate}/revoke")->assertOk()
        : PatientMandate::query()->whereKey($this->mandate)->update(['valid_until' => CarbonImmutable::now('UTC')->subMinute()]);

    asDelegate("sales/{$this->saleA}/context")->assertNotFound();
    asDelegate('documents')->assertNotFound();
    asDelegate("documents/{$this->report}/download")->assertNotFound();
})->with(['revoked', 'expired']);

it('refuses the share recipient after the share is revoked or has ended', function (string $end) {
    $access = openSyntheticShare();

    $end === 'revoked'
        ? asPatient('a', 'POST', 'shares/'.$this->set['share']->id.'/revoke')->assertOk()
        : $this->travelTo(PatientShare::query()->find($this->set['share']->id)->valid_until->addSecond());

    asShareRecipient('documents', ['access_token' => $access])->assertNotFound();
    asShareRecipient("documents/{$this->report}/download", ['access_token' => $access])->assertNotFound();
    asShareRecipient('code', ['token' => $this->set['share_token']])->assertStatus(202);
    asShareRecipient('verify', ['token' => $this->set['share_token'], 'code' => '123456'])->assertNotFound();
})->with(['revoked', 'expired']);

// ─── Criterion 6: audit of delegate and share access, not of own access ────────────────────────────────────────────

it('records delegate and share access as restricted audit, and the patient own access not', function () {
    asPatient('a', 'GET', "sales/{$this->saleA}/context")->assertOk();
    asPatient('a', 'GET', "documents/{$this->report}/download")->assertOk();
    expect(restrictedAudits(Activity::AUDIT_MANDATE_ACCESS))->toBe([])
        ->and(restrictedAudits(Activity::AUDIT_SHARE_ACCESS))->toBe([]);

    asDelegate('documents')->assertOk();
    asDelegate("documents/{$this->report}/download")->assertOk();
    asDelegate('conversations')->assertForbidden();
    expect(restrictedAudits(Activity::AUDIT_MANDATE_ACCESS))->toBe(['viewed:success', 'downloaded:success', 'viewed:denied']);

    $access = openSyntheticShare();
    asShareRecipient("documents/{$this->report}/download", ['access_token' => $access])->assertOk();
    expect(restrictedAudits(Activity::AUDIT_SHARE_ACCESS))->toContain('downloaded:success');
});

// ─── Criterion 7: error model; a non-numeric id is 404, never 500 ──────────────────────────────────────────────────

it('answers 404 (not 500) for a non-numeric document or notification id', function (string $method, string $path) {
    asPatient('a', $method, $path)->assertNotFound()->assertJsonPath('message', fn ($message) => is_string($message));
    $this->json($method, '/api/patient/'.SyntheticPatientPortalDataset::PATIENT_A.'/'.$path, [], ['X-API-KEY' => 'test-api-key'])->assertNotFound();
})->with([
    ['GET', 'documents/abc/download'],
    ['POST', 'documents/abc/read'],
    ['GET', 'documents/1e3/download'],
    ['POST', 'notifications/abc/read'],
]);

it('answers 404 for a non-numeric document id on the delegate download route', function () {
    asDelegate('documents/abc/download')->assertNotFound();
});

it('answers with the documented error bodies for 401, 403, 404, 422 and 429', function () {
    $this->getJson('/api/patient/me/sales', ['X-API-KEY' => 'test-api-key'])->assertUnauthorized()->assertJsonStructure(['error', 'message']);
    $this->getJson('/api/patient/me/sales', ['Authorization' => 'Bearer ongeldig'])->assertUnauthorized()->assertJsonStructure(['error', 'message']);
    asDelegate('conversations')->assertForbidden()->assertJsonStructure(['message']);
    asPatient('a', 'GET', "sales/{$this->saleB}")->assertNotFound()->assertJsonStructure(['message']);
    asPatient('a', 'POST', 'conversations', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['subject', 'category', 'body']]);

    foreach (range(1, 120) as $i) {
        asPatient('a', 'GET', 'message-categories');
    }
    asPatient('a', 'GET', 'message-categories')->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonStructure(['message']);
});
