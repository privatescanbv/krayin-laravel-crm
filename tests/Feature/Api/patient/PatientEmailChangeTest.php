<?php

use App\Enums\ActivityType;
use App\Enums\PatientEmailChangeStatus;
use App\Enums\PipelineStage;
use App\Enums\RoleCode;
use App\Http\Controllers\Api\PatientNawController;
use App\Mail\PatientEmailChangeConfirmationMail;
use App\Mail\PatientEmailChangedNoticeMail;
use App\Models\PatientEmailChangeRequest;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 30: changing the login address of the portal account via a verified request. Full middleware
 * stack; Keycloak is an in-memory fake behind Http::fake (no stray requests), Socialite mocked; fictitious data.
 * P is the patient (kc-p, logs in with p@example.com), X another patient, "bezet@example.com" belongs to another account.
 */

const EC_PASSWORD = 'Fictief-Wachtwoord1!';

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config([
        'api.keys'                              => ['test-api-key'],
        'services.keycloak.client_id'           => 'crm-app',
        'services.keycloak.admin_password'      => 'fictief-admin',
        'services.keycloak.realm'               => 'patients',
        'services.keycloak.base_url_internal'   => 'http://keycloak.test',
        'services.portal.patient.secret'        => 'fictief-client-secret',
        'services.portal.patient.web_url'       => 'https://portaal.example.test',
    ]);
    Mail::fake();

    $this->keycloak = $keycloak = (object) [
        'reachable' => true,
        // Status per operation to simulate an error: search, put, logout, lookup.
        'fail'      => [],
        'users'     => [
            'kc-p'     => ['username' => 'p@example.com', 'email' => 'p@example.com'],
            'kc-x'     => ['username' => 'x@example.com', 'email' => 'x@example.com'],
            'kc-d'     => ['username' => 'd@example.com', 'email' => 'd@example.com'],
            'kc-bezet' => ['username' => 'bezet@example.com', 'email' => 'bezet@example.com'],
        ],
        'sessions'  => ['kc-p' => ['refresh-van-voor-de-wijziging']],
        'puts'      => [],
        'logouts'   => [],
    ];

    Http::preventStrayRequests();
    Http::fake(fn (HttpRequest $request) => ecFakeKeycloak($keycloak, $request));

    // The account address in the userinfo is what Keycloak has now, as with a real token after logging in again.
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) use ($keycloak) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => $keycloak->users["kc-{$token}"]['email'] ?? null]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $person = fn (string $key, array $emails) => Person::factory()->create([
        'keycloak_user_id' => "kc-{$key}",
        'date_of_birth'    => '1980-01-01',
        'emails'           => $emails,
    ]);
    $this->patient = $person('p', [
        ['value' => 'p@example.com', 'label' => 'eigen', 'is_default' => true],
        ['value' => 'werk@example.com', 'label' => 'anders', 'is_default' => false],
    ]);
    $this->other = $person('x', [['value' => 'x@example.com', 'label' => 'eigen', 'is_default' => true]]);
    $this->delegate = $person('d', [['value' => 'd@example.com', 'label' => 'eigen', 'is_default' => true]]);
});

/**
 * Keycloak admin API, token and logout endpoints as far as this flow uses them.
 */
function ecFakeKeycloak(object $kc, HttpRequest $request)
{
    if (! $kc->reachable) {
        return Http::failedConnection();
    }

    $path = parse_url($request->url(), PHP_URL_PATH) ?? '';
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
    $findBy = function (string $field, string $value) use ($kc): array {
        return array_keys(array_filter($kc->users, fn (array $user) => strtolower($user[$field]) === strtolower($value)));
    };

    if ($path === '/realms/master/protocol/openid-connect/token') {
        return Http::response(['access_token' => 'fictief-admin-token']);
    }

    if ($path === '/realms/patients/protocol/openid-connect/token') {
        if ($request['grant_type'] === 'refresh_token') {
            $valid = collect($kc->sessions)->flatten()->contains($request['refresh_token']);

            return $valid ? Http::response(['access_token' => 'a']) : Http::response(['error' => 'invalid_grant'], 400);
        }

        $id = $findBy('username', (string) $request['username'])[0] ?? null;

        if ($id === null || $request['password'] !== EC_PASSWORD) {
            return Http::response(['error' => 'invalid_grant'], 401);
        }

        $kc->sessions[$id][] = $refresh = 'refresh-'.count($kc->sessions[$id] ?? []);

        return Http::response(['access_token' => 'a', 'refresh_token' => $refresh]);
    }

    if ($path === '/realms/patients/protocol/openid-connect/logout') {
        return Http::response(null, 204);
    }

    if ($path === '/admin/realms/patients/users') {
        if (isset($kc->fail['search'])) {
            return Http::response(null, $kc->fail['search']);
        }

        $field = isset($query['email']) ? 'email' : 'username';

        return Http::response(array_map(fn ($id) => ['id' => $id] + $kc->users[$id], $findBy($field, (string) $query[$field])));
    }

    if (preg_match('#^/admin/realms/patients/users/([^/]+)/logout$#', $path, $m)) {
        if (isset($kc->fail['logout'])) {
            return Http::response(null, $kc->fail['logout']);
        }

        $kc->sessions[$m[1]] = [];
        $kc->logouts[] = $m[1];

        return Http::response(null, 204);
    }

    if (preg_match('#^/admin/realms/patients/users/([^/]+)$#', $path, $m)) {
        $id = $m[1];

        if (! isset($kc->users[$id])) {
            return Http::response(null, 404);
        }

        if ($request->method() === 'GET') {
            return isset($kc->fail['lookup']) ? Http::response(null, $kc->fail['lookup']) : Http::response(['id' => $id] + $kc->users[$id]);
        }

        $kc->puts[] = $request->data();

        if (isset($kc->fail['put'])) {
            $status = is_array($kc->fail['put']) ? array_shift($kc->fail['put']) : $kc->fail['put'];

            if ($status !== null && $status !== 204) {
                return Http::response(['errorMessage' => 'fictief'], $status);
            }
        }

        foreach (['username', 'email'] as $field) {
            if (isset($request[$field]) && array_diff($findBy($field, $request[$field]), [$id]) !== []) {
                return Http::response(['errorMessage' => 'User exists with same '.$field], 409);
            }
        }

        $kc->users[$id] = array_merge($kc->users[$id], array_intersect_key($request->data(), array_flip(['username', 'email'])));

        return Http::response(null, 204);
    }

    return Http::response(['unexpected' => $path], 500);
}

function ecCall(string $as, string $method, string $path, array $data = []): TestResponse
{
    return test()->json($method, "/api/patient/me/{$path}", $data, ['Authorization' => "Bearer {$as}"]);
}

function ecStart(string $newEmail = 'nieuw@example.com', string $password = EC_PASSWORD, string $as = 'p'): TestResponse
{
    return ecCall($as, 'POST', 'email-change-requests', ['new_email' => $newEmail, 'current_password' => $password]);
}

/**
 * The token from the last confirmation mail.
 */
function ecMailedToken(): string
{
    preg_match('/token=([A-Za-z0-9]+)/', Mail::sent(PatientEmailChangeConfirmationMail::class)->last()->renderedHtml, $match);

    return $match[1];
}

function ecVerify(string $token, string $as = 'p'): TestResponse
{
    return ecCall($as, 'POST', 'email-change-requests/verify', ['token' => $token]);
}

/**
 * Titles of the login-address lines in the logbook of the patient.
 *
 * @return list<string>
 */
function ecLog(): array
{
    return Activity::query()->where('type', ActivityType::SYSTEM->value)->where('person_id', test()->patient->id)
        ->where('title', 'like', 'Loginadres patiëntportaal%')->orderBy('id')->pluck('title')->all();
}

/**
 * @return list<string>
 */
function ecEmails(): array
{
    return array_column(test()->patient->fresh()->emails, 'value');
}

// ── 1-4: start, old address stays, confirm ─────────────────────────────────────────────────────────────

it('starts a request: 202 pending with expires_at in UTC, one mail with a link to the new address, nothing changed yet', function () {
    $this->travelTo(now('UTC')->setDate(2026, 12, 30)->setTime(9, 0));

    ecStart('Nieuw@Example.com')
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.new_email', 'nieuw@example.com')
        ->assertJsonPath('data.expires_at', '2026-12-31T09:00:00Z');

    Mail::assertSent(PatientEmailChangeConfirmationMail::class, 1);
    Mail::assertSent(PatientEmailChangeConfirmationMail::class, fn ($mail) => $mail->hasTo('nieuw@example.com')
        && str_contains($mail->renderedHtml, 'https://portaal.example.test/e-mailadres-bevestigen?token='));

    expect($this->keycloak->users['kc-p']['username'])->toBe('p@example.com')
        ->and($this->keycloak->puts)->toBe([])
        ->and(ecEmails())->toBe(['p@example.com', 'werk@example.com'])
        // The password check closes the session it opened, and the start ends no sessions.
        ->and($this->keycloak->logouts)->toBe([])
        ->and(DB::table('patient_email_change_requests')->value('expires_at'))->toBe('2026-12-31 09:00:00')
        ->and(DB::table('patient_email_change_requests')->value('token_hash'))->toBe(hash('sha256', ecMailedToken()));

    ecCall('p', 'GET', 'details')->assertOk()->assertJsonPath('data.login_email', 'p@example.com');
});

it('refuses a wrong password with 422 on current_password, without a request or mail', function () {
    ecStart(password: 'fout-wachtwoord')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password' => 'Het huidige wachtwoord is onjuist.']);

    expect(PatientEmailChangeRequest::query()->count())->toBe(0);
    Mail::assertNothingSent();
    // Re-authentication through the existing Keycloak password grant on patient-app.
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/realms/patients/protocol/openid-connect/token')
        && $request['grant_type'] === 'password' && $request['username'] === 'p@example.com');
});

it('closes the Keycloak session the password check opened', function () {
    ecStart()->assertStatus(202);

    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/openid-connect/logout')
        && $request['refresh_token'] === 'refresh-1');
});

it('keeps the old address as login until verify: logging in with the new address fails, the old works', function () {
    ecStart()->assertStatus(202);

    $login = fn (string $username) => Http::asForm()->post('http://keycloak.test/realms/patients/protocol/openid-connect/token', [
        'grant_type' => 'password', 'client_id' => 'patient-app', 'username' => $username, 'password' => EC_PASSWORD,
    ])->successful();

    expect($this->keycloak->users['kc-p'])->toBe(['username' => 'p@example.com', 'email' => 'p@example.com'])
        ->and($login('nieuw@example.com'))->toBeFalse()
        ->and($login('p@example.com'))->toBeTrue()
        ->and(ecEmails())->not->toContain('nieuw@example.com');
    ecCall('p', 'GET', 'naw')->assertOk()->assertJsonPath('login_email', 'p@example.com');
});

it('changes the login on verify: Keycloak, Person.emails, login_email, sessions and a neutral notice to the old address', function () {
    ecStart()->assertStatus(202);

    ecVerify(ecMailedToken())
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    expect($this->keycloak->users['kc-p'])->toBe(['username' => 'nieuw@example.com', 'email' => 'nieuw@example.com'])
        ->and($this->keycloak->puts[0])->toMatchArray(['username' => 'nieuw@example.com', 'email' => 'nieuw@example.com', 'emailVerified' => true])
        ->and($this->patient->fresh()->emails)->toBe([
            ['value' => 'nieuw@example.com', 'label' => 'eigen', 'is_default' => true],
            ['value' => 'werk@example.com', 'label' => 'anders', 'is_default' => false],
        ]);

    ecCall('p', 'GET', 'details')->assertOk()->assertJsonPath('data.login_email', 'nieuw@example.com');

    Mail::assertSent(PatientEmailChangedNoticeMail::class, fn ($mail) => $mail->hasTo('p@example.com')
        && ! str_contains($mail->renderedHtml, 'nieuw@example.com') && ! str_contains($mail->renderedHtml, 'href='));
    Mail::assertNotSent(PatientEmailChangedNoticeMail::class, fn ($mail) => $mail->hasTo('nieuw@example.com'));
});

// ── 5, 6, 11: token rules ──────────────────────────────────────────────────────────────────────────────

it('answers 404 without change for a lapsed token, and the request is stored as expired', function () {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();

    $this->travel(24)->hours();
    $this->travel(1)->minutes();

    ecVerify($token)->assertNotFound();

    expect($this->keycloak->puts)->toBe([])
        ->and(PatientEmailChangeRequest::query()->sole()->status)->toBe(PatientEmailChangeStatus::Expired)
        ->and(ecLog())->toBe(['Loginadres patiëntportaal: wijziging gestart', 'Loginadres patiëntportaal: wijziging verlopen']);
});

it('uses the configured validity', function () {
    config(['patient_portal.email_change.token_valid_hours' => 2]);
    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    $this->travel(121)->minutes();

    ecVerify($token)->assertNotFound();
});

it('answers 404 on a replay after completion', function () {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    ecVerify($token)->assertOk();

    ecVerify($token)->assertNotFound();
    expect($this->keycloak->puts)->toHaveCount(1);
});

it('makes the previous link invalid when a new request is started', function () {
    ecStart('eerste@example.com')->assertStatus(202);
    $first = ecMailedToken();
    ecStart('tweede@example.com')->assertStatus(202);

    ecVerify($first)->assertNotFound();
    expect(PatientEmailChangeRequest::query()->orderBy('id')->first()->status)->toBe(PatientEmailChangeStatus::Superseded);

    ecVerify(ecMailedToken())->assertOk();
    expect($this->keycloak->users['kc-p']['username'])->toBe('tweede@example.com');
});

it('gives the token of patient A with the bearer of B a 404 without change at A', function () {
    ecStart()->assertStatus(202);

    $answer = ecVerify(ecMailedToken(), 'x')->assertNotFound();

    expect($this->keycloak->puts)->toBe([])
        ->and(PatientEmailChangeRequest::query()->sole()->status)->toBe(PatientEmailChangeStatus::Pending)
        ->and($answer->getContent())->toBe(ecVerify('onbekend-token')->getContent());
});

it('answers the same 404 for an unknown, cancelled, lapsed or used token', function () {
    $answers = [];
    $answers[] = ecVerify('onbekend-token')->assertNotFound()->getContent();

    $id = ecStart('een@example.com')->json('data.id');
    $cancelled = ecMailedToken();
    ecCall('p', 'POST', "email-change-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $answers[] = ecVerify($cancelled)->assertNotFound()->getContent();

    ecStart('twee@example.com');
    $lapsed = ecMailedToken();
    $this->travel(25)->hours();
    $answers[] = ecVerify($lapsed)->assertNotFound()->getContent();

    ecStart('drie@example.com');
    $used = ecMailedToken();
    ecVerify($used)->assertOk();
    $answers[] = ecVerify($used)->assertNotFound()->getContent();

    expect(array_unique($answers))->toHaveCount(1);
});

it('cancels an own open request (repeatable) and 404s on a request of someone else', function () {
    $id = ecStart()->json('data.id');

    ecCall('x', 'POST', "email-change-requests/{$id}/cancel")->assertNotFound();
    ecCall('p', 'POST', "email-change-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    ecCall('p', 'POST', "email-change-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    ecCall('p', 'POST', 'email-change-requests/abc/cancel')->assertNotFound();

    expect(ecLog())->toBe(['Loginadres patiëntportaal: wijziging gestart', 'Loginadres patiëntportaal: wijziging ingetrokken']);
});

it('refuses to cancel a completed request with 409', function () {
    $id = ecStart()->json('data.id');
    ecVerify(ecMailedToken())->assertOk();

    ecCall('p', 'POST', "email-change-requests/{$id}/cancel")->assertStatus(409);
});

it('shows the newest request with GET current, and 404 without one', function () {
    ecCall('p', 'GET', 'email-change-requests/current')->assertNotFound();

    ecStart()->assertStatus(202);
    ecCall('p', 'GET', 'email-change-requests/current')->assertOk()->assertJsonPath('data.status', 'pending')
        ->assertJsonMissingPath('data.token_hash');
    ecCall('x', 'GET', 'email-change-requests/current')->assertNotFound();
});

// ── 7: no account enumeration ──────────────────────────────────────────────────────────────────────────

it('answers byte for byte the same for an address of another account, but sends no mail', function (string $address, int $mails) {
    $this->travelTo(now('UTC')->setDate(2026, 12, 30)->setTime(9, 0));

    // Same new address in the answer for both cases, so only the account check differs.
    if ($address === 'bezet') {
        $this->keycloak->users['kc-bezet'] = ['username' => 'vrij-of-bezet@example.com', 'email' => 'vrij-of-bezet@example.com'];
    }

    $response = ecStart('vrij-of-bezet@example.com')->assertStatus(202);

    expect($response->getContent())->toBe('{"data":{"id":1,"new_email":"vrij-of-bezet@example.com","status":"pending","status_label":"Wacht op bevestiging","expires_at":"2026-12-31T09:00:00Z","created_at":"2026-12-30T09:00:00Z","completed_at":null,"cancelled_at":null}}');
    Mail::assertSent(PatientEmailChangeConfirmationMail::class, $mails);
})->with([
    'free address'                 => ['vrij', 1],
    'address of another account'   => ['bezet', 0],
]);

it('gives a general 422 on new_email when the address got another account before verify, without change', function () {
    ecStart()->assertStatus(202);
    $this->keycloak->users['kc-bezet'] = ['username' => 'nieuw@example.com', 'email' => 'nieuw@example.com'];

    $response = ecVerify(ecMailedToken())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['new_email' => 'Dit e-mailadres kan niet worden gebruikt. Kies een ander e-mailadres.']);

    expect($response->getContent())->not->toContain('kc-bezet')
        ->and($this->keycloak->puts)->toBe([])
        ->and(ecEmails())->toBe(['p@example.com', 'werk@example.com'])
        ->and(PatientEmailChangeRequest::query()->sole()->status)->toBe(PatientEmailChangeStatus::Pending);
});

it('gives the general 422 when Keycloak answers 409 on the change (race)', function () {
    ecStart()->assertStatus(202);
    $this->keycloak->fail['put'] = 409;

    ecVerify(ecMailedToken())->assertUnprocessable()->assertJsonValidationErrors('new_email');
    expect(ecEmails())->toBe(['p@example.com', 'werk@example.com']);
});

it('refuses the own login address and invalid addresses with 422', function (string $address) {
    ecStart($address)->assertUnprocessable()->assertJsonValidationErrors('new_email');
    Mail::assertNothingSent();
})->with(['own login address' => ['P@example.com'], 'no domain' => ['nieuw@'], 'two @' => ['a@b@example.com'], 'no tld' => ['nieuw@example']]);

// ── 8, 9: Keycloak outages and recovery ────────────────────────────────────────────────────────────────

it('answers 503 when Keycloak is unreachable at the start, without a request', function () {
    $this->keycloak->reachable = false;

    ecStart()->assertStatus(503)->assertExactJson(['message' => 'Het e-mailadres kan nu niet worden gewijzigd. Probeer het later opnieuw.']);
    expect(PatientEmailChangeRequest::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

it('never counts a failed account search as a free address', function () {
    $this->keycloak->fail['search'] = 500;

    ecStart()->assertStatus(503);
    expect(PatientEmailChangeRequest::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

it('answers 503 at verify during an outage without change, and the same token works after recovery', function (string $failure) {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();

    if ($failure === 'unreachable') {
        $this->keycloak->reachable = false;
    } else {
        $this->keycloak->fail[$failure] = 503;
    }

    ecVerify($token)->assertStatus(503);

    expect($this->keycloak->users['kc-p']['username'])->toBe('p@example.com')
        ->and(ecEmails())->toBe(['p@example.com', 'werk@example.com'])
        ->and(PatientEmailChangeRequest::query()->sole()->status)->toBe(PatientEmailChangeStatus::Pending);

    $this->keycloak->reachable = true;
    $this->keycloak->fail = [];
    // KeycloakService skips admin calls for 60 seconds after a connection failure.
    $this->travel(61)->seconds();

    ecVerify($token)->assertOk()->assertJsonPath('data.status', 'completed');
})->with(['unreachable', 'search', 'put', 'lookup']);

it('puts Keycloak back and keeps the request pending when ending the sessions fails', function () {
    ecStart()->assertStatus(202);
    $this->keycloak->fail['logout'] = 500;

    ecVerify(ecMailedToken())->assertStatus(503);

    expect($this->keycloak->users['kc-p'])->toBe(['username' => 'p@example.com', 'email' => 'p@example.com'])
        ->and(PatientEmailChangeRequest::query()->sole()->status)->toBe(PatientEmailChangeStatus::Pending);
});

it('puts Keycloak back when saving in the CRM fails, and the request stays pending', function () {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    Person::saving(function (Person $person) {
        if ($person->isDirty('emails')) {
            throw new RuntimeException('fictieve databasefout');
        }
    });

    ecVerify($token)->assertStatus(503);

    expect($this->keycloak->users['kc-p'])->toBe(['username' => 'p@example.com', 'email' => 'p@example.com'])
        ->and($this->keycloak->puts)->toHaveCount(2)
        ->and(ecEmails())->toBe(['p@example.com', 'werk@example.com'])
        ->and(PatientEmailChangeRequest::query()->sole()->status)->toBe(PatientEmailChangeStatus::Pending)
        // The rolled back change leaves no "bevestigd" line behind.
        ->and(ecLog())->toBe(['Loginadres patiëntportaal: wijziging gestart', 'Loginadres patiëntportaal: wijziging mislukt']);
});

it('marks sync_failed when also putting Keycloak back fails, and finishes it by verify with the same token', function () {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    $failSave = true;
    Person::saving(function (Person $person) use (&$failSave) {
        if ($failSave && $person->isDirty('emails')) {
            throw new RuntimeException('fictieve databasefout');
        }
    });
    // First PUT (the change) succeeds, the second (putting back) fails.
    $this->keycloak->fail['put'] = [204, 500];
    Log::spy();

    ecVerify($token)->assertStatus(503);

    $request = PatientEmailChangeRequest::query()->sole();
    expect($request->status)->toBe(PatientEmailChangeStatus::SyncFailed)
        ->and($request->old_email)->toBe('p@example.com')
        ->and($this->keycloak->users['kc-p']['username'])->toBe('nieuw@example.com');
    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => str_contains($message, 'CRM update and restore failed')
        && $context === ['person_id' => $this->patient->id, 'email_change_request_id' => $request->id]);

    $failSave = false;
    $this->keycloak->fail = [];
    $this->travel(2)->days();

    ecVerify($token)->assertOk()->assertJsonPath('data.status', 'completed');
    expect(ecEmails())->toBe(['nieuw@example.com', 'werk@example.com'])
        // Never a second account: only PUTs on the one user.
        ->and(array_keys($this->keycloak->users))->toBe(['kc-p', 'kc-x', 'kc-d', 'kc-bezet']);
});

it('finishes a sync_failed request with the artisan command and stores lapsed requests as expired', function () {
    $this->keycloak->users['kc-p'] = ['username' => 'nieuw@example.com', 'email' => 'nieuw@example.com'];
    PatientEmailChangeRequest::factory()->syncFailed('p@example.com')->create(['person_id' => $this->patient->id, 'new_email' => 'nieuw@example.com', 'expires_at' => now()->subDay()]);
    $lapsed = PatientEmailChangeRequest::factory()->create(['person_id' => $this->other->id, 'expires_at' => now()->subMinute()]);

    expect(Artisan::call('patient-portal:email-change-requests'))->toBe(0);

    expect(ecEmails())->toBe(['nieuw@example.com', 'werk@example.com'])
        ->and($this->keycloak->logouts)->toBe(['kc-p'])
        ->and($lapsed->fresh()->status)->toBe(PatientEmailChangeStatus::Expired);

    $confirmed = Activity::query()->where('person_id', $this->patient->id)->where('title', 'Loginadres patiëntportaal: wijziging bevestigd')->sole();
    expect($confirmed->additional['actor'])->toBe(['type' => 'console:patient-portal:email-change-requests']);
});

it('blocks a new request while a change is still being processed', function () {
    PatientEmailChangeRequest::factory()->syncFailed('p@example.com')->create(['person_id' => $this->patient->id]);

    ecStart()->assertStatus(409);
});

// ── 10: sessions ──────────────────────────────────────────────────────────────────────────────────────

it('ends all Keycloak sessions on verify: an old refresh token gives invalid_grant, the new address logs in and the old not', function () {
    ecStart()->assertStatus(202);
    ecVerify(ecMailedToken())->assertOk();

    $token = fn (array $form) => Http::asForm()->post('http://keycloak.test/realms/patients/protocol/openid-connect/token', $form + ['client_id' => 'patient-app']);

    expect($this->keycloak->logouts)->toBe(['kc-p'])
        ->and($token(['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-van-voor-de-wijziging'])->json('error'))->toBe('invalid_grant')
        ->and($token(['grant_type' => 'password', 'username' => 'nieuw@example.com', 'password' => EC_PASSWORD])->successful())->toBeTrue()
        ->and($token(['grant_type' => 'password', 'username' => 'p@example.com', 'password' => EC_PASSWORD])->successful())->toBeFalse();
});

// ── 12: PATCH details and PUT naw cannot bypass the flow ────────────────────────────────────────────────

it('refuses leaving out or replacing the login address in PATCH details and PUT naw', function (string $method, string $path, array $emails) {
    ecCall('p', $method, $path, ['emails' => $emails])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['emails' => PatientNawController::LOGIN_EMAIL_LOCKED]);

    expect(ecEmails())->toBe(['p@example.com', 'werk@example.com']);
})->with([
    'details' => ['PATCH', 'details'],
    'naw'     => ['PUT', 'naw'],
])->with([
    'left out' => [[['value' => 'werk@example.com', 'label' => 'anders', 'is_default' => true]]],
    'replaced' => [[['value' => 'ander@example.com', 'label' => 'eigen', 'is_default' => true], ['value' => 'werk@example.com', 'label' => 'anders', 'is_default' => false]]],
]);

it('allows adding or changing other addresses, and the list GET naw gave', function (string $method, string $path) {
    $asGiven = ecCall('p', 'GET', 'naw')->json('emails');
    ecCall('p', $method, $path, ['emails' => $asGiven])->assertOk();

    ecCall('p', $method, $path, ['emails' => [
        ['value' => 'p@example.com', 'label' => 'eigen', 'is_default' => true],
        ['value' => 'prive@example.com', 'label' => 'anders', 'is_default' => false],
    ]])->assertOk();

    expect(ecEmails())->toBe(['p@example.com', 'prive@example.com']);
})->with([
    'details' => ['PATCH', 'details'],
    'naw'     => ['PUT', 'naw'],
]);

it('keeps PUT naw working for the current portal with the API key', function () {
    $headers = ['X-API-KEY' => 'test-api-key'];
    $asGiven = $this->getJson('/api/patient/kc-p/naw', $headers)->assertOk()->json('emails');

    $this->putJson('/api/patient/kc-p/naw', ['emails' => $asGiven, 'first_name' => 'Fictief'], $headers)->assertOk();
    $this->putJson('/api/patient/kc-p/naw', ['emails' => [['value' => 'werk@example.com', 'label' => 'anders', 'is_default' => true]]], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('emails');
});

it('removes no existing address when Keycloak cannot be asked', function () {
    $this->keycloak->reachable = false;

    ecCall('p', 'PATCH', 'details', ['emails' => [['value' => 'p@example.com', 'label' => 'eigen', 'is_default' => true]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['emails' => PatientNawController::LOGIN_EMAIL_UNVERIFIED]);
    ecCall('p', 'PATCH', 'details', ['emails' => [
        ['value' => 'p@example.com', 'label' => 'eigen', 'is_default' => true],
        ['value' => 'werk@example.com', 'label' => 'anders', 'is_default' => false],
        ['value' => 'extra@example.com', 'label' => 'anders', 'is_default' => false],
    ]])->assertOk();
});

// ── 13: who may call ──────────────────────────────────────────────────────────────────────────────────

it('gives 401 to an API key without bearer on every endpoint', function (string $method, string $path) {
    $this->json($method, "/api/patient/kc-p/{$path}", ['new_email' => 'nieuw@example.com', 'current_password' => EC_PASSWORD, 'token' => 't'], ['X-API-KEY' => 'test-api-key'])
        ->assertUnauthorized();
    $this->json($method, "/api/patient/me/{$path}", [], ['X-API-KEY' => 'test-api-key'])->assertUnauthorized();

    expect(PatientEmailChangeRequest::query()->count())->toBe(0);
})->with('email change endpoints');

it('gives 403 to a clinic-portal account', function (string $method, string $path) {
    $role = Role::query()->where('code', RoleCode::ARTS->value)->first() ?? Role::factory()->create(['code' => RoleCode::ARTS->value]);
    User::withoutEvents(fn () => User::factory()->create(['keycloak_user_id' => 'kc-kliniek', 'role_id' => $role->id, 'status' => 1, 'password' => Hash::make('x')]));

    ecCall('kliniek', $method, $path, ['new_email' => 'nieuw@example.com', 'current_password' => EC_PASSWORD, 'token' => 't'])->assertForbidden();
})->with('email change endpoints');

it('gives a delegate with an active mandate (all rights, can_act) no way to change the address of the patient', function (string $method, string $path) {
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $sale->persons()->attach($this->patient->id);
    $mandate = PatientMandate::factory()->active($this->delegate)->create([
        'person_id'   => $this->patient->id, 'sales_lead_id' => $sale->id, 'recipient_email' => 'd@example.com',
        'permissions' => ['dossier', 'documents', 'messages'], 'can_act' => true,
    ]);
    $data = ['new_email' => 'nieuw@example.com', 'current_password' => EC_PASSWORD, 'token' => 't'];

    ecCall('d', $method, "mandates/{$mandate->id}/{$path}", $data)->assertNotFound();
    $this->json($method, "/api/patient/kc-p/{$path}", $data, ['Authorization' => 'Bearer d'])->assertForbidden();

    expect($this->keycloak->users['kc-p']['username'])->toBe('p@example.com')
        ->and(PatientEmailChangeRequest::query()->where('person_id', $this->patient->id)->count())->toBe(0);
})->with('email change endpoints');

dataset('email change endpoints', [
    'start'   => ['POST', 'email-change-requests'],
    'current' => ['GET', 'email-change-requests/current'],
    'verify'  => ['POST', 'email-change-requests/verify'],
    'cancel'  => ['POST', 'email-change-requests/1/cancel'],
]);

it('lets nobody start without the password of the patient, also staff logged in as the patient', function () {
    // Impersonation gives a token of the patient; without the password the request is refused.
    ecStart(password: 'wachtwoord-van-de-medewerker')->assertUnprocessable()->assertJsonValidationErrors('current_password');
    expect(PatientEmailChangeRequest::query()->count())->toBe(0);
});

// ── 14: mandate invitations follow the login address ──────────────────────────────────────────────────

it('lets the account accept an invitation to the new address only after verify, and no longer one to the old address', function () {
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $sale->persons()->attach($this->other->id);
    $invite = fn (string $email, string $token) => PatientMandate::factory()->create([
        'person_id' => $this->other->id, 'sales_lead_id' => $sale->id, 'recipient_email' => $email, 'token_hash' => hash('sha256', $token),
    ]);
    $invite('p@example.com', 'uitnodiging-oud');
    $invite('nieuw@example.com', 'uitnodiging-nieuw');

    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    // An open request does not count.
    ecCall('p', 'POST', 'mandate-invitations/accept', ['token' => 'uitnodiging-nieuw'])->assertForbidden();

    ecVerify($token)->assertOk();

    ecCall('p', 'POST', 'mandate-invitations/accept', ['token' => 'uitnodiging-oud'])->assertForbidden();
    ecCall('p', 'POST', 'mandate-invitations/accept', ['token' => 'uitnodiging-nieuw'])->assertOk();
});

// ── 15: limits ────────────────────────────────────────────────────────────────────────────────────────

it('allows 5 requests per patient per day, the sixth gives 429', function () {
    foreach (range(1, 5) as $i) {
        ecStart("nieuw{$i}@example.com")->assertStatus(202);
    }

    ecStart('nieuw6@example.com')->assertStatus(429);
    ecStart('nieuw6@example.com', as: 'x')->assertStatus(202);

    $this->travel(25)->hours();
    ecStart('nieuw7@example.com')->assertStatus(202);
});

it('allows 5 failed verifications per patient per hour, then 429, with bounded logbook lines', function () {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();

    foreach (range(1, 5) as $i) {
        ecVerify("fout-{$i}")->assertNotFound();
    }

    ecVerify($token)->assertStatus(429);
    expect(ecLog())->toBe(['Loginadres patiëntportaal: wijziging gestart']);

    $this->travel(61)->minutes();
    ecVerify($token)->assertOk();
});

it('writes one failure line per request per hour during an outage', function () {
    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    $this->keycloak->reachable = false;

    foreach (range(1, 3) as $i) {
        ecVerify($token)->assertStatus(503);
    }

    expect(ecLog())->toBe(['Loginadres patiëntportaal: wijziging gestart', 'Loginadres patiëntportaal: wijziging mislukt']);
});

// ── 16, 17: logbook, secrets and storage ──────────────────────────────────────────────────────────────

it('logs started and confirmed with actor patient_portal, the address change as old and new, and never the token or password', function () {
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged) {
        $logged[] = json_encode([$message->level, $message->message, $message->context], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    });

    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    $verify = ecVerify($token)->assertOk();

    $lines = Activity::query()->where('person_id', $this->patient->id)->where('title', 'like', 'Loginadres patiëntportaal%')->orderBy('id')->get();
    expect($lines->pluck('title')->all())->toBe(['Loginadres patiëntportaal: wijziging gestart', 'Loginadres patiëntportaal: wijziging bevestigd'])
        ->and($lines->pluck('additional.actor')->unique()->values()->all())->toBe([['type' => 'patient_portal', 'person_id' => $this->patient->id]]);

    // The address itself changes through LogsActivity on Person: old and new value.
    $emailChange = Activity::query()->where('person_id', $this->patient->id)->where('type', ActivityType::SYSTEM->value)
        ->whereNotIn('id', $lines->pluck('id'))->get()->first(fn (Activity $activity) => str_contains(json_encode($activity->additional), 'nieuw@example.com'));
    expect($emailChange)->not->toBeNull()
        ->and(json_encode($emailChange->additional))->toContain('p@example.com');

    $secrets = [$token, hash('sha256', $token), EC_PASSWORD];
    $stored = json_encode(Activity::query()->get()->toArray(), JSON_UNESCAPED_SLASHES);

    foreach ($secrets as $secret) {
        expect($stored)->not->toContain($secret)
            ->and($verify->getContent())->not->toContain($secret)
            ->and(Mail::sent(PatientEmailChangedNoticeMail::class)->sole()->renderedHtml)->not->toContain($secret);
    }

    // Application log (including the API traffic log): no token, hash, password or new address.
    expect($logged)->not->toBeEmpty();
    foreach ([...$secrets, 'nieuw@example.com'] as $secret) {
        expect(implode("\n", $logged))->not->toContain($secret);
    }
});

it('logs cancelled, expired and failed with the request id, and no address', function () {
    $id = ecStart('een@example.com')->json('data.id');
    ecCall('p', 'POST', "email-change-requests/{$id}/cancel")->assertOk();
    ecStart('twee@example.com');
    $this->travel(25)->hours();
    ecCall('p', 'GET', 'email-change-requests/current')->assertJsonPath('data.status', 'expired');
    ecStart('drie@example.com');
    $this->keycloak->reachable = false;
    ecVerify(ecMailedToken())->assertStatus(503);

    $lines = Activity::query()->where('person_id', $this->patient->id)->where('title', 'like', 'Loginadres patiëntportaal%')->orderBy('id')->get();
    expect($lines->pluck('title')->map(fn ($title) => str_replace('Loginadres patiëntportaal: wijziging ', '', $title))->all())
        ->toBe(['gestart', 'ingetrokken', 'gestart', 'verlopen', 'gestart', 'mislukt'])
        ->and($lines->last()->additional)->toMatchArray(['reason' => 'keycloak_unavailable', 'actor' => ['type' => 'patient_portal', 'person_id' => $this->patient->id]])
        ->and(json_encode($lines->pluck('additional')))->not->toContain('@example.com');
});

it('keeps the logbook when the requests are deleted with the person', function () {
    ecStart()->assertStatus(202);
    DB::table('patient_email_change_requests')->delete();

    expect(ecLog())->toBe(['Loginadres patiëntportaal: wijziging gestart']);
});

it('stores only the token hash and UTC times, and the migration runs down and up again', function () {
    $this->travelTo(now('UTC')->setDate(2026, 7, 1)->setTime(10, 0));
    ecStart()->assertStatus(202);
    $token = ecMailedToken();
    $row = (array) DB::table('patient_email_change_requests')->sole();

    expect($row['token_hash'])->toBe(hash('sha256', $token))
        ->and(json_encode($row))->not->toContain($token)
        // Summer time in Amsterdam is UTC+2; the column holds UTC.
        ->and($row['created_at'])->toBe('2026-07-01 10:00:00')
        ->and($row['expires_at'])->toBe('2026-07-02 10:00:00');

    $migration = require database_path('migrations/2026_12_30_110000_create_patient_email_change_requests_table.php');
    $migration->down();
    expect(Schema::hasTable('patient_email_change_requests'))->toBeFalse()
        ->and(DB::table('email_templates')->where('code', 'patient-email-change-confirmation')->exists())->toBeFalse();
    $migration->up();
    expect(Schema::hasTable('patient_email_change_requests'))->toBeTrue()
        ->and(DB::table('email_templates')->whereIn('code', ['patient-email-change-confirmation', 'patient-email-changed-notice'])->count())->toBe(2);
});
