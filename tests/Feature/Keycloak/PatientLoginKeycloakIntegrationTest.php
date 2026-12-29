<?php

use App\Exceptions\PatientPortal\PatientEmailChangeUnavailableException;
use App\Services\PatientPortal\PatientLoginKeycloakClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Person;

/*
 * Ticket PatientPortaal 30: the login-address calls against a real Keycloak (no fakes). Opt-in: set KEYCLOAK_IT_URL
 * (e.g. http://127.0.0.1:8080) and KEYCLOAK_IT_ADMIN_PASSWORD of a throwaway Keycloak; every test creates its own
 * realm with fictitious users. Without them the tests skip.
 */

beforeEach(function () {
    $this->baseUrl = (string) getenv('KEYCLOAK_IT_URL');
    $adminPassword = (string) getenv('KEYCLOAK_IT_ADMIN_PASSWORD');

    if ($this->baseUrl === '' || $adminPassword === '') {
        $this->markTestSkipped('Set KEYCLOAK_IT_URL and KEYCLOAK_IT_ADMIN_PASSWORD to run against a throwaway Keycloak.');
    }

    $this->realm = 'pp30-'.Str::lower(Str::random(8));
    config([
        'services.keycloak.admin_username'    => 'admin',
        'services.keycloak.admin_password'    => $adminPassword,
        'services.keycloak.realm'             => $this->realm,
        'services.keycloak.base_url_internal' => $this->baseUrl,
    ]);

    $this->admin = Http::withToken(Http::asForm()->post("{$this->baseUrl}/realms/master/protocol/openid-connect/token", [
        'grant_type' => 'password', 'client_id' => 'admin-cli', 'username' => 'admin', 'password' => $adminPassword,
    ])->json('access_token'))->baseUrl("{$this->baseUrl}/admin/realms")->asJson();
});

afterEach(function () {
    if (isset($this->admin)) {
        $this->admin->delete("/{$this->realm}");
    }
});

function itRealm(array $settings): void
{
    $test = test();
    $test->admin->post('', ['realm' => $test->realm, 'enabled' => true] + $settings)->throw();
    $test->admin->post("/{$test->realm}/clients", ['clientId' => 'patient-app', 'publicClient' => true, 'directAccessGrantsEnabled' => true])->throw();
}

function itUser(string $address): string
{
    $test = test();
    $test->admin->post("/{$test->realm}/users", [
        'username'    => $address, 'email' => $address, 'firstName' => 'Fictief', 'lastName' => 'Patiënt', 'enabled' => true, 'emailVerified' => true,
        'credentials' => [['type' => 'password', 'value' => 'Fictief-Wachtwoord1!', 'temporary' => false]],
    ])->throw();

    return $test->admin->get("/{$test->realm}/users", ['username' => $address, 'exact' => 'true'])->json('0.id');
}

function itLogin(array $form): Response
{
    return Http::asForm()->post(test()->baseUrl.'/realms/'.test()->realm.'/protocol/openid-connect/token', $form + ['client_id' => 'patient-app']);
}

it('changes username and e-mail, ends the sessions, and only the new address logs in (editUsernameAllowed)', function () {
    itRealm(['editUsernameAllowed' => true]);
    $person = Person::factory()->create(['keycloak_user_id' => itUser('oud@example.com')]);
    itUser('ander@example.com');
    $client = app(PatientLoginKeycloakClient::class);
    $refreshBefore = itLogin(['grant_type' => 'password', 'username' => 'oud@example.com', 'password' => 'Fictief-Wachtwoord1!'])->json('refresh_token');

    expect($client->account($person))->toBe(['username' => 'oud@example.com', 'email' => 'oud@example.com'])
        ->and($client->takenByOtherAccount($person, 'ANDER@example.com'))->toBeTrue()
        ->and($client->takenByOtherAccount($person, 'oud@example.com'))->toBeFalse()
        ->and($client->takenByOtherAccount($person, 'nieuw@example.com'))->toBeFalse()
        ->and($client->changeLogin($person, 'ander@example.com'))->toBeFalse()
        ->and($client->changeLogin($person, 'nieuw@example.com'))->toBeTrue();

    $client->assertLogin($person, 'nieuw@example.com');
    $client->logoutAllSessions($person);

    expect(itLogin(['grant_type' => 'refresh_token', 'refresh_token' => $refreshBefore])->json('error'))->toBe('invalid_grant')
        ->and(itLogin(['grant_type' => 'password', 'username' => 'nieuw@example.com', 'password' => 'Fictief-Wachtwoord1!'])->successful())->toBeTrue()
        ->and(itLogin(['grant_type' => 'password', 'username' => 'oud@example.com', 'password' => 'Fictief-Wachtwoord1!'])->successful())->toBeFalse()
        ->and($client->restoreLogin($person, 'oud@example.com', 'oud@example.com'))->toBeTrue()
        ->and($client->account($person))->toBe(['username' => 'oud@example.com', 'email' => 'oud@example.com']);
});

it('also works when the realm uses the e-mail address as username', function () {
    itRealm(['registrationEmailAsUsername' => true]);
    $person = Person::factory()->create(['keycloak_user_id' => itUser('oud@example.com')]);
    $client = app(PatientLoginKeycloakClient::class);

    expect($client->changeLogin($person, 'nieuw@example.com'))->toBeTrue();
    $client->assertLogin($person, 'nieuw@example.com');
});

it('refuses without change when the realm does not allow a username change (Keycloak default)', function () {
    itRealm([]);
    $person = Person::factory()->create(['keycloak_user_id' => itUser('oud@example.com')]);
    $client = app(PatientLoginKeycloakClient::class);

    expect(fn () => $client->changeLogin($person, 'nieuw@example.com'))->toThrow(PatientEmailChangeUnavailableException::class)
        ->and($client->account($person))->toBe(['username' => 'oud@example.com', 'email' => 'oud@example.com']);
});
