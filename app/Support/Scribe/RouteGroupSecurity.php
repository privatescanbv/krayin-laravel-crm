<?php

namespace App\Support\Scribe;

use App\Http\Middleware\ApiKeyAuth;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator;

/**
 * Security per route group in the OpenAPI contract (ticket #792), read from the same rules the middleware enforces:
 * - `patient/me/*`: the Keycloak Bearer token of the patient only; an API key gets 401 (`ResolvePatientPerson`);
 * - routes with `patient.bearer`: Bearer only, also under `patient/{id}`;
 * - `patient/{id}/*` and the other routes where {@see ApiKeyAuth::acceptsKeycloakBearer()} allows it: Bearer or API key;
 * - everything else (service-to-service, `share-links/*`): the API key only.
 */
class RouteGroupSecurity extends OpenApiGenerator
{
    public const API_KEY = 'apiKey';

    public const BEARER = 'keycloakBearer';

    /**
     * The accepted authentication schemes of a route, in order of preference.
     *
     * @return list<string>
     */
    public static function schemesFor(string $method, string $uri): array
    {
        $uri = trim($uri, '/');
        $examplePath = (string) preg_replace('/\{[^}]+\}/', '1', $uri);
        $bearer = ApiKeyAuth::acceptsKeycloakBearer($method, $examplePath);
        $apiKey = ! str_starts_with($uri, 'api/patient/me/') && ! in_array('patient.bearer', self::middlewareOf($method, $uri), true);

        return array_values(array_filter([$bearer ? self::BEARER : null, $apiKey ? self::API_KEY : null]));
    }

    /**
     * @return list<string>
     */
    private static function middlewareOf(string $method, string $uri): array
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn (LaravelRoute $route) => $route->uri() === $uri && in_array(strtoupper($method), $route->methods(), true));

        return $route === null ? [] : array_values(array_filter($route->gatherMiddleware(), 'is_string'));
    }

    public function root(array $root, array $groupedEndpoints): array
    {
        $root['components']['securitySchemes'] = [
            self::API_KEY => [
                'type'        => 'apiKey',
                'name'        => 'X-API-KEY',
                'in'          => 'header',
                'description' => 'Service-to-service API key of the calling server. Never sent from a browser or app.',
            ],
            self::BEARER => [
                'type'         => 'http',
                'scheme'       => 'bearer',
                'bearerFormat' => 'JWT',
                'description'  => 'Keycloak access token of the logged-in user. On `patient/me/*` the patient is the token subject.',
            ],
        ];
        $root['security'] = [[self::API_KEY => []]];

        return $root;
    }

    public function pathItem(array $pathItem, array $groupedEndpoints, OutputEndpointData $endpoint): array
    {
        if (! $endpoint->metadata->authenticated) {
            $pathItem['security'] = [];

            return $pathItem;
        }

        $pathItem['security'] = array_map(fn (string $scheme) => [$scheme => []], self::schemesFor($endpoint->httpMethods[0], $endpoint->uri));

        return $pathItem;
    }
}
