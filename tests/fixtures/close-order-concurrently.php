<?php

/**
 * Child process for PrivatescanSalesConcurrencyTest: waits for a shared start signal, then saves one
 * order stage like a separate employee session would (own process, own database connection).
 *
 * Usage: php close-order-concurrently.php <start-signal-file> <order-id> <stage-id>
 */

use App\Models\Order;
use Illuminate\Contracts\Console\Kernel;

[, $startSignal, $orderId, $stageId] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

Order::findOrFail((int) $orderId)->update([
    'pipeline_stage_id' => (int) $stageId,
    'closed_at'         => now(),
]);

exit(0);
