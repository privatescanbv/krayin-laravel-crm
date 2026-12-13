<?php

use App\Actions\HealthInsurers\SaveHealthInsurerAction;
use App\Models\HealthInsurer;
use App\Models\InsuranceAuditLog;
use App\Support\Insurance\HealthInsurerStarterList;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
});

function roleWithPermissions(array $permissions, string $name = 'Fictieve rol'): Role
{
    return Role::create(['name' => $name, 'permission_type' => 'custom', 'permissions' => $permissions]);
}

function actingAsRole(Role $role): void
{
    test()->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');
}

function menuKeys($items = null): array
{
    return collect($items ?? menu()->getItems('admin'))
        ->flatMap(fn ($item) => [$item->getKey(), ...menuKeys($item->getChildren())])
        ->all();
}

test('the starter list is available after installation and consists of unique insurers', function () {
    $names = HealthInsurer::pluck('name');

    expect($names)->toHaveCount(count(HealthInsurerStarterList::INSURERS))
        ->and($names->map(fn ($name) => HealthInsurerStarterList::normalize($name))->duplicates())->toBeEmpty()
        ->and($names)->toContain('Zilveren Kruis', 'CZ', 'VGZ', 'Menzis', 'ONVZ', 'DSW');
});

test('running the initialisation again adds no duplicates and keeps renamed or deactivated insurers', function () {
    HealthInsurer::where('code', 'cz')->firstOrFail()->update(['name' => 'Fictieve CZ', 'is_active' => false]);
    $count = HealthInsurer::count();

    (require database_path('migrations/2026_12_13_100000_create_health_insurers_table.php'))->up();

    $cz = HealthInsurer::where('code', 'cz')->firstOrFail();
    expect(HealthInsurer::count())->toBe($count)
        ->and($cz->name)->toBe('Fictieve CZ')
        ->and($cz->is_active)->toBeFalse();
});

test('the comparison of source and starter list reports counts, exceptions and no duplicates', function () {
    $this->artisan('crm:compare-health-insurers')
        ->expectsOutputToContain('Dubbele sleutels')
        ->expectsOutputToContain('uitzondering: Delta Lloyd')
        ->assertSuccessful();
});

test('the comparison shows the source is not verified and fails when strict', function () {
    $this->artisan('crm:compare-health-insurers')
        ->expectsOutputToContain('ONBEKEND')
        ->expectsOutputToContain('onbevestigd: Just')
        ->assertSuccessful();

    $this->artisan('crm:compare-health-insurers', ['--strict' => true])->assertFailed();
});

test('the comparison passes strict for a dated, verified source', function () {
    $path = tempnam(sys_get_temp_dir(), 'src');
    $entries = collect(HealthInsurerStarterList::entries())->map(fn ($e) => ['name' => $e['name'], 'active' => true, 'basic' => true])->all();
    file_put_contents($path, json_encode(['source' => 'Fictief', 'as_of' => '2026-01-01', 'verified_online' => true, 'entries' => $entries]));

    $this->artisan('crm:compare-health-insurers', ['--source' => $path, '--strict' => true])->assertSuccessful();

    unlink($path);
});

test('the comparison fails on a source entry that is missing in the starter list', function () {
    $path = tempnam(sys_get_temp_dir(), 'src');
    file_put_contents($path, json_encode(['source' => 'Fictief', 'as_of' => '2026-01-01', 'entries' => [
        ['name' => 'Nieuwe Fictieve Verzekeraar', 'active' => true, 'basic' => true],
    ]]));

    $this->artisan('crm:compare-health-insurers', ['--source' => $path])
        ->expectsOutputToContain('ontbreekt: Nieuwe Fictieve Verzekeraar')
        ->assertFailed();

    unlink($path);
});

test('an administrator can add, rename and deactivate insurers', function () {
    $this->get(route('admin.settings.health_insurers.index'))->assertOk()->assertSee('Zilveren Kruis');

    $this->post(route('admin.settings.health_insurers.store'), ['name' => 'Fictieve Zorg'])
        ->assertRedirect(route('admin.settings.health_insurers.index'));

    $insurer = HealthInsurer::where('name', 'Fictieve Zorg')->firstOrFail();
    expect($insurer->is_active)->toBeTrue();

    $this->put(route('admin.settings.health_insurers.update', $insurer->id), ['name' => 'Fictieve Zorg BV'])->assertSessionHasNoErrors();
    expect($insurer->fresh()->name)->toBe('Fictieve Zorg BV')->and($insurer->fresh()->code)->toBe($insurer->code);

    $this->post(route('admin.settings.health_insurers.deactivate', $insurer->id))->assertRedirect();
    expect($insurer->fresh()->is_active)->toBeFalse();

    $this->post(route('admin.settings.health_insurers.activate', $insurer->id))->assertRedirect();
    expect($insurer->fresh()->is_active)->toBeTrue();
});

test('an empty or duplicate name is refused after trimming and ignoring case', function (string $name) {
    $count = HealthInsurer::count();

    $this->post(route('admin.settings.health_insurers.store'), ['name' => $name])->assertSessionHasErrors('name');

    expect(HealthInsurer::count())->toBe($count);
})->with(['', '   ', 'zilveren kruis', '  ZILVEREN KRUIS  ', 'Zilveren  Kruis']);

test('renaming to the name of another insurer is refused', function () {
    $insurer = HealthInsurer::where('code', 'cz')->firstOrFail();

    $this->put(route('admin.settings.health_insurers.update', $insurer->id), ['name' => 'vgz'])->assertSessionHasErrors('name');

    expect($insurer->fresh()->name)->toBe('CZ');
});

test('deactivating removes the insurer from new choices but keeps links and history', function () {
    $insurer = HealthInsurer::where('code', 'menzis')->firstOrFail();
    $person = Person::factory()->create(['health_insurer_id' => $insurer->id]);

    $this->post(route('admin.settings.health_insurers.deactivate', $insurer->id));

    expect(HealthInsurer::selectable()->pluck('id'))->not->toContain($insurer->id)
        ->and(HealthInsurer::selectable($insurer->id)->pluck('id'))->toContain($insurer->id)
        ->and($person->fresh()->health_insurer_id)->toBe($insurer->id)
        ->and(fn () => $insurer->delete())->toThrow(LogicException::class)
        ->and(fn () => $insurer->update(['code' => 'anders']))->toThrow(LogicException::class);
});

test('the Beheerder role has the right by default and in an existing installation', function () {
    expect($this->admin->role->permission_type)->toBe('all')
        ->and(bouncer()->hasPermission('settings.health_insurers'))->toBeTrue();

    // Existing installation: the role was created long before the permission existed.
    DB::table('roles')->where('id', $this->admin->role_id)->update(['permissions' => null]);
    $this->actingAs($this->admin->fresh(), 'user');

    $this->get(route('admin.settings.health_insurers.index'))->assertOk();
});

test('only the separate right gives access: general settings access is not enough', function () {
    actingAsRole(roleWithPermissions(['settings', 'settings.lead', 'settings.lead.pipelines', 'contacts', 'contacts.persons', 'contacts.persons.view']));

    $insurer = HealthInsurer::first();

    $this->get(route('admin.settings.health_insurers.index'))->assertStatus(401);
    $this->get(route('admin.settings.health_insurers.create'))->assertStatus(401);
    $this->post(route('admin.settings.health_insurers.store'), ['name' => 'Via een omweg'])->assertStatus(401);
    $this->put(route('admin.settings.health_insurers.update', $insurer->id), ['name' => 'Via een omweg'])->assertStatus(401);
    $this->post(route('admin.settings.health_insurers.deactivate', $insurer->id))->assertStatus(401);

    expect(HealthInsurer::where('name', 'Via een omweg')->exists())->toBeFalse()
        ->and($insurer->fresh()->is_active)->toBeTrue()
        ->and(menuKeys())->not->toContain('settings.insurance.health_insurers');
});

test('another role can get and lose the right separately', function () {
    $role = roleWithPermissions(['settings', 'settings.health_insurers']);
    actingAsRole($role);
    $user = auth()->guard('user')->user();

    $this->get(route('admin.settings.health_insurers.index'))->assertOk();
    expect(menuKeys())->toContain('settings.insurance.health_insurers');

    $role->update(['permissions' => ['settings']]);
    // A new request loads the role again.
    $this->actingAs($user->fresh(), 'user');
    $this->get(route('admin.settings.health_insurers.index'))->assertStatus(401);
});

test('the active list stays available in the person flow without the management right', function () {
    actingAsRole(roleWithPermissions(['contacts', 'contacts.persons', 'contacts.persons.create', 'contacts.persons.edit', 'contacts.persons.view']));

    $this->get(route('admin.contacts.persons.create'))->assertOk()->assertSee('Zilveren Kruis');
});

test('changes to the insurer list and to the right are audited at level 2', function () {
    $action = app(SaveHealthInsurerAction::class);
    $insurer = $action->create('Fictieve Audit Zorg');
    $action->rename($insurer, 'Fictieve Audit Zorg 2');
    $action->setActive($insurer, false);

    $role = roleWithPermissions(['settings']);
    $role->update(['permissions' => ['settings', 'settings.health_insurers']]);
    $role->update(['permissions' => ['settings']]);

    $entries = InsuranceAuditLog::where('subject_type', 'health_insurer')->orderBy('sequence')->get();

    expect($entries->pluck('action')->all())->toBe(['created', 'updated', 'updated'])
        ->and($entries[1]->detailsArray())->toBe(['old_name' => 'Fictieve Audit Zorg', 'new_name' => 'Fictieve Audit Zorg 2'])
        ->and($entries[2]->changedFields())->toBe(['is_active'])
        ->and(InsuranceAuditLog::where('subject_type', 'role')->pluck('action')->all())->toContain('permission_granted', 'permission_revoked');
});

test('the menu item is shown to an administrator', function () {
    expect(menuKeys())->toContain('settings.insurance.health_insurers', 'settings.insurance.audit');
});
