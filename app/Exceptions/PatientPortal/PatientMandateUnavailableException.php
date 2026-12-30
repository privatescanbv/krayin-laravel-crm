<?php

namespace App\Exceptions\PatientPortal;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * Keycloak or the patient portal could not be reached while inviting someone for a mandate (ticket PatientPortaal 23):
 * nothing is stored and nothing is mailed; the same request can be sent again later. An outage never counts as "no
 * account".
 *
 * Not reported: the caller already logs a line with only ids and a reason; the global report handler would log the
 * request (name, address, purpose).
 */
class PatientMandateUnavailableException extends Exception implements ShouldntReport
{
    public const MESSAGE = 'Uitnodigen lukt nu niet. Probeer het later opnieuw.';

    public function __construct(public readonly string $reason = 'unavailable')
    {
        parent::__construct(self::MESSAGE);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => self::MESSAGE], 503);
    }
}
