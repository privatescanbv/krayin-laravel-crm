<?php

/**
 * Child process for PatientMandateInvitationConcurrencyTest: waits for a shared start signal, then sends one mandate
 * invitation to an address without an account, like a separate portal request would (own process, own database
 * connection). Keycloak and the portal are faked in this process.
 *
 * Usage: php invite-mandate-concurrently.php <start-signal-file> <person-id> <sale-id> <email>
 * Prints {"id": <mandate id>|null, "created": <bool>, "status": <http status>, "keycloak_creates": <number>}.
 */

use App\Services\PatientPortal\PatientMandateService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Contact\Models\Person;

[, $startSignal, $personId, $saleId, $email] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'services.keycloak.client_id'         => 'crm-app',
    'services.keycloak.admin_password'    => 'fictief-admin',
    'services.keycloak.realm'             => 'patients',
    'services.keycloak.base_url_internal' => 'http://keycloak.test',
    'services.portal.patient.api_url'     => 'http://portaal-api.test',
    'services.portal.patient.web_url'     => 'https://portaal.example.test',
    'mail.default'                        => 'array',
]);

$creates = 0;
Http::preventStrayRequests();
Http::fake(function (HttpRequest $request) use (&$creates) {
    $path = (string) parse_url($request->url(), PHP_URL_PATH);

    return match (true) {
        str_ends_with($path, '/openid-connect/token')                                => Http::response(['access_token' => 'fictief']),
        $path === '/admin/realms/patients/users' && $request->method() === 'GET'     => Http::response([]),
        $path === '/admin/realms/patients/users' && $request->method() === 'POST'    => (function () use (&$creates) {
            $creates++;

            return Http::response(null, 201, ['Location' => '/admin/realms/patients/users/kc-gelijktijdig-'.getmypid()]);
        })(),
        $path === '/api/patient/password-reset-link'                                 => Http::response(['reset_url' => 'https://portaal.example.test/activeren']),
        default                                                                      => Http::response(['id' => 'rol-patient', 'name' => 'patient']),
    };
});

$person = Person::findOrFail((int) $personId);
$service = $app->make(PatientMandateService::class);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

try {
    ['mandate' => $mandate, 'created' => $created] = $service->invite($person, [
        'sale_id' => (int) $saleId, 'name' => 'Fictieve Gemachtigde', 'email' => $email, 'purpose' => 'Meekijken', 'permissions' => ['dossier'],
    ]);
    $result = ['id' => $mandate->id, 'created' => $created, 'status' => $created ? 201 : 200];
} catch (HttpException $e) {
    $result = ['id' => null, 'created' => false, 'status' => $e->getStatusCode()];
}

echo json_encode($result + ['keycloak_creates' => $creates]);

exit(0);
