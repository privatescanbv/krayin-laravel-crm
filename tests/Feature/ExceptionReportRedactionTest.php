<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;

/*
 * The report handler in bootstrap/app.php logs the request with every unexpected exception. Secrets in the
 * request (passwords, tokens, API key, session cookie, signed-URL signature) must never reach that log.
 */

beforeEach(function () {
    config(['app.debug' => false]);
    runAsWebRequest();
});

test('the exception log redacts passwords, tokens and secret headers but keeps other request data', function () {
    Route::post('/_test/report-boom', fn () => throw new RuntimeException('boom'));
    $logEntries = captureLogEntries();

    $this->withHeaders([
        'X-API-KEY'     => 'geheime-api-sleutel',
        'Authorization' => 'Bearer geheim-bearer-token',
        'Cookie'        => 'crm_session=geheime-sessie',
    ])->postJson('/_test/report-boom?signature=geheime-handtekening&page=2', [
        'current_password'      => 'OudWachtwoord1!',
        'password'              => 'NieuwWachtwoord1!',
        'password_confirmation' => 'NieuwWachtwoord1!',
        'reset_token'           => 'geheim-reset-token',
        'nested'                => ['access_token' => 'geheim-access-token', 'credentials' => [['value' => 'Gegenereerd1!']]],
        'name'                  => 'Testpatiënt',
    ])->assertStatus(500);

    $reported = collect($logEntries->getArrayCopy())->first(fn (string $entry) => str_contains($entry, 'Exception reported'));
    expect($reported)->not->toBeNull();
    $context = json_decode($reported, true)['context'];

    expect($reported)->not->toContain('OudWachtwoord1!')
        ->not->toContain('NieuwWachtwoord1!')
        ->not->toContain('geheim-reset-token')
        ->not->toContain('geheim-access-token')
        ->not->toContain('Gegenereerd1!')
        ->not->toContain('geheime-api-sleutel')
        ->not->toContain('geheim-bearer-token')
        ->not->toContain('geheime-sessie')
        ->not->toContain('geheime-handtekening')
        ->and($context['request_data']['password'])->toBe('[REDACTED]')
        ->and($context['request_data']['name'])->toBe('Testpatiënt')
        ->and($context['headers']['x-api-key'])->toBe(['[REDACTED]'])
        ->and($context['url'])->toContain('page=2');
});

test('the exception log also redacts the keys that are only sensitive on that route', function () {
    Route::post('/_test/report-boom-route', fn () => throw new RuntimeException('boom'))->name('_test.report-boom-route');
    config(['api-http-log.redact_input_keys_by_route' => ['_test.report-boom-route' => ['new_email']]]);
    $logEntries = captureLogEntries();

    $this->postJson('/_test/report-boom-route', ['new_email' => 'nieuw-adres@example.com', 'page' => 2])->assertStatus(500);

    $reported = collect($logEntries->getArrayCopy())->first(fn (string $entry) => str_contains($entry, 'Exception reported'));
    expect($reported)->not->toContain('nieuw-adres@example.com')
        ->and(json_decode($reported, true)['context']['request_data'])->toBe(['new_email' => '[REDACTED]', 'page' => 2]);
});
