<?php

/**
 * Child process for PatientAppointmentRequestConcurrencyTest: waits for a shared start signal, then sends one
 * appointment request like a separate portal request would (own process, own database connection).
 *
 * Usage: php request-appointment-change-concurrently.php <start-signal-file> <person-id> <appointment-id> <type>
 * Prints {"id": <task id>, "created": <bool>}.
 */

use App\Services\PatientPortal\AppointmentChangeRequestService;
use Illuminate\Contracts\Console\Kernel;
use Webkul\Contact\Models\Person;

[, $startSignal, $personId, $appointmentId, $type] = $argv;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$person = Person::findOrFail((int) $personId);
$service = $app->make(AppointmentChangeRequestService::class);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

['task' => $task, 'created' => $created] = $service->request($person, $appointmentId, ['type' => $type, 'reason' => 'Fictieve reden '.$type]);

echo json_encode(['id' => $task->id, 'created' => $created]);

exit(0);
