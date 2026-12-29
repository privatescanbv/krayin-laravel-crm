<?php

use App\Enums\RoleCode;
use App\Models\PatientMessageCategory;
use App\Services\PatientPortal\PatientPortalPasswordResetTokenVerifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/**
 * MBS-558: the clinic-portal roles (arts, kliniek medewerker) are CRM `User` accounts, not
 * patients. Their own Keycloak id still satisfies the `patient.self` self-match middleware
 * (it only checks identity, not role), so every patient API endpoint must explicitly reject
 * them instead of silently answering with empty data.
 */
function clinicPortalUser(string $keycloakUserId, RoleCode $roleCode): User
{
    $role = Role::factory()->create(['code' => $roleCode->value]);

    return User::withoutEvents(fn () => User::factory()->create([
        'keycloak_user_id' => $keycloakUserId,
        'role_id'          => $role->id,
        'status'           => 1,
        'password'         => Hash::make('Wachtwoord1!'),
    ]));
}

function asClinicPortalBearer(string $keycloakUserId): void
{
    config(['api.keys' => []]);
    config(['patient_portal.stubs_enabled' => true]);

    $socialiteUser = new SocialiteUser;
    $socialiteUser->setRaw(['sub' => $keycloakUserId]);
    $socialiteUser->map(['id' => $keycloakUserId]);

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);
}

it('forbids a clinic-portal user from every patient API call, using their own bearer token', function (RoleCode $roleCode, string $route) {
    $keycloakUserId = (string) Str::uuid();
    clinicPortalUser($keycloakUserId, $roleCode);
    asClinicPortalBearer($keycloakUserId);

    $headers = ['Authorization' => 'Bearer test-token'];
    expectClinicUserForbiddenEverywhere(patientUrl($route, $keycloakUserId), $headers);
})->with([
    'arts'               => [RoleCode::ARTS],
    'kliniek medewerker' => [RoleCode::KLINIEK_MEDEWERKER],
])->with('patient routes');

/**
 * Every logged-in patient endpoint under $base answers 403 (ticket PatientPortaal 04: one answer for a CRM user without person).
 *
 * @param  array<string, string>  $headers
 */
function expectClinicUserForbiddenEverywhere(string $base, array $headers): void
{
    $test = test();

    $test->getJson("{$base}/counters", $headers)->assertForbidden();
    $test->getJson("{$base}/dashboard", $headers)->assertForbidden();
    $test->getJson("{$base}/message-categories", $headers)->assertForbidden();
    $test->postJson("{$base}/messages/read", ['up_to_id' => 1], $headers)->assertForbidden();
    $test->getJson("{$base}/appointments", $headers)->assertForbidden();
    $test->getJson("{$base}/appointments/999", $headers)->assertForbidden();
    $test->getJson("{$base}/sales", $headers)->assertForbidden();
    $test->getJson("{$base}/sales/101", $headers)->assertForbidden();
    $test->getJson("{$base}/sales/101/timeline", $headers)->assertForbidden();
    $test->getJson("{$base}/sales/101/context", $headers)->assertForbidden();
    $test->getJson("{$base}/forms", $headers)->assertForbidden();
    $test->getJson("{$base}/actions", $headers)->assertForbidden();
    $test->postJson("{$base}/appointments/order-999/requests", ['type' => 'change', 'reason' => 'x'], $headers)->assertForbidden();
    $test->getJson("{$base}/documents", $headers)->assertForbidden();
    $test->getJson("{$base}/documents/999/download", $headers)->assertForbidden();
    $test->postJson("{$base}/documents/999/read", [], $headers)->assertForbidden();
    $test->getJson("{$base}/document-types", $headers)->assertForbidden();
    $test->getJson("{$base}/notifications", $headers)->assertForbidden();
    $test->postJson("{$base}/notifications/999/read", [], $headers)->assertForbidden();
    $test->postJson("{$base}/notifications/read", ['all' => true], $headers)->assertForbidden();
    $test->postJson("{$base}/notifications/999/dismiss", [], $headers)->assertForbidden();
    $test->getJson("{$base}/naw", $headers)->assertForbidden();
    $test->getJson("{$base}/details", $headers)->assertForbidden();
    $test->patchJson("{$base}/details", [], $headers)->assertForbidden();
    $test->postJson("{$base}/details/correction-requests", ['fields' => ['last_name'], 'message' => 'x'], $headers)->assertForbidden();
    $test->putJson("{$base}/naw", [], $headers)->assertForbidden();
    $test->putJson("{$base}/password", [], $headers)->assertForbidden();
    $test->getJson("{$base}/preferences", $headers)->assertForbidden();
    $test->putJson("{$base}/preferences", [], $headers)->assertForbidden();
    $test->getJson("{$base}/messages", $headers)->assertForbidden();
    $test->postJson("{$base}/messages", ['body' => 'hoi', 'conversation_id' => 1], $headers)->assertForbidden();
    $test->getJson("{$base}/conversations", $headers)->assertForbidden();
    $test->postJson("{$base}/conversations", ['subject' => 'x', 'category' => PatientMessageCategory::query()->value('id'), 'body' => 'hoi'], $headers)->assertForbidden();
    $test->putJson("{$base}/messages/mark_as_read", [], $headers)->assertForbidden();

    $test->post(
        "{$base}/documents",
        ['name' => 'Bloeduitslag', 'file' => UploadedFile::fake()->create('uitslag.pdf', 10, 'application/pdf')],
        $headers
    )->assertForbidden();
}

it('forbids a clinic-portal user on patient/{id} with the API key, also the password reset', function () {
    $keycloakUserId = (string) Str::uuid();
    clinicPortalUser($keycloakUserId, RoleCode::ARTS);
    config(['api.keys' => ['test-api-key'], 'patient_portal.stubs_enabled' => true]);
    $headers = ['X-API-KEY' => 'test-api-key'];
    // A valid reset token: before ticket 04 this reset answered 404 for a CRM user, now 403 like every other endpoint.
    $this->mock(PatientPortalPasswordResetTokenVerifier::class)->shouldReceive('verify')->andReturnTrue();

    expectClinicUserForbiddenEverywhere("/api/patient/{$keycloakUserId}", $headers);
    $this->postJson("/api/patient/{$keycloakUserId}/password/reset", [
        'email'                 => 'kliniek@example.com',
        'reset_token'           => 'fictief-token',
        'password'              => 'NieuwWachtwoord1!',
        'password_confirmation' => 'NieuwWachtwoord1!',
    ], $headers)->assertForbidden();
});

it('forbids a clinic-portal user on the password reset of patient/{id} with their own bearer token', function () {
    $keycloakUserId = (string) Str::uuid();
    clinicPortalUser($keycloakUserId, RoleCode::ARTS);
    asClinicPortalBearer($keycloakUserId);

    $this->postJson("/api/patient/{$keycloakUserId}/password/reset", [], ['Authorization' => 'Bearer test-token'])->assertForbidden();
});
