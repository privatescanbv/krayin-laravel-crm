<?php

use Database\Seeders\TestSeeder;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->actingAs(getDefaultAdmin(), 'user');
});

test('viewing a soft-deleted lead returns not found', function () {
    $lead = Lead::factory()->create();
    $lead->delete();

    $this->get(route('admin.leads.view', $lead->id))
        ->assertNotFound()
        ->assertSee('404', false);
});

test('viewing a live lead still works', function () {
    $lead = Lead::factory()->create();

    $this->get(route('admin.leads.view', $lead->id))->assertOk();
});
