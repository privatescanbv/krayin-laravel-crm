<?php

use App\Enums\ActivityType;
use App\Models\DocumentType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Group;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(makeUser(), 'user');

    $this->activity = Activity::create([
        'title'            => 'Document',
        'type'             => ActivityType::FILE,
        'group_id'         => Group::create(['name' => 'Document groep', 'description' => 'Document groep'])->id,
        'document_type_id' => DocumentType::idForKey(DocumentType::KEY_TO_MIGRATE),
        'is_done'          => true,
    ]);

    $this->payload = [
        'title'    => 'Document',
        'type'     => ActivityType::FILE->value,
        'group_id' => $this->activity->group_id,
    ];
});

test('the edit screen of a file activity shows the document type above the description', function () {
    $this->get(route('admin.activities.edit', $this->activity->id))
        ->assertOk()
        ->assertSeeInOrder(['name="document_type_id"', 'Te migreren', 'name="comment"'], false);
});

test('the document type of a file activity can be changed', function () {
    $financialId = DocumentType::idForKey(DocumentType::KEY_FINANCIAL);

    $this->put(route('admin.activities.update', $this->activity->id), $this->payload + ['document_type_id' => $financialId])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($this->activity->refresh()->document_type_id)->toBe($financialId)
        ->and($this->activity->is_done)->toBeTrue();
});

test('a done file activity is editable and has no reopen button', function () {
    $this->get(route('admin.activities.edit', $this->activity->id))
        ->assertOk()
        ->assertDontSee('form="activity-reopen-form"', false)
        ->assertSee('data-activity-save-button', false)
        ->assertDontSee('afgerond en daarom alleen-lezen');
});

test('a prescription file is read only and has no reopen button', function () {
    $this->activity->update(['document_type_id' => DocumentType::idForKey(DocumentType::KEY_PRESCRIPTION)]);

    $this->get(route('admin.activities.edit', $this->activity->id))
        ->assertOk()
        ->assertSee('Dit document is een recept')
        ->assertDontSee('form="activity-reopen-form"', false)
        ->assertDontSee('<button type="submit" class="primary-button" data-activity-save-button>', false);
});

test('the document type of a file activity cannot be cleared', function () {
    $this->put(route('admin.activities.update', $this->activity->id), $this->payload + ['document_type_id' => ''])
        ->assertSessionHasErrors('document_type_id');

    expect($this->activity->refresh()->document_type_id)->toBe(DocumentType::idForKey(DocumentType::KEY_TO_MIGRATE));
});
