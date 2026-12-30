<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

/*
 * Ticket #792 (criterion 7): with APP_DEBUG=false, as on acceptance and production, a client error keeps its own status,
 * body and headers. Before, Webkul\Admin\Exceptions\Handler turned every HttpException outside 401/403/404/503 (and every
 * other exception it did not map) into a 500, so a 429 from the rate limiter reached the client as "Interne serverfout".
 */

beforeEach(function () {
    config(['app.debug' => false]);
});

it('keeps a 429 with Retry-After and the throttle message', function () {
    Route::get('/_test/handler/throttled', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 42]));

    $this->getJson('/_test/handler/throttled')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '42')
        ->assertExactJson(['message' => 'Too Many Attempts.']);
    $this->get('/_test/handler/throttled')->assertTooManyRequests()->assertHeader('Retry-After', '42');
});

it('keeps a 429 from the real throttle middleware', function () {
    Route::middleware('throttle:1,1')->get('/_test/handler/limited', fn () => 'ok');

    $this->getJson('/_test/handler/limited')->assertOk();
    $this->getJson('/_test/handler/limited')->assertTooManyRequests()->assertHeader('Retry-After');
});

it('keeps the client status of other HTTP errors and exceptions Laravel renders itself', function (Closure $throw, int $status) {
    Route::get('/_test/handler/client-error', $throw);

    $this->getJson('/_test/handler/client-error')->assertStatus($status)->assertJsonStructure(['message']);
})->with([
    '405 abort'                => [fn () => abort(405), 405],
    '409 abort'                => [fn () => abort(409, 'Conflict'), 409],
    '422 abort with message'   => [fn () => abort(422, 'Reden van verlies is verplicht'), 422],
    '419 token mismatch'       => [fn () => throw new TokenMismatchException, 419],
    '401 not authenticated'    => [fn () => throw new AuthenticationException, 401],
    '400 own render() method'  => [fn () => throw new class extends RuntimeException
    {
        public function render(): JsonResponse
        {
            return response()->json(['message' => 'Ongeldig verzoek'], 400);
        }
    }, 400],
]);

it('answers 405 for a wrong method on a real route', function () {
    Route::post('/_test/handler/post-only', fn () => 'ok');

    $this->getJson('/_test/handler/post-only')->assertStatus(405);
});

it('still answers the translated admin message for 401, 403 and 404', function (int $status) {
    Route::get('/_test/handler/mapped', fn () => abort($status));

    $this->getJson('/_test/handler/mapped')->assertStatus($status)
        ->assertExactJson(['message' => trans([401 => 'admin::app.common.unauthenticated', 403 => 'admin::app.common.forbidden-error', 404 => 'admin::app.common.resource-not-found'][$status])]);
})->with([401, 403, 404]);

it('still hides the details of a server error behind a generic 500', function (Closure $throw) {
    Route::get('/_test/handler/server-error', $throw);

    $response = $this->getJson('/_test/handler/server-error')
        ->assertStatus(500)
        ->assertExactJson(['message' => trans('admin::app.common.internal-server-error')]);

    expect($response->getContent())->not->toContain('geheim detail');
})->with([
    'plain exception' => [fn () => throw new RuntimeException('geheim detail')],
    '502 abort'       => [fn () => abort(502, 'geheim detail')],
]);
