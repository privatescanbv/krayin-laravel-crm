<?php

use App\Services\InfoCards\InfoCardSelection;
use App\Services\InfoCards\InfoCardSelector;
use Webkul\Contact\Models\Person;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductGroup;

require_once __DIR__.'/helpers.php';

/*
 * Ticket #282, criteria 10-14: recursive selection per order line, drafts excluded, deduplication, loops and language.
 * Test tree: Beeldvormend onderzoek > MRI > MRI hoofd, with the product "MRI hoofd scan" in group MRI hoofd.
 */

function selectFor($order): InfoCardSelection
{
    return app(InfoCardSelector::class)->forOrder($order);
}

/**
 * @return list<string>
 */
function selectedNames(InfoCardSelection $selection): array
{
    return collect($selection->cards())->map(fn (array $selected) => $selected['card']->name)->all();
}

/**
 * @return list<string>
 */
function warningTypes(InfoCardSelection $selection): array
{
    return array_column($selection->warnings(), 'type');
}

beforeEach(function () {
    $this->tree = imagingTree();
    $this->product = Product::factory()->create(['name' => 'MRI hoofd scan', 'product_group_id' => $this->tree['head']->id]);
    $this->order = orderWithLines([[$this->product]]);
});

test('a) a direct product card wins from every group card', function () {
    infoCardWith('Productkaart')->products()->attach($this->product->id);
    infoCardWith('Kaart MRI hoofd')->productGroups()->attach($this->tree['head']->id);
    infoCardWith('Kaart MRI')->productGroups()->attach($this->tree['mri']->id);

    $selection = selectFor($this->order);

    expect(selectedNames($selection))->toBe(['Productkaart'])
        ->and($selection->cards()[0]['found_via'])->toBe(['product MRI hoofd scan'])
        ->and($selection->warnings())->toBe([]);
});

test('b) without a product card the direct group is used', function () {
    infoCardWith('Kaart MRI hoofd')->productGroups()->attach($this->tree['head']->id);
    infoCardWith('Kaart Beeldvormend')->productGroups()->attach($this->tree['root']->id);

    expect(selectedNames(selectFor($this->order)))->toBe(['Kaart MRI hoofd']);
});

test('c) the search goes up to the parent group', function () {
    infoCardWith('Kaart MRI')->productGroups()->attach($this->tree['mri']->id);

    $selection = selectFor($this->order);

    expect(selectedNames($selection))->toBe(['Kaart MRI'])
        ->and($selection->cards()[0]['found_via'])->toBe(['productgroep MRI']);
});

test('d) the search goes up to the highest group', function () {
    infoCardWith('Kaart Beeldvormend')->productGroups()->attach($this->tree['root']->id);

    expect(selectedNames(selectFor($this->order)))->toBe(['Kaart Beeldvormend']);
});

test('e) it stops at the first level with cards and never combines levels, but takes all cards of that level', function () {
    infoCardWith('Kaart MRI A')->productGroups()->attach($this->tree['mri']->id);
    infoCardWith('Kaart MRI B')->productGroups()->attach($this->tree['mri']->id);
    infoCardWith('Kaart Beeldvormend')->productGroups()->attach($this->tree['root']->id);

    expect(selectedNames(selectFor($this->order)))->toBe(['Kaart MRI A', 'Kaart MRI B']);
});

test('a card with only a draft does not count: the search goes up and warns', function () {
    infoCardWith('Concept productkaart', ['nl' => false])->products()->attach($this->product->id);
    infoCardWith('Kaart MRI')->productGroups()->attach($this->tree['mri']->id);

    $selection = selectFor($this->order);

    expect(selectedNames($selection))->toBe(['Kaart MRI'])
        ->and(warningTypes($selection))->toBe([InfoCardSelection::WARNING_DRAFT_ONLY])
        ->and($selection->warnings()[0]['message'])->toContain('alleen een concept beschikbaar')->toContain('Concept productkaart');
});

test('no card anywhere gives a warning and no selection', function () {
    $selection = selectFor($this->order);

    expect($selection->cards())->toBe([])
        ->and(warningTypes($selection))->toBe([InfoCardSelection::WARNING_NO_CARD])
        ->and($selection->warnings()[0]['message'])->toBe('Geen infokaart gevonden voor MRI hoofd scan.');
});

test('the same card through several lines is selected once', function () {
    $other = Product::factory()->create(['name' => 'MRI hoofd contrast', 'product_group_id' => $this->tree['head']->id]);
    $card = infoCardWith('Kaart MRI hoofd');
    $card->productGroups()->attach($this->tree['head']->id);
    $card->products()->attach($other->id);
    $order = orderWithLines([[$this->product], [$other], [$this->product]]);

    $selection = selectFor($order);

    expect($selection->cardIds())->toBe([$card->id])
        ->and($selection->cards()[0]['found_via'])->toBe(['productgroep MRI hoofd', 'product MRI hoofd contrast']);
});

test('lost and incorrect lines are ignored', function () {
    $lostProduct = Product::factory()->create(['name' => 'Vervallen product']);
    infoCardWith('Kaart vervallen')->products()->attach($lostProduct->id);
    $order = orderWithLines([[$lostProduct, null, 'lost'], [$lostProduct, null, 'incorrect']]);

    expect(selectFor($order)->cards())->toBe([]);
});

test('a loop in the groups or a product without group gives no error or endless loop', function () {
    $a = ProductGroup::factory()->create(['name' => 'Lus A']);
    $b = ProductGroup::factory()->create(['name' => 'Lus B', 'parent_id' => $a->id]);
    $a->update(['parent_id' => $b->id]);
    $inLoop = Product::factory()->create(['name' => 'Product in lus', 'product_group_id' => $a->id]);
    $withoutGroup = Product::factory()->create(['name' => 'Product zonder groep']);
    infoCardWith('Losse kaart')->products()->attach($withoutGroup->id);

    $selection = selectFor(orderWithLines([[$inLoop], [$withoutGroup]]));

    expect(selectedNames($selection))->toBe(['Losse kaart'])
        ->and($selection->warnings())->toBe([['type' => InfoCardSelection::WARNING_NO_CARD, 'message' => 'Geen infokaart gevonden voor Product in lus.']]);
});

test('the language follows the person of the line; empty means Dutch; a missing language warns without going up', function () {
    infoCardWith('Kaart MRI hoofd', ['nl' => true, 'de' => false])->productGroups()->attach($this->tree['head']->id);
    infoCardWith('Kaart MRI', ['de' => true])->productGroups()->attach($this->tree['mri']->id);
    $german = Person::factory()->create(['first_name' => 'Fictief', 'last_name' => 'Duitser', 'preferred_language' => 'de', 'is_active' => true]);
    $noPreference = Person::factory()->create(['first_name' => 'Fictief', 'last_name' => 'Zonder', 'preferred_language' => null]);

    $selection = selectFor(orderWithLines([[$this->product, $german], [$this->product, $noPreference]]));

    expect(selectedNames($selection))->toBe(['Kaart MRI hoofd'])
        ->and($selection->warnings())->toBe([[
            'type'    => InfoCardSelection::WARNING_MISSING_LANGUAGE,
            'message' => 'Infokaart "Kaart MRI hoofd" heeft geen gepubliceerde duits versie voor Fictief Duitser.',
        ]]);
});
