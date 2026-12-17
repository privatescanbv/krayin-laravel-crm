<?php

use App\Enums\ActivityType;
use App\Models\PatientMessageCategory;
use Database\Seeders\TestSeeder;
use Webkul\Activity\Models\Activity;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;

/*
 * Trello #779: chat categories of the patient portal, managed under Instellingen → Overige instellingen.
 */

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
});

/**
 * @return list<Activity>
 */
function chatCategoryLog(PatientMessageCategory $category): array
{
    return Activity::query()
        ->where('type', ActivityType::SYSTEM->value)
        ->where('additional->subject_type', PatientMessageCategory::AUDIT_SUBJECT)
        ->where('additional->subject_id', $category->id)
        ->orderBy('id')
        ->get()
        ->all();
}

function chatCategoryUser(array $permissions)
{
    $role = Role::create(['name' => 'Fictieve rol '.uniqid(), 'permission_type' => 'custom', 'permissions' => $permissions]);

    return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
}

test('the migration provides the five default categories in order, all active', function () {
    $response = $this->getJson(route('admin.settings.patient_message_categories.index'))->assertOk();

    expect(collect($response->json('records'))->pluck('name')->all())
        ->toBe(['Voorbereiding', 'Afspraak', 'Financiële vraag', 'Uitslag', 'Overig'])
        ->and(PatientMessageCategory::query()->where('is_active', false)->exists())->toBeFalse();
});

test('adding a category writes it to the logboek', function () {
    $this->post(route('admin.settings.patient_message_categories.store'), ['name' => 'Second opinion', 'is_active' => '1', 'sort_order' => 6])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.patient_message_categories.index'));

    $category = PatientMessageCategory::query()->where('name', 'Second opinion')->firstOrFail();
    $log = chatCategoryLog($category);

    expect($category->is_active)->toBeTrue()
        ->and($log)->toHaveCount(1)
        ->and($log[0]->title)->toBe('Chatcategorie toegevoegd: Second opinion')
        ->and($log[0]->user_id)->toBe($this->admin->id)
        ->and($log[0]->additional['new']['label'])->toBe('Second opinion');
});

test('changing name, active and order logs old and new value per field', function () {
    $category = PatientMessageCategory::query()->where('name', 'Uitslag')->firstOrFail();

    $this->put(route('admin.settings.patient_message_categories.update', $category->id), ['name' => 'Uitslag en verslag', 'sort_order' => 9])
        ->assertSessionHasNoErrors();

    $changes = collect(chatCategoryLog($category))
        ->mapWithKeys(fn (Activity $activity) => [$activity->additional['attribute'] => [$activity->additional['old']['label'], $activity->additional['new']['label']]])
        ->all();

    expect($category->fresh()->is_active)->toBeFalse()
        ->and($changes)->toBe([
            'Naam'     => ['Uitslag', 'Uitslag en verslag'],
            'Actief'   => ['Ja', 'Nee'],
            'Volgorde' => ['4', '9'],
        ]);
});

test('an inactive category stays in the screen', function () {
    PatientMessageCategory::query()->where('name', 'Overig')->firstOrFail()->update(['is_active' => false]);

    $response = $this->getJson(route('admin.settings.patient_message_categories.index'))->assertOk();

    expect(collect($response->json('records'))->pluck('name'))->toContain('Overig');
});

test('a missing or existing name is rejected and nothing is saved', function () {
    $this->post(route('admin.settings.patient_message_categories.store'), ['name' => ''])
        ->assertSessionHasErrors('name');
    $this->post(route('admin.settings.patient_message_categories.store'), ['name' => 'Afspraak'])
        ->assertSessionHasErrors('name');

    $other = PatientMessageCategory::query()->where('name', 'Overig')->firstOrFail();
    $this->put(route('admin.settings.patient_message_categories.update', $other->id), ['name' => 'Afspraak', 'is_active' => '1'])
        ->assertSessionHasErrors('name');

    expect(PatientMessageCategory::query()->count())->toBe(5)
        ->and($other->fresh()->name)->toBe('Overig');
});

test('a category cannot be deleted', function () {
    $category = PatientMessageCategory::query()->firstOrFail();

    $this->delete('admin/settings/patient-message-categories/'.$category->id)->assertNotFound();

    expect($category->fresh())->not->toBeNull();
});

test('without the permission there is no menu item and no access', function () {
    $this->actingAs(chatCategoryUser(['settings', 'settings.other_settings']), 'user');

    $menuKeys = function ($items) use (&$menuKeys): array {
        return collect($items)->flatMap(fn ($item) => [$item->getKey(), ...$menuKeys($item->getChildren())])->all();
    };

    expect($menuKeys(menu()->getItems('admin')))->not->toContain('settings.other_settings.patient_message_categories');

    // The Krayin bouncer answers 401 for a missing permission.
    $this->get(route('admin.settings.patient_message_categories.index'))->assertUnauthorized();
    $this->post(route('admin.settings.patient_message_categories.store'), ['name' => 'Stiekem'])->assertUnauthorized();
});

test('a view-only user sees the list but cannot create or edit', function () {
    $this->actingAs(chatCategoryUser(['settings', 'settings.other_settings', 'settings.patient_message_categories']), 'user');
    $category = PatientMessageCategory::query()->firstOrFail();

    $this->get(route('admin.settings.patient_message_categories.index'))
        ->assertOk()
        ->assertDontSee(route('admin.settings.patient_message_categories.create'));
    $this->getJson(route('admin.settings.patient_message_categories.index'))
        ->assertOk()
        ->assertJsonPath('actions', []);
    $this->put(route('admin.settings.patient_message_categories.update', $category->id), ['name' => 'Anders'])->assertUnauthorized();
});

test('the admin pages render', function () {
    $category = PatientMessageCategory::query()->where('name', 'Afspraak')->firstOrFail();

    $this->get(route('admin.settings.patient_message_categories.index'))->assertOk()->assertSee('Chatcategorieën');
    $this->get(route('admin.settings.patient_message_categories.create'))->assertOk()->assertSee('Chatcategorie toevoegen');
    $this->get(route('admin.settings.patient_message_categories.edit', $category->id))->assertOk()->assertSee('Afspraak');
});
