<?php

use App\Enums\ActivityType;
use App\Enums\RoleCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 06: the portal password lives only in Keycloak. The current password is checked with a
 * password grant on patient-app, the new one is set through the admin API, and nothing is stored in the CRM.
 */

uses(RefreshDatabase::class);

const PP_OLD_PASSWORD = 'OudWachtwoord1!';
const PP_NEW_PASSWORD = 'NieuwWachtwoord1!';
const PP_KEYCLOAK_USERNAME = 'inlognaam-in-keycloak@example.test';

beforeEach(function () {
    Config::set('api.keys', ['valid-api-key-123']);
    Config::set('services.keycloak.client_id', 'crm-app');
    Config::set('services.keycloak.admin_password', 'test-admin-password');
    Config::set('services.keycloak.realm', 'patients');
    Config::set('services.keycloak.base_url_internal', 'http://keycloak.test');
    Config::set('services.portal.patient.secret', 'patient-app-test-secret');

    // Keycloak behaviour per test: status codes of each endpoint and whether it is reachable at all.
    $this->keycloak = (object) [
        'reachable'      => true,
        'adminStatus'    => 200,
        'userStatus'     => 200,
        'grantStatus'    => null, // null: 200 for the right password, 401 invalid_grant otherwise
        'grantError'     => 'invalid_grant',
        'resetStatus'    => 204,
        'resetBody'      => null,
    ];

    $keycloak = $this->keycloak;

    Http::preventStrayRequests();
    Http::fake(function (HttpRequest $request) use ($keycloak) {
        if (! $keycloak->reachable) {
            return Http::failedConnection();
        }

        $path = parse_url($request->url(), PHP_URL_PATH) ?? '';

        if ($path === '/realms/master/protocol/openid-connect/token') {
            return Http::response(['access_token' => 'test-admin-token'], $keycloak->adminStatus);
        }

        if ($path === '/realms/patients/protocol/openid-connect/token') {
            $status = $keycloak->grantStatus ?? ($request['password'] === PP_OLD_PASSWORD ? 200 : 401);

            return $status === 200
                ? Http::response(['access_token' => 'patient-token', 'refresh_token' => 'patient-refresh'], 200)
                : Http::response(['error' => $keycloak->grantError], $status);
        }

        if ($path === '/realms/patients/protocol/openid-connect/logout') {
            return Http::response(null, 204);
        }

        if (preg_match('#^/admin/realms/patients/users/[^/]+/reset-password$#', $path)) {
            return Http::response($keycloak->resetBody, $keycloak->resetStatus);
        }

        if (preg_match('#^/admin/realms/patients/users/[^/]+$#', $path)) {
            return Http::response(['id' => basename($path), 'username' => PP_KEYCLOAK_USERNAME], $keycloak->userStatus);
        }

        return Http::response(['unexpected' => $path], 500);
    });

    makeUser();
});

function ppPatient(array $attributes = []): Person
{
    return Person::factory()->create(array_merge([
        'keycloak_user_id' => (string) Str::uuid(),
        'is_active'        => true,
        'emails'           => [['value' => 'crm-adres@example.test', 'label' => 'home', 'is_default' => true]],
    ], $attributes));
}

function ppChange(string $keycloakUserId, array $payload = [], array $headers = ['X-API-KEY' => 'valid-api-key-123'], string $route = 'id')
{
    return test()->putJson(patientUrl($route, $keycloakUserId, 'password'), array_merge([
        'current_password'      => PP_OLD_PASSWORD,
        'password'              => PP_NEW_PASSWORD,
        'password_confirmation' => PP_NEW_PASSWORD,
    ], $payload), $headers);
}

/**
 * Keycloak calls made while running the callback (fixtures such as makeUser() may call Keycloak themselves).
 */
function ppKeycloakCallsDuring(Closure $callback): int
{
    $before = count(Http::recorded());
    $callback();

    return count(Http::recorded()) - $before;
}

function ppIsResetPassword(HttpRequest $request): bool
{
    return str_ends_with(parse_url($request->url(), PHP_URL_PATH) ?? '', '/reset-password');
}

function ppIsPasswordGrant(HttpRequest $request): bool
{
    return parse_url($request->url(), PHP_URL_PATH) === '/realms/patients/protocol/openid-connect/token';
}

function ppPasswordActivities(Person $person)
{
    return Activity::where('type', ActivityType::SYSTEM->value)
        ->where('person_id', $person->id)
        ->where('additional->attribute', 'Portaalwachtwoord')
        ->get();
}

function ppActingAsBearer(string $keycloakUserId): void
{
    config(['api.keys' => []]);

    $socialiteUser = new SocialiteUser;
    $socialiteUser->setRaw(['sub' => $keycloakUserId]);
    $socialiteUser->map(['id' => $keycloakUserId]);

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
}

it('changes the password only in keycloak after checking the current one there', function () {
    $person = ppPatient();
    $linkedUser = makeUser(['keycloak_user_id' => $person->keycloak_user_id]);
    $userPasswordBefore = DB::table('users')->where('id', $linkedUser->id)->value('password');

    ppChange($person->keycloak_user_id)->assertNoContent();

    Http::assertSent(fn (HttpRequest $request) => ppIsPasswordGrant($request)
        && $request['grant_type'] === 'password'
        && $request['client_id'] === 'patient-app'
        && $request['client_secret'] === 'patient-app-test-secret'
        && $request['username'] === PP_KEYCLOAK_USERNAME
        && $request['password'] === PP_OLD_PASSWORD);

    $resets = Http::recorded(fn (HttpRequest $request) => ppIsResetPassword($request));
    expect($resets)->toHaveCount(1);
    [$reset] = $resets->first();
    expect($reset->method())->toBe('PUT')
        ->and($reset->url())->toContain('/users/'.$person->keycloak_user_id.'/reset-password')
        ->and($reset->data())->toBe(['type' => 'password', 'value' => PP_NEW_PASSWORD, 'temporary' => false]);

    // The verification session is closed again.
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/protocol/openid-connect/logout')
        && $request['refresh_token'] === 'patient-refresh');

    expect(DB::table('persons')->where('id', $person->id)->value('password'))->toBeNull()
        ->and(DB::table('users')->where('id', $linkedUser->id)->value('password'))->toBe($userPasswordBefore);

    $activities = ppPasswordActivities($person);
    expect($activities)->toHaveCount(1)
        ->and($activities->first()->title)->toBe(trans('admin::app.activities.updated', ['attribute' => 'Portaalwachtwoord']))
        ->and($activities->first()->additional['old'])->toBe(['value' => null, 'label' => 'verborgen'])
        ->and($activities->first()->additional['new'])->toBe(['value' => null, 'label' => 'verborgen']);
});

it('refuses a wrong current password when the crm stores no password', function () {
    $person = ppPatient(['password' => null]);

    ppChange($person->keycloak_user_id, ['current_password' => 'FoutWachtwoord1!'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.current_password.0', 'Het huidige wachtwoord is onjuist.');

    Http::assertNotSent(fn (HttpRequest $request) => ppIsResetPassword($request));
    expect(ppPasswordActivities($person))->toHaveCount(0);
});

it('ignores an old encrypted crm password that equals the input', function () {
    $person = ppPatient();
    // Data from before the migration: the CRM still held an encrypted copy.
    DB::table('persons')->where('id', $person->id)->update(['password' => Crypt::encryptString('FoutWachtwoord1!')]);

    ppChange($person->keycloak_user_id, ['current_password' => 'FoutWachtwoord1!'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.current_password.0', 'Het huidige wachtwoord is onjuist.');

    Http::assertNotSent(fn (HttpRequest $request) => ppIsResetPassword($request));
});

it('refuses the current password when the account is not fully set up in keycloak', function () {
    $person = ppPatient();
    $this->keycloak->grantStatus = 400;

    ppChange($person->keycloak_user_id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    Http::assertNotSent(fn (HttpRequest $request) => ppIsResetPassword($request));
});

it('answers 503 and changes nothing when keycloak is unavailable', function (string $failure) {
    $person = ppPatient();

    match ($failure) {
        'unreachable'        => $this->keycloak->reachable = false,
        'admin token 5xx'    => $this->keycloak->adminStatus = 503,
        'user lookup 5xx'    => $this->keycloak->userStatus = 502,
        'password grant 5xx' => $this->keycloak->grantStatus = 500,
        'invalid client'     => [$this->keycloak->grantStatus, $this->keycloak->grantError] = [401, 'invalid_client'],
        'reset 5xx'          => $this->keycloak->resetStatus = 500,
    };

    ppChange($person->keycloak_user_id)
        ->assertStatus(503)
        ->assertJsonPath('message', 'Het wachtwoord kan nu niet worden gewijzigd. Probeer het later opnieuw.');

    if ($failure !== 'reset 5xx') {
        Http::assertNotSent(fn (HttpRequest $request) => ppIsResetPassword($request));
    }

    expect(ppPasswordActivities($person))->toHaveCount(0)
        ->and(DB::table('persons')->where('id', $person->id)->value('password'))->toBeNull();
})->with(['unreachable', 'admin token 5xx', 'user lookup 5xx', 'password grant 5xx', 'invalid client', 'reset 5xx']);

it('answers 503 without calling keycloak when the patient-app secret is missing', function () {
    $person = ppPatient();
    Config::set('services.portal.patient.secret', null);

    ppChange($person->keycloak_user_id)->assertStatus(503);

    Http::assertNotSent(fn (HttpRequest $request) => ppIsPasswordGrant($request) || ppIsResetPassword($request));
});

it('reports a password refused by the keycloak policy on the password field', function () {
    $person = ppPatient();
    $this->keycloak->resetStatus = 400;
    $this->keycloak->resetBody = ['error' => 'invalidPasswordHistoryMessage'];

    ppChange($person->keycloak_user_id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password')
        ->assertJsonMissingValidationErrors('current_password');

    expect(ppPasswordActivities($person))->toHaveCount(0);
});

it('requires current_password also with a bearer token, without calling keycloak', function (string $route) {
    $person = ppPatient();
    ppActingAsBearer($person->keycloak_user_id);

    $calls = ppKeycloakCallsDuring(fn () => ppChange($person->keycloak_user_id, ['current_password' => null], ['Authorization' => 'Bearer test-token'], $route)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password'));

    expect($calls)->toBe(0);
})->with('patient routes');

it('changes the password with the patient bearer token', function (string $route) {
    $person = ppPatient();
    ppActingAsBearer($person->keycloak_user_id);

    ppChange($person->keycloak_user_id, [], ['Authorization' => 'Bearer test-token'], $route)->assertNoContent();

    expect(Http::recorded(fn (HttpRequest $request) => ppIsResetPassword($request)))->toHaveCount(1);
})->with('patient routes');

it('keeps the password rules', function (array $payload, string $field) {
    $person = ppPatient();

    $calls = ppKeycloakCallsDuring(fn () => ppChange($person->keycloak_user_id, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field));

    expect($calls)->toBe(0);
})->with([
    'too short'             => [['password' => 'kort', 'password_confirmation' => 'kort'], 'password'],
    'confirmation mismatch' => [['password_confirmation' => 'AnderWachtwoord1!'], 'password'],
]);

it('forbids another patient bearer, a clinic user and an unknown id without calling keycloak', function () {
    $person = ppPatient();
    $otherPatient = ppPatient();
    $callsBefore = count(Http::recorded());

    // Bearer of another patient.
    ppActingAsBearer($otherPatient->keycloak_user_id);
    ppChange($person->keycloak_user_id, [], ['Authorization' => 'Bearer test-token'])->assertForbidden();

    // Clinic-portal user with their own bearer.
    $clinicKeycloakId = (string) Str::uuid();
    User::withoutEvents(fn () => User::factory()->create([
        'keycloak_user_id' => $clinicKeycloakId,
        'role_id'          => Role::factory()->create(['code' => RoleCode::ARTS->value])->id,
        'status'           => 1,
        'password'         => Hash::make('Wachtwoord1!'),
    ]));
    ppActingAsBearer($clinicKeycloakId);
    ppChange($clinicKeycloakId, [], ['Authorization' => 'Bearer test-token'])->assertForbidden();

    // Unknown id with the API key.
    config(['api.keys' => ['valid-api-key-123']]);
    ppChange((string) Str::uuid())->assertNotFound();

    expect(count(Http::recorded()))->toBe($callsBefore);
});

it('keeps throttle:patient at 120 per minute without a keycloak call on the 121st request', function () {
    $person = ppPatient();

    for ($i = 0; $i < 120; $i++) {
        // Missing current_password: answered before Keycloak.
        ppChange($person->keycloak_user_id, ['current_password' => null])->assertUnprocessable();
    }

    $calls = ppKeycloakCallsDuring(fn () => ppChange($person->keycloak_user_id)->assertTooManyRequests());

    expect($calls)->toBe(0);
});

it('never logs or records the passwords', function () {
    Log::spy();
    $person = ppPatient();

    ppChange($person->keycloak_user_id, ['current_password' => 'FoutWachtwoord1!'])->assertUnprocessable();
    ppChange($person->keycloak_user_id)->assertNoContent();

    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical'] as $level) {
        Log::shouldNotHaveReceived($level, fn (...$arguments) => str_contains(
            json_encode($arguments),
            PP_OLD_PASSWORD
        ) || str_contains(json_encode($arguments), PP_NEW_PASSWORD) || str_contains(json_encode($arguments), 'FoutWachtwoord1!'));
    }

    $additional = Activity::pluck('additional')->toJson();
    expect($additional)->not->toContain(PP_OLD_PASSWORD)
        ->not->toContain(PP_NEW_PASSWORD)
        ->not->toContain('FoutWachtwoord1!');
});

it('logs no passwords or api key when keycloak is unavailable during a web request', function (string $failure) {
    runAsWebRequest();
    $logEntries = captureLogEntries();
    $person = ppPatient();

    match ($failure) {
        'unreachable'        => $this->keycloak->reachable = false,
        'password grant 5xx' => $this->keycloak->grantStatus = 500,
        'invalid client'     => [$this->keycloak->grantStatus, $this->keycloak->grantError] = [401, 'invalid_client'],
        'reset 5xx'          => $this->keycloak->resetStatus = 500,
    };

    ppChange($person->keycloak_user_id)->assertStatus(503);

    $log = implode("\n", $logEntries->getArrayCopy());

    // The outage is logged once as a warning with the person id; the exception itself is not reported.
    expect($log)->toContain('Patient portal password: Keycloak unavailable')
        ->not->toContain('Exception reported')
        ->not->toContain(PP_OLD_PASSWORD)
        ->not->toContain(PP_NEW_PASSWORD)
        ->not->toContain('valid-api-key-123');
})->with(['unreachable', 'password grant 5xx', 'invalid client', 'reset 5xx']);
