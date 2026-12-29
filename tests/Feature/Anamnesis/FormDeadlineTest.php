<?php

use App\Enums\ActivityType;
use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Exceptions\GvlFormNotAllowedException;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
use App\Services\Anamnesis\AnamnesisGvlFormReuseService;
use App\Services\Anamnesis\FormDeadline;
use App\Services\Anamnesis\GvlFormService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Core\Models\CoreConfig;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;

/*
 * Trello #732: uiterste invuldatum per formuliertype (instelling) en per formulier (aanpasbaar), met logboek.
 */

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');

    config([
        'app.timezone'                      => 'Europe/Amsterdam',
        'services.portal.patient.api_url'   => 'http://forms',
        'services.portal.patient.api_token' => 'test-token',
    ]);
    date_default_timezone_set('Europe/Amsterdam');
});

const FD_DEFAULTS = ['privatescan' => 14, 'hernianarcose' => 14, 'herniapoli_lagerugpijn' => 7, 'herniapoli_nekpijn' => 7];

/**
 * Posts the configuration page like the browser does: always all four fields.
 *
 * @param  array<string, mixed>  $days
 */
function fdSaveSettings(array $days): TestResponse
{
    $fields = collect(array_keys(FD_DEFAULTS))->map(fn (string $name) => ['name' => $name, 'validation' => FormDeadline::VALIDATION])->all();

    return test()->post(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), [
        'keys'  => [json_encode(['key' => 'forms.deadline.days', 'fields' => $fields])],
        'forms' => ['deadline' => ['days' => $days + FD_DEFAULTS]],
    ]);
}

/**
 * @return array{0: Anamnesis, 1: Person, 2: Lead}
 */
function fdAnamnesis(?Person $person = null): array
{
    $person ??= Person::factory()->create();
    $lead = Lead::factory()->create();
    $lead->attachPersons([$person->id]);

    return [Anamnesis::where('lead_id', $lead->id)->where('person_id', $person->id)->firstOrFail(), $person, $lead];
}

function fdForm(Anamnesis $anamnesis, FormStatus $status = FormStatus::New, mixed $deadline = null, string $formId = '900'): AnamnesisGvlForm
{
    return AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => $formId,
        'gvl_form_status' => $status,
        'gvl_form_type'   => FormType::PrivateScan,
        'deadline_at'     => $deadline,
    ]);
}

function fdFakePortal(int $formId = 701): void
{
    Http::fake([
        'http://forms/api/forms' => Http::response([
            'data'     => ['id' => $formId],
            'form_url' => "https://forms.example.com/forms/{$formId}/step/1",
            'existing' => false,
        ], 201),
        'http://forms/api/forms/*' => Http::response([], 200),
    ]);
}

function fdRawDeadline(AnamnesisGvlForm $form): ?string
{
    return DB::table('anamnesis_gvl_forms')->where('id', $form->id)->value('deadline_at');
}

/**
 * @return Collection<int, Activity>
 */
function fdSettingLog(): Collection
{
    return Activity::query()
        ->where('type', ActivityType::SYSTEM->value)
        ->where('additional->subject_type', FormDeadline::AUDIT_SUBJECT)
        ->orderBy('id')
        ->get();
}

/**
 * @return Collection<int, Activity>
 */
function fdFormLog(AnamnesisGvlForm $form, string $verb = 'deadline gewijzigd'): Collection
{
    return Activity::query()
        ->where('type', ActivityType::SYSTEM->value)
        ->where('title', 'like', "% {$verb}:%")
        ->where('additional->gvl_form_record_id', $form->id)
        ->get();
}

function fdUser(array $permissions)
{
    $role = Role::create(['name' => 'Fictieve rol '.uniqid(), 'permission_type' => 'custom', 'permissions' => $permissions]);

    return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
}

function fdDeadlineUrl(Anamnesis $anamnesis, AnamnesisGvlForm $form): string
{
    return route('admin.anamnesis.gvl-form.deadline', [$anamnesis->id, $form->id]);
}

// --- 1. Instelling ---------------------------------------------------------------------------------------

test('without a saved setting the field defaults apply: GVL and Narcose 14, both diagnose forms 7', function () {
    expect(app(FormDeadline::class)->settings())->toBe(FD_DEFAULTS);

    $this->get(route('admin.configuration.index', ['slug' => 'forms', 'slug2' => 'deadline']))
        ->assertOk()
        ->assertSee('Uiterste invuldatum')
        ->assertSee('Diagnose lage rugpijn')
        ->assertSee('Diagnose nekpijn');
});

test('a saved setting stays in effect after reloading', function () {
    fdSaveSettings(['privatescan' => '21', 'herniapoli_nekpijn' => '10'])->assertSessionHasNoErrors()->assertRedirect();

    expect(app(FormDeadline::class)->settings())->toBe(['privatescan' => 21, 'hernianarcose' => 14, 'herniapoli_lagerugpijn' => 7, 'herniapoli_nekpijn' => 10]);
});

test('an explicitly empty or 0 setting switches the deadline off, unlike a missing one', function (?string $value) {
    fdSaveSettings(['privatescan' => $value])->assertSessionHasNoErrors();

    expect(CoreConfig::where('code', 'forms.deadline.days.privatescan')->exists())->toBeTrue()
        ->and(app(FormDeadline::class)->days(FormType::PrivateScan))->toBeNull()
        ->and(app(FormDeadline::class)->days(FormType::HerniaNarcoseForm))->toBe(14);
})->with(['leeg' => '', 'nul' => '0']);

test('invalid values give a message at the field and change nothing', function (mixed $value) {
    fdSaveSettings(['privatescan' => $value, 'hernianarcose' => '30'])
        ->assertSessionHasErrors('forms.deadline.days.privatescan')
        ->assertSessionDoesntHaveErrors('forms.deadline.days.hernianarcose');

    expect(session('errors')->first('forms.deadline.days.privatescan'))->toStartWith('Het veld GVL ')
        ->and(CoreConfig::where('code', 'like', 'forms.deadline.%')->count())->toBe(0)
        ->and(fdSettingLog())->toHaveCount(0);
})->with(['negatief' => '-1', 'decimaal' => '1.5', 'tekst' => 'veertien', 'te groot' => '99999']);

test('the server validates the fields even when the client leaves out their definition', function () {
    $this->post(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), [
        'forms' => ['deadline' => ['days' => ['privatescan' => '-5'] + FD_DEFAULTS]],
    ])->assertSessionHasErrors('forms.deadline.days.privatescan');

    expect(CoreConfig::where('code', 'like', 'forms.deadline.%')->count())->toBe(0);
});

test('without the configuration permission the setting cannot be changed', function () {
    $this->actingAs(fdUser(['leads', 'leads.view']), 'user');

    fdSaveSettings(['privatescan' => '30'])->assertForbidden();

    expect(CoreConfig::where('code', 'like', 'forms.deadline.%')->count())->toBe(0);
});

// --- 5. Logboek van de instelling ------------------------------------------------------------------------

test('changing two settings writes exactly two logboek entries without entity, with old and new term, actor and time', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00', 'Europe/Amsterdam'));

    fdSaveSettings(['privatescan' => '21', 'herniapoli_lagerugpijn' => ''])->assertSessionHasNoErrors();

    $log = fdSettingLog();
    expect($log)->toHaveCount(2);

    [$gvl, $back] = $log->all();

    expect($gvl->title)->toBe('Deadline GVL gewijzigd: 14 → 21 dagen')
        ->and($gvl->user_id)->toBe($this->admin->id)
        ->and($gvl->additional['actor']['id'])->toBe($this->admin->id)
        ->and($gvl->additional['subject_id'])->toBe('privatescan')
        ->and($gvl->additional['old']['value'])->toBe(14)
        ->and($gvl->additional['new']['value'])->toBe(21)
        ->and($gvl->created_at->format('Y-m-d H:i'))->toBe('2026-12-17 10:00')
        ->and($back->title)->toBe('Deadline Diagnose lage rugpijn gewijzigd: 7 dagen → geen deadline');

    foreach ($log as $activity) {
        expect($activity->lead_id)->toBeNull()
            ->and($activity->order_id)->toBeNull()
            ->and($activity->sales_lead_id)->toBeNull()
            ->and($activity->person_id)->toBeNull();
    }

    // Zichtbaar in het logboek, ook zonder gekoppelde entiteit.
    $ids = collect($this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records'))->pluck('id');
    expect($ids)->toContain($gvl->id, $back->id);
});

test('saving without a change, or switching between empty and 0, writes no logboek entry', function () {
    fdSaveSettings([])->assertSessionHasNoErrors();
    fdSaveSettings(['privatescan' => ''])->assertSessionHasNoErrors();
    $afterFirstChange = fdSettingLog()->count();

    fdSaveSettings(['privatescan' => '0'])->assertSessionHasNoErrors();

    expect($afterFirstChange)->toBe(1)
        ->and(fdSettingLog())->toHaveCount(1);
});

test('when writing the logboek fails, the setting is not saved either', function () {
    Activity::creating(fn () => throw new RuntimeException('fictieve fout'));

    $this->withoutExceptionHandling();

    expect(fn () => fdSaveSettings(['privatescan' => '30']))->toThrow(RuntimeException::class);
    expect(CoreConfig::where('code', 'forms.deadline.days.privatescan')->exists())->toBeFalse();
});

// --- 2. Berekening en opslag -----------------------------------------------------------------------------

test('each type gets the local creation date plus its days at 23:59 local time', function (FormType $type, string $expectedLocal) {
    $created = CarbonImmutable::parse('2026-12-17 10:00', 'Europe/Amsterdam');

    expect(app(FormDeadline::class)->forCreation($type, $created)->format('Y-m-d H:i T'))->toBe($expectedLocal);
})->with([
    'GVL'                   => [FormType::PrivateScan, '2026-12-31 23:59 CET'],
    'Narcose'               => [FormType::HerniaNarcoseForm, '2026-12-31 23:59 CET'],
    'Diagnose lage rugpijn' => [FormType::HerniaBackPainForm, '2026-12-24 23:59 CET'],
    'Diagnose nekpijn'      => [FormType::HerniaNeckPainForm, '2026-12-24 23:59 CET'],
]);

test('the historic diagnose type gets no deadline', function () {
    expect(app(FormDeadline::class)->forCreation(FormType::HerniaDiagnosisForm, now()))->toBeNull();
});

test('setting up a form stores its deadline in UTC: 17-12-2026 + 14 days is 31-12-2026 23:59 Amsterdam, 22:59 UTC', function (FormType $type) {
    fdFakePortal();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00', 'Europe/Amsterdam'));
    [$anamnesis] = fdAnamnesis();

    $this->postJson(route('admin.anamnesis.gvl-form.attach', $anamnesis->id), ['form_type' => $type->value])->assertOk();

    $form = $anamnesis->gvlForms()->sole();

    expect(fdRawDeadline($form))->toBe('2026-12-31 22:59:00')
        ->and($form->deadline_at->format('d-m-Y H:i'))->toBe('31-12-2026 23:59')
        ->and(fdFormLog($form, 'aangemaakt'))->toHaveCount(1)
        ->and(fdFormLog($form))->toHaveCount(0);
})->with([FormType::PrivateScan, FormType::HerniaNarcoseForm]);

test('summer and winter time are taken into account', function (string $created, string $expectedUtc) {
    $deadline = app(FormDeadline::class)->forCreation(FormType::PrivateScan, CarbonImmutable::parse($created, 'Europe/Amsterdam'));

    expect($deadline->utc()->format('Y-m-d H:i'))->toBe($expectedUtc)
        ->and($deadline->format('H:i'))->toBe('23:59');
})->with([
    'naar zomertijd'  => ['2027-03-20 12:00', '2027-04-03 21:59'],
    'naar wintertijd' => ['2027-10-20 12:00', '2027-11-03 22:59'],
]);

test('creation around local midnight uses the local calendar date', function (string $createdUtc, string $expectedLocal) {
    $deadline = app(FormDeadline::class)->forCreation(FormType::PrivateScan, CarbonImmutable::parse($createdUtc, 'UTC'));

    expect($deadline->format('Y-m-d H:i'))->toBe($expectedLocal);
})->with([
    '23:30 lokaal, zelfde dag'     => ['2026-12-17 22:30', '2026-12-31 23:59'],
    '00:10 lokaal, al de volgende' => ['2026-12-17 23:10', '2027-01-01 23:59'],
]);

test('with 0 or empty the deadline of a new form stays empty', function (string $value) {
    fdSaveSettings(['privatescan' => $value]);
    fdFakePortal();
    [$anamnesis] = fdAnamnesis();

    $this->postJson(route('admin.anamnesis.gvl-form.attach', $anamnesis->id), ['form_type' => 'privatescan'])->assertOk();

    expect(fdRawDeadline($anamnesis->gvlForms()->sole()))->toBeNull();
})->with(['leeg' => '', 'nul' => '0']);

test('a changed setting does not touch existing forms, and forms from before this change keep no deadline', function () {
    [$anamnesis] = fdAnamnesis();
    $before = fdForm($anamnesis);
    [$other] = fdAnamnesis();
    $withDeadline = fdForm($other, deadline: CarbonImmutable::parse('2027-01-05 23:59', 'Europe/Amsterdam'), formId: '901');

    fdSaveSettings(['privatescan' => '30'])->assertSessionHasNoErrors();

    expect(fdRawDeadline($before))->toBeNull()
        ->and(fdRawDeadline($withDeadline))->toBe('2027-01-05 22:59:00');
});

test('the migration adds and removes the column', function () {
    $migration = require base_path('database/migrations/2026_12_17_180000_add_deadline_at_to_anamnesis_gvl_forms_table.php');

    $migration->down();
    expect(Schema::hasColumn('anamnesis_gvl_forms', 'deadline_at'))->toBeFalse();

    $migration->up();
    expect(Schema::hasColumn('anamnesis_gvl_forms', 'deadline_at'))->toBeTrue();
});

test('taking over a form keeps its deadline, also when there is none', function (?string $deadline) {
    [$source, $person] = fdAnamnesis();
    $form = fdForm($source, FormStatus::Completed, $deadline ? CarbonImmutable::parse($deadline, 'Europe/Amsterdam') : null);
    [$target] = fdAnamnesis($person);

    $copy = app(AnamnesisGvlFormReuseService::class)->reuseOnto($target, $form->id);

    expect(fdRawDeadline($copy))->toBe(fdRawDeadline($form));
})->with(['met deadline' => '2027-01-05 23:59', 'zonder deadline' => null]);

test('moving a new form to another anamnesis of the same patient keeps its deadline', function () {
    [$source, $person] = fdAnamnesis();
    $form = fdForm($source, deadline: CarbonImmutable::parse('2027-01-05 23:59', 'Europe/Amsterdam'));
    [$target] = fdAnamnesis($person);

    app(GvlFormService::class)->moveNewForm($form->fresh('anamnesis'), $target);

    expect($form->fresh()->anamnesis_id)->toBe($target->id)
        ->and(fdRawDeadline($form))->toBe('2027-01-05 22:59:00');
});

// --- 3. Aanpassen per formulier --------------------------------------------------------------------------

test('an open form gets a chosen date ending at 23:59 local, logged once with old and new date', function (FormStatus $status) {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, $status, CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])
        ->assertOk()
        ->assertJsonPath('data.deadline', '2027-07-01');

    $log = fdFormLog($form);

    expect(fdRawDeadline($form))->toBe('2027-07-01 21:59:00')
        ->and($form->fresh()->deadline_at->format('d-m-Y H:i'))->toBe('01-07-2027 23:59')
        ->and($log)->toHaveCount(1)
        ->and($log[0]->user_id)->toBe($this->admin->id)
        ->and($log[0]->lead_id)->toBe($anamnesis->lead_id)
        ->and($log[0]->comment)->toBe('Invullen vóór: 31-12-2026 23:59 → 01-07-2027 23:59')
        ->and($log[0]->additional['changes']['deadline_at'])->toBe(['old' => '2026-12-31T22:59:00+00:00', 'new' => '2027-07-01T21:59:00+00:00'])
        ->and($log[0]->additional['actor']['id'])->toBe($this->admin->id);
})->with(['nieuw' => FormStatus::New, 'deels ingevuld' => FormStatus::Step1_completed]);

test('clearing the date removes the deadline and logs a recognisable empty value', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, deadline: CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => null])->assertOk();

    expect(fdRawDeadline($form))->toBeNull()
        ->and(fdFormLog($form)->sole()->additional['new']['label'])->toBe('geen deadline');
});

test('saving the same date changes nothing and logs nothing', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, deadline: CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2026-12-31'])->assertOk();

    expect(fdFormLog($form))->toHaveCount(0);
});

test('a completed or withdrawn form cannot be changed, also not by a direct request', function (bool $withdrawn) {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, $withdrawn ? FormStatus::Step2_completed : FormStatus::Completed, CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    if ($withdrawn) {
        Http::fake();
        app(GvlFormService::class)->withdraw($form);
    }

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('deadline');

    expect(fdRawDeadline($form))->toBe('2026-12-31 22:59:00')
        ->and(fdFormLog($form))->toHaveCount(0);
})->with(['voltooid' => false, 'ingetrokken' => true]);

test('a form completed after the screen was opened is not changed', function () {
    [$anamnesis] = fdAnamnesis();
    $stale = fdForm($anamnesis);
    app(GvlFormService::class)->updateStatus($stale->gvl_form_id, FormStatus::Completed);

    expect(fn () => app(GvlFormService::class)->updateDeadline($stale, $anamnesis->id, CarbonImmutable::now()))
        ->toThrow(GvlFormNotAllowedException::class);

    expect(fdRawDeadline($stale))->toBeNull()
        ->and(fdFormLog($stale))->toHaveCount(0);
});

test('an invalid date gives a field message and keeps the previous value', function (mixed $value) {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, deadline: CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => $value])
        ->assertStatus(422)
        ->assertJsonValidationErrors('deadline');

    expect(fdRawDeadline($form))->toBe('2026-12-31 22:59:00')
        ->and(fdFormLog($form))->toHaveCount(0);
})->with(['geen datum' => 'morgen', 'ongeldige dag' => '2027-02-30', 'Nederlandse notatie' => '01-07-2027', 'te ver' => '2150-01-01']);

test('only the date is accepted: other fields in the request are ignored', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01', 'gvl_form_status' => 'completed', 'anamnesis_id' => 'fictief'])->assertOk();

    $fresh = $form->fresh();
    expect($fresh->gvl_form_status)->toBe(FormStatus::New)
        ->and($fresh->anamnesis_id)->toBe($anamnesis->id);
});

test('free text in an invalid date does not end up in the session, logs or logboek', function () {
    Log::spy();
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => 'FICTIEF-GEHEIM-123'])->assertStatus(422);

    expect(session()->getOldInput())->toBe([])
        ->and(Activity::where('comment', 'like', '%FICTIEF-GEHEIM%')->orWhere('additional', 'like', '%FICTIEF-GEHEIM%')->exists())->toBeFalse();
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
});

test('without edit permission on the dossier the deadline cannot be changed', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $this->actingAs(fdUser(['leads', 'leads.view']), 'user');

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertForbidden();

    expect(fdRawDeadline($form))->toBeNull();
});

test('with edit permission on the dossier the deadline can be changed', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $this->actingAs(fdUser(['leads', 'leads.view', 'leads.edit']), 'user');

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertOk();

    expect(fdRawDeadline($form))->toBe('2027-07-01 21:59:00');
});

test('a user with only own leads cannot change the deadline on a lead of someone else', function () {
    $role = Role::create(['name' => 'Fictieve rol '.uniqid(), 'permission_type' => 'custom', 'permissions' => ['leads', 'leads.view', 'leads.edit']]);
    $user = makeUser(['role_id' => $role->id, 'view_permission' => 'individual']);
    [$anamnesis, , $lead] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $this->actingAs($user, 'user');

    $lead->update(['user_id' => $this->admin->id]);
    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertForbidden();
    expect(fdRawDeadline($form))->toBeNull();

    $lead->update(['user_id' => $user->id]);
    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertOk();
    expect(fdRawDeadline($form))->toBe('2027-07-01 21:59:00');
});

test('a form of another dossier or an unknown dossier gives 404 without change', function () {
    [$anamnesis] = fdAnamnesis();
    [$other] = fdAnamnesis();
    $form = fdForm($other);

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertNotFound();
    $this->postJson(route('admin.anamnesis.gvl-form.deadline', ['00000000-0000-0000-0000-000000000000', $form->id]), ['deadline' => '2027-07-01'])->assertNotFound();

    expect(fdRawDeadline($form))->toBeNull();
});

test('when writing the logboek fails, the deadline is not changed', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);
    Activity::creating(fn () => throw new RuntimeException('fictieve fout'));

    expect(fn () => app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam')))
        ->toThrow(RuntimeException::class);

    expect(fdRawDeadline($form))->toBeNull();
});

test('the history stays after the form row is removed and cannot be removed itself', function () {
    Http::fake();
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));
    $entry = fdFormLog($form)->sole();

    app(GvlFormService::class)->detach($form);

    expect(AnamnesisGvlForm::find($form->id))->toBeNull()
        ->and(Activity::find($entry->id))->not->toBeNull()
        ->and(fn () => $entry->delete())->toThrow(AuthorizationException::class);
});

// --- 4. Signalering --------------------------------------------------------------------------------------

test('only an open form whose deadline has passed is expired', function (FormStatus $status, bool $withdrawn, ?string $deadline, string $now, bool $expired) {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, $status, $deadline ? CarbonImmutable::parse($deadline, 'Europe/Amsterdam') : null);

    if ($withdrawn) {
        $form->withdrawn_at = now();
    }

    expect(app(FormDeadline::class)->isExpired($form, CarbonImmutable::parse($now, 'Europe/Amsterdam')))->toBe($expired);
})->with([
    'voor de deadline'        => [FormStatus::New, false, '2026-12-31 23:59', '2026-12-31 23:58', false],
    'precies op het tijdstip' => [FormStatus::New, false, '2026-12-31 23:59', '2026-12-31 23:59', false],
    'erna, nieuw'             => [FormStatus::New, false, '2026-12-31 23:59', '2027-01-01 00:00', true],
    'erna, deels ingevuld'    => [FormStatus::Step2_completed, false, '2026-12-31 23:59', '2027-01-01 00:00', true],
    'zonder deadline'         => [FormStatus::New, false, null, '2027-01-01 00:00', false],
    'voltooid'                => [FormStatus::Completed, false, '2026-12-31 23:59', '2027-01-01 00:00', false],
    'ingetrokken'             => [FormStatus::Step2_completed, true, '2026-12-31 23:59', '2027-01-01 00:00', false],
]);

test('the form lists show the date field and "Verlopen" until the date is moved or cleared', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00', 'Europe/Amsterdam'));
    [$anamnesis, $person, $lead] = fdAnamnesis();
    $form = fdForm($anamnesis, deadline: CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));
    $marker = 'De uiterste invuldatum is voorbij';

    $this->get(route('admin.anamnesis.edit', $anamnesis->id))
        ->assertOk()
        ->assertSee('Invullen vóór')
        ->assertSee('value="2026-12-31"', false)
        ->assertSee($marker);

    $overviewForm = fn () => collect(app(AnamnesisFormsOverviewBuilder::class)->buildForPerson($lead, $person->fresh(), 'lead')['active_forms'])->firstWhere('id', $form->id);
    expect($overviewForm()['deadline']['is_expired'])->toBeTrue()
        ->and($overviewForm()['deadline']['can_edit_deadline'])->toBeTrue();

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-01-10'])->assertOk()->assertJsonPath('data.is_expired', false);
    $this->get(route('admin.anamnesis.edit', $anamnesis->id))->assertDontSee($marker);

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => null])->assertOk();
    $this->get(route('admin.anamnesis.edit', $anamnesis->id))->assertDontSee($marker);
    expect($overviewForm()['deadline']['is_expired'])->toBeFalse();
});

test('without edit permission the list shows the date read-only', function () {
    [$anamnesis, $person, $lead] = fdAnamnesis();
    $form = fdForm($anamnesis, deadline: CarbonImmutable::parse('2027-12-31 23:59', 'Europe/Amsterdam'));
    $this->actingAs(fdUser(['leads', 'leads.view']), 'user');

    $entry = collect(app(AnamnesisFormsOverviewBuilder::class)->buildForPerson($lead, $person, 'lead')['active_forms'])->firstWhere('id', $form->id);

    expect($entry['deadline']['can_edit_deadline'])->toBeFalse()
        ->and($entry['deadline']['deadline_label'])->toBe('31-12-2027 23:59');
});

test('an expired form can still be completed and its status is not changed by the deadline', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Europe/Amsterdam'));
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis, FormStatus::Step1_completed, CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    expect($form->fresh()->gvl_form_status)->toBe(FormStatus::Step1_completed);

    app(GvlFormService::class)->updateStatus($form->gvl_form_id, FormStatus::Completed);

    expect($form->fresh()->gvl_form_status)->toBe(FormStatus::Completed)
        ->and(app(FormDeadline::class)->isExpired($form->fresh()))->toBeFalse();
});
