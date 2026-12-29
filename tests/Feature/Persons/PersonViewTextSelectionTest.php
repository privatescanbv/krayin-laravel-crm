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
        'emails'     => [
            ['value' => 'testa@example.test', 'label' => 'eigen', 'is_default' => true],
            ['value' => 'werk@example.test', 'label' => 'werk', 'is_default' => false],
        ],
        'phones'     => [
            ['value' => '+31612345678', 'label' => 'mobiel', 'is_default' => true],
            ['value' => '+31201234567', 'label' => 'werk', 'is_default' => false],
        ],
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

test('the field component never renders a duplicate class attribute, which Vue refuses to compile', function (string $type) {
    $html = Blade::render('<x-adminc::components.field type="'.$type.'" label="Veld" name="veld" value="1" />');

    preg_match_all('/<(?:input|textarea|select)\b[^>]*>/', $html, $controls);

    expect($controls[0])->not->toBeEmpty();

    foreach ($controls[0] as $control) {
        expect(preg_match_all('/\sclass="/', $control))->toBeLessThanOrEqual(1, $control);
    }
})->with(['text', 'textarea', 'select', 'switch', 'checkbox', 'date']);

test('view person shows readonly values as selectable and every phone/e-mail link keeps a selection instead of following', function () {
    $this->actingAs(User::factory()->create(['status' => 1]), 'user');
    $person = fictivePerson();

    $html = $this->get(route('admin.contacts.persons.view', $person->id))
        ->assertOk()
        ->assertSee('readonly-value', false)
        ->assertSee('<a v-selectable-link draggable="false" href="tel:+31612345678" class="contact-link">', false)
        ->assertSee('<a v-selectable-link draggable="false" href="mailto:testa@example.test" class="contact-link">', false)
        ->getContent();

    preg_match_all('/<a\b[^>]*href="(?:tel|mailto):(?:\+31201234567|werk@example\.test)"[^>]*>/', $html, $otherLinks);

    expect($otherLinks[0])->toHaveCount(2)
        ->each->toContain('v-selectable-link draggable="false"');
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
