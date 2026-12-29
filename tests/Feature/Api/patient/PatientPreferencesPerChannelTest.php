<?php

use App\Enums\PersonPreferenceKey;
use App\Enums\RoleCode;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\PatientNotification;
use App\Models\PersonPreference;
use App\Models\SalesLead;
use App\Services\FormService;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Database\Seeders\TestSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 21: preferences per channel (NOT-003) and, as a regression test, no reminder or
 * notification e-mail for a finished action (NOT-004). There is no reminder job yet; see the extra ticket.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    Storage::fake();
    config([
        'api.keys'                     => ['test-api-key'],
        'patient_portal.stubs_enabled' => false,
        'mail.send_only_accept'        => '*@example.com',
    ]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];

    $this->patient = Person::factory()->create([
        'last_name'        => 'Voorkeurtest',
        'emails'           => [['value' => 'voorkeur-patient@example.com', 'is_default' => true]],
        'is_active'        => true,
        'keycloak_user_id' => 'kc-pref-a',
    ]);
    $this->otherPatient = Person::factory()->create(['keycloak_user_id' => 'kc-pref-b']);
});

/**
 * @return array<string, mixed>
 */
function storedChannelPreferences(Person $person): array
{
    return PersonPreference::query()
        ->where('person_id', $person->id)
        ->orderBy('key')
        ->get()
        ->mapWithKeys(fn (PersonPreference $preference) => [$preference->key => $preference->typed_value])
        ->all();
}

it('returns the channel defaults without stored preferences, with language and onboarding', function () {
    $this->getJson('/api/patient/kc-pref-a/preferences', $this->headers)
        ->assertOk()
        ->assertJsonPath('preferences.email_notifications_enabled', ['value' => true, 'is_system_managed' => false])
        ->assertJsonPath('preferences.sms_notifications_enabled', ['value' => false, 'is_system_managed' => false])
        ->assertJsonPath('preferences.push_notifications_enabled', ['value' => false, 'is_system_managed' => false])
        ->assertJsonStructure(['preferences' => ['language', 'onboarding_completed_at']]);
});

it('turns sms on and leaves e-mail and push unchanged, also on the next GET', function () {
    $this->putJson('/api/patient/kc-pref-a/preferences', ['preferences' => ['sms_notifications_enabled' => true]], $this->headers)
        ->assertOk()
        ->assertJsonPath('preferences.sms_notifications_enabled.value', true)
        ->assertJsonPath('preferences.email_notifications_enabled.value', true)
        ->assertJsonPath('preferences.push_notifications_enabled.value', false);

    $this->getJson('/api/patient/kc-pref-a/preferences', $this->headers)
        ->assertJsonPath('preferences.sms_notifications_enabled.value', true)
        ->assertJsonPath('preferences.email_notifications_enabled.value', true)
        ->assertJsonPath('preferences.push_notifications_enabled.value', false);

    expect(storedChannelPreferences($this->patient))->toBe(['sms_notifications_enabled' => true]);
});

it('rejects a non-boolean push value on that field and stores nothing', function () {
    $this->putJson('/api/patient/kc-pref-a/preferences', ['preferences' => [
        'sms_notifications_enabled'  => true,
        'push_notifications_enabled' => 'ja',
    ]], $this->headers)
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(['preferences.push_notifications_enabled']);

    expect(storedChannelPreferences($this->patient))->toBe([]);
});

it('does not let a patient read or change the preferences of another patient', function (string $route, int $status) {
    PersonPreference::setValueForPerson($this->otherPatient->id, PersonPreferenceKey::SMS_NOTIFICATIONS_ENABLED, true);
    $before = storedChannelPreferences($this->otherPatient);

    $ownToken = asKeycloakPatient('kc-pref-a');

    $this->getJson(patientUrl($route, 'kc-pref-b', 'preferences'), $ownToken)->assertStatus($status);
    $this->putJson(patientUrl($route, 'kc-pref-b', 'preferences'), ['preferences' => [
        'sms_notifications_enabled'   => false,
        'email_notifications_enabled' => false,
    ]], $ownToken)->assertStatus($status);

    expect(storedChannelPreferences($this->otherPatient))->toBe($before);
})->with([
    'patient/{id} of another patient'          => ['id', 403],
    'patient/me: only the own preferences'     => ['me', 200],
]);

it('returns 404 for an unknown patient id and stores nothing', function () {
    $this->getJson('/api/patient/kc-pref-unknown/preferences', $this->headers)->assertNotFound();
    $this->putJson('/api/patient/kc-pref-unknown/preferences', ['preferences' => ['sms_notifications_enabled' => true]], $this->headers)
        ->assertNotFound();

    expect(PersonPreference::query()->count())->toBe(0);
});

it('forbids a clinic-portal account on GET and PUT preferences', function (string $route) {
    $role = Role::query()->where('code', RoleCode::ARTS->value)->first()
        ?? Role::factory()->create(['code' => RoleCode::ARTS->value]);
    User::withoutEvents(fn () => User::factory()->create([
        'keycloak_user_id' => 'kc-pref-clinic',
        'role_id'          => $role->id,
        'status'           => 1,
    ]));
    $clinicToken = asKeycloakPatient('kc-pref-clinic');

    $this->getJson(patientUrl($route, 'kc-pref-clinic', 'preferences'), $clinicToken)->assertForbidden();
    $this->putJson(patientUrl($route, 'kc-pref-clinic', 'preferences'), ['preferences' => ['sms_notifications_enabled' => true]], $clinicToken)
        ->assertForbidden();

    expect(PersonPreference::query()->count())->toBe(0);
})->with('patient routes');

it('sends no notification e-mail when the patient turned e-mail off, even with an unread notification due', function () {
    Mail::fake();

    $this->putJson('/api/patient/kc-pref-a/preferences', ['preferences' => ['email_notifications_enabled' => false]], $this->headers)
        ->assertOk();

    PatientNotification::factory()->create([
        'patient_id'                => $this->patient->id,
        'dismissed_at'              => null,
        'last_notified_by_email_at' => null,
    ]);
    $this->patient->forceFill(['patient_portal_notify_scheduled_at' => Carbon::now()->subMinute()])->save();

    $this->artisan('patient:send-notification-email')->assertExitCode(0);

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
    expect(PatientNotification::query()->where('patient_id', $this->patient->id)->whereNotNull('last_notified_by_email_at')->exists())
        ->toBeFalse();
});

it('NOT-004: a document request answered by an upload is not an open action and triggers no mail or notification', function () {
    Mail::fake();
    Notification::fake();
    $this->mock(FormService::class, fn ($mock) => $mock->shouldReceive('getOpenForms')->andReturn(0));

    $sale = SalesLead::factory()->create(['department_id' => Department::findPrivateScanId()]);
    $sale->persons()->attach($this->patient->id);
    $request = app(PatientDocumentRequestService::class)
        ->request($sale, $this->patient, DocumentType::factory()->create(), now()->addWeek()->toDateString(), null);

    $this->getJson('/api/patient/kc-pref-a/actions', $this->headers)->assertJsonCount(1, 'data');

    $this->post('/api/patient/kc-pref-a/documents', [
        'name'       => 'Verwijsbrief',
        'file'       => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        'request_id' => $request->id,
    ], $this->headers + ['Accept' => 'application/json'])->assertCreated();

    $this->getJson('/api/patient/kc-pref-a/actions', $this->headers)
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
    expect(app(PatientDocumentRequestService::class)->isOpenForPerson($request->id, $this->patient))->toBeFalse();

    // The patient is due for the digest e-mail; only an open action or new content may cause one.
    $this->patient->forceFill(['patient_portal_notify_scheduled_at' => Carbon::now()->subMinute()])->save();
    $this->artisan('patient:send-notification-email')->assertExitCode(0);

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('adds no log line of its own and logs no personal data when reading or changing preferences', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = ['message' => $event->message, 'line' => $event->message.' '.json_encode($event->context)];
    });

    $this->getJson('/api/patient/kc-pref-a/preferences', $this->headers)->assertOk();
    $this->putJson('/api/patient/kc-pref-a/preferences', ['preferences' => [
        'sms_notifications_enabled' => true,
        'language'                  => 'en',
    ]], $this->headers)->assertOk();
    $this->putJson('/api/patient/kc-pref-a/preferences', ['preferences' => ['push_notifications_enabled' => 'ja']], $this->headers)
        ->assertUnprocessable();

    // Only the existing API traffic record (one per request); the preference code itself logs nothing.
    expect(array_column($logged, 'message'))->toBe(['api_http', 'api_http', 'api_http']);

    $all = implode("\n", array_column($logged, 'line'));
    expect($all)->not->toContain('Voorkeurtest')
        ->and($all)->not->toContain('voorkeur-patient@example.com');
});
