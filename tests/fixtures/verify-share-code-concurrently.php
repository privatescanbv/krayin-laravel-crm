<?php

/**
 * Child process for PatientShareCodeConcurrencyTest: waits for a shared start signal, then checks the code of a share
 * link like a separate request of the portal server would (own process, own database connection).
 *
 * Usage: php verify-share-code-concurrently.php <start-signal-file> <link-token> <code>
 * Prints {"status": 200|404|422}.
 */

use App\Services\PatientPortal\PatientShareService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

[, $startSignal, $token, $code] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$service = $app->make(PatientShareService::class);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

try {
    $service->verify($token, $code);
    $status = 200;
} catch (ValidationException) {
    $status = 422;
} catch (HttpException $e) {
    $status = $e->getStatusCode();
}

echo json_encode(['status' => $status]);

exit(0);
