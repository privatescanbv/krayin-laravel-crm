<?php

use App\Services\InfoCards\InfoCardService;
use App\Services\InfoCards\InfoCardSource;
use App\Services\InfoCards\OrderInfoCardService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/helpers.php';

/*
 * Ticket #282, criteria 10 (#789 part) and 19: the reusable CRM source. Always the latest publication in the requested
 * language, never a draft, no fallback in latestPublication. The patient routes on top of it are those of #789.
 */

beforeEach(function () {
    $this->source = app(InfoCardSource::class);
});

test('the source gives the card ids of an order', function () {
    $first = infoCardWith('Kaart A');
    $second = infoCardWith('Kaart B');
    $order = orderWithLines([]);
    $service = app(OrderInfoCardService::class);
    $service->attach($order, $second, infoCardPublisher()->id);
    $service->attach($order, $first, infoCardPublisher()->id);

    expect($this->source->cardIdsForOrder($order))->toBe([$first->id, $second->id])
        ->and($this->source->cardIdsForOrder(orderWithLines([])))->toBe([]);
});

test('a later publication counts for an order linked earlier; a draft afterwards does not', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 08:00:00', 'UTC'));
    $card = infoCardWith('Kaart A');
    $order = orderWithLines([]);
    app(OrderInfoCardService::class)->attach($order, $card, infoCardPublisher()->id);

    $this->travelTo(CarbonImmutable::parse('2026-06-02 09:30:00', 'UTC'));
    publishInfoCard($card, 'nl', '<p>Versie twee</p>', true);

    $variant = $card->variants()->where('language', 'nl')->sole();
    app(InfoCardService::class)->saveDraft($variant, '<p>Concept drie</p>', infoCardPublisher());

    $published = $this->source->latestPublication($this->source->cardIdsForOrder($order)[0], 'nl');

    expect($published->version)->toBe(2)
        ->and($published->content)->toBe('<p>Versie twee</p>')
        ->and($published->isRelevantChange)->toBeTrue()
        ->and($published->publishedAt->toIso8601ZuluString())->toBe('2026-06-02T09:30:00Z')
        ->and($published->toArray())->toMatchArray(['card_id' => $card->id, 'language' => 'nl', 'version' => 2, 'published_at' => '2026-06-02T09:30:00Z', 'content_unreadable' => false])
        ->and($this->source->html($card->id, 'nl'))->toContain('Versie twee')->not->toContain('Concept drie');
});

test('a language without publication gives no variant and no fallback', function () {
    $card = infoCardWith('Kaart A', ['nl' => true, 'de' => false]);

    expect($this->source->latestPublication($card->id, 'de'))->toBeNull()
        ->and($this->source->latestPublication($card->id, 'en'))->toBeNull()
        ->and($this->source->html($card->id, 'de'))->toBeNull()
        ->and($this->source->pdf($card->id, 'en'))->toBeNull()
        ->and($this->source->versionHistory($card->id, 'de'))->toBe([]);
});

test('the history holds every version with its relevance, newest first', function () {
    $card = infoCardWith('Kaart A');
    publishInfoCard($card, 'nl', '<p>Twee</p>', false);
    publishInfoCard($card, 'nl', '<p>Drie</p>', true);

    $history = $this->source->versionHistory($card->id, 'nl');

    expect(array_map(fn ($version) => [$version->version, $version->isRelevantChange, $version->content], $history))->toBe([
        [3, true, '<p>Drie</p>'],
        [2, false, '<p>Twee</p>'],
        [1, true, '<p>Inhoud Kaart A nl</p>'],
    ]);
});

test('html and pdf come from the source with the terms url from one config key', function () {
    $card = infoCardWith('Kaart A');
    config(['info_cards.terms_url' => 'https://www.voorbeeld.test/voorwaarden/']);

    expect($this->source->termsUrl())->toBe('https://www.voorbeeld.test/voorwaarden/')
        ->and($this->source->html($card->id, 'nl'))->toContain('href="https://www.voorbeeld.test/voorwaarden/"')
        ->and($this->source->pdf($card->id, 'nl'))->toStartWith('%PDF');
});

test('outside the CRM the only info card routes are the read-only patient portal routes of #789 plus read registration', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_contains($route->uri(), 'info-card') || str_contains((string) $route->getName(), 'info_card'))
        ->reject(fn ($route) => str_starts_with($route->uri(), 'admin/'));

    expect($routes->map(fn ($route) => $route->methods()[0].' '.$route->uri())->sort()->values()->all())->toBe([
        'GET api/patient/me/info-cards',
        'GET api/patient/me/info-cards/{cardId}',
        'GET api/patient/me/info-cards/{cardId}/pdf',
        'GET api/patient/me/mandates/{mandateId}/info-cards',
        'GET api/patient/me/mandates/{mandateId}/info-cards/{cardId}',
        'GET api/patient/me/mandates/{mandateId}/info-cards/{cardId}/pdf',
        'GET api/patient/{id}/info-cards',
        'GET api/patient/{id}/info-cards/{cardId}',
        'GET api/patient/{id}/info-cards/{cardId}/pdf',
        'POST api/patient/me/info-cards/{cardId}/read',
        'POST api/patient/me/mandates/{mandateId}/info-cards/{cardId}/read',
        'POST api/patient/{id}/info-cards/{cardId}/read',
    ]);
});
