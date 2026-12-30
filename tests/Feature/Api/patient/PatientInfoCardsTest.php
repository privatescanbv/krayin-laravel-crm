<?php

use App\Enums\PipelineStage;
use App\Models\InfoCard;
use App\Models\InfoCardRead;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Models\Order;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\InfoCards\InfoCardService;
use App\Services\InfoCards\OrderInfoCardService;
use App\Services\PatientPortal\PatientInfoCardService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

require_once __DIR__.'/../../InfoCards/helpers.php';

/*
 * Ticket #789: info cards of a sale in the patient portal on top of #282. P is the patient with sale S (orders A1 and
 * A2), Q another patient with sale SQ (order B), D a delegate of P on S. Full middleware stack, Socialite mocked;
 * fictitious data only.
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);

    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->andReturnUsing(function (string $token) {
        $user = new SocialiteUser;
        $user->setRaw(['sub' => "kc-{$token}"]);

        return $user->map(['id' => "kc-{$token}", 'email' => "{$token}@example.com"]);
    });
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->patient = Person::factory()->create(['keycloak_user_id' => 'kc-p', 'preferred_language' => null]);
    $this->delegate = Person::factory()->create(['keycloak_user_id' => 'kc-d']);
    $this->other = Person::factory()->create(['keycloak_user_id' => 'kc-q']);

    $this->sale = infoCardSale($this->patient);
    $this->a1 = Order::factory()->create(['sales_lead_id' => $this->sale->id]);
    $this->a2 = Order::factory()->create(['sales_lead_id' => $this->sale->id]);
    $this->otherSale = infoCardSale($this->other);
    $this->b = Order::factory()->create(['sales_lead_id' => $this->otherSale->id]);
});

function infoCardSale(Person $person): SalesLead
{
    $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function linkCard(Order $order, InfoCard $card): void
{
    app(OrderInfoCardService::class)->attach($order, $card, infoCardPublisher()->id);
}

function cardCall(string $as, string $method, string $path, array $data = []): TestResponse
{
    return test()->json($method, "/api/patient/me/{$path}", $data, ['Authorization' => "Bearer {$as}"]);
}

function cardList(string $query = ''): TestResponse
{
    return cardCall('p', 'GET', 'info-cards?sale_id='.test()->sale->id.$query);
}

function readCard(InfoCard $card, int $versionId, array $extra = [], string $as = 'p', string $prefix = ''): TestResponse
{
    return cardCall($as, 'POST', "{$prefix}info-cards/{$card->id}/read", $extra + ['sale_id' => test()->sale->id, 'version_id' => $versionId]);
}

function currentVersion(InfoCard $card, string $language = 'nl'): InfoCardVersion
{
    return InfoCardVariant::where('info_card_id', $card->id)->where('language', $language)->sole()->latestVersion;
}

function cardMandate(array $attributes = []): PatientMandate
{
    return PatientMandate::factory()->active(test()->delegate)->create($attributes + [
        'person_id'     => test()->patient->id,
        'sales_lead_id' => test()->sale->id,
        'permissions'   => ['dossier'],
    ]);
}

/**
 * @return list<array{event: string, outcome: string, object: array{category: string, id: int|null}}>
 */
function cardAccessRecords(): array
{
    return Activity::query()->where('additional->audit', Activity::AUDIT_MANDATE_ACCESS)->orderBy('id')->get()
        ->map(fn (Activity $row) => ['event' => $row->additional['event'], 'outcome' => $row->additional['outcome'], 'object' => $row->additional['object']])->all();
}

it('lists exactly the linked published cards of the sale, each once with all its orders (criterion 1)', function () {
    $k1 = infoCardWith('Fictieve kaart K1');
    $v2 = publishInfoCard($k1, 'nl', '<p>K1 versie twee</p>', true);
    $k2 = infoCardWith('Fictieve kaart K2', ['nl' => false]);
    $k3 = infoCardWith('Fictieve kaart K3');
    $k4 = infoCardWith('Fictieve kaart K4');
    linkCard($this->a1, $k1);
    linkCard($this->a2, $k1);
    // A draft-only card cannot be linked through the CRM; simulate an old link to prove it is never offered.
    DB::table('order_info_cards')->insert(['order_id' => $this->a1->id, 'info_card_id' => $k2->id, 'source' => 'manual', 'created_at' => now('UTC')]);
    linkCard($this->b, $k3);

    $data = cardList()->assertOk()->json('data');

    expect($data)->toHaveCount(1)
        ->and($data[0])->toMatchArray([
            'card_id'    => $k1->id,
            'name'       => 'Fictieve kaart K1',
            'version_id' => $v2->id,
            'version'    => 2,
            'language'   => 'nl',
            'orders'     => [$this->a1->id, $this->a2->id],
        ])
        ->and(array_keys($data[0]))->toBe([
            'card_id', 'name', 'template', 'version_id', 'version', 'language', 'requested_language', 'language_fallback',
            'published_at', 'orders', 'read_status', 'last_read_version', 'last_read_at', 'pdf_url',
        ]);

    foreach ([$k2, $k3, $k4] as $card) {
        cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$this->sale->id}")->assertNotFound();
        cardCall('p', 'GET', "info-cards/{$card->id}/pdf?sale_id={$this->sale->id}")->assertNotFound();
        readCard($card, $v2->id)->assertNotFound();
    }

    cardCall('q', 'GET', "info-cards?sale_id={$this->otherSale->id}")->assertOk()->assertJsonPath('data.0.card_id', $k3->id)->assertJsonCount(1, 'data');
});

it('gives the requested, preferred or fallback language and refuses an unknown one (criterion 2)', function () {
    $all = infoCardWith('Fictieve kaart alle talen', ['nl' => true, 'de' => true, 'en' => true]);
    $dutchOnly = infoCardWith('Fictieve kaart NL', ['nl' => true, 'de' => false]);
    $germanOnly = infoCardWith('Fictieve kaart DE', ['de' => true]);
    $englishAndGerman = infoCardWith('Fictieve kaart EN DE', ['de' => true, 'en' => true]);
    foreach ([$all, $dutchOnly, $germanOnly, $englishAndGerman] as $card) {
        linkCard($this->a1, $card);
    }
    $languages = fn (TestResponse $response) => collect($response->assertOk()->json('data'))
        ->mapWithKeys(fn (array $card) => [$card['card_id'] => [$card['language'], $card['requested_language'], $card['language_fallback']]])->all();

    expect($languages(cardList('&locale=de')))->toBe([
        $all->id              => ['de', 'de', false],
        $dutchOnly->id        => ['nl', 'de', true],
        $germanOnly->id       => ['de', 'de', false],
        $englishAndGerman->id => ['de', 'de', false],
    ])->and($languages(cardList()))->toBe([
        $all->id              => ['nl', 'nl', false],
        $dutchOnly->id        => ['nl', 'nl', false],
        $germanOnly->id       => ['de', 'nl', true],
        $englishAndGerman->id => ['en', 'nl', true],
    ]);

    $this->patient->update(['preferred_language' => 'de']);
    expect($languages(cardList())[$all->id])->toBe(['de', 'de', false]);

    cardCall('p', 'PUT', 'preferences', ['preferences' => ['language' => 'en']])->assertOk();
    expect($languages(cardList())[$all->id])->toBe(['en', 'en', false])
        ->and($languages(cardList())[$germanOnly->id])->toBe(['de', 'en', true]);

    $detail = cardCall('p', 'GET', "info-cards/{$all->id}?sale_id={$this->sale->id}")->assertOk();
    expect($detail->json('data.content'))->toContain('Inhoud Fictieve kaart alle talen en')
        ->and($detail->json('data.pdf_url'))->toBe("/api/patient/me/info-cards/{$all->id}/pdf?sale_id={$this->sale->id}&locale=en");

    cardList('&locale=fr')->assertUnprocessable()->assertJsonValidationErrors('locale');
});

it('shows a new publication on the same order without a new link (criterion 3)', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    expect(cardList()->json('data.0.version'))->toBe(1);

    $v2 = publishInfoCard($card, 'nl', '<p>Nieuwe inhoud</p>', false);

    cardList()->assertOk()->assertJsonPath('data.0.version', 2)->assertJsonPath('data.0.version_id', $v2->id)->assertJsonCount(1, 'data');
    cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$this->sale->id}")->assertOk()->assertJsonPath('data.content', '<p>Nieuwe inhoud</p>');
    expect(DB::table('order_info_cards')->where('info_card_id', $card->id)->count())->toBe(1);
});

it('registers a read of the current version once, keeps earlier ones and refuses a stale or foreign version (criterion 4)', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => true, 'de' => true]);
    $otherCard = infoCardWith('Fictieve andere kaart');
    linkCard($this->a1, $card);
    $v1 = currentVersion($card);

    $this->travelTo(CarbonImmutable::parse('2026-12-03 14:00:00', 'UTC'));
    readCard($card, $v1->id)->assertCreated()->assertJsonPath('data.read_status', 'read')->assertJsonPath('data.last_read_at', '2026-12-03T14:00:00Z');
    readCard($card, $v1->id)->assertOk()->assertJsonPath('data.last_read_version', 1);

    $read = InfoCardRead::sole();
    expect($read->only(['person_id', 'sales_lead_id', 'info_card_version_id', 'actor_person_id', 'relation', 'patient_mandate_id']))->toBe([
        'person_id'            => $this->patient->id,
        'sales_lead_id'        => $this->sale->id,
        'info_card_version_id' => $v1->id,
        'actor_person_id'      => $this->patient->id,
        'relation'             => 'self',
        'patient_mandate_id'   => null,
    ])->and(DB::table('info_card_reads')->value('read_at'))->toBe('2026-12-03 14:00:00');

    $v2 = publishInfoCard($card, 'nl', '<p>Twee</p>', true);
    readCard($card, $v1->id)->assertStatus(409)
        ->assertJsonPath('current', ['version_id' => $v2->id, 'version' => 2, 'language' => 'nl']);
    expect(InfoCardRead::count())->toBe(1);

    readCard($card, currentVersion($otherCard)->id)->assertUnprocessable()->assertJsonValidationErrors('version_id');
    readCard($card, currentVersion($card, 'de')->id)->assertUnprocessable()->assertJsonValidationErrors('version_id');
    readCard($card, currentVersion($card, 'de')->id, ['locale' => 'de'])->assertCreated();
    readCard($card, $v2->id, ['version_id' => null])->assertUnprocessable()->assertJsonValidationErrors('version_id');

    readCard($card, $v2->id)->assertCreated();
    expect(InfoCardRead::orderBy('id')->pluck('info_card_version_id')->all())->toBe([$v1->id, currentVersion($card, 'de')->id, $v2->id]);
});

it('gives unread, read and updated by relevance, and never reads a newer version by itself (criterion 5)', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    $status = fn () => collect(cardList()->json('data.0'))->only(['read_status', 'last_read_version', 'version'])->all();

    expect($status())->toBe(['version' => 1, 'read_status' => 'unread', 'last_read_version' => null]);

    publishInfoCard($card, 'nl', '<p>Redactioneel</p>', false);
    expect($status())->toBe(['version' => 2, 'read_status' => 'unread', 'last_read_version' => null]);

    readCard($card, currentVersion($card)->id)->assertCreated();
    expect($status())->toBe(['version' => 2, 'read_status' => 'read', 'last_read_version' => 2]);

    publishInfoCard($card, 'nl', '<p>Alleen tikfout</p>', false);
    expect($status())->toBe(['version' => 3, 'read_status' => 'read', 'last_read_version' => 2]);

    publishInfoCard($card, 'nl', '<p>Andere voorbereiding</p>', true);
    publishInfoCard($card, 'nl', '<p>Daarna redactioneel</p>', false);
    expect($status())->toBe(['version' => 5, 'read_status' => 'updated', 'last_read_version' => 2]);

    readCard($card, currentVersion($card)->id)->assertCreated()->assertJsonPath('data.read_status', 'read');
    publishInfoCard($card, 'nl', '<p>Weer relevant</p>', true);
    expect($status())->toBe(['version' => 6, 'read_status' => 'updated', 'last_read_version' => 5])
        ->and(InfoCardRead::count())->toBe(2);

    // Read status is per language: the German variant is unread even though Dutch was read.
    $german = InfoCardVariant::factory()->create(['info_card_id' => $card->id, 'language' => 'de', 'draft_content' => '<p>Deutsch</p>']);
    app(InfoCardService::class)->publish($german, null, infoCardPublisher());
    cardList('&locale=de')->assertJsonPath('data.0.read_status', 'unread');
});

it('checks rights, link and publication on every endpoint for patient, delegate and others (criterion 6)', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    $version = currentVersion($card);
    $sale = $this->sale->id;

    // Patient: list, detail, pdf, read.
    cardList()->assertOk();
    cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$sale}")->assertOk();
    $pdf = cardCall('p', 'GET', "info-cards/{$card->id}/pdf?sale_id={$sale}")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toBe("attachment; filename=\"infokaart-{$card->id}-v1-nl.pdf\"")
        ->and($pdf->getContent())->toStartWith('%PDF');
    readCard($card, $version->id)->assertCreated();

    // Same routes on patient/{id} with the API key.
    $this->getJson("/api/patient/kc-p/info-cards?sale_id={$sale}", ['X-API-KEY' => 'test-api-key'])->assertOk()
        ->assertJsonPath('data.0.pdf_url', "/api/patient/kc-p/info-cards/{$card->id}/pdf?sale_id={$sale}&locale=nl");

    // Delegate with dossier and acting: 200/201, in the mandate route group.
    $mandate = cardMandate(['can_act' => true]);
    $prefix = "mandates/{$mandate->id}/";
    cardCall('d', 'GET', "{$prefix}info-cards")->assertOk()->assertJsonPath('data.0.read_status', 'read')
        ->assertJsonPath('data.0.pdf_url', "/api/patient/me/mandates/{$mandate->id}/info-cards/{$card->id}/pdf?sale_id={$sale}&locale=nl");
    cardCall('d', 'GET', "{$prefix}info-cards/{$card->id}")->assertOk();
    cardCall('d', 'GET', "{$prefix}info-cards/{$card->id}/pdf")->assertOk();
    readCard($card, $version->id, [], 'd', $prefix)->assertCreated();
    readCard($card, $version->id, [], 'd', $prefix)->assertOk();

    expect(InfoCardRead::where('relation', 'delegate')->sole()->only(['person_id', 'actor_person_id', 'patient_mandate_id', 'sales_lead_id']))->toBe([
        'person_id'          => $this->patient->id,
        'actor_person_id'    => $this->delegate->id,
        'patient_mandate_id' => $mandate->id,
        'sales_lead_id'      => $this->sale->id,
    ]);

    // Delegate without dossier: 403 with a denied record; reading without act: 403.
    $documentsOnly = cardMandate(['permissions' => ['documents'], 'recipient_email' => 'ander@example.com']);
    $before = count(cardAccessRecords());
    foreach (['info-cards', "info-cards/{$card->id}", "info-cards/{$card->id}/pdf"] as $path) {
        cardCall('d', 'GET', "mandates/{$documentsOnly->id}/{$path}")->assertForbidden();
    }
    $readOnly = cardMandate(['recipient_email' => 'derde@example.com']);
    readCard($card, $version->id, [], 'd', "mandates/{$readOnly->id}/")->assertForbidden();
    expect(array_column(array_slice(cardAccessRecords(), $before), 'outcome'))->toBe(['denied', 'denied', 'denied', 'denied']);

    // Revoked mandate, sale of another patient, unknown sale: 404.
    $mandate->update(['revoked_at' => now()]);
    cardCall('d', 'GET', "{$prefix}info-cards")->assertNotFound();
    cardCall('d', 'GET', "{$prefix}info-cards/{$card->id}/pdf")->assertNotFound();
    readCard($card, $version->id, [], 'd', $prefix)->assertNotFound();
    foreach ([$this->otherSale->id, 999999] as $foreign) {
        cardCall('p', 'GET', "info-cards?sale_id={$foreign}")->assertNotFound();
        cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$foreign}")->assertNotFound();
        cardCall('p', 'GET', "info-cards/{$card->id}/pdf?sale_id={$foreign}")->assertNotFound();
        readCard($card, $version->id, ['sale_id' => $foreign])->assertNotFound();
    }
    cardCall('q', 'GET', "info-cards/{$card->id}?sale_id={$sale}")->assertNotFound();

    // sale_id missing: 422.
    cardCall('p', 'GET', 'info-cards')->assertUnprocessable()->assertJsonValidationErrors('sale_id');
    cardCall('p', 'GET', "info-cards/{$card->id}")->assertUnprocessable()->assertJsonValidationErrors('sale_id');
    cardCall('p', 'GET', "info-cards/{$card->id}/pdf")->assertUnprocessable()->assertJsonValidationErrors('sale_id');
    cardCall('p', 'POST', "info-cards/{$card->id}/read", ['version_id' => $version->id])->assertUnprocessable()->assertJsonValidationErrors('sale_id');
});

it('records delegate views, downloads and reads with ids only, and nothing for the patient (criterion 10)', function () {
    $card = infoCardWith('Geheime fictieve kaartnaam');
    publishInfoCard($card, 'nl', '<p>Geheime fictieve inhoud</p>', true);
    linkCard($this->a1, $card);
    $version = currentVersion($card);

    cardList();
    cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$this->sale->id}");
    readCard($card, $version->id)->assertCreated();
    expect(cardAccessRecords())->toBe([])
        ->and(Activity::query()->where('title', 'like', '%infokaart%gelezen%')->count())->toBe(0);

    $mandate = cardMandate(['can_act' => true]);
    $prefix = "mandates/{$mandate->id}/";
    cardCall('d', 'GET', "{$prefix}info-cards")->assertOk();
    cardCall('d', 'GET', "{$prefix}info-cards/{$card->id}")->assertOk();
    cardCall('d', 'GET', "{$prefix}info-cards/{$card->id}/pdf")->assertOk();
    readCard($card, $version->id, [], 'd', $prefix)->assertCreated();
    readCard($card, $version->id, [], 'd', $prefix)->assertOk();

    expect(cardAccessRecords())->toBe([
        ['event' => 'viewed', 'outcome' => 'success', 'object' => ['category' => 'info_card', 'id' => null]],
        ['event' => 'viewed', 'outcome' => 'success', 'object' => ['category' => 'info_card', 'id' => $card->id]],
        ['event' => 'downloaded', 'outcome' => 'success', 'object' => ['category' => 'info_card', 'id' => $card->id]],
    ]);

    $action = Activity::query()->where('additional->mandate_id', $mandate->id)->where('additional->event', 'changed')->sole();
    expect($action->title)->toContain("infokaart {$card->id} versie 2 als gelezen geregistreerd namens de patiënt")
        ->and($action->additional['object'])->toBe(['category' => 'info_card', 'id' => $card->id]);

    $mandateRows = Activity::query()->whereNotNull('additional->mandate_id')->get();
    expect($mandateRows)->not->toBeEmpty()
        ->and($mandateRows->map(fn (Activity $row) => $row->title.json_encode($row->additional))->implode(' '))
        ->not->toContain('Geheime fictieve kaartnaam')->not->toContain('Geheime fictieve inhoud');
});

it('keeps card name and content out of the api log on every info card route and variant (criterion 10)', function () {
    config(['api-http-log.enabled' => true]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = json_encode([$event->message, $event->context], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    });

    $card = infoCardWith('Geheime fictieve kaartnaam');
    publishInfoCard($card, 'nl', '<p>Geheime fictieve inhoud</p>', true);
    linkCard($this->a1, $card);
    $old = currentVersion($card);
    publishInfoCard($card, 'nl', '<p>Geheime fictieve inhoud twee</p>', true);
    $version = currentVersion($card);
    $sale = $this->sale->id;
    $mandate = cardMandate(['can_act' => true]);
    $apiKey = ['X-API-KEY' => 'test-api-key'];

    foreach (['' => 'p', "mandates/{$mandate->id}/" => 'd'] as $prefix => $as) {
        cardCall($as, 'GET', "{$prefix}info-cards?sale_id={$sale}")->assertOk();
        cardCall($as, 'GET', "{$prefix}info-cards/{$card->id}?sale_id={$sale}")->assertOk()->assertJsonPath('data.name', 'Geheime fictieve kaartnaam');
        cardCall($as, 'GET', "{$prefix}info-cards/{$card->id}/pdf?sale_id={$sale}")->assertOk();
        readCard($card, $old->id, [], $as, $prefix)->assertStatus(409);
        readCard($card, $version->id, [], $as, $prefix)->assertSuccessful()->assertJsonPath('data.name', 'Geheime fictieve kaartnaam');
    }
    $this->getJson("/api/patient/kc-p/info-cards?sale_id={$sale}", $apiKey)->assertOk();
    $this->getJson("/api/patient/kc-p/info-cards/{$card->id}?sale_id={$sale}", $apiKey)->assertOk();
    $this->getJson("/api/patient/kc-p/info-cards/{$card->id}/pdf?sale_id={$sale}", $apiKey)->assertOk();
    $this->postJson("/api/patient/kc-p/info-cards/{$card->id}/read", ['sale_id' => $sale, 'version_id' => $version->id], $apiKey)->assertSuccessful();

    $apiLines = collect($logged)->filter(fn (string $line) => str_contains($line, 'api_http'));
    expect($apiLines)->toHaveCount(14)
        ->and($apiLines->filter(fn (string $line) => str_contains($line, '[REDACTED]'))->count())->toBeGreaterThanOrEqual(8)
        ->and(implode("\n", $logged))->not->toContain('Geheime fictieve kaartnaam')->not->toContain('Geheime fictieve inhoud');
});

it('redacts card name and content for every registered info card route', function () {
    $names = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->getName())
        ->filter(fn (?string $name) => $name !== null && str_starts_with($name, 'api.') && str_contains($name, 'info-cards.'))
        ->values();
    $redacted = config('api-http-log.redact_input_keys_by_route');

    expect($names)->toHaveCount(12);
    foreach ($names as $name) {
        expect($redacted[$name] ?? [])->toContain('name', 'content');
    }
});

it('reads links and publications live: publication, unlinking and a second order show on the next call (criteria 7 and 11)', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    readCard($card, currentVersion($card)->id)->assertCreated();

    cardList()->assertJsonPath('data.0.version', 1);
    publishInfoCard($card, 'nl', '<p>Nieuw</p>', true);
    cardList()->assertJsonPath('data.0.version', 2)->assertJsonPath('data.0.read_status', 'updated');

    linkCard($this->a2, $card);
    cardList()->assertJsonPath('data.0.orders', [$this->a1->id, $this->a2->id]);
    app(OrderInfoCardService::class)->detach($this->a1, $card, infoCardPublisher()->id);
    cardList()->assertJsonPath('data.0.orders', [$this->a2->id]);
    app(OrderInfoCardService::class)->detach($this->a2, $card, infoCardPublisher()->id);

    cardList()->assertOk()->assertJsonCount(0, 'data');
    cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$this->sale->id}")->assertNotFound();
    cardCall('p', 'GET', "info-cards/{$card->id}/pdf?sale_id={$this->sale->id}")->assertNotFound();
    readCard($card, currentVersion($card)->id)->assertNotFound();

    // The registration points at the version and the sale and survives unlinking.
    expect(InfoCardRead::sole()->only(['info_card_version_id', 'sales_lead_id']))->toBe(['info_card_version_id' => $card->variants->first()->versions()->where('version', 1)->value('id'), 'sales_lead_id' => $this->sale->id]);

    linkCard($this->a1, $card);
    cardList()->assertJsonPath('data.0.read_status', 'updated')->assertJsonPath('data.0.last_read_version', 1);
});

it('reports unreadable content and never registers or renders it (criterion 8)', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    $version = currentVersion($card);
    $foreign = (new Encrypter(random_bytes(32), config('app.cipher')))->encryptString('<p>Onleesbaar</p>');
    DB::table('info_card_versions')->where('id', $version->id)->update(['content' => $foreign]);

    cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$this->sale->id}")->assertOk()
        ->assertJsonPath('data.content', null)->assertJsonPath('data.content_unreadable', true);
    cardCall('p', 'GET', "info-cards/{$card->id}/pdf?sale_id={$this->sale->id}")->assertStatus(503)
        ->assertExactJson(['message' => PatientInfoCardService::MESSAGE_UNAVAILABLE]);
    readCard($card, $version->id)->assertStatus(409)->assertExactJson(['message' => PatientInfoCardService::MESSAGE_UNAVAILABLE]);
    expect(InfoCardRead::count())->toBe(0);
});

it('strips scripts and javascript links from the content (criterion 9)', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    DB::table('info_card_versions')->where('id', currentVersion($card)->id)
        ->update(['content' => Crypt::encryptString('<p onclick="alert(1)">Tekst</p><script>alert(1)</script><a href="javascript:alert(1)">klik</a>')]);

    $content = cardCall('p', 'GET', "info-cards/{$card->id}?sale_id={$this->sale->id}")->assertOk()->json('data.content');

    expect($content)->toContain('Tekst')->not->toContain('<script')->not->toContain('javascript:')->not->toContain('onclick');
});

it('names the info_cards module in the context only with the dossier scope (criterion 13)', function () {
    $modules = fn (TestResponse $response) => collect($response->assertOk()->json('data.modules'))->pluck('endpoint', 'id')->all();

    expect($modules(cardCall('p', 'GET', "sales/{$this->sale->id}/context")))->toHaveKey('info_cards', "/api/patient/me/info-cards?sale_id={$this->sale->id}");

    $dossier = cardMandate();
    expect($modules(cardCall('d', 'GET', "mandates/{$dossier->id}/sales/{$this->sale->id}/context")))
        ->toHaveKey('info_cards', "/api/patient/me/mandates/{$dossier->id}/info-cards?sale_id={$this->sale->id}");

    $documentsOnly = cardMandate(['permissions' => ['documents'], 'recipient_email' => 'ander@example.com']);
    expect($modules(cardCall('d', 'GET', "mandates/{$documentsOnly->id}/sales/{$this->sale->id}/context")))->not->toHaveKey('info_cards');
});

it('keeps read registrations append-only', function () {
    $card = infoCardWith('Fictieve kaart');
    linkCard($this->a1, $card);
    readCard($card, currentVersion($card)->id)->assertCreated();
    $read = InfoCardRead::sole();

    expect(fn () => $read->update(['relation' => 'delegate']))->toThrow(LogicException::class)
        ->and(fn () => $read->delete())->toThrow(LogicException::class);
});
