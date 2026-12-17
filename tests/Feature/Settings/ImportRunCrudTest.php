<?php

use App\Models\ImportLog;
use App\Models\ImportRun;
use Database\Seeders\TestSeeder;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Illuminate\Support\Facades\Route;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;

/**
 * The SugarCRM import history screens (Import Runs) are removed; the data itself stays.
 */
beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->actingAs(getDefaultAdmin(), 'user');
});

test('the import runs screens and delete actions no longer exist, also not for a full admin', function () {
    $run = ImportRun::factory()->create(['import_type' => 'leads', 'status' => 'completed', 'records_processed' => 10]);
    $log = ImportLog::factory()->create(['import_run_id' => $run->id, 'message' => 'Fictieve melding']);

    $this->get('/admin/settings/import-runs')->assertNotFound();
    $this->get("/admin/settings/import-runs/view/{$run->id}")->assertNotFound();
    $this->delete('/admin/settings/import-runs', ['indices' => [$run->id]])->assertNotFound();
    $this->delete("/admin/settings/import-runs/{$run->id}")->assertNotFound();

    expect(ImportRun::count())->toBe(1)
        ->and(ImportLog::count())->toBe(1)
        ->and($run->fresh()->only(['import_type', 'status', 'records_processed']))
        ->toBe(['import_type' => 'leads', 'status' => 'completed', 'records_processed' => 10])
        ->and($log->fresh()->message)->toBe('Fictieve melding');
});

test('a user without admin rights gets no access to import runs either', function () {
    $run = ImportRun::factory()->create();
    $role = Role::create(['name' => 'Fictieve medewerker', 'permission_type' => 'custom', 'permissions' => ['settings']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');

    $this->get('/admin/settings/import-runs')->assertNotFound();
    $this->get("/admin/settings/import-runs/view/{$run->id}")->assertNotFound();
    $this->delete("/admin/settings/import-runs/{$run->id}")->assertNotFound();

    expect(ImportRun::whereKey($run->id)->exists())->toBeTrue();
});

test('no route, breadcrumb or configuration item refers to the removed screens', function () {
    $routeNames = array_keys(Route::getRoutes()->getRoutesByName());

    expect(collect($routeNames)->filter(fn (string $name) => str_starts_with($name, 'admin.settings.import-runs.')
        || str_starts_with($name, 'admin.settings.import-logs.')))->toBeEmpty()
        ->and(Breadcrumbs::exists('settings.import-runs'))->toBeFalse()
        ->and(Breadcrumbs::exists('settings.import-runs.view'))->toBeFalse()
        ->and(Breadcrumbs::exists('settings.import-logs'))->toBeFalse()
        ->and(Breadcrumbs::exists('settings.import-logs.view'))->toBeFalse()
        ->and(system_config()->getItems()->flatMap(fn ($item) => $item->getChildren()->map->getKey())->all())
        ->not->toContain('report.import');

    $this->getJson(route('admin.configuration.search', ['query' => 'Import Runs']))
        ->assertOk()
        ->assertDontSee('Import Runs');
});

test('the old report import url shows no import data and no server error', function () {
    ImportRun::factory()->create(['import_type' => 'fictief-type']);

    $this->get('/admin/configuration/report/import')
        ->assertNotFound()
        ->assertDontSee('fictief-type');
});

test('an unknown configuration page gives a 404 instead of a server error', function () {
    $this->get(route('admin.configuration.index', ['slug' => 'report', 'slug2' => 'onbekend']))->assertNotFound();
    $this->get(route('admin.configuration.index', ['slug' => 'onbekend', 'slug2' => 'onbekend']))->assertNotFound();
});

test('the reports menu keeps its remaining reports and the regular import stays reachable', function () {
    // The reports group (core_config) is shown on the settings page.
    $this->get(route('admin.settings.index'))
        ->assertOk()
        ->assertSee('href="'.route('admin.reports.missing-purchase-prices.index').'"', false)
        ->assertSee('href="'.route('admin.settings.audit_log.index').'"', false)
        ->assertDontSee('Import Runs');

    $this->get(route('admin.reports.missing-purchase-prices.index'))->assertOk();
    $this->get(route('admin.settings.audit_log.index'))->assertOk();
    $this->get(route('admin.settings.data_transfer.imports.index'))->assertOk();
});
