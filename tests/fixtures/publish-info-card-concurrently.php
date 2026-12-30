<?php

/**
 * Child process for InfoCardConcurrencyTest: waits for a shared start signal, then publishes the draft of one language
 * like a separate request would (own process, own database connection).
 *
 * Usage: php publish-info-card-concurrently.php <start-signal-file> <variant-id> <user-id>
 * Prints {"status": 200|422|500, "version": ?int}.
 */

use App\Models\InfoCardVariant;
use App\Services\InfoCards\InfoCardService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Webkul\User\Models\User;

[, $startSignal, $variantId, $userId] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$variant = InfoCardVariant::findOrFail((int) $variantId);
$user = User::findOrFail((int) $userId);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

try {
    $version = $app->make(InfoCardService::class)->publish($variant, true, $user);
    echo json_encode(['status' => 200, 'version' => $version->version]);
} catch (ValidationException) {
    echo json_encode(['status' => 422, 'version' => null]);
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage());
    echo json_encode(['status' => 500, 'version' => null]);
}

exit(0);
