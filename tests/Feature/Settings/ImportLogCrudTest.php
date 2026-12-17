<?php

use App\Models\ImportLog;
use App\Models\ImportRun;
use Database\Seeders\TestSeeder;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;

/**
 * The SugarCRM import history screens (Import Logs) are removed; the data itself stays.
 */
beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->actingAs(getDefaultAdmin(), 'user');
});

test('the import logs screens and delete actions no longer exist, also not for a full admin', function () {
    $run = ImportRun::factory()->create();
    $log = ImportLog::factory()->create(['import_run_id' => $run->id, 'level' => 'error', 'message' => 'Fictieve fout', 'record_id' => 'fictief-1']);

    $this->get('/admin/settings/import-logs')->assertNotFound();
    $this->get("/admin/settings/import-logs/view/{$log->id}")->assertNotFound();
    $this->delete('/admin/settings/import-logs', ['indices' => [$log->id]])->assertNotFound();
    $this->delete("/admin/settings/import-logs/{$log->id}")->assertNotFound();

    expect(ImportLog::count())->toBe(1)
        ->and(ImportRun::count())->toBe(1)
        ->and($log->fresh()->only(['import_run_id', 'level', 'message', 'record_id']))
        ->toBe(['import_run_id' => $run->id, 'level' => 'error', 'message' => 'Fictieve fout', 'record_id' => 'fictief-1']);
});

test('a user without admin rights gets no access to import logs either', function () {
    $log = ImportLog::factory()->create();
    $role = Role::create(['name' => 'Fictieve medewerker', 'permission_type' => 'custom', 'permissions' => ['settings']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');

    $this->get('/admin/settings/import-logs')->assertNotFound();
    $this->get("/admin/settings/import-logs/view/{$log->id}")->assertNotFound();
    $this->delete("/admin/settings/import-logs/{$log->id}")->assertNotFound();

    expect(ImportLog::whereKey($log->id)->exists())->toBeTrue();
});
