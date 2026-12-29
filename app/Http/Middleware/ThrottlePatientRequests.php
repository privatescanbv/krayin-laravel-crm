<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limit `patient` (per patient) after `patient.person` (ticket PatientPortaal 04).
 *
 * A plain `throttle:patient` is moved by Laravel's middleware priority in front of `api.key` and `patient.self`:
 * it would count before authentication (unchecked {id}) and on patient/me/* it would not know the patient.
 * This wrapper is not in the priority list, so it stays after `patient.person` and counts the resolved patient.
 */
class ThrottlePatientRequests
{
    public function __construct(private readonly ThrottleRequests $throttleRequests) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttleRequests->handle($request, $next, 'patient');
    }
}
