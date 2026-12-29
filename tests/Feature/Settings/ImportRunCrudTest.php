<?php

use Database\Seeders\TestSeeder;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Illuminate\Support\Facades\Route;
use Webkul\Installer\Http\Middleware\CanInstall;

/**
 * The SugarCRM import history (Import Runs and Import Logs) is removed: screens, models and tables.
 */
beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->actingAs(getDefaultAdmin(), 'user');
});

test('the import runs and import logs screens and delete actions no longer exist', function () {
    foreach (['import-runs', 'import-logs'] as $screen) {
        $this->get("/admin/settings/{$screen}")->assertNotFound();
        $this->get("/admin/settings/{$screen}/view/1")->assertNotFound();
        $this->delete("/admin/settings/{$screen}", ['indices' => [1]])->assertNotFound();
        $this->delete("/admin/settings/{$screen}/1")->assertNotFound();
    }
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

test('the old report import url gives a 404 and no server error', function () {
    $this->get('/admin/configuration/report/import')->assertNotFound();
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
