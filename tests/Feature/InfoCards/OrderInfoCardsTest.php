<?php

use App\Enums\ActivityType;
use App\Events\OrderMarkedAsSent;
use App\Models\InfoCard;
use App\Models\Order;
use App\Services\InfoCards\InfoCardSelector;
use App\Services\InfoCards\OrderInfoCardService;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;
use Webkul\Email\Models\Email;
use Webkul\Product\Models\Product;

require_once __DIR__.'/helpers.php';

/*
 * Ticket #282, criteria 15-18 and 20: confirm page, automatic linking at confirmation, managing cards on the order,
 * the logbook of the order and the link to the general terms in the confirmation mail.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->admin = infoCardAdmin();
    $this->actingAs($this->admin, 'user');

    $this->tree = imagingTree();
    $this->product = Product::factory()->create(['name' => 'MRI hoofd scan', 'product_group_id' => $this->tree['head']->id]);
    $this->card = infoCardWith('Kaart MRI hoofd');
    $this->card->productGroups()->attach($this->tree['head']->id);
});

/**
 * @return list<string>
 */
function orderLogbook(Order $order): array
{
    return Activity::where('order_id', $order->id)->where('type', ActivityType::SYSTEM)->orderBy('id')->pluck('title')->all();
}

function linkedCardIds(Order $order): array
{
    return DB::table('order_info_cards')->where('order_id', $order->id)->orderBy('info_card_id')->pluck('info_card_id')->map(fn ($id) => (int) $id)->all();
}

test('the confirm page shows the cards to add, where they were found, warnings and the terms link', function () {
    $other = Product::factory()->create(['name' => 'Los product']);
    infoCardWith('Alleen concept', ['nl' => false])->products()->attach($other->id);
    $order = orderWithLines([[$this->product], [$other]]);

    $this->get(route('admin.orders.confirm', $order->id))->assertOk()
        ->assertSee('Infokaarten')
        ->assertSee('Kaart MRI hoofd')->assertSee('gevonden via productgroep MRI hoofd')
        ->assertSee('alleen een concept beschikbaar')
        ->assertSee('Geen infokaart gevonden voor Los product.')
        ->assertSee('de bevestiging gaat gewoon door')
        ->assertSee('href="https://www.privatescan.nl/algemene-voorwaarden/"', false);

    expect(linkedCardIds($order))->toBe([]);
});

test('confirming the combined order links the selected cards once, without version or language', function () {
    $order = orderWithLines([[$this->product], [$this->product]]);

    $this->postJson(route('admin.orders.status.sent', $order->id))->assertOk();

    expect(linkedCardIds($order))->toBe([$this->card->id])
        ->and(Schema::getColumnListing('order_info_cards'))->not->toContain('version')->not->toContain('language')->not->toContain('info_card_version_id')
        ->and(DB::table('order_info_cards')->value('source'))->toBe(OrderInfoCardService::SOURCE_AUTOMATIC)
        ->and(orderLogbook($order))->toBe(['Infokaart toegevoegd: Kaart MRI hoofd']);

    $activity = Activity::where('order_id', $order->id)->where('type', ActivityType::SYSTEM)->sole();
    expect($activity->user_id)->toBe($this->admin->id)
        ->and($activity->additional)->toBe(['info_card' => ['id' => $this->card->id, 'name' => 'Kaart MRI hoofd'], 'source' => 'automatic'])
        ->and(json_encode($activity->getAttributes()))->not->toContain('Inhoud Kaart');

    $this->get(route('admin.orders.confirm', $order->id))->assertOk()->assertSee('bij de eerste bevestiging vastgelegd');
});

test('confirming again never adds a removed card back and never doubles a link', function () {
    $order = orderWithLines([[$this->product]]);
    OrderMarkedAsSent::dispatch($order, $this->admin->id);

    $this->delete(route('admin.orders.info_cards.destroy', [$order->id, $this->card->id]))->assertRedirect();
    OrderMarkedAsSent::dispatch($order, $this->admin->id);
    OrderMarkedAsSent::dispatch($order, null);

    expect(linkedCardIds($order))->toBe([])
        ->and(orderLogbook($order))->toBe(['Infokaart toegevoegd: Kaart MRI hoofd', 'Infokaart verwijderd: Kaart MRI hoofd']);
});

test('the per-person confirmation links the cards when the last person is confirmed', function () {
    $person = Person::factory()->create(['is_active' => true]);
    $order = orderWithLines([[$this->product, $person]]);
    $order->update(['combine_order' => false]);
    $order->salesLead->persons()->attach($person->id);

    $this->postJson(route('admin.orders.confirmation.person.sent', [$order->id, $person->id]))->assertOk()->assertJson(['all_confirmed' => true]);

    expect(linkedCardIds($order))->toBe([$this->card->id]);
});

test('a failing selection never blocks the confirmation and logs ids only', function () {
    Log::spy();
    $this->mock(InfoCardSelector::class)->shouldReceive('forOrder')->andThrow(new RuntimeException('Fictieve fout met Kaart MRI hoofd'));
    $order = orderWithLines([[$this->product]]);

    $this->postJson(route('admin.orders.status.sent', $order->id))->assertOk();

    expect(linkedCardIds($order))->toBe([])
        ->and(app(OrderInfoCardService::class)->hasAutomaticSelection($order))->toBeFalse();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context = []) => $message === 'Infokaarten koppelen bij orderbevestiging mislukt'
            && $context === ['order_id' => $order->id, 'user_id' => $this->admin->id, 'exception' => RuntimeException::class])
        ->once();
});

test('a failure halfway leaves no link and no logbook line', function () {
    $second = infoCardWith('Tweede kaart');
    $second->productGroups()->attach($this->tree['head']->id);
    $order = orderWithLines([[$this->product]]);
    $calls = 0;
    $this->mock(ActivityRepository::class)->shouldReceive('createSystem')->andReturnUsing(function () use (&$calls) {
        if (++$calls === 2) {
            throw new RuntimeException('Fictief');
        }

        return new Activity;
    });

    OrderMarkedAsSent::dispatch($order, $this->admin->id);

    expect(linkedCardIds($order))->toBe([])
        ->and(DB::table('order_info_card_selections')->count())->toBe(0);
});

test('the order view lists the cards and lets an editor add and remove them, with logbook lines', function () {
    $order = orderWithLines([[$this->product]]);
    $extra = infoCardWith('Extra kaart', ['de' => true]);

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSee('Infokaart toevoegen')->assertSee('Extra kaart');

    $this->post(route('admin.orders.info_cards.store', $order->id), ['info_card_id' => $extra->id])
        ->assertRedirect(route('admin.orders.view', $order->id).'#infokaarten');

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSee('Extra kaart')->assertSee('Handmatig toegevoegd')->assertSee('Duits')->assertSee('Verwijderen');

    $this->post(route('admin.orders.info_cards.store', $order->id), ['info_card_id' => $extra->id])
        ->assertSessionHasErrors(['info_card_id' => OrderInfoCardService::MESSAGE_ALREADY_LINKED]);

    $this->delete(route('admin.orders.info_cards.destroy', [$order->id, $extra->id]))->assertRedirect();

    expect(linkedCardIds($order))->toBe([])
        ->and(orderLogbook($order))->toBe(['Infokaart toegevoegd: Extra kaart', 'Infokaart verwijderd: Extra kaart'])
        ->and(Activity::where('order_id', $order->id)->where('type', ActivityType::SYSTEM)->pluck('user_id')->unique()->all())->toBe([$this->admin->id]);
});

test('the order view shows the automatic selection until the order is confirmed, then the linked cards', function () {
    $other = Product::factory()->create(['name' => 'Los product']);
    $order = orderWithLines([[$this->product], [$other]]);
    $selected = 'data-selected-info-card="'.$this->card->id.'"';
    $linked = 'data-order-info-card="'.$this->card->id.'"';

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSeeInOrder(["setSection('algemeen')", "setSection('infokaarten')", "setSection('activiteiten')"], false)
        ->assertSee('data-info-cards-count="1"', false)
        ->assertSee("const validSections = ['algemeen', 'infokaarten'", false)
        ->assertSee('Worden bij het bevestigen gekoppeld:')
        ->assertSee($selected, false)->assertSee('gevonden via productgroep MRI hoofd')
        ->assertSee('Geen infokaart gevonden voor Los product.')
        ->assertDontSee($linked, false)->assertDontSee('Geen infokaarten gekoppeld.');

    expect(linkedCardIds($order))->toBe([]);

    OrderMarkedAsSent::dispatch($order, $this->admin->id);

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSee($linked, false)->assertSee('Automatisch bij orderbevestiging')
        ->assertSee('data-info-cards-count="1"', false)
        ->assertDontSee($selected, false)->assertDontSee('Worden bij het bevestigen gekoppeld:');
});

test('a card that was already added by hand is not listed again as automatic selection', function () {
    $order = orderWithLines([[$this->product]]);
    app(OrderInfoCardService::class)->attach($order, $this->card, $this->admin->id);

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSee('data-order-info-card="'.$this->card->id.'"', false)
        ->assertDontSee('data-selected-info-card', false)
        ->assertSee('data-info-cards-count="1"', false);
});

test('the explanation on the order links to an existing chapter of the manual, for logged-in users only', function () {
    $order = orderWithLines([[$this->product]]);

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSee('href="'.route('admin.manual.sales').'#infokaart-nieuwe-versies"', false);

    $manual = $this->get(route('admin.manual.sales'))->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    expect($manual->baseResponse->getFile()->getContent())->toContain('id="infokaart-nieuwe-versies"');

    auth()->guard('user')->logout();
    $this->get(route('admin.manual.sales'))->assertRedirect(route('admin.session.create'));
});

test('a card without a published language cannot be added', function () {
    $order = orderWithLines([[$this->product]]);
    $draft = infoCardWith('Concept kaart', ['nl' => false]);

    $this->get(route('admin.orders.view', $order->id))->assertDontSee('Concept kaart');
    $this->post(route('admin.orders.info_cards.store', $order->id), ['info_card_id' => $draft->id])
        ->assertSessionHasErrors(['info_card_id' => OrderInfoCardService::MESSAGE_NOT_PUBLISHED]);
    $this->post(route('admin.orders.info_cards.store', $order->id), ['info_card_id' => ''])->assertSessionHasErrors('info_card_id');

    expect(linkedCardIds($order))->toBe([])->and(orderLogbook($order))->toBe([]);
});

test('without the order edit right there are no buttons and the routes are refused; unknown ids give 404', function () {
    $order = orderWithLines([[$this->product]]);
    app(OrderInfoCardService::class)->attach($order, $this->card, $this->admin->id);

    $this->delete(route('admin.orders.info_cards.destroy', [$order->id, 999999]))->assertNotFound();
    $this->delete(route('admin.orders.info_cards.destroy', [999999, $this->card->id]))->assertNotFound();
    $this->post(route('admin.orders.info_cards.store', 999999), ['info_card_id' => $this->card->id])->assertNotFound();
    $this->post(route('admin.orders.info_cards.store', $order->id), ['info_card_id' => 999999])->assertSessionHasErrors('info_card_id');

    $this->actingAs(infoCardUserWith(['orders', 'orders.view']), 'user');

    $this->get(route('admin.orders.view', $order->id))->assertOk()
        ->assertSee('Kaart MRI hoofd')->assertDontSee('Infokaart toevoegen')
        ->assertDontSee(route('admin.orders.info_cards.destroy', [$order->id, $this->card->id]))
        ->assertDontSee(route('admin.orders.info_cards.store', $order->id));
    // The Krayin bouncer answers a missing ACL permission with 401 (project standard).
    $this->post(route('admin.orders.info_cards.store', $order->id), ['info_card_id' => $this->card->id])->assertUnauthorized();
    $this->deleteJson(route('admin.orders.info_cards.destroy', [$order->id, $this->card->id]))->assertUnauthorized();

    expect(linkedCardIds($order))->toBe([$this->card->id]);
});

test('the confirmation mail from the confirm page holds exactly one link to the terms, also for Herniapoli', function (string $body, string $template) {
    $order = orderWithLines([[$this->product]]);
    $this->card->update(['template' => $template]);

    $this->post(route('admin.mail.store'), [
        'reply_to'              => ['patient@voorbeeld.test'],
        'reply'                 => $body,
        'subject'               => 'Bevestiging van uw afspraak',
        'order_id'              => $order->id,
        'order_acknowledgement' => '1',
    ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertSuccessful();

    $reply = Email::where('order_id', $order->id)->sole()->reply;

    expect(substr_count($reply, 'href="https://www.privatescan.nl/algemene-voorwaarden/"'))->toBe(1)
        ->and($reply)->toContain('Uw afspraak is bevestigd');
})->with([
    'template without link'  => ['<p>Uw afspraak is bevestigd.</p>', 'privatescan'],
    'template with the link' => ['<p>Uw afspraak is bevestigd. <a href="https://www.privatescan.nl/algemene-voorwaarden/">voorwaarden</a></p>', 'privatescan'],
    'link twice, Herniapoli' => ['<p>Uw afspraak is bevestigd. <a href="https://www.privatescan.nl/algemene-voorwaarden">a</a> <a href=\'https://www.privatescan.nl/algemene-voorwaarden/\'>b</a></p>', 'herniapoli'],
]);

test('other mails are left alone', function () {
    $order = orderWithLines([[$this->product]]);

    $this->post(route('admin.mail.store'), [
        'reply_to' => ['patient@voorbeeld.test'],
        'reply'    => '<p>Losse mail</p>',
        'subject'  => 'Vraag',
        'order_id' => $order->id,
    ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertSuccessful();

    expect(Email::where('order_id', $order->id)->sole()->reply)->toBe('<p>Losse mail</p>');
});

test('the confirm page sends the acknowledgement flag with the mail', function () {
    $order = orderWithLines([[$this->product]]);

    $this->get(route('admin.orders.confirm', $order->id))->assertOk()
        ->assertSee("formData.append('order_acknowledgement', '1');", false);
});

test('an old order without cards shows that no cards are linked', function () {
    $order = Order::factory()->create();

    $this->get(route('admin.orders.view', $order->id))->assertOk()->assertSee('Geen infokaarten gekoppeld.')->assertSee('data-info-cards-count="0"', false);
    expect(InfoCard::count())->toBe(1);
});
