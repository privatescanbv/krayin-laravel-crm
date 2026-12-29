<?php

namespace App\Exceptions\PatientPortal;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * Keycloak could not be reached (or answered with a server or configuration error) while checking or
 * setting a patient portal password. Nothing was changed; the caller may retry later.
 *
 * Not reported: the service already logs a warning with only the person id and the reason, and the global
 * report handler would otherwise log the request (with the passwords) for an expected outage.
 */
class PatientPortalPasswordUnavailableException extends Exception implements ShouldntReport
{
    public const MESSAGE = 'Het wachtwoord kan nu niet worden gewijzigd. Probeer het later opnieuw.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => self::MESSAGE], 503);
    }
}
