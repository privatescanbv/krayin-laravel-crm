<?php

use Database\Seeders\TestSeeder;
use Webkul\User\Models\Role;

beforeEach(function () {
    $this->seed(TestSeeder::class);
});

test('settings page shows the menu groups and the former configuration groups', function () {
    $this->actingAs(makeUser(), 'user');

    $this->get(route('admin.settings.index'))
        ->assertOk()
        ->assertSee(route('admin.settings.workflows.index'), false)
        ->assertSee(route('admin.configuration.index', 'email/imap'), false);
});

test('settings page hides configuration groups without the configuration permission', function () {
    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['settings']]);
    $this->actingAs(makeUser(['role_id' => $role->id]), 'user');

    $this->get(route('admin.settings.index'))
        ->assertOk()
        ->assertDontSee(route('admin.configuration.index', 'email/imap'), false);
});

test('configuration overview redirects to settings, its edit pages still open', function () {
    $this->actingAs(makeUser(), 'user');

    $this->get(route('admin.configuration.index'))->assertRedirect(route('admin.settings.index'));
    $this->get(route('admin.configuration.index', 'email/imap'))->assertOk();
});
