<?php

/**
 * Child process for InfoCardConcurrencyTest: waits for a shared start signal, then runs the automatic info card
 * selection of an order like a separate confirmation request would (own process, own database connection).
 *
 * Usage: php attach-info-cards-concurrently.php <start-signal-file> <order-id> <user-id>
 * Prints {"status": 200|500}.
 */

use App\Models\Order;
use App\Services\InfoCards\OrderInfoCardService;
use Illuminate\Contracts\Console\Kernel;

[, $startSignal, $orderId, $userId] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$order = Order::findOrFail((int) $orderId);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

try {
    $app->make(OrderInfoCardService::class)->attachAutomatically($order, (int) $userId);
    echo json_encode(['status' => 200]);
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage());
    echo json_encode(['status' => 500]);
}

exit(0);
