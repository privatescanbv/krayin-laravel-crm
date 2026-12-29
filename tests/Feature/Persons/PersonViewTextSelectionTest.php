<?php

use Database\Seeders\TestSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Blade;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->withoutMiddleware(Authenticate::class);
});

function fictivePerson(): Person
{
    return Person::factory()->create([
        'first_name' => 'Testa',
        'last_name'  => 'Voorbeeld',
        'emails'     => [['value' => 'testa@example.test', 'label' => 'eigen', 'is_default' => true]],
        'phones'     => [['value' => '+31612345678', 'label' => 'mobiel', 'is_default' => true]],
    ]);
}

test('readonly text values of the field component are marked selectable', function (string $type) {
    $html = Blade::render('<x-adminc::components.field type="'.$type.'" label="Postcode" name="postal_code" value="1234 AB" readonly />');

    expect($html)->toMatch('/<input[^>]*class="[^"]*readonly-value/');
})->with(['text', 'email', 'tel']);

test('editable fields and readonly selects are not marked selectable', function () {
    $editable = Blade::render('<x-adminc::components.field label="Postcode" name="postal_code" value="1234 AB" />');
    $select = Blade::render('<x-adminc::components.field type="select" label="Status" name="status" readonly><option>Actief</option></x-adminc::components.field>');

    expect($editable)->not->toContain('readonly-value')
        ->and($select)->not->toContain('readonly-value');
});

test('view person shows readonly values as selectable and phone/e-mail links stay clickable without dragging', function () {
    $this->actingAs(User::factory()->create(['status' => 1]), 'user');
    $person = fictivePerson();

    $this->get(route('admin.contacts.persons.view', $person->id))
        ->assertOk()
        ->assertSee('readonly-value', false)
        ->assertSee('<a draggable="false" href="tel:+31612345678" class="contact-link">', false)
        ->assertSee('<a draggable="false" href="mailto:testa@example.test" class="contact-link">', false);
});

test('only a user with contacts.persons.view can open view person', function () {
    $person = fictivePerson();
    $actingWith = function (array $permissions) {
        $role = Role::create(['name' => 'Fictieve rol '.count($permissions), 'permission_type' => 'custom', 'permissions' => $permissions]);
        $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');
    };

    $actingWith(['leads', 'leads.view']);
    $this->get(route('admin.contacts.persons.view', $person->id))->assertStatus(401);

    $actingWith(['contacts', 'contacts.persons', 'contacts.persons.view']);
    $this->get(route('admin.contacts.persons.view', $person->id))->assertOk()->assertSee('readonly-value', false);
});
