<?php

use App\Actions\LostReasons\SaveLostReasonAction;
use App\Enums\LostReason as InitialLostReason;
use App\Enums\PipelineStage;
use App\Models\LostReason;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Stage;
use Webkul\User\Models\Role;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
});

function employeeWithLeadRights()
{
    $role = Role::create([
        'name'            => 'Fictieve medewerker',
        'permission_type' => 'custom',
        'permissions'     => ['leads', 'leads.view', 'leads.edit', 'settings', 'settings.lead', 'activities', 'activities.edit'],
    ]);

    return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
}

function adminMenuKeys($items = null): array
{
    return collect($items ?? menu()->getItems('admin'))
        ->flatMap(fn ($item) => [$item->getKey(), ...adminMenuKeys($item->getChildren())])
        ->values()
        ->all();
}

function lostStageFor(Lead $lead): Stage
{
    return Stage::where('lead_pipeline_id', $lead->stage->lead_pipeline_id)->where('is_lost', true)->firstOrFail();
}

function addReason(string $label = 'Fictieve reden A'): LostReason
{
    test()->post(route('admin.settings.lost_reasons.store'), ['label' => $label])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.lost_reasons.index'));

    return LostReason::where('label', trim($label))->firstOrFail();
}

test('the migration provides exactly the initial codes and labels', function () {
    $expected = collect(InitialLostReason::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all();

    expect($expected)->toHaveCount(28)
        ->and(LostReason::options())->toEqual($expected);

    $response = $this->get(route('admin.settings.lost_reasons.index'))->assertOk();

    foreach ($expected as $code => $label) {
        $response->assertSee($label)->assertSee($code);
    }
});

test('dropdown options are sorted alphabetically by label, case-insensitive', function () {
    addReason('aaa fictieve reden');
    addReason('Zzz fictieve reden');

    $labels = array_values(LostReason::options());
    $sorted = $labels;
    natcasesort($sorted);

    expect($labels)->toBe(array_values($sorted))
        ->and($labels[0])->toBe('(nog) geen MRI')
        ->and(end($labels))->toBe('Zzz fictieve reden');

    expect(view('adminc.components.lost-reason-options')->render())
        ->toMatch('/aaa fictieve reden.*Afval/s');
});

test('running the initialisation again adds no duplicates and keeps renamed labels', function () {
    LostReason::where('code', 'prijs')->firstOrFail()->update(['label' => 'Fictieve prijs']);

    (require database_path('migrations/2026_12_10_100000_create_lost_reasons_table.php'))->up();

    expect(LostReason::count())->toBe(28)
        ->and(LostReason::labelFor('prijs'))->toBe('Fictieve prijs');
});

test('an added reason gets a unique fixed code and shows up in every dropdown', function () {
    $reason = addReason('  Fictieve reden A  ');

    expect($reason->code)->toBe('fictieve_reden_a')
        ->and($reason->label)->toBe('Fictieve reden A')
        // slugs to the existing code geen_reden, so it gets a suffix
        ->and(addReason('Geen-reden!')->code)->toBe('geen_reden_2');

    expect(view('adminc.components.lost-reason-options')->render())
        ->toContain('<option value="fictieve_reden_a" v-pre>Fictieve reden A</option>');

    $lead = Lead::factory()->create();

    $this->get(route('admin.leads.view', $lead->id))->assertOk()->assertSee('value="fictieve_reden_a"', false);
    $this->get(route('admin.leads.index'))->assertOk();
});

test('labels are not compiled as a Vue template', function () {
    addReason('{{ 7*7 }}');

    expect(view('adminc.components.lost-reason-options')->render())->toContain('v-pre>{{ 7*7 }}</option>');
});

test('renaming changes the current display of linked records but not the stored code', function (string $code) {
    $code = $code === 'new' ? addReason()->code : $code;
    $order = Order::factory()->create(['lost_reason' => $code]);
    $sales = SalesLead::factory()->create(['lost_reason' => $code]);
    $lead = Lead::factory()->create(['lost_reason' => $code]);
    $reason = LostReason::where('code', $code)->firstOrFail();

    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => 'Fictief hernoemd'])
        ->assertRedirect(route('admin.settings.lost_reasons.index'));

    foreach ([$order, $sales, $lead] as $record) {
        expect($record->fresh())
            ->lost_reason->toBe($code)
            ->lost_reason_label->toBe('Fictief hernoemd');
    }
})->with(['new', 'prijs', 'Spoort_niet', 'Onjuiste actie interne medewerker']);

test('invalid labels give a field error and change nothing', function (string $label) {
    $reason = LostReason::where('code', 'afval')->firstOrFail();
    $before = LostReason::options();

    $this->post(route('admin.settings.lost_reasons.store'), ['label' => $label])->assertSessionHasErrors('label');
    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => $label])->assertSessionHasErrors('label');

    app()->forgetInstance(LostReason::OPTIONS_BINDING);

    expect(LostReason::options())->toBe($before)
        ->and(Activity::lostReasonAudit()->count())->toBe(0);
})->with([
    'empty'            => '',
    'only spaces'      => '    ',
    '101 characters'   => str_repeat('a', 101),
    'duplicate, case'  => 'PRIJS',
    'duplicate, space' => '  pRijs  ',
]);

test('100 characters is allowed and a reason may change the case of its own label', function () {
    addReason(str_repeat('b', 100));

    $reason = LostReason::where('code', 'prijs')->firstOrFail();

    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => 'PRIJS'])->assertSessionHasNoErrors();

    expect($reason->fresh()->label)->toBe('PRIJS');
});

test('the code cannot be changed and a reason cannot be deleted, also by a global admin', function () {
    $reason = LostReason::where('code', 'prijs')->firstOrFail();

    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => 'Anders', 'code' => 'hacked'])
        ->assertSessionHasErrors('code');
    $this->delete(route('admin.settings.lost_reasons.update', $reason->id))->assertMethodNotAllowed();

    expect(fn () => $reason->delete())->toThrow(LogicException::class)
        ->and(fn () => $reason->update(['code' => 'hacked']))->toThrow(LogicException::class)
        ->and($reason->fresh())->code->toBe('prijs')->label->toBe('Prijs');

    $this->get(route('admin.settings.lost_reasons.index'))->assertDontSee('icon-delete', false);
});

test('an employee without global admin rights cannot manage reasons but can use them', function () {
    $reason = addReason();
    $auditCount = Activity::lostReasonAudit()->count();
    $employee = employeeWithLeadRights();
    $this->actingAs($employee, 'user');

    $this->get(route('admin.settings.lost_reasons.index'))->assertForbidden();
    $this->get(route('admin.settings.lost_reasons.create'))->assertForbidden();
    $this->get(route('admin.settings.lost_reasons.edit', $reason->id))->assertForbidden();
    $this->post(route('admin.settings.lost_reasons.store'), ['label' => 'Niet toegestaan'])->assertForbidden();
    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => 'Niet toegestaan'])->assertForbidden();

    expect(LostReason::count())->toBe(29)
        ->and($reason->fresh()->label)->toBe('Fictieve reden A')
        ->and(Activity::lostReasonAudit()->count())->toBe($auditCount)
        ->and(adminMenuKeys())->toContain('settings.lead')->not->toContain('settings.lead.lost_reasons');

    $lead = Lead::factory()->create(['user_id' => $employee->id]);
    $stage = lostStageFor($lead);

    $this->putJson(route('admin.leads.stage.update', $lead->id), [
        'lead_pipeline_stage_id' => $stage->id,
        'lost_reason'            => $reason->code,
        'closed_at'              => now()->toDateString(),
    ])->assertOk();

    expect($lead->fresh()->lost_reason)->toBe($reason->code);
});

test('the menu shows the item to a global admin', function () {
    expect(adminMenuKeys())->toContain('settings.lead.lost_reasons');
});

test('guests get no access', function () {
    auth()->guard('user')->logout();

    $this->get(route('admin.settings.lost_reasons.index'))->assertRedirect();
    $this->post(route('admin.settings.lost_reasons.store'), ['label' => 'Gast'])->assertRedirect();

    expect(LostReason::count())->toBe(28);
});

test('adding and renaming write one audit record each, without personal data', function () {
    $reason = addReason();
    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => 'Fictieve reden B']);
    // unchanged label is not a change
    $this->put(route('admin.settings.lost_reasons.update', $reason->id), ['label' => 'Fictieve reden B']);

    $records = Activity::lostReasonAudit()->orderBy('id')->get();

    expect($records)->toHaveCount(2)
        ->and($records[1]->user_id)->toBe($this->admin->id)
        ->and($records[1]->additional)->toMatchArray([
            'action'           => 'updated',
            'channel'          => 'web',
            'actor'            => ['type' => 'user', 'id' => $this->admin->id],
            'lost_reason_id'   => $reason->id,
            'lost_reason_code' => $reason->code,
            'old'              => ['value' => 'Fictieve reden A', 'label' => 'Fictieve reden A'],
            'new'              => ['value' => 'Fictieve reden B', 'label' => 'Fictieve reden B'],
        ])
        ->and($records[1]->additional['occurred_at'])->toEndWith('+00:00')
        ->and(json_encode($records[1]->additional))->not->toContain($this->admin->email)
        ->and(fn () => $records[0]->update(['title' => 'x']))->toThrow(Exception::class)
        ->and(fn () => $records[0]->delete())->toThrow(Exception::class);

    $this->get(route('admin.settings.lost_reasons.index'))->assertOk()->assertSee('Verliesreden hernoemd');
});

test('a rolled back change leaves no audit record', function () {
    DB::beginTransaction();
    app(SaveLostReasonAction::class)->create('Fictief teruggedraaid');
    DB::rollBack();

    expect(LostReason::count())->toBe(28)
        ->and(Activity::lostReasonAudit()->count())->toBe(0);
});

test('only a global admin sees the audit records in the activity screens', function () {
    addReason();
    $record = Activity::lostReasonAudit()->firstOrFail();

    $titles = fn () => collect($this->getJson(route('admin.activities.get', ['view' => 'all']))->assertOk()->json('records'))->pluck('id');

    $this->get(route('admin.activities.edit', $record->id))->assertOk();

    $this->actingAs(employeeWithLeadRights(), 'user');

    expect($titles())->not->toContain($record->id);
    $this->get(route('admin.activities.edit', $record->id))->assertForbidden();
});

test('unknown codes are refused for new input and old values stay readable', function () {
    $lead = Lead::factory()->create();
    $stage = lostStageFor($lead);

    $this->putJson(route('admin.leads.stage.update', $lead->id), [
        'lead_pipeline_stage_id' => $stage->id,
        'lost_reason'            => 'onbekende_code',
        'closed_at'              => now()->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors('lost_reason');

    // codes are matched case-sensitively, as the former enum did
    $this->putJson(route('admin.leads.stage.update', $lead->id), [
        'lead_pipeline_stage_id' => $stage->id,
        'lost_reason'            => 'PRIJS',
        'closed_at'              => now()->toDateString(),
    ])->assertUnprocessable();

    DB::table('leads')->where('id', $lead->id)->update(['lost_reason' => 'oude_code']);

    expect($lead->fresh())->lost_reason->toBe('oude_code')->lost_reason_label->toBe('oude_code')
        ->and(Lead::factory()->create(['lost_reason' => ''])->fresh()->lost_reason_label)->toBe('');
});

test('removing a sale defaults to datainvoer and passes a new reason on to the order', function (bool $withReason) {
    $code = $withReason ? addReason()->code : null;
    $sales = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $order = Order::factory()->create(['sales_lead_id' => $sales->id, 'lost_reason' => null]);

    $this->deleteJson(route('admin.sales-leads.delete', $sales->id), array_filter(['lost_reason' => $code]))->assertOk();

    expect($sales->fresh()->lost_reason)->toBe($code ?? 'datainvoer')
        ->and($order->fresh()->lost_reason)->toBe($code ?? 'datainvoer');
})->with([true, false]);

/** Every admin route that takes an activity id, so new routes are covered too. */
function activityIdRoutes(int $activityId): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->getName() ?? '', 'admin.activities.')
            && array_intersect($route->parameterNames(), ['id', 'activityId'])
            && $route->getName() !== 'admin.activities.file_download')
        ->map(fn ($route) => [
            $route->methods()[0],
            route($route->getName(), collect($route->parameterNames())
                ->mapWithKeys(fn ($name) => [$name => in_array($name, ['id', 'activityId']) ? $activityId : 1])
                ->all()),
        ])
        ->values()
        ->all();
}

function auditSnapshot(): array
{
    return DB::table('activities')->where('additional->audit', Activity::AUDIT_LOST_REASON)->orderBy('id')->get()
        ->map(fn ($row) => (array) $row)->all();
}

function employeeWithAllActivityRights()
{
    $role = Role::create([
        'name'            => 'Fictieve activiteitenmedewerker',
        'permission_type' => 'custom',
        'permissions'     => ['activities', 'activities.create', 'activities.edit', 'activities.delete', 'activities.takeover', 'mail', 'mail.compose', 'mail.edit'],
    ]);

    return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
}

test('no activity route shows or changes an audit record for an employee, with or without debug', function (bool $debug) {
    config(['app.debug' => $debug]);
    addReason();
    $record = Activity::lostReasonAudit()->firstOrFail();
    $before = auditSnapshot();
    $routes = activityIdRoutes($record->id);

    expect(count($routes))->toBeGreaterThan(14);

    $this->actingAs(employeeWithAllActivityRights(), 'user');

    foreach ($routes as [$method, $url]) {
        foreach (['json', 'call'] as $style) {
            $response = $style === 'json' ? $this->json($method, $url) : $this->call($method, $url);

            expect($response->status())->toBe(403, "{$method} {$url}")
                ->and($response->getContent())->not->toContain('Fictieve reden A');
        }
    }

    $this->postJson(route('admin.activities.mass_update'), ['indices' => [$record->id], 'value' => 0])->assertForbidden();
    $this->postJson(route('admin.activities.mass_delete'), ['indices' => [(string) $record->id]])->assertForbidden();
    $this->postJson(route('admin.messages.store'), ['activity_id' => $record->id, 'body' => 'Fictief'])->assertForbidden();

    expect(auditSnapshot())->toBe($before);
})->with(['debug' => true, 'production' => false]);

test('a global admin can open an audit record but no route changes it', function () {
    addReason();
    $record = Activity::lostReasonAudit()->firstOrFail();
    $before = auditSnapshot();

    $this->get(route('admin.activities.edit', $record->id))->assertOk();

    foreach (activityIdRoutes($record->id) as [$method, $url]) {
        if ($method !== 'GET') {
            expect($this->json($method, $url)->status())->toBe(403, "{$method} {$url}");
        }
    }

    $this->postJson(route('admin.activities.mass_update'), ['indices' => [$record->id], 'value' => 0])->assertForbidden();
    $this->postJson(route('admin.mail.store'), ['activity_id' => $record->id])->assertForbidden();

    expect(auditSnapshot())->toBe($before);
});

test('other activities keep working for an employee', function () {
    $task = Activity::create(['type' => 'task', 'title' => 'Fictieve taak', 'schedule_to' => now()->addDay()]);
    $this->actingAs(employeeWithAllActivityRights(), 'user');

    $this->postJson(route('admin.activities.takeover', $task->id))->assertOk();
    $this->post(route('admin.activities.mark-done', $task->id))->assertRedirect();

    expect($task->fresh()->is_done)->toBeTrue();
});

test('an audit record cannot be changed or forged outside the lost reason action', function () {
    addReason();
    $record = Activity::lostReasonAudit()->firstOrFail();
    $before = auditSnapshot();
    $task = Activity::create(['type' => 'task', 'title' => 'Fictieve taak', 'schedule_to' => now()->addDay()]);
    $forged = ['audit' => Activity::AUDIT_LOST_REASON, 'new' => ['label' => 'Vals']];

    foreach (['user_id' => null, 'is_done' => 0, 'status' => 'active', 'lead_id' => Lead::factory()->create()->id, 'assigned_at' => now()] as $column => $value) {
        expect(fn () => $record->fresh()->update([$column => $value]))->toThrow(Exception::class);
    }

    expect(fn () => app(ActivityRepository::class)->createSystem(['title' => 'Vals', 'additional' => $forged]))->toThrow(Exception::class)
        ->and(fn () => $task->update(['additional' => $forged]))->toThrow(Exception::class);

    config(['app.debug' => false]);

    $this->postJson(route('admin.activities.store'), [
        'type' => 'system', 'title' => 'Vals', 'schedule_to' => now()->toDateTimeString(), 'additional' => $forged,
    ])->assertForbidden();

    $this->artisan('activities:sync-statuses')->assertSuccessful();

    expect(auditSnapshot())->toBe($before);
});

test('the history names the recorded actor, whoever the activity is assigned to', function () {
    addReason();
    $other = employeeWithAllActivityRights();
    $other->update(['first_name' => 'Verkeerde', 'last_name' => 'Toewijzing']);
    DB::table('activities')->where('additional->audit', Activity::AUDIT_LOST_REASON)->update(['user_id' => $other->id]);

    $this->get(route('admin.settings.lost_reasons.index'))
        ->assertOk()
        ->assertSee($this->admin->name)
        ->assertDontSee('Verkeerde Toewijzing');
});

test('a label added by a concurrent request gives a field error and no second audit record', function () {
    $action = app(SaveLostReasonAction::class);
    $action->create('Fictief gelijktijdig');

    // Calls the action directly: this is the state after both requests passed validation.
    expect(fn () => $action->create('Fictief gelijktijdig'))->toThrow(ValidationException::class)
        ->and(fn () => $action->rename(LostReason::where('code', 'prijs')->firstOrFail(), 'Fictief gelijktijdig'))->toThrow(ValidationException::class)
        ->and(LostReason::count())->toBe(29)
        ->and(Activity::lostReasonAudit()->count())->toBe(1);
});

test('a code taken by a concurrent request is retried with the next code', function () {
    $collided = false;
    LostReason::creating(function (LostReason $reason) use (&$collided) {
        if (! $collided) {
            $collided = true;
            $reason->code = 'prijs';
        }
    });

    $reason = app(SaveLostReasonAction::class)->create('Fictief botsend');

    expect($reason->code)->toBe('fictief_botsend')
        ->and(Activity::lostReasonAudit()->count())->toBe(1);
});

test('a non numeric id is not found', function (string $method) {
    $this->call($method, '/admin/settings/lost-reasons/edit/abc', ['label' => 'Fictief'])->assertNotFound();
})->with(['GET', 'PUT']);
