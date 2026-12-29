<?php

use App\Enums\ActivityType;
use Database\Seeders\TestSeeder;
use PHPUnit\Framework\ExpectationFailedException;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Role;

/*
 * Stored text (patient subject, comment, extra data) on the activity screen is shown literally:
 * the admin mounts Vue over #app, so "{{ ... }}" outside a v-pre element would run as a Vue expression.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->withoutVite();
    $this->activity = Activity::create([
        'title'       => 'Onderwerp {{ 7*7 }}',
        'type'        => ActivityType::TASK->value,
        'comment'     => "Regel 1 {{ 7*7 }}\nRegel 2",
        'additional'  => ['source' => 'patient_portal', 'note' => '{{ 7*7 }}'],
        'schedule_to' => now()->addDay(),
        'is_done'     => false,
    ]);
});

it('keeps title, comment and extra data out of Vue compilation on the activity screen', function (bool $isGlobalAdmin, int $textOccurrences) {
    $employee = $isGlobalAdmin
        ? getDefaultAdmin()
        : makeUser(['role_id' => Role::create(['name' => 'Fictieve medewerker', 'permission_type' => 'custom', 'permissions' => ['activities', 'activities.view', 'activities.edit']])->id, 'view_permission' => 'global']);
    $this->actingAs($employee, 'user');

    // The view link from the activity list redirects to the combined edit screen.
    $page = $this->followingRedirects()->get(route('admin.activities.view', $this->activity->id))->assertOk()->getContent();

    // Header title and extra data always; the comment is a read-only textarea for non-global admins.
    // For a global admin the comment is the value attribute of a Vue field, which Vue does not compile.
    expect(expectTextNotCompiledByVue($page, '{{ 7*7 }}'))->toBe($textOccurrences);
})->with([
    'global admin'   => [true, 2],
    'other employee' => [false, 3],
]);

it('fails the check for unprotected template text', function () {
    expect(fn () => expectTextNotCompiledByVue('<div id="app"><p>{{ 7*7 }}</p></div>', '{{ 7*7 }}'))
        ->toThrow(ExpectationFailedException::class);
});
