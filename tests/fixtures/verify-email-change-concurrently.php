<?php

/**
 * Child process for PatientEmailChangeConcurrencyTest: waits for a shared start signal, then confirms the email change
 * like a separate portal request would (own process, own database connection). Keycloak is faked in this process.
 *
 * Usage: php verify-email-change-concurrently.php <start-signal-file> <person-id> <token>
 * Prints {"status": 200|404, "keycloak_changes": <number of PUTs this process sent>}.
 */

use App\Services\PatientPortal\PatientEmailChangeService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Contact\Models\Person;

[, $startSignal, $personId, $token] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'services.keycloak.admin_password'    => 'fictief-admin',
    'services.keycloak.realm'             => 'patients',
    'services.keycloak.base_url_internal' => 'http://keycloak.test',
    'mail.default'                        => 'array',
]);

$login = ['username' => 'p@example.com', 'email' => 'p@example.com'];
$puts = 0;
Http::preventStrayRequests();
Http::fake(function (HttpRequest $request) use (&$login, &$puts) {
    $path = (string) parse_url($request->url(), PHP_URL_PATH);

    return match (true) {
        str_ends_with($path, '/openid-connect/token')        => Http::response(['access_token' => 'fictief']),
        $path === '/admin/realms/patients/users'             => Http::response([]),
        str_ends_with($path, '/logout')                      => Http::response(null, 204),
        $request->method() === 'PUT'                         => (function () use ($request, &$login, &$puts) {
            $puts++;
            $login = ['username' => $request['username'], 'email' => $request['email']];

            return Http::response(null, 204);
        })(),
        default                                              => Http::response(['id' => basename($path)] + $login),
    };
});

$person = Person::findOrFail((int) $personId);
$service = $app->make(PatientEmailChangeService::class);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

try {
    $service->verify($person, $token);
    $status = 200;
} catch (HttpException $e) {
    $status = $e->getStatusCode();
}

echo json_encode(['status' => $status, 'keycloak_changes' => $puts]);

exit(0);
