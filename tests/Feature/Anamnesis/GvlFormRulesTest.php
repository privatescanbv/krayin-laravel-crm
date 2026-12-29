<?php

namespace Tests\Feature\Anamnesis;

use App\Enums\ActivityType;
use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Exceptions\GvlFormNotAllowedException;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\SalesLead;
use App\Services\Anamnesis\GvlFormService;
use App\Support\LeadReference;
use Database\Seeders\TestSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\LeadRepository;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');

    config([
        'services.portal.patient.api_url'   => 'http://forms',
        'services.portal.patient.api_token' => 'test-token',
    ]);
});

/**
 * @return array{0: Anamnesis, 1: Person, 2: Lead}
 */
function gvlAnamnesis(?Person $person = null): array
{
    $person ??= Person::factory()->create();
    $lead = Lead::factory()->create();
    $lead->attachPersons([$person->id]);

    return [Anamnesis::where('lead_id', $lead->id)->where('person_id', $person->id)->firstOrFail(), $person, $lead];
}

function gvlForm(Anamnesis $anamnesis, string $formId, FormStatus $status = FormStatus::New): AnamnesisGvlForm
{
    return AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => $formId,
        'gvl_form_status' => $status,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);
}

function fakeFormCreation(int $formId = 700, int $status = 201): void
{
    Http::fake([
        'http://forms/api/forms' => Http::response([
            'data'     => ['id' => $formId],
            'form_url' => "https://forms.example.com/forms/{$formId}/step/1",
            'existing' => $status === 200,
        ], $status),
        'http://forms/api/forms/*' => Http::response([], 200),
    ]);
}

function gvlAudit(string $verb): ?Activity
{
    return Activity::where('type', ActivityType::SYSTEM)->where('title', 'like', "% {$verb}:%")->latest('id')->first();
}

test('a second click creates neither a second portal form nor a second link', function () {
    fakeFormCreation();
    [$anamnesis] = gvlAnamnesis();
    $url = route('admin.anamnesis.gvl-form.attach', $anamnesis->id);

    $this->postJson($url)->assertOk();
    $this->postJson($url, ['force' => true])
        ->assertStatus(422)
        ->assertJsonPath('message', 'GVL staat al op deze anamnese. Verwijder dat formulier eerst.');

    expect($anamnesis->gvlForms()->count())->toBe(1);
    Http::assertSentCount(1);
});

test('a completed form blocks a new one of the same type on that anamnesis only', function () {
    fakeFormCreation();
    [$anamnesis, $person] = gvlAnamnesis();
    gvlForm($anamnesis, '1', FormStatus::Completed);
    [$other] = gvlAnamnesis($person);

    $this->postJson(route('admin.anamnesis.gvl-form.attach', $anamnesis->id))->assertStatus(422);
    $this->postJson(route('admin.anamnesis.gvl-form.attach', $other->id))->assertOk();
});

test('the database refuses a duplicate even outside the service', function (bool $sameAnamnesis) {
    [$anamnesis, $person] = gvlAnamnesis();
    gvlForm($anamnesis, '1');

    gvlForm($sameAnamnesis ? $anamnesis : gvlAnamnesis($person)[0], '2');
})->with(['same anamnesis' => true, 'second open form elsewhere' => false])
    ->throws(UniqueConstraintViolationException::class);

test('an anamnesis with forms cannot silently disappear', function () {
    [$anamnesis] = gvlAnamnesis();
    gvlForm($anamnesis, '1', FormStatus::Completed);

    DB::table('anamnesis')->where('id', $anamnesis->id)->delete();
})->throws(QueryException::class);

test('only an empty form can be detached', function (FormStatus $status) {
    Http::fake();
    [$anamnesis] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1', $status);

    $this->deleteJson(route('admin.anamnesis.gvl-form.detach', [$anamnesis->id, $form->id]))->assertStatus(422);

    expect($form->fresh())->not->toBeNull();
    Http::assertNothingSent();
})->with([FormStatus::Step1_completed, FormStatus::Step3_completed, FormStatus::Completed]);

test('a (partly) filled form can be withdrawn and keeps its data', function (FormStatus $status) {
    Http::fake();
    [$anamnesis] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1', $status);

    $this->postJson(route('admin.anamnesis.gvl-form.withdraw', [$anamnesis->id, $form->id]))
        ->assertOk()
        ->assertJsonPath('message', 'Formulier is ingetrokken.');

    $form->refresh();
    expect($form->isWithdrawn())->toBeTrue()
        ->and($form->gvl_form_status)->toBe($status)
        ->and($form->open_slot)->toBeNull()
        ->and(gvlAudit('ingetrokken'))->not->toBeNull();
    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'http://forms/api/forms/1/withdraw');
})->with([FormStatus::Step1_completed, FormStatus::Completed]);

test('a form stays active when Forms refuses to withdraw it', function () {
    Http::fake(['http://forms/api/forms/*' => Http::response(['message' => 'Server Error'], 500)]);
    [$anamnesis] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1', FormStatus::Step1_completed);

    $this->postJson(route('admin.anamnesis.gvl-form.withdraw', [$anamnesis->id, $form->id]))->assertStatus(502);

    expect($form->fresh()->isWithdrawn())->toBeFalse();
});

test('an empty or already withdrawn form cannot be withdrawn', function () {
    Http::fake();
    [$anamnesis] = gvlAnamnesis();
    $empty = gvlForm($anamnesis, '1');
    $url = fn (AnamnesisGvlForm $form) => route('admin.anamnesis.gvl-form.withdraw', [$anamnesis->id, $form->id]);

    $this->postJson($url($empty))->assertStatus(422);
    expect($empty->fresh()->isWithdrawn())->toBeFalse();

    $empty->delete();
    $filled = gvlForm($anamnesis, '2', FormStatus::Completed);
    app(GvlFormService::class)->withdraw($filled);

    $this->postJson($url($filled))->assertStatus(422)->assertJsonPath('message', 'Dit formulier is al ingetrokken.');
});

test('a withdrawn form must belong to the anamnesis in the url', function () {
    [$anamnesis, $person] = gvlAnamnesis();
    [$other] = gvlAnamnesis($person);
    $form = gvlForm($anamnesis, '1', FormStatus::Completed);

    $this->postJson(route('admin.anamnesis.gvl-form.withdraw', [$other->id, $form->id]))->assertForbidden();
    expect($form->fresh()->isWithdrawn())->toBeFalse();
});

test('a withdrawn form no longer blocks a new one on the same anamnesis or elsewhere', function (FormStatus $status, bool $sameAnamnesis) {
    fakeFormCreation();
    [$anamnesis, $person] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1', $status);
    $target = $sameAnamnesis ? $anamnesis : gvlAnamnesis($person)[0];

    $this->postJson(route('admin.anamnesis.gvl-form.attach', $target->id))->assertStatus(422);

    app(GvlFormService::class)->withdraw($form);

    $this->postJson(route('admin.anamnesis.gvl-form.attach', $target->id))->assertOk();
    expect($target->gvlForms()->whereNull('withdrawn_at')->count())->toBe(1);
})->with([
    'completed, same anamnesis'       => [FormStatus::Completed, true],
    'partly filled, same anamnesis'   => [FormStatus::Step2_completed, true],
    'partly filled, other anamnesis'  => [FormStatus::Step2_completed, false],
]);

test('a refusal by the forms app keeps the link and adopts the portal status', function () {
    Http::fake(['http://forms/api/forms/*' => Http::response(['message' => 'ingevuld', 'status' => 'step2'], 409)]);
    [$anamnesis] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1');

    $this->deleteJson(route('admin.anamnesis.gvl-form.detach', [$anamnesis->id, $form->id]))->assertStatus(422);

    expect($form->fresh()->gvl_form_status)->toBe(FormStatus::Step2_completed)
        ->and(gvlAudit('status gewijzigd')->additional['changes']['gvl_form_status'])->toBe(['old' => 'new', 'new' => 'step2']);
});

test('a form that no longer exists in the forms app can be detached and the log says why', function () {
    Http::fake(['http://forms/api/forms/*' => Http::response(['message' => 'Form request not found'], 404)]);
    [$anamnesis] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1');

    $this->deleteJson(route('admin.anamnesis.gvl-form.detach', [$anamnesis->id, $form->id]))->assertOk();

    expect($form->fresh())->toBeNull()
        ->and(gvlAudit('verwijderd')->comment)->toBe('formulier bestond niet meer in de Forms-app')
        ->and(gvlAudit('verwijderd')->additional['actor'])->toBe(['type' => 'user', 'id' => $this->admin->id, 'name' => $this->admin->name]);
});

test('a failed link removes the portal form that was just created, but never an existing one', function (int $status, int $deletes) {
    fakeFormCreation(700, $status);
    [$anamnesis] = gvlAnamnesis();
    AnamnesisGvlForm::creating(fn () => throw new \RuntimeException('database weg'));

    $this->postJson(route('admin.anamnesis.gvl-form.attach', $anamnesis->id))->assertStatus(500);

    expect(Http::recorded(fn ($request) => $request->method() === 'DELETE')->count())->toBe($deletes);
})->with(['nieuw' => [201, 1], 'bestaand' => [200, 0]]);

test('status updates from the webhook are logged with the webhook as actor', function () {
    config(['api.keys' => ['valid-api-key-123']]);
    [$anamnesis, $person] = gvlAnamnesis();
    gvlForm($anamnesis, '55');
    auth()->guard('user')->logout();

    $this->withHeaders(['X-API-KEY' => 'valid-api-key-123'])->putJson('/api/webhooks/event', [
        'entity_type' => 'forms',
        'id'          => '55',
        'action'      => 'STATUS_UPDATE',
        'status'      => 'step1',
        'url'         => 'https://forms.example.com/forms/55/step/1',
        'person_id'   => $person->id,
        'form_type'   => 'privatescan',
    ])->assertOk();

    expect(gvlAudit('status gewijzigd')->additional['actor'])->toBe(['type' => 'webhook']);
});

test('system activities cannot be edited or deleted', function () {
    [$anamnesis] = gvlAnamnesis();
    gvlForm($anamnesis, '1');
    $activity = gvlAudit('aangemaakt');

    $this->deleteJson(route('admin.activities.delete', $activity->id))->assertForbidden();
    expect(fn () => $activity->delete())->toThrow(AuthorizationException::class)
        ->and(fn () => $activity->update(['title' => 'anders']))->toThrow(AuthorizationException::class)
        ->and($activity->fresh())->not->toBeNull();
});

test('deleting the user or the lead keeps the audit trail', function () {
    $user = makeUser();
    [$anamnesis, , $lead] = gvlAnamnesis();
    $this->actingAs($user, 'user');
    gvlForm($anamnesis, '1');
    $activity = gvlAudit('aangemaakt');

    DB::table('users')->where('id', $user->id)->delete();
    $lead->delete();

    expect($activity->fresh())->not->toBeNull()
        ->and($activity->fresh()->user_id)->toBeNull()
        ->and($activity->fresh()->additional['actor']['name'])->toBe($user->name);
});

test('merging leads moves the forms to the kept anamnesis, drops empty duplicates and logs both', function () {
    Http::fake(['http://forms/api/forms/*' => Http::response([], 200)]);
    [$keep, $person, $primary] = gvlAnamnesis();
    [$drop, , $duplicate] = gvlAnamnesis($person);
    $completed = gvlForm($drop, '1', FormStatus::Completed);
    $empty = gvlForm($keep, '2');

    app(LeadRepository::class)->mergeLeads($primary->id, [$duplicate->id], [], [$person->id => $keep->id]);

    expect($completed->fresh()->anamnesis_id)->toBe($keep->id)
        ->and($empty->fresh())->toBeNull()
        ->and(Anamnesis::find($drop->id))->toBeNull()
        ->and(gvlAudit('verplaatst')->lead_id)->toBe($primary->id)
        ->and(gvlAudit('verwijderd')->comment)->toBe('dubbel bij samenvoegen');
});

test('merging persons leaves at most one open form per type', function () {
    Http::fake(['http://forms/api/forms/*' => Http::response([], 200)]);
    [$first, $primary] = gvlAnamnesis(Person::factory()->create(['keycloak_user_id' => null]));
    [$second, $duplicate] = gvlAnamnesis(Person::factory()->create(['keycloak_user_id' => null]));
    $inProgress = gvlForm($first, '1', FormStatus::Step1_completed);
    $empty = gvlForm($second, '2');

    app(PersonRepository::class)->mergePersons($primary->id, [$duplicate->id]);

    expect($empty->fresh())->toBeNull()
        ->and($inProgress->fresh()->open_slot)->toBe($primary->id.':privatescan');
});

test('merging persons is refused when the same type is being filled in twice', function () {
    Http::fake();
    [$first, $primary] = gvlAnamnesis(Person::factory()->create(['keycloak_user_id' => null]));
    [$second, $duplicate] = gvlAnamnesis(Person::factory()->create(['keycloak_user_id' => null]));
    gvlForm($first, '1', FormStatus::Step1_completed);
    gvlForm($second, '2', FormStatus::Step2_completed);

    expect(fn () => app(PersonRepository::class)->mergePersons($primary->id, [$duplicate->id]))
        ->toThrow(GvlFormNotAllowedException::class)
        ->and($duplicate->fresh()->trashed())->toBeFalse();
});

test('detaching a person from a lead keeps the anamnesis that holds a filled in form', function (FormStatus $status, bool $kept) {
    Http::fake(['http://forms/api/forms/*' => Http::response([], 200)]);
    [$anamnesis, $person, $lead] = gvlAnamnesis();
    gvlForm($anamnesis, '1', $status);

    $this->deleteJson(route('admin.leads.detach_person', [$lead->id, $person->id]))->assertOk();

    expect(Anamnesis::find($anamnesis->id) !== null)->toBe($kept);
})->with(['leeg' => [FormStatus::New, false], 'voltooid' => [FormStatus::Completed, true]]);

test('screens only offer types that are still allowed', function () {
    [$anamnesis, $person] = gvlAnamnesis();
    gvlForm($anamnesis, '1');
    $sales = SalesLead::factory()->create(['lead_id' => $anamnesis->lead_id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $sales->id, 'lead_id' => null, 'person_id' => $person->id]);

    $options = app(GvlFormService::class)->typeOptions($salesAnamnesis, FormType::manualCases());

    expect($options['allowed'])->toBe([FormType::HerniaNarcoseForm])
        ->and($options['blocked'][FormType::PrivateScan->value])->toContain('staat al open bij lead');

    $this->get(route('admin.anamnesis.edit', $anamnesis->id))
        ->assertOk()
        ->assertDontSee('<option value="privatescan"', false)
        ->assertSee('Verwijder dat formulier eerst.');
});

test('backfill writes the missing creation entry once, dated at the original link', function () {
    [$anamnesis] = gvlAnamnesis();
    $form = AnamnesisGvlForm::withoutEvents(fn () => gvlForm($anamnesis, '1'));
    DB::table('anamnesis_gvl_forms')->where('id', $form->id)->update(['created_at' => '2026-06-01 10:00:00']);
    auth()->guard('user')->logout();

    $this->artisan('gvl:backfill-audit')->assertSuccessful();
    $this->artisan('gvl:backfill-audit')->assertSuccessful();

    $entries = Activity::where('additional->gvl_form_record_id', $form->id)->get();

    expect($entries)->toHaveCount(1)
        ->and($entries->first()->created_at->format('Y-m-d H:i'))->toBe('2026-06-01 10:00')
        ->and($entries->first()->additional['actor']['type'])->toStartWith('console:');
});

test('cleanup removes only empty duplicates, and only when told to', function () {
    Http::fake(['http://forms/api/forms/*' => Http::response([], 200)]);
    [$anamnesis] = gvlAnamnesis();
    $completed = gvlForm($anamnesis, '1', FormStatus::Completed);
    $empty = AnamnesisGvlForm::forceCreate([
        'anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '2', 'gvl_form_type' => FormType::PrivateScan, 'duplicate_seq' => 1,
    ]);

    $this->artisan('gvl:cleanup-duplicates')->assertSuccessful();
    $this->artisan('gvl:cleanup-duplicates --execute --skip=2')->assertSuccessful();
    expect($empty->fresh())->not->toBeNull();

    $this->artisan('gvl:cleanup-duplicates --execute')->assertSuccessful();

    expect($empty->fresh())->toBeNull()
        ->and($completed->fresh())->not->toBeNull();
});

test('reconcile reports differences without changing anything', function () {
    [$anamnesis, $person] = gvlAnamnesis();
    gvlForm($anamnesis, '1');
    Http::fake(['http://forms/api/forms?after_id=0' => Http::response([
        'data'          => [['id' => 2, 'user_crm_id' => (string) $person->id, 'form_type' => 'privatescan', 'status' => 'completed']],
        'next_after_id' => null,
    ])]);

    $this->artisan('forms:reconcile')
        ->expectsOutputToContain('koppeling zonder formulier (1): 1')
        ->expectsOutputToContain('formulier zonder koppeling (1): 2')
        ->assertSuccessful();

    expect(AnamnesisGvlForm::count())->toBe(1);
});

test('only the service writes to the gvl form table', function () {
    $offenders = collect([app_path(), base_path('packages/Webkul')])
        ->flatMap(fn (string $directory) => File::allFiles($directory))
        ->filter(fn ($file) => $file->getExtension() === 'php'
            && ! str_contains($file->getPathname(), '/Migrations/')
            && $file->getFilename() !== 'GvlFormService.php')
        ->filter(fn ($file) => preg_match(
            '/AnamnesisGvlForm::(create|forceCreate|insert|upsert|updateOrCreate|firstOrCreate|destroy|withoutEvents)\b'
            .'|AnamnesisGvlForm::[^;]*->(update|delete|insert)\('
            .'|gvlForms\(\)[^;]*->(create|save|update|delete|insert)\('
            .'|table\(\s*[\'"]anamnesis_gvl_forms[\'"]/',
            $file->getContents()
        ) === 1)
        ->map(fn ($file) => $file->getPathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

test('an empty open form can be moved to this anamnesis, a started one cannot', function (FormStatus $status, int $code) {
    [$source, $person] = gvlAnamnesis();
    [$target] = gvlAnamnesis($person);
    $form = gvlForm($source, '1', $status);

    $this->postJson(route('admin.anamnesis.gvl-form.move', $target->id), ['source_gvl_form_record_id' => $form->id])
        ->assertStatus($code);

    expect($form->fresh()->anamnesis_id)->toBe($code === 200 ? $target->id : $source->id);
})->with(['leeg' => [FormStatus::New, 200], 'begonnen' => [FormStatus::Step1_completed, 422]]);

test('a form of another patient cannot be moved here', function () {
    [$source] = gvlAnamnesis();
    [$target] = gvlAnamnesis();
    $form = gvlForm($source, '1');

    $this->postJson(route('admin.anamnesis.gvl-form.move', $target->id), ['source_gvl_form_record_id' => $form->id])
        ->assertStatus(422);

    expect($form->fresh()->anamnesis_id)->toBe($source->id);
});

test('the overview shows one row per type with the action that fits', function () {
    [$source, $person] = gvlAnamnesis();
    [$target, , $lead] = gvlAnamnesis($person);
    $person->update(['keycloak_user_id' => 'kc-1']);
    gvlForm($source, '1');

    $this->blade(
        '<x-adminc::anamnesis.forms-overview :entity="$entity" entityType="lead" :person="$person" :effectiveAnamnesis="$anamnesis" :personHasPortalAccount="true" />',
        ['entity' => $lead, 'person' => $person, 'anamnesis' => $target],
    )
        ->assertSee('Staat klaar bij')
        ->assertSee('Verplaats hierheen')
        ->assertSee('Narcose')
        ->assertSee('Nog niet toegevoegd.')
        ->assertSee('Nieuwe vragenlijst');
});

test('a form on a deleted lead gets no link to that lead', function () {
    [$anamnesis, , $lead] = gvlAnamnesis();
    $lead->delete();
    LeadReference::forgetCache(); // statische cache, lead-id's herhalen tussen tests

    $service = app(GvlFormService::class);

    expect($service->entityUrl($anamnesis->fresh()))->toBeNull()
        ->and($service->entityLabel($anamnesis->fresh()))->toBe("verwijderde lead #{$lead->id}");
});

test('an empty form on a deleted lead can be removed from the overview', function () {
    [$source, $person, $deleted] = gvlAnamnesis();
    [$target, , $lead] = gvlAnamnesis($person);
    $form = gvlForm($source, '1');
    $deleted->delete();
    LeadReference::forgetCache();

    $this->blade(
        '<x-adminc::anamnesis.forms-overview :entity="$entity" entityType="lead" :person="$person" :effectiveAnamnesis="$anamnesis" :personHasPortalAccount="false" />',
        ['entity' => $lead, 'person' => $person, 'anamnesis' => $target],
    )
        ->assertSee('Verwijderen')
        ->assertSee(route('admin.anamnesis.gvl-form.detach', [$source->id, $form->id]), false);
});

test('deleting a lead removes its empty forms and keeps the filled ones', function (FormStatus $status, bool $kept) {
    Http::fake(['*' => Http::response([], 200)]);
    [$anamnesis, , $lead] = gvlAnamnesis();
    $form = gvlForm($anamnesis, '1', $status);

    $lead->delete();

    expect(AnamnesisGvlForm::whereKey($form->id)->exists())->toBe($kept);
})->with(['leeg' => [FormStatus::New, false], 'begonnen' => [FormStatus::Step1_completed, true]]);
