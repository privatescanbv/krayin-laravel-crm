<?php

use App\Support\EncryptedColumns;
use Database\Seeders\EmailTemplateSeeder;
use Database\Seeders\TestSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\EmailTemplate\Models\EmailTemplate;
use Webkul\User\Models\User;

/*
 * Ticket PatientPortaal 06: staff never set a patient portal password, and the CRM no longer stores one.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);

    $this->actingAs(User::factory()->create(), 'user');
    $this->withoutMiddleware(Authenticate::class);

    Config::set('services.keycloak.client_id', 'crm-app');
    Config::set('services.keycloak.admin_password', 'test-admin-password');

    Http::fake(function (HttpRequest $request) {
        $path = parse_url($request->url(), PHP_URL_PATH) ?? '';

        if ($path === '/realms/master/protocol/openid-connect/token') {
            return Http::response(['access_token' => 'test-admin-token'], 200);
        }

        if (preg_match('#^/admin/realms/[^/]+/users/[^/]+$#', $path)) {
            return Http::response(['id' => basename($path), 'email' => 'jan@example.com', 'username' => 'jan@example.com'], 200);
        }

        return Http::response(null, 204);
    });
});

function staffPersonPayload(array $overrides = []): array
{
    return array_merge([
        'first_name'  => 'Jan',
        'last_name'   => 'Jansen',
        'emails'      => [['value' => 'jan@example.com', 'label' => 'eigen', 'is_default' => true]],
        'phones'      => [],
        'entity_type' => 'persons',
        'password'    => 'MedewerkerZet1!',
    ], $overrides);
}

function keycloakPasswordResets()
{
    return Http::recorded(fn (HttpRequest $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH) ?? '', '/reset-password'));
}

test('a password sent with the admin create form is ignored', function () {
    $this->post(route('admin.contacts.persons.store'), staffPersonPayload())
        ->assertSessionHasNoErrors();

    $person = Person::where('last_name', 'Jansen')->firstOrFail();

    expect(DB::table('persons')->where('id', $person->id)->value('password'))->toBeNull()
        ->and(keycloakPasswordResets())->toHaveCount(0);
});

test('a password sent with the admin update form is ignored while a name change still reaches keycloak', function () {
    $person = Person::factory()->create([
        'first_name'       => 'Jan',
        'last_name'        => 'Jansen',
        'emails'           => [['value' => 'jan@example.com', 'label' => 'eigen', 'is_default' => true]],
        'is_active'        => true,
        'keycloak_user_id' => 'kc-staff-update',
    ]);

    $this->put(route('admin.contacts.persons.update', $person->id), staffPersonPayload([
        'first_name' => 'Johan',
        'is_active'  => 1,
    ]))->assertSessionHasNoErrors();

    expect(DB::table('persons')->where('id', $person->id)->value('password'))->toBeNull()
        ->and(keycloakPasswordResets())->toHaveCount(0);

    Http::assertSent(fn (HttpRequest $request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/users/kc-staff-update')
        && ($request['firstName'] ?? null) === 'Johan');
});

test('the person model cannot store a portal password', function () {
    $person = Person::factory()->create(['password' => 'Wachtwoord1!']);
    $person->password = 'AnderWachtwoord1!';
    $person->save();

    expect(DB::table('persons')->where('id', $person->id)->value('password'))->toBeNull()
        ->and(in_array('password', $person->getFillable(), true))->toBeFalse()
        ->and(EncryptedColumns::COLUMNS['persons'])->not->toContain('password');
});

test('the migration empties stored portal passwords without touching anything else', function () {
    $encrypted = Person::factory()->create(['national_identification_number' => '123456782']);
    $unreadable = Person::factory()->create();
    $without = Person::factory()->create();

    DB::table('persons')->where('id', $encrypted->id)->update(['password' => Crypt::encryptString('Wachtwoord1!'), 'updated_at' => '2025-01-01 00:00:00']);
    $foreignCiphertext = (new Encrypter(random_bytes(32), config('app.cipher')))->encryptString('Wachtwoord1!');
    DB::table('persons')->where('id', $unreadable->id)->update(['password' => $foreignCiphertext, 'updated_at' => '2025-01-01 00:00:00']);

    $before = DB::table('persons')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('password'))->all();
    $activitiesBefore = Activity::count();

    $migration = require database_path('migrations/2026_12_29_100000_clear_person_portal_passwords.php');
    $migration->up();

    expect(DB::table('persons')->whereNotNull('password')->count())->toBe(0)
        ->and(DB::table('persons')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('password'))->all())->toEqual($before)
        ->and(Activity::count())->toBe($activitiesBefore);

    // Irreversible on purpose: down() restores nothing.
    $migration->down();
    expect(DB::table('persons')->whereNotNull('password')->count())->toBe(0);
});

test('the migration removes the temporary password from the welcome mail and keeps other edits', function () {
    $template = EmailTemplate::where('code', 'patient-portal-notification')->firstOrFail();
    $legacy = <<<'HTML'
<p>Eigen aanpassing door de beheerder.</p>
<p><a href="{{ loginUrlWithUsernameHint }}">{{ $loginUrl }}</a></p>
<p>
    De eerste keer kunt u inloggen met dit tijdelijke wachtwoord.
    <strong>Tijdelijk wachtwoord</strong>:<br>
    <strong>{{ $temporaryPassword }}</strong>
</p>
<p>Met vriendelijke groet</p>
HTML;
    DB::table('email_templates')->where('id', $template->id)->update(['content' => $legacy]);
    // A template where the variable is not inside its own paragraph.
    $other = EmailTemplate::where('code', '!=', 'patient-portal-notification')->firstOrFail();
    DB::table('email_templates')->where('id', $other->id)->update(['content' => '<div>Wachtwoord: {{ temporaryPassword }}</div>']);

    (require database_path('migrations/2026_12_29_100001_remove_temporary_password_from_portal_welcome_mail.php'))->up();

    $content = DB::table('email_templates')->where('id', $template->id)->value('content');

    expect(EmailTemplate::where('content', 'like', '%temporaryPassword%')->count())->toBe(0)
        ->and($content)->toContain('Eigen aanpassing door de beheerder.')
        ->toContain('{{ loginUrlWithUsernameHint }}')
        ->toContain('Met vriendelijke groet')
        ->not->toContain('Tijdelijk wachtwoord')
        ->and(DB::table('email_templates')->where('id', $other->id)->value('content'))->toBe('<div>Wachtwoord: </div>');

    $seeded = collect(EmailTemplateSeeder::templates())->firstWhere('code', 'patient-portal-notification');
    expect($seeded['content'])->not->toContain('temporaryPassword')
        ->toContain('{{ loginUrlWithUsernameHint }}');
});
