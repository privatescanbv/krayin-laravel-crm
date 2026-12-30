<?php

use App\Support\Scribe\RouteGroupSecurity;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/*
 * Ticket #792: the delivered contract (storage/app/scribe, generated with `api-contract:generate`) and the contract
 * matrix (docs/api/patient-portaal-contractmatrix.md) match the routes and each other.
 *
 * - criterion 1: every api/patient and api/share-links route is in the matrix and in the OpenAPI contract;
 * - criterion 8: security per route group in the contract;
 * - criterion 9: one contract version in config, OpenAPI, Postman, contract test and matrix;
 * - criterion 10: only fictitious example domains in the contract;
 * - criterion 15: the matrix has the approval fields and the no-go-live rule.
 */

function contractOpenApi(): array
{
    return Yaml::parseFile(base_path('storage/app/scribe/openapi.yaml'));
}

function contractMatrix(): string
{
    return file_get_contents(base_path('docs/api/patient-portaal-contractmatrix.md'));
}

/**
 * Method and uri of every route of the patient portal and the share links.
 *
 * @return list<array{0: string, 1: string}>
 */
function patientPortalRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route) => preg_match('#^api/(patient|share-links)(/|$)#', $route->uri()))
        ->flatMap(fn (LaravelRoute $route) => collect($route->methods())->reject(fn (string $method) => $method === 'HEAD')->map(fn (string $method) => [$method, $route->uri()]))
        ->values()
        ->all();
}

it('lists every patient-portal route in the contract matrix and in the OpenAPI contract', function () {
    $matrix = contractMatrix();
    $paths = contractOpenApi()['paths'];
    $routes = patientPortalRoutes();

    $notInMatrix = collect($routes)->reject(function (array $route) use ($matrix) {
        [$method, $uri] = $route;
        // patient/{id}/X mirrors patient/me/X (the matrix states this rule); its own routes are listed as such.
        $listed = preg_replace('#^api/patient/\{id\}/#', 'api/patient/me/', $uri);

        return str_contains($matrix, "`{$method} {$uri}`") || str_contains($matrix, "`{$method} {$listed}`");
    })->map(fn (array $route) => implode(' ', $route))->values()->all();

    $notInContract = collect($routes)->reject(fn (array $route) => isset($paths['/'.$route[1]][strtolower($route[0])]))
        ->map(fn (array $route) => implode(' ', $route))->values()->all();

    expect(count($routes))->toBeGreaterThan(100)
        ->and($notInMatrix)->toBe([], 'Add these routes to docs/api/patient-portaal-contractmatrix.md §8.')
        ->and($notInContract)->toBe([], 'Regenerate the contract: php artisan api-contract:generate.');
});

it('documents the accepted authentication per route group', function () {
    foreach (contractOpenApi()['paths'] as $path => $operations) {
        foreach (array_diff_key($operations, ['parameters' => true]) as $method => $operation) {
            $schemes = array_map(fn (array $requirement) => array_key_first($requirement), $operation['security'] ?? []);

            $expected = match (true) {
                str_starts_with($path, '/api/patient/me/')     => [RouteGroupSecurity::BEARER],
                str_starts_with($path, '/api/share-links/')    => [RouteGroupSecurity::API_KEY],
                str_starts_with($path, '/api/patient/{id}/')   => str_contains($path, 'email-change-requests') ? [RouteGroupSecurity::BEARER] : [RouteGroupSecurity::BEARER, RouteGroupSecurity::API_KEY],
                default                                        => null,
            };

            if ($expected !== null) {
                expect($schemes)->toBe($expected, strtoupper($method)." {$path}");
            }
        }
    }

    expect(contractOpenApi()['components']['securitySchemes'])->toHaveKeys([RouteGroupSecurity::API_KEY, RouteGroupSecurity::BEARER])
        ->and(contractOpenApi()['info']['description'])->toContain('## Error model', '## Pagination and filters', '## Idempotency', '## Sessions');
});

it('uses one contract version in config, OpenAPI, Postman, contract test and matrix', function () {
    $version = config('scribe.openapi.overrides')['info.version'];
    $postman = json_decode(file_get_contents(base_path('storage/app/scribe/collection.json')), true);
    $fixture = json_decode(file_get_contents(base_path('tests/fixtures/patient-portal-api/contract.json')), true);

    expect($version)->toMatch('/^\d{4}\.\d{2}\.\d{2}$/')
        ->and(contractOpenApi()['info']['version'])->toBe($version)
        ->and($postman['info']['version'])->toBe($version)
        ->and($fixture['contract_version'])->toBe($version)
        ->and(contractMatrix())->toContain("Contractversie (`info.version`) | **{$version}**")
        ->and(contractMatrix())->toMatch('/\| Contractcommit \| `[0-9a-f]{9,40}`/');
});

it('only has fictitious example domains in the contract', function () {
    $contract = file_get_contents(base_path('storage/app/scribe/openapi.yaml')).file_get_contents(base_path('storage/app/scribe/collection.json'));

    preg_match_all('/[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+\.[a-z]{2,})/', $contract, $emails);
    preg_match_all('#https?:\\\\?/\\\\?/([A-Za-z0-9.-]+)#', $contract, $urls);
    $fictitious = fn (string $host) => in_array($host, ['localhost', 'schema.getpostman.com'], true) || preg_match('/(^|\.)example\.(com|org|net|nl)$|\.(test|example|invalid)$/', $host);

    expect(array_values(array_unique(array_filter($emails[1], fn ($host) => ! $fictitious($host)))))->toBe([])
        ->and(array_values(array_unique(array_filter($urls[1], fn ($host) => ! $fictitious($host)))))->toBe([]);
});

it('has the approval fields of supplier and PO and the no-go-live rule in the matrix', function () {
    expect(contractMatrix())
        ->toContain('| Leverancier patiëntenportaal |', '| Product owner |')
        ->toContain('Geen livegang zolang een akkoordveld leeg is of een kritieke externe afhankelijkheid (§4) onbevestigd is.')
        ->toContain('APPT-005', 'TRJ-006', 'FIN-003', 'DOC-006', 'buiten MVP volgens B04', '**In de eerste versie (MVP)**, besluit opdrachtgever');
});
