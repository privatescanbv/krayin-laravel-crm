<?php

use App\Enums\ActivityType;
use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Exceptions\GvlFormNotAllowedException;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
use App\Services\Anamnesis\AnamnesisGvlFormReuseService;
use App\Services\Anamnesis\FormAuditChain;
use App\Services\Anamnesis\FormDeadline;
use App\Services\Anamnesis\GvlAuditLogger;
use App\Services\Anamnesis\GvlFormService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Core\Models\CoreConfig;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Group;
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

test('the migration of the audit chain heads adds and removes them, once per chain', function () {
    $migration = require base_path('database/migrations/2026_12_17_190000_create_form_audit_chain_heads.php');
    $heads = fn () => CoreConfig::where('code', 'like', FormAuditChain::HEAD_PREFIX.'%')->pluck('code')->sort()->values()->all();

    $migration->down();
    expect($heads())->toBe([]);

    $migration->up();
    $migration->up();
    expect($heads())->toBe(['audit_chain.form_deadline', 'audit_chain.form_deadline_setting', 'audit_chain.forms'])
        ->and(app(FormAuditChain::class)->verify())->toBe(['records' => [], 'chains' => []]);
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
    [$anamnesis, $person] = fdAnamnesis(Person::factory()->create(['first_name' => 'Fictieve', 'last_name' => 'Testpatiënt']));
    $form = fdForm($anamnesis, $status, CarbonImmutable::parse('2026-12-31 23:59', 'Europe/Amsterdam'));

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])
        ->assertOk()
        ->assertJsonPath('data.deadline', '2027-07-01');

    $log = fdFormLog($form);

    expect(fdRawDeadline($form))->toBe('2027-07-01 21:59:00')
        ->and($form->fresh()->deadline_at->format('d-m-Y H:i'))->toBe('01-07-2027 23:59')
        ->and($log)->toHaveCount(1)
        ->and($log[0]->user_id)->toBe($this->admin->id)
        ->and($log[0]->lead_id)->toBeNull()
        ->and($log[0]->additional['subject_type'])->toBe('lead')
        ->and($log[0]->additional['subject_id'])->toBe($anamnesis->lead_id)
        ->and($log[0]->title)->toBe('GVL deadline gewijzigd: 31-12-2026 23:59 → 01-07-2027 23:59')
        ->and($log[0]->title)->not->toContain($person->last_name)
        ->and(json_encode($log[0]->additional))->not->toContain($person->last_name)
        ->and($log[0]->additional['audit'])->toBe(Activity::AUDIT_FORM_DEADLINE)
        ->and($log[0]->isRestrictedAudit())->toBeTrue()
        ->and($log[0]->additional['old']['value'])->toBe('2026-12-31T22:59:00+00:00')
        ->and($log[0]->additional['new']['value'])->toBe('2027-07-01T21:59:00+00:00')
        ->and($log[0]->additional['actor']['id'])->toBe($this->admin->id)
        ->and($log[0]->additional['occurred_at'])->not->toBeNull();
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

// --- Herstel bevindingen Architect (op b889b3f) ----------------------------------------------------------

function fdScopedUser(string $viewPermission, array $permissions = ['leads', 'leads.view', 'leads.edit'])
{
    $role = Role::create(['name' => 'Fictieve rol '.uniqid(), 'permission_type' => 'custom', 'permissions' => $permissions]);

    return makeUser(['role_id' => $role->id, 'view_permission' => $viewPermission]);
}

function fdOwnedBy(Lead $lead, ?int $userId): void
{
    $lead->forceFill(['user_id' => $userId])->saveQuietly();
}

test('a user limited to own leads cannot change the deadline on a lead of a colleague, also not with the right ids', function () {
    [$anamnesis, , $lead] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $colleague = makeUser();
    fdOwnedBy($lead, $colleague->id);
    $this->actingAs(fdScopedUser('individual'), 'user');

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertForbidden();
    $this->post(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertForbidden();

    expect(fdRawDeadline($form))->toBeNull()
        ->and(fdFormLog($form))->toHaveCount(0);
});

test('a user limited to own leads can change the deadline on an own lead', function () {
    [$anamnesis, , $lead] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $user = fdScopedUser('individual');
    fdOwnedBy($lead, $user->id);
    $this->actingAs($user, 'user');

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertOk();

    expect(fdRawDeadline($form))->toBe('2027-07-01 21:59:00');
});

test('a group-scoped user can change a lead of a group member, not of somebody outside the group', function () {
    $group = Group::create(['name' => 'Fictieve groep '.uniqid()]);
    $user = fdScopedUser('group');
    $member = makeUser();
    $user->groups()->attach($group->id);
    $member->groups()->attach($group->id);

    [$inGroup, , $groupLead] = fdAnamnesis();
    [$outside, , $otherLead] = fdAnamnesis();
    fdOwnedBy($groupLead, $member->id);
    fdOwnedBy($otherLead, makeUser()->id);
    $inGroupForm = fdForm($inGroup);
    $outsideForm = fdForm($outside, formId: '901');
    $this->actingAs($user, 'user');

    $this->postJson(fdDeadlineUrl($inGroup, $inGroupForm), ['deadline' => '2027-07-01'])->assertOk();
    $this->postJson(fdDeadlineUrl($outside, $outsideForm), ['deadline' => '2027-07-01'])->assertForbidden();

    expect(fdRawDeadline($inGroupForm))->not->toBeNull()
        ->and(fdRawDeadline($outsideForm))->toBeNull();
});

test('the service checks the scope on the current coupling inside the transaction', function () {
    [$anamnesis, , $lead] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $user = fdScopedUser('individual');
    fdOwnedBy($lead, $user->id);
    $this->actingAs($user, 'user');

    // After the request was authorized the dossier went to a colleague.
    fdOwnedBy($lead, makeUser()->id);

    expect(fn () => app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam')))
        ->toThrow(AuthorizationException::class);

    expect(fdRawDeadline($form))->toBeNull()
        ->and(fdFormLog($form))->toHaveCount(0);
});

test('the configuration refuses fields that are not in the server definition and saves nothing', function (array $extra, string $errorKey) {
    $fields = collect(array_keys(FD_DEFAULTS))->map(fn (string $name) => ['name' => $name])->all();

    $this->post(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), array_replace_recursive([
        'keys'  => [json_encode(['key' => 'forms.deadline.days', 'fields' => $fields])],
        'forms' => ['deadline' => ['days' => ['privatescan' => '30'] + FD_DEFAULTS]],
    ], $extra))->assertSessionHasErrors($errorKey);

    expect(CoreConfig::where('code', 'like', 'forms.%')->count())->toBe(0)
        ->and(CoreConfig::where('code', 'like', 'fictief%')->count())->toBe(0)
        ->and(fdSettingLog())->toHaveCount(0);
})->with([
    'onbekend veld'            => [['fictief' => ['veld' => 'x']], 'fictief.veld'],
    'onbekend veld in groep'   => [['forms' => ['deadline' => ['days' => ['fictief' => '3']]]], 'forms.deadline.days.fictief'],
    'delete op een getalveld'  => [['forms' => ['deadline' => ['days' => ['hernianarcose' => ['delete' => '1']]]]], 'forms.deadline.days.hernianarcose'],
    'geneste waarde'           => [['forms' => ['deadline' => ['days' => ['hernianarcose' => ['x' => '-5']]]]], 'forms.deadline.days.hernianarcose'],
]);

test('a nested delete cannot reset a saved deadline setting to its default', function () {
    fdSaveSettings(['privatescan' => '0'])->assertSessionHasNoErrors();

    $this->post(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), [
        'forms' => ['deadline' => ['days' => ['privatescan' => ['delete' => '1']]]],
    ])->assertSessionHasErrors('forms.deadline.days.privatescan');

    expect(app(FormDeadline::class)->days(FormType::PrivateScan))->toBeNull();
});

test('an explicit null is stored as an empty, switched-off setting without a database error', function () {
    $this->postJson(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), [
        'forms' => ['deadline' => ['days' => ['privatescan' => null] + FD_DEFAULTS]],
    ])->assertRedirect();

    expect(CoreConfig::where('code', 'forms.deadline.days.privatescan')->value('value'))->toBe('')
        ->and(app(FormDeadline::class)->days(FormType::PrivateScan))->toBeNull()
        ->and(fdSettingLog())->toHaveCount(1);
});

test('other configuration pages still save as before', function () {
    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'settings']), [
        'general' => ['settings' => ['menu_color' => ['brand_color' => '#123456']]],
    ])->assertSessionHasNoErrors();

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'magic_ai']), [
        'general' => ['magic_ai' => ['settings' => ['enable' => '0', 'other_model' => null]]],
    ])->assertSessionHasNoErrors();

    expect(CoreConfig::where('code', 'general.settings.menu_color.brand_color')->value('value'))->toBe('#123456')
        ->and(CoreConfig::where('code', 'general.magic_ai.settings.enable')->value('value'))->toBe('0')
        ->and(CoreConfig::where('code', 'general.magic_ai.settings.other_model')->value('value'))->toBe('')
        ->and(fdSettingLog()->pluck('title')->all())->toBe([]);
});

test('invalid configuration input is not flashed to the session', function () {
    $this->post(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), [
        'forms'   => ['deadline' => ['days' => ['privatescan' => 'FICTIEF-GEHEIM-123'] + FD_DEFAULTS]],
        'general' => ['magic_ai' => ['settings' => ['api_key' => 'FICTIEVE-SLEUTEL']]],
        'fictief' => 'FICTIEVE-EXTRA',
    ])->assertSessionHasErrors('forms.deadline.days.privatescan');

    expect(session()->getOldInput())->toBe([])
        ->and(json_encode(session()->all()))->not->toContain('FICTIEF-GEHEIM')
        ->and(json_encode(session()->all()))->not->toContain('FICTIEVE-SLEUTEL')
        ->and(json_encode(session()->all()))->not->toContain('FICTIEVE-EXTRA');
});

test('an invalid deadline posted as a normal form is not flashed to the session', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);

    $this->post(fdDeadlineUrl($anamnesis, $form), ['deadline' => 'FICTIEF-GEHEIM-123', 'extra' => 'FICTIEVE-EXTRA'])
        ->assertSessionHasErrors('deadline');

    expect(session()->getOldInput())->toBe([])
        ->and(json_encode(session()->all()))->not->toContain('FICTIEF-GEHEIM')
        ->and(json_encode(session()->all()))->not->toContain('FICTIEVE-EXTRA');
});

test('deadline audit records are protected: they cannot be forged, changed or removed', function () {
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));

    $setting = fdSettingLog()->sole();
    $formEntry = fdFormLog($form)->sole();

    expect($setting->additional['audit'])->toBe(Activity::AUDIT_FORM_DEADLINE_SETTING)
        ->and($formEntry->additional['audit'])->toBe(Activity::AUDIT_FORM_DEADLINE)
        ->and($setting->isProtectedAudit())->toBeTrue()
        ->and(fn () => $setting->update(['title' => 'anders']))->toThrow(AccessDeniedHttpException::class)
        ->and(fn () => $formEntry->delete())->toThrow(AuthorizationException::class)
        ->and(fn () => Activity::create(['type' => ActivityType::SYSTEM, 'title' => 'vervalst', 'additional' => ['audit' => Activity::AUDIT_FORM_DEADLINE]]))
        ->toThrow(AccessDeniedHttpException::class);

    $this->putJson(route('admin.activities.update', $formEntry->id), ['title' => 'anders'])->assertForbidden();
});

test('opening a form list is only recorded during impersonation, restricted, with both actor ids', function () {
    [$anamnesis, $person] = fdAnamnesis();
    fdForm($anamnesis);
    $viewLog = fn () => Activity::where('additional->audit', Activity::AUDIT_FORMS)->get();

    $this->get(route('admin.anamnesis.edit', $anamnesis->id))->assertOk();
    expect($viewLog())->toHaveCount(0);

    $this->withSession(['impersonating' => ['type' => 'patient', 'person_id' => $person->id, 'person_name' => 'Fictieve Patiënt', 'admin_id' => $this->admin->id]])
        ->get(route('admin.anamnesis.edit', $anamnesis->id))
        ->assertOk();

    $entry = $viewLog()->sole();

    expect($entry->isRestrictedAudit())->toBeTrue()
        ->and($entry->user_id)->toBe($this->admin->id)
        ->and($entry->additional['actor']['id'])->toBe($this->admin->id)
        ->and($entry->additional['impersonating'])->toBe(['type' => 'patient', 'person_id' => $person->id])
        ->and($entry->additional['subject_id'])->toBe($anamnesis->id)
        ->and($entry->lead_id)->toBeNull()
        ->and($entry->person_id)->toBeNull()
        ->and($entry->title)->not->toContain($person->last_name);
});

test('a save of the configuration that cannot get its turn changes nothing and writes no logboek entry', function () {
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('block')->andThrow(new LockTimeoutException);
    Cache::partialMock()->shouldReceive('lock')->with('core-config:save', Mockery::any())->andReturn($lock);

    fdSaveSettings(['privatescan' => '21'])
        ->assertRedirect()
        ->assertSessionHasErrors('configuration')
        ->assertSessionHas('error');

    expect(CoreConfig::where('code', 'like', 'forms.%')->count())->toBe(0)
        ->and(fdSettingLog())->toHaveCount(0)
        ->and(session()->getOldInput())->toBe([]);
});

test('saves of the configuration are serialized through one lock', function () {
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('block')->once()->andReturnUsing(fn (int $seconds, callable $callback) => $callback());
    Cache::partialMock()->shouldReceive('lock')->once()->with('core-config:save', Mockery::any())->andReturn($lock);

    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();

    expect(app(FormDeadline::class)->days(FormType::PrivateScan))->toBe(21)
        ->and(CoreConfig::where('code', 'forms.deadline.days.privatescan')->count())->toBe(1)
        ->and(fdSettingLog())->toHaveCount(1);
});

// --- Herstel bevindingen Architect (op 8572361) ----------------------------------------------------------

/**
 * @return array{0: Anamnesis, 1: Model}
 */
function fdDossierAnamnesis(string $level, ?int $ownerId): array
{
    $person = Person::factory()->create();
    $lead = Lead::factory()->create(['user_id' => $ownerId]);
    $sales = SalesLead::factory()->create(['lead_id' => $lead->id, 'user_id' => $ownerId]);
    $order = Order::factory()->create(['sales_lead_id' => $sales->id, 'user_id' => $ownerId]);

    [$dossier, $attributes] = match ($level) {
        'order' => [$order, ['order_id' => $order->id, 'lead_id' => null]],
        'sales' => [$sales, ['sales_id' => $sales->id, 'lead_id' => null]],
        default => [$lead, ['lead_id' => $lead->id]],
    };

    $dossier->forceFill(['user_id' => $ownerId])->saveQuietly();

    return [Anamnesis::factory()->create($attributes + ['person_id' => $person->id]), $dossier];
}

const FD_DOSSIER_PERMISSIONS = ['leads', 'leads.view', 'leads.edit', 'sales-leads', 'sales-leads.view', 'sales-leads.edit', 'orders', 'orders.view', 'orders.edit'];

test('a group-scoped user without group members is not treated as global', function (string $level) {
    $user = fdScopedUser('group', FD_DOSSIER_PERMISSIONS);
    [$anamnesis] = fdDossierAnamnesis($level, makeUser()->id);
    $form = fdForm($anamnesis);
    $this->actingAs($user, 'user');

    expect(bouncer()->getAuthorizedUserIds())->toBe([]);

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertForbidden();

    expect(fn () => app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::now()))->toThrow(AuthorizationException::class)
        ->and(fdRawDeadline($form))->toBeNull()
        ->and(fdFormLog($form))->toHaveCount(0);
})->with(['lead' => 'lead', 'sales' => 'sales', 'order' => 'order']);

test('a scoped user cannot change the deadline on a dossier without owner, a global user can', function (string $level, string $viewPermission, bool $allowed) {
    [$anamnesis] = fdDossierAnamnesis($level, null);
    $form = fdForm($anamnesis);
    $this->actingAs(fdScopedUser($viewPermission, FD_DOSSIER_PERMISSIONS), 'user');

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertStatus($allowed ? 200 : 403);

    expect(fdRawDeadline($form) !== null)->toBe($allowed)
        ->and(fdFormLog($form))->toHaveCount($allowed ? 1 : 0);
})->with([
    'eigen leads, lead zonder eigenaar'   => ['lead', 'individual', false],
    'groep, sales zonder eigenaar'        => ['sales', 'group', false],
    'eigen leads, order zonder eigenaar'  => ['order', 'individual', false],
    'globaal, lead zonder eigenaar'       => ['lead', 'global', true],
    'globaal, order zonder eigenaar'      => ['order', 'global', true],
]);

test('a scoped user cannot change the deadline on a sales or order dossier of a colleague, but can on an own one', function (string $level) {
    $user = fdScopedUser('individual', FD_DOSSIER_PERMISSIONS);
    [$own] = fdDossierAnamnesis($level, $user->id);
    [$other] = fdDossierAnamnesis($level, makeUser()->id);
    $ownForm = fdForm($own);
    $otherForm = fdForm($other, formId: '901');
    $this->actingAs($user, 'user');

    $this->postJson(fdDeadlineUrl($own, $ownForm), ['deadline' => '2027-07-01'])->assertOk();
    $this->postJson(fdDeadlineUrl($other, $otherForm), ['deadline' => '2027-07-01'])->assertForbidden();

    expect(fdRawDeadline($ownForm))->not->toBeNull()
        ->and(fdRawDeadline($otherForm))->toBeNull();
})->with(['sales' => 'sales', 'order' => 'order']);

test('the configuration refuses names with a literal dot or wildcard and stores nothing of them', function (array $payload, string $errorKey) {
    $this->postJson(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors($errorKey);

    expect(CoreConfig::where('code', 'like', 'forms.%')->count())->toBe(0)
        ->and(fdSettingLog())->toHaveCount(0)
        ->and(app(FormDeadline::class)->days(FormType::PrivateScan))->toBe(14);
})->with([
    'volledige sleutel met punten, tekst' => [['forms.deadline.days.privatescan' => 'FICTIEF-GEHEIM'], 'forms.deadline.days.privatescan'],
    'volledige sleutel, negatief'         => [['forms.deadline.days.privatescan' => '-5'], 'forms.deadline.days.privatescan'],
    'volledige sleutel, geldig getal'     => [['forms.deadline.days.privatescan' => '30'], 'forms.deadline.days.privatescan'],
    'deels met punten'                    => [['forms' => ['deadline.days' => ['privatescan' => 'FICTIEF']]], 'forms.deadline.days'],
    'jokerteken'                          => [['forms' => ['deadline' => ['days' => ['*' => 'FICTIEF']]]], 'forms.deadline.days.*'],
]);

test('the stored setting comes from the validated value', function () {
    $this->postJson(route('admin.configuration.store', ['slug' => 'forms', 'slug2' => 'deadline']), [
        'forms' => ['deadline' => ['days' => ['privatescan' => '21']]],
    ])->assertRedirect();

    expect(CoreConfig::where('code', 'forms.deadline.days.privatescan')->value('value'))->toBe('21')
        ->and(CoreConfig::where('code', 'like', 'forms.%')->count())->toBe(1);
});

test('deadline audit records are restricted: generic activity routes and lists only show them to global admins', function () {
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();
    [$anamnesis, , $lead] = fdAnamnesis();
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));
    $entries = [fdSettingLog()->sole(), fdFormLog($form)->sole()];

    $this->actingAs(fdUser(['activities', 'activities.view', 'activities.edit', 'leads', 'leads.view', 'leads.edit']), 'user');

    foreach ($entries as $entry) {
        expect($entry->isRestrictedAudit())->toBeTrue()
            ->and($entry->lead_id)->toBeNull();

        $this->get(route('admin.activities.edit', $entry->id))->assertForbidden();
        $this->get(route('admin.activities.view', $entry->id))->assertForbidden();
    }

    $systemTab = $this->getJson(route('admin.leads.activities.index', ['id' => $lead->id, 'tab' => 'system']))->assertOk()->json('data');
    $grid = $this->getJson(route('admin.activities.get'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records');
    $this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();

    // In the dossier log only a minimized "deadline gewijzigd" (see the dossier log tests below), never the full record.
    expect(collect($systemTab)->firstWhere('id', $entries[1]->id))->toMatchArray(['title' => 'GVL deadline gewijzigd', 'additional' => null])
        ->and(collect($grid)->pluck('id'))->not->toContain($entries[0]->id, $entries[1]->id);

    $this->actingAs($this->admin, 'user');
    $this->get(route('admin.activities.edit', $entries[1]->id))->assertOk();
    $logIds = collect($this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records'))->pluck('id');
    expect($logIds)->toContain($entries[0]->id, $entries[1]->id);
});

test('ordinary system activities stay visible in the dossier for users without global access', function () {
    [$anamnesis, , $lead] = fdAnamnesis();
    $form = fdForm($anamnesis);
    app(GvlAuditLogger::class)->log($form, 'aangemaakt');
    $this->actingAs(fdUser(['leads', 'leads.view']), 'user');

    $titles = collect($this->getJson(route('admin.leads.activities.index', ['id' => $lead->id, 'tab' => 'system']))->assertOk()->json('data'))->pluck('title');

    expect($titles->filter(fn (string $title) => str_contains($title, 'aangemaakt')))->not->toBeEmpty();
});

test('expired form audit records are purged per category, others and recent ones stay', function () {
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();
    [$anamnesis, $person] = fdAnamnesis();
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));
    $this->withSession(['impersonating' => ['type' => 'patient', 'person_id' => $person->id, 'person_name' => 'Fictieve Patiënt']])->get(route('admin.anamnesis.edit', $anamnesis->id))->assertOk();
    $viewed = Activity::where('additional->audit', Activity::AUDIT_FORMS)->sole();
    $ordinary = app(GvlAuditLogger::class)->log($form, 'aangemaakt');

    // 6 jaar later: de inzageregel (5 jaar) is verlopen, de deadlinehistorie (20 jaar) niet.
    $this->travel(6)->years();
    $this->artisan('crm:purge-form-audit')->assertSuccessful();

    expect(Activity::find($viewed->id))->toBeNull()
        ->and(fdSettingLog())->toHaveCount(1)
        ->and(fdFormLog($form))->toHaveCount(1)
        ->and(Activity::find($ordinary->id))->not->toBeNull();

    $this->travel(15)->years();
    $this->artisan('crm:purge-form-audit')->assertSuccessful();

    expect(fdSettingLog())->toHaveCount(0)
        ->and(fdFormLog($form))->toHaveCount(0)
        ->and(Activity::find($ordinary->id))->not->toBeNull();
});

test('a retention below one year is treated as one year', function () {
    config(['anamnesis.audit_retention_years.form_deadline' => 0]);
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();

    $this->travel(6)->months();
    $this->artisan('crm:purge-form-audit')->assertSuccessful();

    expect(fdSettingLog())->toHaveCount(1);
});

test('during impersonation deadline changes record both actor ids, outside it only the employee', function () {
    [$anamnesis, $person] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $session = ['impersonating' => ['type' => 'patient', 'person_id' => $person->id, 'person_name' => 'Fictieve Patiënt', 'admin_id' => $this->admin->id]];

    $this->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-07-01'])->assertOk();
    $this->withSession($session)->postJson(fdDeadlineUrl($anamnesis, $form), ['deadline' => '2027-08-01'])->assertOk();
    $this->withSession($session);
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();

    [$outside, $inside] = fdFormLog($form)->sortBy('id')->values()->all();
    $setting = fdSettingLog()->sole();

    expect($outside->additional)->not->toHaveKey('impersonating')
        ->and($inside->additional['actor']['id'])->toBe($this->admin->id)
        ->and($inside->additional['impersonating'])->toBe(['type' => 'patient', 'person_id' => $person->id])
        ->and($setting->additional['actor']['id'])->toBe($this->admin->id)
        ->and($setting->additional['impersonating'])->toBe(['type' => 'patient', 'person_id' => $person->id])
        ->and(json_encode($inside->additional))->not->toContain('Fictieve Patiënt');
});

test('viewing the deadline history is only recorded during impersonation, restricted, with both actor ids', function () {
    [$anamnesis, $person] = fdAnamnesis();
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));
    $entry = fdFormLog($form)->sole();
    $views = fn () => Activity::where('additional->action', 'history_viewed')->where('additional->audit', Activity::AUDIT_FORMS)->orderBy('id')->get();
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    $this->getJson(route('admin.settings.audit_log.index'), $ajax)->assertOk();
    $this->get(route('admin.activities.edit', $entry->id))->assertOk();
    expect($views())->toHaveCount(0);

    $this->withSession(['impersonating' => ['type' => 'clinic_user', 'user_id' => 4242, 'person_name' => 'Fictieve Kliniekgebruiker', 'admin_id' => $this->admin->id]]);
    $this->getJson(route('admin.settings.audit_log.index'), $ajax)->assertOk();
    $this->get(route('admin.activities.edit', $entry->id))->assertOk();

    [$log, $single] = $views()->all();

    expect($log->isRestrictedAudit())->toBeTrue()
        ->and($log->additional['subject_type'])->toBe(GvlAuditLogger::SUBJECT_AUDIT_LOG)
        ->and($log->additional['actor']['id'])->toBe($this->admin->id)
        ->and($log->additional['impersonating'])->toBe(['type' => 'clinic_user', 'user_id' => 4242])
        ->and($single->additional['subject_type'])->toBe(GvlAuditLogger::SUBJECT_ACTIVITY)
        ->and($single->additional['subject_id'])->toBe($entry->id)
        ->and($single->lead_id)->toBeNull();
});

// --- Architectuuradvies (op 6f56d8b): hashketen, categorieën, dossierlogboek -----------------------------

/**
 * One deadline change on a fresh dossier of the given level, made by the admin.
 *
 * @return array{0: Anamnesis, 1: Model, 2: AnamnesisGvlForm, 3: Activity}
 */
function fdDossierChange(string $level, string $date = '2027-07-01'): array
{
    [$anamnesis, $dossier] = fdDossierAnamnesis($level, getDefaultAdmin()->id);
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, app(FormDeadline::class)->endOfLocalDay($date));

    return [$anamnesis, $dossier, $form, fdFormLog($form)->sole()];
}

/**
 * @return Collection<int, object>
 */
function fdChainRows(string $chain): Collection
{
    return DB::table('activities')->where('additional->audit', $chain)->orderBy('id')->get()
        ->map(fn (object $row) => (object) ['id' => $row->id, 'chain' => json_decode($row->additional, true)['chain']]);
}

function fdChainIsIntact(): bool
{
    return app(FormAuditChain::class)->verify() === ['records' => [], 'chains' => []];
}

test('each audit category forms its own hash chain with contiguous sequence numbers', function () {
    [$anamnesis, $person] = fdAnamnesis();
    $form = fdForm($anamnesis);
    fdSaveSettings(['privatescan' => '21', 'hernianarcose' => '0'])->assertSessionHasNoErrors();
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, null);
    $this->withSession(['impersonating' => ['type' => 'patient', 'person_id' => $person->id, 'person_name' => 'Fictieve Patiënt']]);
    $this->get(route('admin.anamnesis.edit', $anamnesis->id))->assertOk();
    $this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

    foreach ([Activity::AUDIT_FORM_DEADLINE_SETTING, Activity::AUDIT_FORM_DEADLINE, Activity::AUDIT_FORMS] as $chain) {
        $rows = fdChainRows($chain);

        expect($rows->pluck('chain.sequence')->all())->toBe([1, 2])
            ->and($rows[0]->chain['previous_hash'])->toBe(FormAuditChain::GENESIS_HASH)
            ->and($rows[1]->chain['previous_hash'])->toBe($rows[0]->chain['hash']);
    }

    // Inzage van de deadlinehistorie valt onder inzage (5 jaar), niet onder de deadlinehistorie (20 jaar).
    expect(Activity::where('additional->action', 'history_viewed')->sole()->additional['audit'])->toBe(Activity::AUDIT_FORMS)
        ->and(fdChainIsIntact())->toBeTrue();

    $this->artisan('crm:verify-form-audit-integrity')->assertSuccessful();
});

test('a rolled back change leaves no audit record and does not move the chain head', function () {
    [$anamnesis] = fdAnamnesis();
    $form = fdForm($anamnesis);
    $heads = app(FormAuditChain::class)->heads();

    expect(fn () => DB::transaction(function () use ($form, $anamnesis) {
        app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));

        throw new RuntimeException('fictieve fout na de wijziging');
    }))->toThrow(RuntimeException::class);

    expect(fdRawDeadline($form))->toBeNull()
        ->and(fdFormLog($form))->toHaveCount(0)
        ->and(app(FormAuditChain::class)->heads())->toBe($heads);

    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, CarbonImmutable::parse('2027-07-01 23:59', 'Europe/Amsterdam'));

    expect(fdChainRows(Activity::AUDIT_FORM_DEADLINE)->sole()->chain['sequence'])->toBe(1)
        ->and(fdChainIsIntact())->toBeTrue();
});

test('manipulation of the form audit is detected', function (Closure $tamper, string $expect) {
    [, , $form] = fdDossierChange('lead');
    app(GvlFormService::class)->updateDeadline($form, $form->anamnesis_id, app(FormDeadline::class)->endOfLocalDay('2027-08-01'));
    app(GvlFormService::class)->updateDeadline($form, $form->anamnesis_id, null);
    $rows = fdChainRows(Activity::AUDIT_FORM_DEADLINE);
    expect($rows)->toHaveCount(3)->and(fdChainIsIntact())->toBeTrue();

    $tamper($rows);

    $result = app(FormAuditChain::class)->verify();

    match ($expect) {
        'second' => expect($result['records'])->toBe([$rows[1]->id]),
        'third'  => expect($result['records'])->toBe([$rows[2]->id]),
        'chain'  => expect($result['chains'])->toBe([Activity::AUDIT_FORM_DEADLINE]),
        'all'    => expect($result['records'])->toBe($rows->pluck('id')->all()),
    };

    $this->artisan('crm:verify-form-audit-integrity')->assertFailed();
})->with([
    'oude datum gewijzigd' => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[1]->id)->update([
        'additional' => str_replace('01-07-2027', '01-01-2027', DB::table('activities')->where('id', $rows[1]->id)->value('additional')),
    ]), 'second'],
    'titel gewijzigd'      => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[1]->id)->update(['title' => 'Fictief anders']), 'second'],
    'actor gewijzigd'      => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[1]->id)->update(['user_id' => makeUser()->id]), 'second'],
    'tijdstip gewijzigd'   => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[1]->id)->update(['created_at' => '2020-01-01 10:00:00']), 'second'],
    'dossier gekoppeld'    => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[1]->id)->update(['order_id' => Order::factory()->create()->id]), 'second'],
    'middelste verwijderd' => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[1]->id)->delete(), 'third'],
    'laatste verwijderd'   => [fn (Collection $rows) => DB::table('activities')->where('id', $rows[2]->id)->delete(), 'chain'],
    'alles verwijderd'     => [fn (Collection $rows) => DB::table('activities')->whereIn('id', $rows->pluck('id'))->delete(), 'chain'],
    'eindpunt teruggezet'  => [function (Collection $rows) {
        $value = json_decode(DB::table('core_config')->where('code', 'audit_chain.form_deadline')->value('value'), true);
        $value['head']['last_sequence'] = 2;
        $value['head']['last_hash'] = $rows[1]->chain['hash'];
        DB::table('activities')->where('id', $rows[2]->id)->delete();
        DB::table('core_config')->where('code', 'audit_chain.form_deadline')->update(['value' => json_encode($value)]);
    }, 'chain'],
    'eindpunt verwijderd'  => [fn () => DB::table('core_config')->where('code', 'audit_chain.form_deadline')->delete(), 'chain'],
    'andere sleutel'       => [fn () => config(['anamnesis.audit_chain_key' => 'fictieve-andere-sleutel']), 'all'],
]);

test('a forged record inserted into the chain is detected', function () {
    [, , , $entry] = fdDossierChange('lead');
    $forged = json_decode(DB::table('activities')->where('id', $entry->id)->value('additional'), true);
    $forged['chain']['sequence'] = 2;
    $forged['chain']['previous_hash'] = $forged['chain']['hash'];

    $id = DB::table('activities')->insertGetId(['type' => 'system', 'title' => 'Vervalst', 'is_done' => 1, 'additional' => json_encode($forged), 'created_at' => now(), 'updated_at' => now()]);

    expect(app(FormAuditChain::class)->verify())->toBe(['records' => [$id], 'chains' => [Activity::AUDIT_FORM_DEADLINE]]);
});

test('the purge keeps a checkpoint so the remaining chain still verifies and continues', function () {
    fdDossierChange('lead');
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();

    $this->travel(18)->years();
    fdDossierChange('order');

    $this->travel(3)->years();
    $this->artisan('crm:purge-form-audit')->assertSuccessful();

    // Na 21 jaar: de eerste deadlinewijziging en de instelling (7 jaar) zijn weg, de wijziging van 3 jaar geleden niet.
    $remaining = fdChainRows(Activity::AUDIT_FORM_DEADLINE);
    expect($remaining->pluck('chain.sequence')->all())->toBe([2])
        ->and(fdChainRows(Activity::AUDIT_FORM_DEADLINE_SETTING))->toHaveCount(0)
        ->and(fdChainIsIntact())->toBeTrue();

    fdDossierChange('sales');

    expect(fdChainRows(Activity::AUDIT_FORM_DEADLINE)->pluck('chain.sequence')->all())->toBe([2, 3])
        ->and(fdChainIsIntact())->toBeTrue();
    $this->artisan('crm:verify-form-audit-integrity')->assertSuccessful();
});

test('the purge removes nothing when a chain does not verify', function () {
    [, , , $entry] = fdDossierChange('lead');
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();
    DB::table('activities')->where('id', $entry->id)->update(['title' => 'Fictief gemanipuleerd']);

    $this->travel(25)->years();
    $this->artisan('crm:purge-form-audit')->assertFailed();

    expect(fdChainRows(Activity::AUDIT_FORM_DEADLINE))->toHaveCount(1)
        ->and(fdChainRows(Activity::AUDIT_FORM_DEADLINE_SETTING))->toHaveCount(1);
});

test('the retention of the setting history is configured separately', function () {
    config(['anamnesis.audit_retention_years.form_deadline_setting' => 2]);
    fdSaveSettings(['privatescan' => '21'])->assertSessionHasNoErrors();
    fdDossierChange('lead');

    $this->travel(3)->years();
    $this->artisan('crm:purge-form-audit')->assertSuccessful();

    expect(fdChainRows(Activity::AUDIT_FORM_DEADLINE_SETTING))->toHaveCount(0)
        ->and(fdChainRows(Activity::AUDIT_FORM_DEADLINE))->toHaveCount(1);
});

const FD_DOSSIER_LOG_ROUTES = [
    'lead'  => 'admin.leads.activities.index',
    'sales' => 'admin.sales-leads.activities.index',
    'order' => 'admin.orders.activities.index',
];

const FD_DOSSIER_VIEW_PERMISSIONS = ['leads', 'leads.view', 'sales-leads', 'sales-leads.view', 'orders', 'orders.view', 'contacts', 'contacts.persons', 'contacts.persons.view'];

test('the dossier log shows dossier users one minimized "deadline gewijzigd", global admins the full record', function (string $level) {
    [$anamnesis, $dossier, , $entry] = fdDossierChange($level);
    $url = route(FD_DOSSIER_LOG_ROUTES[$level], ['id' => $dossier->id, 'tab' => 'system']);

    $this->actingAs(fdUser([...FD_DOSSIER_VIEW_PERMISSIONS, 'activities', 'activities.view', 'activities.edit']), 'user');
    $item = collect($this->getJson($url)->assertOk()->json('data'))->where('id', $entry->id)->sole();

    expect($item['title'])->toBe('GVL deadline gewijzigd')
        ->and($item['additional'])->toBeNull()
        ->and($item['comment'])->toBeNull()
        ->and(json_encode($item))->not->toContain('01-07-2027')->not->toContain('2027-07-01');

    $this->get(route('admin.activities.edit', $entry->id))->assertForbidden();

    $this->actingAs($this->admin, 'user');
    $full = collect($this->getJson($url)->assertOk()->json('data'))->where('id', $entry->id)->sole();

    expect($full['title'])->toContain('deadline gewijzigd: geen deadline → 01-07-2027 23:59')
        ->and($full['additional']['new']['label'])->toBe('01-07-2027 23:59')
        ->and(fdFormLog(AnamnesisGvlForm::find($entry->additional['gvl_form_record_id'])))->toHaveCount(1);
})->with(['lead' => 'lead', 'sales' => 'sales', 'order' => 'order']);

test('the deadline change of a dossier does not show up in the log of another dossier', function () {
    [, , , $entry] = fdDossierChange('lead');
    [, $otherLead] = fdDossierAnamnesis('lead', $this->admin->id);

    $ids = collect($this->getJson(route('admin.leads.activities.index', ['id' => $otherLead->id, 'tab' => 'system']))->assertOk()->json('data'))->pluck('id');

    expect($ids)->not->toContain($entry->id);
});

test('the person log shows the deadline changes of its lead, sales and order dossiers minimized', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create(['user_id' => $this->admin->id]);
    $lead->attachPersons([$person->id]);
    $anamnesis = Anamnesis::where('lead_id', $lead->id)->where('person_id', $person->id)->firstOrFail();
    $form = fdForm($anamnesis);
    app(GvlFormService::class)->updateDeadline($form, $anamnesis->id, app(FormDeadline::class)->endOfLocalDay('2027-07-01'));
    $entry = fdFormLog($form)->sole();

    $this->actingAs(fdUser(FD_DOSSIER_VIEW_PERMISSIONS), 'user');
    $item = collect($this->getJson(route('admin.contacts.persons.activities.index', ['id' => $person->id, 'tab' => 'system']))->assertOk()->json('data'))
        ->where('id', $entry->id)->sole();

    expect($item['title'])->toBe('GVL deadline gewijzigd')->and($item['additional'])->toBeNull();
});

test('viewing a dossier log with deadline changes is only recorded during impersonation, with both actor ids', function () {
    [, $dossier] = fdDossierChange('order');
    $url = route('admin.orders.activities.index', ['id' => $dossier->id, 'tab' => 'system']);
    $views = fn () => Activity::where('additional->audit', Activity::AUDIT_FORMS)->where('additional->action', 'history_viewed')->get();

    $this->getJson($url)->assertOk();
    expect($views())->toHaveCount(0);

    $this->withSession(['impersonating' => ['type' => 'patient', 'person_id' => 4242, 'person_name' => 'Fictieve Patiënt']])->getJson($url)->assertOk();

    $view = $views()->sole();
    expect($view->additional['subject_type'])->toBe('order')
        ->and($view->additional['subject_id'])->toBe($dossier->id)
        ->and($view->additional['actor']['id'])->toBe($this->admin->id)
        ->and($view->additional['impersonating'])->toBe(['type' => 'patient', 'person_id' => 4242])
        ->and($view->order_id)->toBeNull()
        ->and(json_encode($view->additional))->not->toContain('Fictieve Patiënt');
});
