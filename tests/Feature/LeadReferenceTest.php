<?php

use App\Support\LeadReference;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    LeadReference::forgetCache();
});

test('presentation for a live lead includes a view url', function () {
    $lead = Lead::factory()->create(['first_name' => 'Jan', 'last_name' => 'Jansen']);

    $ref = LeadReference::presentation($lead->id);

    expect($ref['deleted'])->toBeFalse()
        ->and($ref['url'])->toContain('/admin/leads/view/'.$lead->id)
        ->and($ref['name'])->toBe($lead->name);
});

test('presentation for a soft-deleted lead has no url and a deleted label', function () {
    $lead = Lead::factory()->create(['first_name' => 'Piet', 'last_name' => 'Pietersen']);
    $lead->delete();

    $ref = LeadReference::presentation($lead->id);

    expect($ref['deleted'])->toBeTrue()
        ->and($ref['url'])->toBeNull()
        ->and($ref['name'])->toContain('Lead verwijderd')
        ->and($ref['name'])->toContain((string) $lead->id);
});

test('activity entity source for a deleted lead omits the url', function () {
    $lead = Lead::factory()->create();
    $lead->delete();

    $source = LeadReference::activityEntitySource($lead->id);

    expect($source['url'])->toBeNull()
        ->and($source['label'])->toContain('Lead verwijderd');
});

test('presentation for a missing lead id has no url', function () {
    $ref = LeadReference::presentation(9_999_999);

    expect($ref['deleted'])->toBeTrue()
        ->and($ref['url'])->toBeNull()
        ->and($ref['name'])->toContain('niet gevonden');
});
