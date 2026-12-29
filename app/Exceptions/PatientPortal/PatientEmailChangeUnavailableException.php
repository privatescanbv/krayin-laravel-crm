<?php

namespace App\Exceptions\PatientPortal;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * Keycloak could not be reached, answered with an error, or the CRM could not finish the change of the login address
 * (ticket PatientPortaal 30). Nothing changed for the patient; the same request and token can be used again later.
 *
 * Not reported: the service already logs a line with only person id and request id; the global report handler would
 * log the request (token, password, address).
 */
class PatientEmailChangeUnavailableException extends Exception implements ShouldntReport
{
    public const MESSAGE = 'Het e-mailadres kan nu niet worden gewijzigd. Probeer het later opnieuw.';

    public function __construct(public readonly string $reason = 'unavailable')
    {
        parent::__construct(self::MESSAGE);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => self::MESSAGE], 503);
    }
}
