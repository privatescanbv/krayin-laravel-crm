<?php

use App\Services\InfoCards\InfoCardSource;
use Smalot\PdfParser\Parser;

require_once __DIR__.'/helpers.php';

/*
 * Ticket #282, criteria 2, 8 and 9: preview and pdf of the latest publication with the current template, the house
 * style per template, contact details from config, the terms link and removal of active content.
 */

beforeEach(function () {
    $this->actingAs(infoCardAdmin(), 'user');
    config([
        'info_cards.templates.privatescan.contact' => ['phone' => '010-0000001', 'email' => 'info@voorbeeld.test', 'website' => ''],
        'info_cards.templates.herniapoli.contact'  => ['phone' => '020-0000002', 'email' => '', 'website' => 'www.voorbeeld-hernia.test'],
    ]);
});

function logoData(string $path): string
{
    return base64_encode(file_get_contents(public_path($path)));
}

function pdfText(string $binary): string
{
    return (new Parser)->parseContent($binary)->getText();
}

test('the preview shows the latest publication with the current template, without a new publication', function () {
    $card = infoCardWith('Fictieve kaart');
    publishInfoCard($card, 'nl', '<p>Tweede publicatie</p>');
    $this->put(route('admin.info_cards.variants.update', [$card->id, 'nl']), ['content' => '<p>Nog niet gepubliceerd</p>']);

    $this->get(route('admin.info_cards.preview', [$card->id, 'nl']))->assertOk()
        ->assertSee('Tweede publicatie', false)->assertDontSee('Nog niet gepubliceerd')->assertDontSee('CONCEPT')
        ->assertSee(logoData('images/logo.svg'), false);

    // A changed template applies to the existing publication straight away.
    $this->put(route('admin.info_cards.update', $card->id), ['name' => 'Fictieve kaart', 'template' => 'herniapoli']);

    $this->get(route('admin.info_cards.preview', [$card->id, 'nl']))->assertOk()
        ->assertSee('Tweede publicatie', false)
        ->assertSee(logoData('images/herniapoli-logo.svg'), false)
        ->assertDontSee(logoData('images/logo.svg'), false);

    $this->get(route('admin.info_cards.preview', [$card->id, 'nl', 'concept' => 1]))->assertOk()
        ->assertSee('CONCEPT – niet gepubliceerd')->assertSee('Nog niet gepubliceerd', false);
});

test('each template uses its own house style, contact details from config and the terms link', function () {
    $privatescan = infoCardWith('Kaart P');
    $herniapoli = infoCardWith('Kaart H', ['nl' => true], ['template' => 'herniapoli']);

    $this->get(route('admin.info_cards.preview', [$privatescan->id, 'nl']))->assertOk()
        ->assertSee('data-brand="privatescan"', false)
        ->assertSee('Tel.: 010-0000001')->assertSee('E-mail: info@voorbeeld.test')->assertDontSee('Web:')
        ->assertSee('href="https://www.privatescan.nl/algemene-voorwaarden/"', false)
        ->assertSee(logoData('images/logo.svg'), false)
        ->assertDontSee(logoData('images/herniapoli-logo.svg'), false);

    $this->get(route('admin.info_cards.preview', [$herniapoli->id, 'nl']))->assertOk()
        ->assertSee('data-brand="herniapoli"', false)
        ->assertSee('Tel.: 020-0000002')->assertDontSee('E-mail:')->assertSee('Web: www.voorbeeld-hernia.test')
        ->assertSee('href="https://www.privatescan.nl/algemene-voorwaarden/"', false)
        ->assertSee(logoData('images/herniapoli-logo.svg'), false)
        ->assertDontSee(logoData('images/logo.svg'), false);
});

test('the Herniapoli pdf holds Herniapoli and not the Privatescan logo, and the other way round', function () {
    $herniapoli = infoCardWith('Hernia kaart', ['nl' => true], ['template' => 'herniapoli']);
    $privatescan = infoCardWith('Scan kaart');
    $source = app(InfoCardSource::class);

    $herniapoliHtml = $source->html($herniapoli->id, 'nl');
    $privatescanHtml = $source->html($privatescan->id, 'nl');

    expect($herniapoliHtml)->toContain(logoData('images/herniapoli-logo.svg'))->not->toContain(logoData('images/logo.svg'))
        ->and($privatescanHtml)->toContain(logoData('images/logo.svg'))->not->toContain(logoData('images/herniapoli-logo.svg'));

    $response = $this->get(route('admin.info_cards.pdf', [$herniapoli->id, 'nl']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $herniapoliText = pdfText($response->getContent());
    $privatescanText = pdfText($source->pdf($privatescan->id, 'nl'));

    expect($herniapoliText)->toContain('Herniapoli')->toContain('Hernia kaart')->not->toContain('Privatescan')
        ->and($privatescanText)->toContain('Privatescan')->toContain('Scan kaart')->not->toContain('Herniapoli');
});

test('the pdf of a draft is marked as concept', function () {
    $card = infoCardWith('Fictieve kaart', ['nl' => false]);

    $response = $this->get(route('admin.info_cards.pdf', [$card->id, 'nl', 'concept' => 1]))->assertOk();

    expect(pdfText($response->getContent()))->toContain('CONCEPT');
});

test('scripts, event handlers and javascript links are removed; ordinary markup stays and names are escaped', function () {
    $card = infoCardWith('<script>alert("naam")</script> Kaart', ['nl' => false]);
    $dangerous = '<h2>Voorbereiding</h2><p onclick="steel()">Niet <strong>eten</strong></p>'
        .'<script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">klik</a>'
        .'<a href="https://www.voorbeeld.test/">ok</a><ul><li>punt</li></ul><iframe src="https://kwaad.test"></iframe>';

    publishInfoCard($card, 'nl', $dangerous);

    $html = $this->get(route('admin.info_cards.preview', [$card->id, 'nl']))->assertOk()->getContent();
    $source = app(InfoCardSource::class)->latestPublication($card->id, 'nl');

    foreach ([$html, $source->content] as $output) {
        expect($output)->not->toContain('<script>alert(1)')
            ->not->toContain('onerror')->not->toContain('onclick')->not->toContain('javascript:')->not->toContain('<iframe')
            ->toContain('<h2>Voorbereiding</h2>')->toContain('<strong>eten</strong>')->toContain('<li>punt</li>')
            ->toContain('href="https://www.voorbeeld.test/"');
    }

    expect($html)->toContain('&lt;script&gt;alert(&quot;naam&quot;)&lt;/script&gt; Kaart')
        ->not->toContain('<script>alert("naam")');
});
