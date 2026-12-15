<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Contact\Models\Person;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('api.keys', ['valid-api-key-123']);
    Config::set('services.keycloak.client_id', 'crm-app');
    Config::set('services.keycloak.admin_password', 'test-admin-password');

    // Prevent real Keycloak HTTP calls; allow assertions in specific tests.
    Http::fake(function (HttpRequest $request) {
        $path = parse_url($request->url(), PHP_URL_PATH) ?? '';

        if ($path === '/realms/master/protocol/openid-connect/token') {
            return Http::response(['access_token' => 'test-admin-token'], 200);
        }

        if (preg_match('#^/admin/realms/[^/]+/users/[^/]+/reset-password$#', $path)) {
            return Http::response(null, 204);
        }

        if (preg_match('#^/admin/realms/[^/]+/users/[^/]+$#', $path)) {
            return Http::response(['id' => basename($path)], 200);
        }

        return Http::response([], 200);
    });

    // The PersonObserver falls back to user_id=1 when no user is authenticated.
    // Create a user so that FK constraint on activities.user_id is satisfied.
    makeUser();
});

it('requires current_password also when authenticated via keycloak bearer token', function () {
    // Ensure the middleware uses Keycloak (not API key).
    config(['api.keys' => []]);

    $keycloakUserId = (string) Str::uuid();

    $socialiteUser = new SocialiteUser;
    $socialiteUser->setRaw(['sub' => $keycloakUserId]);
    $socialiteUser->map(['id' => $keycloakUserId]);

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    Person::factory()->create([
        'keycloak_user_id' => $keycloakUserId,
        'is_active'        => true,
        'password'         => 'OudWachtwoord1!',
    ]);

    $this->putJson(
        "/api/patient/{$keycloakUserId}/password",
        [
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ],
        ['Authorization' => 'Bearer test-token']
    )->assertUnprocessable()->assertJsonValidationErrors('current_password');

    $this->putJson(
        "/api/patient/{$keycloakUserId}/password",
        [
            'current_password'      => 'FoutWachtwoord1!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ],
        ['Authorization' => 'Bearer test-token']
    )->assertUnprocessable();

    $this->putJson(
        "/api/patient/{$keycloakUserId}/password",
        [
            'current_password'      => 'OudWachtwoord1!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ],
        ['Authorization' => 'Bearer test-token']
    )->assertNoContent();

    $person = Person::where('keycloak_user_id', $keycloakUserId)->firstOrFail();
    expect($person->getDecryptedPassword())->toBe('NieuwWachtwoord1!');
});

it('syncs the password change to keycloak', function () {
    $keycloakUserId = (string) Str::uuid();

    Person::factory()->create([
        'keycloak_user_id' => $keycloakUserId,
        'is_active'        => true,
        'password'         => 'OudWachtwoord1!',
        'emails'           => [['value' => 'patient@example.com', 'label' => 'home', 'is_default' => true]],
    ]);

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson("/api/patient/{$keycloakUserId}/password", [
            'current_password'      => 'OudWachtwoord1!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ]);

    $response->assertNoContent();

    Http::assertSent(function (HttpRequest $request) use ($keycloakUserId) {
        $path = parse_url($request->url(), PHP_URL_PATH) ?? '';
        $data = $request->data();

        return $request->method() === 'PUT'
            && preg_match('#^/admin/realms/[^/]+/users/'.preg_quote($keycloakUserId, '#').'/reset-password$#', $path) === 1
            && ($data['value'] ?? null) === 'NieuwWachtwoord1!'
            && ($data['temporary'] ?? null) === false;
    });
});

it('successfully changes the password', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);
    $person->password = 'OudWachtwoord1!';
    $person->save();

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson("/api/patient/{$keycloakUserId}/password", [
            'current_password'      => 'OudWachtwoord1!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ]);

    $response->assertNoContent();

    $person->refresh();
    expect($person->getDecryptedPassword())->toBe('NieuwWachtwoord1!');
});

it('returns 422 for incorrect current password', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);
    $person->password = 'CorrectWachtwoord1!';
    $person->save();

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson("/api/patient/{$keycloakUserId}/password", [
            'current_password'      => 'FoutWachtwoord!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ]);

    $response->assertUnprocessable();
    $response->assertJsonPath('errors.current_password.0', 'Het huidige wachtwoord is onjuist.');
});

it('returns 422 when new password is too short', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);
    $person->password = 'HuidigWachtwoord1!';
    $person->save();

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson("/api/patient/{$keycloakUserId}/password", [
            'current_password'      => 'HuidigWachtwoord1!',
            'password'              => 'kort',
            'password_confirmation' => 'kort',
        ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['password']);
});

it('returns 422 when password confirmation does not match', function () {
    $keycloakUserId = (string) Str::uuid();
    $person = Person::factory()->create(['keycloak_user_id' => $keycloakUserId]);
    $person->password = 'HuidigWachtwoord1!';
    $person->save();

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson("/api/patient/{$keycloakUserId}/password", [
            'current_password'      => 'HuidigWachtwoord1!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'AndereWachtwoord1!',
        ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['password']);
});

it('allows setting a password when person has none yet', function () {
    $keycloakUserId = (string) Str::uuid();
    Person::factory()->create([
        'keycloak_user_id' => $keycloakUserId,
        'password'         => null,
    ]);

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson("/api/patient/{$keycloakUserId}/password", [
            'current_password'      => 'anything',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ]);

    $response->assertNoContent();

    $person = Person::where('keycloak_user_id', $keycloakUserId)->first();
    expect($person->getDecryptedPassword())->toBe('NieuwWachtwoord1!');
});

it('returns 404 for unknown patient', function () {
    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->putJson('/api/patient/non-existent-id/password', [
            'current_password'      => 'OudWachtwoord1!',
            'password'              => 'NieuwWachtwoord1!',
            'password_confirmation' => 'NieuwWachtwoord1!',
        ]);

    $response->assertNotFound();
});
