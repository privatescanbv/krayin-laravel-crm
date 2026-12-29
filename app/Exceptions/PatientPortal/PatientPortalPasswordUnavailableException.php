<?php

namespace App\Exceptions\PatientPortal;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Keycloak could not be reached (or answered with a server or configuration error) while checking or
 * setting a patient portal password. Nothing was changed; the caller may retry later.
 */
class PatientPortalPasswordUnavailableException extends Exception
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
