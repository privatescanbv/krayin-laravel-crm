<?php

use App\Casts\EncryptedString;
use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Services\InfoCards\InfoCardService;
use App\Services\InfoCards\InfoCardSource;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductGroup;

require_once __DIR__.'/helpers.php';

/*
 * Ticket #282, criteria 1-9: rights, managing, encryption, publishing, overview, detail, preview/pdf and cleaning.
 */

beforeEach(function () {
    $this->admin = infoCardAdmin();
    $this->actingAs($this->admin, 'user');
});

function storeInfoCard(array $overrides = []): TestResponse
{
    return test()->post(route('admin.info_cards.store'), array_merge([
        'name'        => 'MRI hoofd voorbereiding',
        'description' => 'Fictieve korte omschrijving',
        'template'    => 'privatescan',
        'language'    => 'nl',
        'content'     => '<h2>Voorbereiding</h2><p>Niet eten vanaf middernacht.</p>',
    ], $overrides));
}

function storedColumn(string $table, string $column, int $id): ?string
{
    return DB::table($table)->where('id', $id)->value($column);
}

function useOtherAppKey(bool $keepPrevious): void
{
    config([
        'app.previous_keys' => $keepPrevious ? [config('app.key')] : [],
        'app.key'           => 'base64:'.base64_encode(random_bytes(32)),
    ]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
}

test('every info card route is in the ACL and the order routes fall under orders.edit', function () {
    $roles = acl()->getRoles();
    $names = collect(Route::getRoutes()->getRoutesByName())->keys()->filter(fn ($name) => str_starts_with($name, 'admin.info_cards.'));

    expect($names)->toHaveCount(13);

    foreach ($names as $name) {
        expect($roles->has($name))->toBeTrue("{$name} heeft geen ACL-sleutel")
            ->and($roles[$name])->toStartWith('info_cards');
    }

    expect($roles['admin.info_cards.index'])->toBe('info_cards')
        ->and($roles['admin.info_cards.show'])->toBe('info_cards.view')
        ->and($roles['admin.info_cards.store'])->toBe('info_cards.create')
        ->and($roles['admin.info_cards.variants.update'])->toBe('info_cards.edit')
        ->and($roles['admin.info_cards.publish'])->toBe('info_cards.publish')
        ->and($roles['admin.orders.info_cards.store'])->toBe('orders.edit')
        ->and($roles['admin.orders.info_cards.destroy'])->toBe('orders.edit');
});

test('a role without info card keys is refused on every route, also as JSON, and gets no menu item', function () {
    $card = infoCardWith('Fictieve kaart');
    $version = $card->variants->first()->latestVersion;
    $this->actingAs(infoCardUserWith(['products', 'products.view']), 'user');

    $calls = [
        ['GET', route('admin.info_cards.index')],
        ['GET', route('admin.info_cards.create')],
        ['POST', route('admin.info_cards.store')],
        ['GET', route('admin.info_cards.show', $card->id)],
        ['GET', route('admin.info_cards.edit', $card->id)],
        ['PUT', route('admin.info_cards.update', $card->id)],
        ['POST', route('admin.info_cards.variants.store', $card->id)],
        ['GET', route('admin.info_cards.variants.edit', [$card->id, 'nl'])],
        ['PUT', route('admin.info_cards.variants.update', [$card->id, 'nl'])],
        ['POST', route('admin.info_cards.publish', [$card->id, 'nl'])],
        ['GET', route('admin.info_cards.preview', [$card->id, 'nl'])],
        ['GET', route('admin.info_cards.pdf', [$card->id, 'nl'])],
        ['GET', route('admin.info_cards.version', [$card->id, $version->id])],
    ];

    // The Krayin bouncer answers a missing ACL permission with 401 on every admin route (project standard).
    foreach ($calls as [$method, $url]) {
        $this->call($method, $url)->assertUnauthorized();
        $this->json($method, $url)->assertUnauthorized();
    }

    $menuKeys = collect(menu()->getItems('admin'))->map->getKey();
    expect($menuKeys)->not->toContain('info_cards');
    expect(InfoCardVersion::count())->toBe(1);
});

test('the separate keys allow view, create, edit and publish independently', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);
    $this->actingAs(infoCardUserWith(['info_cards', 'info_cards.view']), 'user');

    $this->get(route('admin.info_cards.index'))->assertOk()->assertSee('Fictieve kaart')->assertDontSee('Nieuwe infokaart');
    $this->get(route('admin.info_cards.show', $card->id))->assertOk()->assertDontSee('Publiceer concept')->assertDontSee('Concept bewerken');
    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']))->assertUnauthorized();

    $this->actingAs(infoCardUserWith(['info_cards', 'info_cards.view', 'info_cards.publish']), 'user');
    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']))->assertRedirect();
    expect(InfoCardVersion::count())->toBe(1);
    $this->get(route('admin.info_cards.edit', $card->id))->assertUnauthorized();

    expect(collect(menu()->getItems('admin'))->map->getKey())->toContain('info_cards');
});

test('creating a card saves a draft with links, template and audit fields', function () {
    $product = Product::factory()->create(['name' => 'MRI hoofd']);
    $group = ProductGroup::factory()->create(['name' => 'MRI']);

    $response = storeInfoCard(['product_ids' => [$product->id], 'product_group_ids' => [$group->id], 'template' => 'herniapoli']);

    $card = InfoCard::with(['variants', 'products', 'productGroups'])->sole();
    $response->assertRedirect(route('admin.info_cards.show', $card->id));

    expect($card->template->value)->toBe('herniapoli')
        ->and($card->created_by)->toBe($this->admin->id)
        ->and($card->products->pluck('id')->all())->toBe([$product->id])
        ->and($card->productGroups->pluck('id')->all())->toBe([$group->id])
        ->and($card->variants)->toHaveCount(1)
        ->and($card->variants->first()->language)->toBe('nl')
        ->and($card->variants->first()->draft_content)->toContain('Niet eten vanaf middernacht')
        ->and(InfoCardVersion::count())->toBe(0)
        ->and($card->isPublished())->toBeFalse();

    $this->get(route('admin.info_cards.index'))->assertOk()->assertSee('Concept')->assertDontSee('Gepubliceerd v');
});

test('validation errors land on the right field and never put description or content in the session', function (array $input, string $field) {
    storeInfoCard($input)->assertSessionHasErrors($field);

    $old = session()->getOldInput();

    expect(InfoCard::count())->toBe(0)
        ->and($old)->not->toHaveKey('description')
        ->and($old)->not->toHaveKey('content')
        ->and($old)->toHaveKey('name');
})->with([
    'no name'              => [['name' => ''], 'name'],
    'name too long'        => [['name' => str_repeat('a', 256)], 'name'],
    'description too long' => [['description' => str_repeat('a', 501)], 'description'],
    'unknown template'     => [['template' => 'anders'], 'template'],
    'no template'          => [['template' => ''], 'template'],
    'unknown product'      => [['product_ids' => [999999]], 'product_ids.0'],
    'unknown group'        => [['product_group_ids' => [999999]], 'product_group_ids.0'],
    'unknown language'     => [['language' => 'fr'], 'language'],
]);

test('a second variant in the same language is a message at Taal, also when two requests race', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);

    $this->post(route('admin.info_cards.variants.store', $card->id), ['language' => 'nl', 'content' => '<p>Geheim</p>'])
        ->assertSessionHasErrors(['language' => InfoCardService::MESSAGE_LANGUAGE_EXISTS]);
    expect(session()->getOldInput())->not->toHaveKey('content');

    // The race: the form check passed for both, the unique index stops the second insert.
    try {
        app(InfoCardService::class)->addVariant($card, 'nl', '<p>Tweede</p>', $this->admin);
        $this->fail('Expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['language' => [InfoCardService::MESSAGE_LANGUAGE_EXISTS]]);
    }

    $this->post(route('admin.info_cards.variants.store', $card->id), ['language' => 'de', 'content' => '<p>Vorbereitung</p>'])
        ->assertRedirect(route('admin.info_cards.show', $card->id).'#taal-de');

    expect(InfoCardVariant::where('info_card_id', $card->id)->pluck('language')->sort()->values()->all())->toBe(['de', 'nl']);
});

test('a language conflict found only by the unique index is a message at Taal over HTTP, not an error page', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);

    // The race over HTTP: the unique conflict becomes a message at Taal, not an error page, and keeps content out of the session.
    $this->mock(InfoCardService::class)->shouldReceive('addVariant')
        ->andThrow(ValidationException::withMessages(['language' => InfoCardService::MESSAGE_LANGUAGE_EXISTS]));
    $this->from(route('admin.info_cards.show', $card->id))
        ->post(route('admin.info_cards.variants.store', $card->id), ['language' => 'en', 'content' => '<p>Geheim</p>'])
        ->assertRedirect(route('admin.info_cards.show', $card->id))
        ->assertSessionHasErrors(['language' => InfoCardService::MESSAGE_LANGUAGE_EXISTS]);
    expect(session()->getOldInput())->toBe(['language' => 'en']);

    expect(InfoCardVariant::where('info_card_id', $card->id)->count())->toBe(1);
});

test('description and content are stored encrypted and stay readable after a key rotation', function () {
    storeInfoCard();
    $card = InfoCard::sole();
    $variant = $card->variants()->sole();
    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']))->assertRedirect();
    $version = InfoCardVersion::sole();

    foreach ([['info_cards', 'description', $card->id], ['info_card_variants', 'draft_content', $variant->id], ['info_card_versions', 'content', $version->id]] as [$table, $column, $id]) {
        expect(storedColumn($table, $column, $id))->toStartWith(EncryptedString::ENCRYPTED_PREFIX);
    }

    useOtherAppKey(keepPrevious: true);
    $this->artisan('crm:encrypt-data', ['--reencrypt' => true])->assertSuccessful();
    config(['app.previous_keys' => []]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    expect($card->fresh()->description)->toBe('Fictieve korte omschrijving')
        ->and($variant->fresh()->draft_content)->toContain('Niet eten')
        ->and(InfoCardVersion::sole()->content)->toContain('Niet eten');
});

test('unreadable content shows as unreadable, blocks publish, preview and pdf, and is never overwritten by an empty field', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => true]);
    $variant = $card->variants->first();
    $foreign = (new Encrypter(random_bytes(32), config('app.cipher')))->encryptString('<p>Onleesbaar</p>');
    DB::table('info_card_variants')->where('id', $variant->id)->update(['draft_content' => $foreign]);
    DB::table('info_card_versions')->where('info_card_variant_id', $variant->id)->update(['content' => $foreign]);
    DB::table('info_cards')->where('id', $card->id)->update(['description' => $foreign]);

    $this->get(route('admin.info_cards.show', $card->id))->assertOk()
        ->assertSee('Inhoud niet leesbaar')->assertSee('Omschrijving niet leesbaar');
    $this->get(route('admin.info_cards.variants.edit', [$card->id, 'nl']))->assertOk()->assertSee('Inhoud niet leesbaar');

    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']), ['is_relevant_change' => 1])
        ->assertSessionHasErrors(['content' => InfoCardService::MESSAGE_UNREADABLE]);
    $this->get(route('admin.info_cards.preview', [$card->id, 'nl', 'concept' => 1]))->assertStatus(422)->assertSee('Inhoud niet leesbaar');
    $this->get(route('admin.info_cards.preview', [$card->id, 'nl']))->assertStatus(422);
    $this->get(route('admin.info_cards.pdf', [$card->id, 'nl']))->assertStatus(422);

    $this->put(route('admin.info_cards.variants.update', [$card->id, 'nl']), ['content' => ''])->assertRedirect();
    $this->put(route('admin.info_cards.update', $card->id), ['name' => 'Fictieve kaart', 'description' => '', 'template' => 'privatescan'])->assertRedirect();

    expect(storedColumn('info_card_variants', 'draft_content', $variant->id))->toBe($foreign)
        ->and(storedColumn('info_cards', 'description', $card->id))->toBe($foreign)
        ->and(InfoCardVersion::count())->toBe(1);

    $source = app(InfoCardSource::class)->latestPublication($card->id, 'nl');
    expect($source->contentUnreadable)->toBeTrue()
        ->and($source->content)->toBeNull();
});

test('publishing makes version 1, then n+1 with a required relevance, and editing afterwards stays a draft', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-01 10:15:00', 'UTC'));
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);

    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']))->assertRedirect()->assertSessionHasNoErrors();
    $first = InfoCardVersion::sole();

    expect($first->version)->toBe(1)
        ->and($first->is_relevant_change)->toBeTrue()
        ->and($first->published_by)->toBe($this->admin->id)
        ->and($first->published_by_name)->toBe('Fictieve Beheerder')
        ->and(storedColumn('info_card_versions', 'published_at', $first->id))->toBe('2026-07-01 10:15:00');

    $this->get(route('admin.info_cards.show', $card->id))->assertSee('01-07-2026 12:15')->assertSee('Gepubliceerd v1');

    $this->put(route('admin.info_cards.variants.update', [$card->id, 'nl']), ['content' => '<p>Nieuwe inhoud</p>'])->assertRedirect();
    $this->get(route('admin.info_cards.index'))->assertSee('Gepubliceerd v1')->assertSee('+ wijziging in concept');
    expect(app(InfoCardSource::class)->latestPublication($card->id, 'nl')->version)->toBe(1);

    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']))
        ->assertSessionHasErrors(['is_relevant_change' => InfoCardService::MESSAGE_RELEVANCE_REQUIRED]);
    expect(InfoCardVersion::count())->toBe(1);

    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']), ['is_relevant_change' => '0'])->assertSessionHasNoErrors();
    $second = InfoCardVersion::where('version', 2)->sole();

    expect($second->is_relevant_change)->toBeFalse()
        ->and($second->content)->toContain('Nieuwe inhoud')
        ->and($first->fresh()->content)->toContain('Inhoud Fictieve kaart nl');
    $this->get(route('admin.info_cards.index'))->assertSee('Gepubliceerd v2')->assertDontSee('+ wijziging in concept');
});

test('empty content cannot be published and published versions cannot be changed', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);
    $this->put(route('admin.info_cards.variants.update', [$card->id, 'nl']), ['content' => '<p>&nbsp;</p>'])->assertRedirect();

    $this->post(route('admin.info_cards.publish', [$card->id, 'nl']))
        ->assertSessionHasErrors(['content' => InfoCardService::MESSAGE_EMPTY]);
    expect(InfoCardVersion::count())->toBe(0);

    $version = publishInfoCard($card, 'nl', '<p>Inhoud</p>');

    expect(fn () => $version->update(['content' => '<p>Anders</p>']))->toThrow(LogicException::class)
        ->and(fn () => $version->delete())->toThrow(LogicException::class)
        ->and($version->fresh()->content)->toBe('<p>Inhoud</p>');
});

test('the overview shows name, template, status per language, last publication and links', function () {
    $product = Product::factory()->create(['name' => 'Fictief product MRI']);
    $group = ProductGroup::factory()->create(['name' => 'Fictieve groep']);
    $card = infoCardWith('<b>Kaart & co</b>', ['nl' => true, 'de' => false], ['template' => 'herniapoli']);
    $card->products()->attach($product->id);
    $card->productGroups()->attach($group->id);

    $this->get(route('admin.info_cards.index'))->assertOk()
        ->assertSee('&lt;b&gt;Kaart &amp; co&lt;/b&gt;', false)
        ->assertSee('Herniapoli')
        ->assertSee('Nederlands:')->assertSee('Gepubliceerd v1')
        ->assertSee('Duits:')->assertSee('Concept')
        ->assertSee('Fictief product MRI')->assertSee('Groep: Fictieve groep')
        ->assertSee(now()->timezone('Europe/Amsterdam')->format('d-m-Y'));
});

test('the detail shows who created, changed and published, the relevance and earlier versions', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => true], ['created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $old = InfoCardVersion::sole();
    publishInfoCard($card, 'nl', '<p>Versie twee</p>', false);

    $this->get(route('admin.info_cards.show', $card->id))->assertOk()
        ->assertSee('Aangemaakt')->assertSee('Gewijzigd')->assertSee('Fictieve Beheerder')
        ->assertSee('Versie 2 op')->assertSee('redactionele wijziging')
        ->assertSee('Bekijk versie 1')->assertSee('Inhoudelijk relevant');

    $this->get(route('admin.info_cards.version', [$card->id, $old->id]))->assertOk()->assertSee('Inhoud Fictieve kaart nl', false);

    $other = infoCardWith('Andere kaart');
    $this->get(route('admin.info_cards.version', [$other->id, $old->id]))->assertNotFound();
});

test('editing name, template and links keeps the content and versions', function () {
    $card = infoCardWith('Fictieve kaart');
    $product = Product::factory()->create();

    $this->put(route('admin.info_cards.update', $card->id), [
        'name'        => 'Nieuwe naam',
        'description' => 'Nieuwe omschrijving',
        'template'    => 'herniapoli',
        'product_ids' => [$product->id],
    ])->assertRedirect(route('admin.info_cards.show', $card->id));

    $card->refresh();

    expect($card->name)->toBe('Nieuwe naam')
        ->and($card->template->value)->toBe('herniapoli')
        ->and($card->products()->pluck('products.id')->all())->toBe([$product->id])
        ->and(InfoCardVersion::count())->toBe(1);
});

test('unknown ids and languages give 404', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);

    $this->get(route('admin.info_cards.show', 999999))->assertNotFound();
    $this->get(route('admin.info_cards.variants.edit', [$card->id, 'de']))->assertNotFound();
    $this->post(route('admin.info_cards.publish', [$card->id, 'en']))->assertNotFound();
    $this->get('/admin/info-cards/'.$card->id.'/languages/fr/preview')->assertNotFound();
    $this->get(route('admin.info_cards.preview', [$card->id, 'nl']))->assertNotFound();
});

test('the create, edit and draft screens open with the editor, templates, languages, products and groups', function () {
    $group = ProductGroup::factory()->create(['name' => 'Fictieve groep']);
    ProductGroup::factory()->withParent($group)->create(['name' => 'Subgroep']);
    Product::factory()->create(['name' => 'Fictief product']);
    $card = infoCardWith('Fictieve kaart', ['nl' => true]);

    $this->get(route('admin.info_cards.create'))->assertOk()
        ->assertSee('Privatescan')->assertSee('Herniapoli')->assertSee('Duits')->assertSee('Engels')
        ->assertSee('Fictief product')->assertSee('Fictieve groep › Subgroep')->assertSee('id="content"', false);

    $this->get(route('admin.info_cards.edit', $card->id))->assertOk()->assertSee('Fictieve kaart')->assertDontSee('id="content"', false);

    $this->get(route('admin.info_cards.variants.edit', [$card->id, 'nl']))->assertOk()
        ->assertSee('Versie 1 blijft voor patiënten zichtbaar')->assertSee('Inhoud Fictieve kaart nl');

    $this->get(route('admin.info_cards.show', $card->id))->assertOk()
        ->assertSee('Taal toevoegen')->assertSee('Publiceer concept als versie 2')->assertSee('Is deze wijziging inhoudelijk relevant');
});
