<?php

/**
 * Child process for InfoCardConcurrencyTest (ticket #789): waits for a shared start signal, then registers a read of one
 * info card version like a separate POST info-cards/{cardId}/read would (own process, own database connection).
 *
 * Usage: php register-info-card-read-concurrently.php <start-signal-file> <patient-id> <sale-id> <card-id> <version-id> [<mandate-id>]
 * Prints {"status": 201|200|409|404|422|500}.
 */

use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientInfoCardService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Person;

[, $startSignal, $patientId, $saleId, $cardId, $versionId] = $argv;
$mandateId = $argv[6] ?? null;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$patient = Person::findOrFail((int) $patientId);
$sale = SalesLead::findOrFail((int) $saleId);
$mandate = $mandateId === null ? null : PatientMandate::with('recipient')->findOrFail((int) $mandateId);
$deadline = microtime(true) + 30;

while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "No start signal\n");
        exit(1);
    }

    usleep(500);
}

try {
    $result = $app->make(PatientInfoCardService::class)
        ->registerRead($patient, $sale, $cardId, (int) $versionId, 'nl', $mandate?->recipient ?? $patient, $mandate);
    echo json_encode(['status' => match ($result['outcome']) {
        PatientInfoCardService::READ_CREATED   => 201,
        PatientInfoCardService::READ_EXISTING  => 200,
        PatientInfoCardService::READ_NOT_FOUND => 404,
        default                                => 409,
    }]);
} catch (ValidationException) {
    echo json_encode(['status' => 422]);
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage());
    echo json_encode(['status' => 500]);
}

exit(0);
