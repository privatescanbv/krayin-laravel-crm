<?php

use App\Support\Scribe\RouteGroupSecurity;
use App\Support\Scribe\StableExamples;
use Knuckles\Scribe\Config\AuthIn;
use Knuckles\Scribe\Config\Defaults;
use Knuckles\Scribe\Extracting\Strategies;

use function Knuckles\Scribe\Config\removeStrategies;

// Only the most common configs are shown. See the https://scribe.knuckles.wtf/laravel/reference/config for all.
//
// Generate with `php artisan api-contract:generate` (not scribe:generate directly): that gives the same contract on every
// machine, and CI fails when storage/app/scribe differs from it (ticket #792).

// Version of the API contract: the release (date) it belongs to. Raise it with every contract change; the contract matrix
// (docs/api/patient-portaal-contractmatrix.md) names the same version.
$contractVersion = '2026.12.30';

return [
    // The HTML <title> for the generated documentation.
    'title' => 'Privatescan CRM API Documentation',

    // A short description of your API. Will be included in the docs webpage, Postman collection and OpenAPI spec.
    // The contract rules for clients (auth per route group, errors, pagination, idempotency, sessions), so they are part
    // of the versioned OpenAPI contract too (ticket #792).
    'description' => <<<'INTRO'
        This documentation is the versioned contract of the CRM API (see `info.version`). All examples are fictitious
        (example domains, made-up names); never use real patient data against the test environment.

        ## Authentication per route group

        | Routes | Accepted | Notes |
        |---|---|---|
        | `api/patient/me/*` | Keycloak `Authorization: Bearer <token>` only | The patient is the token subject. An API key gets 401. Delegates call `patient/me/mandates/{mandateId}/*`. |
        | `api/patient/{id}/*` | Bearer whose subject is `{id}`, or `X-API-KEY` | Kept for the current portal; new clients use `patient/me/*`. Routes marked Bearer-only refuse the key. |
        | `api/share-links/*` | `X-API-KEY` only | Recipient of a share: link token and one-time code in the POST body, never in the URL. |
        | other `api/*` | `X-API-KEY` only, except the clinic routes that list Bearer | Service-to-service (Forms, n8n, clinic portal). |

        Each operation lists its accepted schemes under `security`.

        ## Error model

        | Status | When | Body |
        |---|---|---|
        | 401 | No or invalid API key or token, or an API key on `patient/me/*` | `{"error": "...", "message": "..."}` |
        | 403 | Authenticated, but not allowed: a CRM user without patient record, a delegate outside the scope of the mandate | `{"message": "..."}` |
        | 404 | Unknown, not yours, or not visible to you (another patient's sale, an ended mandate, a non-numeric id). Never tells whether something exists. | `{"message": "..."}` |
        | 409 | Conflicting state (e.g. an open invitation with other rights, an outdated info card version) | `{"message": "..."}` |
        | 422 | Validation failed | `{"message": "...", "errors": {"field": ["..."]}}` |
        | 429 | Rate limit (per patient 120/min on patient routes; stricter on codes and password resets) | `{"message": "Too Many Attempts."}` with `Retry-After` |

        The `message` is a human-readable text, translated (Dutch on the test and production environments) and not part of
        the contract: clients act on the status code (and on `errors` for 422). This error model holds with debugging off,
        as on the test and production environments; any other 5xx is `{"message": "..."}` without details.

        ## Pagination and filters

        Lists answer `{"data": [...], "meta": {"current_page", "per_page", "total"}}` with `page` and `per_page` as query
        parameters (maximum per endpoint). Messages use a cursor (see that endpoint). Filters such as `sale_id`, `status` or
        `type` are query parameters; an unknown or foreign `sale_id` gives 422 or an empty list, never other data.

        ## Idempotency

        Marking as read (`documents/{id}/read`, `notifications/read`, `info-cards/{id}/read`) can be repeated; the first
        moment stays. A repeated appointment request, share or mandate invitation with the same content returns the existing
        one (200 instead of 201) without a second mail or task. Other POSTs are not idempotent: retry only after checking the
        state with a GET.

        ## Sessions

        The API keeps no session: every call carries the API key or a valid Keycloak access token (lifetime set by Keycloak;
        refresh in the client). A share recipient gets a one-time code (10 minutes) and then an access token (30 minutes,
        never beyond the end of the share), both in the POST body.
    INTRO,

    // Text to place in the "Introduction" section, right after the `description`. Markdown and HTML are supported.
    'intro_text' => '',

    // The base URL displayed in the docs.
    // If you're using `laravel` type, you can set this to a dynamic string, like '{{ config("app.tenant_url") }}' to get a dynamic base URL.
    'base_url' => config('app.url'),

    // Routes to include in the docs
    'routes' => [
        [
            'match' => [
                // Match only routes whose paths match this pattern (use * as a wildcard to match any characters). Example: 'users/*'.
                'prefixes' => ['api/*'],

                // Match only routes whose domains match this pattern (use * as a wildcard to match any characters). Example: 'api.*'.
                'domains' => ['*'],
            ],

            // Include these routes even if they did not match the rules above.
            'include' => [
                // 'users.index', 'POST /new', '/auth/*'
            ],

            // Exclude these routes even if they matched the rules above.
            'exclude' => [
                // 'GET /health', 'admin.*'
            ],
        ],
    ],

    // The type of documentation output to generate.
    // - "static" will generate a static HTMl page in the /public/docs folder,
    // - "laravel" will generate the documentation as a Blade view, so you can add routing and authentication.
    // - "external_static" and "external_laravel" do the same as above, but pass the OpenAPI spec as a URL to an external UI template
    'type' => 'laravel',

    // See https://scribe.knuckles.wtf/laravel/reference/config#theme for supported options
    'theme' => 'default',

    'static' => [
        // HTML documentation, assets and Postman collection will be generated to this folder.
        // Source Markdown will still be in resources/docs.
        'output_path' => 'public/docs',
    ],

    'laravel' => [
        // Whether to automatically create a docs route for you to view your generated docs. You can still set up routing manually.
        'add_routes' => true,

        // URL path to use for the docs endpoint (if `add_routes` is true).
        // By default, `/docs` opens the HTML page, `/docs.postman` opens the Postman collection, and `/docs.openapi` the OpenAPI spec.
        'docs_url' => '/admin/apidocs',

        // Directory within `public` in which to store CSS and JS assets.
        // By default, assets are stored in `public/vendor/scribe`.
        // If set, assets will be stored in `public/{{assets_directory}}`
        'assets_directory' => null,

        // Middleware to attach to the docs endpoint (if `add_routes` is true).
        'middleware' => [],
    ],

    'external' => [
        'html_attributes' => [],
    ],

    'try_it_out' => [
        // Add a Try It Out button to your endpoints so consumers can test endpoints right from their browser.
        // Don't forget to enable CORS headers for your endpoints.
        'enabled' => true,

        // The base URL to use in the API tester. Leave as null to be the same as the displayed URL (`scribe.base_url`).
        'base_url' => null,

        // [Laravel Sanctum] Fetch a CSRF token before each request, and add it as an X-XSRF-TOKEN header.
        'use_csrf' => false,

        // The URL to fetch the CSRF token from (if `use_csrf` is true).
        'csrf_url' => '/sanctum/csrf-cookie',
    ],

    // How is your API authenticated? This information will be used in the displayed docs, generated examples and response calls.
    'auth' => [
        // Set this to true if ANY endpoints in your API use authentication.
        'enabled' => true,

        // Set this to true if your API should be authenticated by default. If so, you must also set `enabled` (above) to true.
        // You can then use @unauthenticated or @authenticated on individual endpoints to change their status from the default.
        'default' => true,

        // Where is the auth value meant to be sent in a request?
        'in' => AuthIn::HEADER->value,

        // The name of the auth parameter (e.g. token, key, apiKey) or header (e.g. Authorization, Api-Key).
        'name' => 'X-API-KEY',

        // The value of the parameter to be used by Scribe to authenticate response calls.
        // This will NOT be included in the generated documentation. If empty, Scribe will use a random value.
        'use_value' => env('SCRIBE_AUTH_KEY'),

        // Placeholder your users will see for the auth parameter in the example requests.
        // Set this to null if you want Scribe to use a random value as placeholder instead.
        'placeholder' => '{YOUR_AUTH_KEY}',

        // Any extra authentication-related info for your users. Markdown and HTML are supported.
        'extra_info' => 'Send the API key in the <code>X-API-KEY</code> header, or a Keycloak <code>Authorization: Bearer &lt;token&gt;</code> where the operation lists it. See "Authentication per route group".',
    ],

    // Example requests for each endpoint will be shown in each of these languages.
    // Supported options are: bash, javascript, php, python
    // To add a language of your own, see https://scribe.knuckles.wtf/laravel/advanced/example-requests
    // Note: does not work for `external` docs types
    'example_languages' => [
        'bash',
        'javascript',
    ],

    // Generate a Postman collection (v2.1.0) in addition to HTML docs.
    // For 'static' docs, the collection will be generated to public/docs/collection.json.
    // For 'laravel' docs, it will be generated to storage/app/scribe/collection.json.
    // Setting `laravel.add_routes` to true (above) will also add a route for the collection.
    'postman' => [
        'enabled' => true,

        'overrides' => [
            // Fixed, so a regenerated collection only differs when the contract does.
            'info._postman_id' => '6f1c2a4e-0792-4b6e-9c31-2e7d5a8b0792',
            'info.version'     => $contractVersion,
        ],
    ],

    // Generate an OpenAPI spec in addition to docs webpage.
    // For 'static' docs, the collection will be generated to public/docs/openapi.yaml.
    // For 'laravel' docs, it will be generated to storage/app/scribe/openapi.yaml.
    // Setting `laravel.add_routes` to true (above) will also add a route for the spec.
    'openapi' => [
        'enabled' => true,

        // The OpenAPI spec version to generate. Supported versions: '3.0.3', '3.1.0'.
        // OpenAPI 3.1 is more compatible with JSON Schema and is becoming the dominant version.
        // See https://spec.openapis.org/oas/v3.1.0 for details on 3.1 changes.
        'version' => '3.0.3',

        'overrides' => [
            'info.version' => $contractVersion,
        ],

        // Additional generators to use when generating the OpenAPI spec.
        // Should extend `Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator`.
        // RouteGroupSecurity: Bearer and/or API key per route, from the same rules as the middleware.
        'generators' => [RouteGroupSecurity::class],
    ],

    'groups' => [
        // Endpoints which don't have a @group will be placed in this default group.
        'default' => 'Endpoints',

        // By default, Scribe will sort groups alphabetically, and endpoints in the order their routes are defined.
        // You can override this by listing the groups, subgroups and endpoints here in the order you want them.
        // See https://scribe.knuckles.wtf/blog/laravel-v4#easier-sorting and https://scribe.knuckles.wtf/laravel/reference/config#order for details
        // Note: does not work for `external` docs types
        'order' => [],
    ],

    // Custom logo path. This will be used as the value of the src attribute for the <img> tag,
    // so make sure it points to an accessible URL or path. Set to false to not use a logo.
    // For example, if your logo is in public/img:
    // - 'logo' => '../img/logo.png' // for `static` type (output folder is public/docs)
    // - 'logo' => 'img/logo.png' // for `laravel` type
    'logo' => false,

    // Customize the "Last updated" value displayed in the docs by specifying tokens and formats.
    // Examples:
    // - {date:F j Y} => March 28, 2022
    // - {git:short} => Short hash of the last Git commit
    // Available tokens are `{date:<format>}` and `{git:<format>}`.
    // The format you pass to `date` will be passed to PHP's `date()` function.
    // The format you pass to `git` can be either "short" or "long".
    // Note: does not work for `external` docs types
    'last_updated' => 'Last updated: {date:F j, Y}',

    'examples' => [
        // Set this to any number to generate the same example values for parameters on each run,
        'faker_seed' => 1234,

        // With API resources and transformers, Scribe tries to generate example models to use in your API responses.
        // By default, Scribe will try the model's factory, and if that fails, try fetching the first from the database.
        // You can reorder or remove strategies here.
        'models_source' => ['factoryCreate', 'factoryMake', 'databaseFirst'],
    ],

    // The strategies Scribe will use to extract information about your routes at each stage.
    // Use configureStrategy() to specify settings for a strategy in the list.
    // Use removeStrategies() to remove an included strategy.
    'strategies' => [
        'metadata' => [
            ...Defaults::METADATA_STRATEGIES,
        ],
        'headers' => [
            ...Defaults::HEADERS_STRATEGIES,
            Strategies\StaticData::withSettings(data: [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ]),
        ],
        // StableExamples last: fixed date examples and fictitious URLs, so the contract is the same on every run.
        'urlParameters' => [
            ...Defaults::URL_PARAMETERS_STRATEGIES,
            [StableExamples::class, ['stage' => 'urlParameters']],
        ],
        'queryParameters' => [
            ...Defaults::QUERY_PARAMETERS_STRATEGIES,
            [StableExamples::class, ['stage' => 'queryParameters']],
        ],
        'bodyParameters' => [
            ...Defaults::BODY_PARAMETERS_STRATEGIES,
            [StableExamples::class, ['stage' => 'bodyParameters']],
        ],
        // No response calls: they depend on the local database and only gave 401 examples (no key). Responses come from
        // the @response annotations and API resources.
        'responses' => removeStrategies(
            Defaults::RESPONSES_STRATEGIES,
            [Strategies\Responses\ResponseCalls::class],
        ),
        'responseFields' => [
            ...Defaults::RESPONSE_FIELDS_STRATEGIES,
        ],
    ],

    // For response calls, API resource responses and transformer responses,
    // Scribe will try to start database transactions, so no changes are persisted to your database.
    // Tell Scribe which connections should be transacted here. If you only use one db connection, you can leave this as is.
    'database_connections_to_transact' => [config('database.default')],

    'fractal' => [
        // If you are using a custom serializer with league/fractal, you can specify it here.
        'serializer' => null,
    ],
];
