<?php

namespace Tests\Feature\Keycloak;

use Illuminate\Support\Facades\Config;

beforeEach(function () {
    // Voorkom ruis in de testoutput
    Config::set('breadcrumbs.files', []);

    // Zorg dat de API key‑middleware een geldige sleutel heeft tijdens deze tests
    Config::set('api.keys', ['valid-api-key-123', 'another-valid-key']);
});

it('accepteert een webhook met geldige API key wanneer er geen webhook secret is geconfigureerd', function () {
    $payload = [
        'type' => 'USER',
        'data' => ['foo' => 'bar'],
    ];

    $response = $this
        ->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->postJson('/api/keycloak/webhooks', $payload);

    $response
        ->assertOk()
        ->assertJson(['status' => 'ok']);
});

it('logt geen wachtwoorden of de representatie van een admin-event', function () {
    $logEntries = captureLogEntries();

    $this->withHeaders(['X-API-KEY' => 'valid-api-key-123'])
        ->postJson('/api/keycloak/webhooks', [
            'type'           => 'admin.USER-CREATE',
            'representation' => json_encode(['username' => 'patient', 'credentials' => [['type' => 'password', 'value' => 'Gegenereerd1!']]]),
            'details'        => ['password' => 'NieuwWachtwoord1!', 'resourcePath' => 'users/abc'],
        ])
        ->assertOk();

    $logged = collect($logEntries->getArrayCopy())->first(fn (string $entry) => str_contains($entry, 'Keycloak webhook received'));

    expect($logged)->not->toBeNull()
        ->not->toContain('Gegenereerd1!')
        ->not->toContain('NieuwWachtwoord1!')
        ->toContain('users\/abc');
});
