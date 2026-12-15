<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards endpoints that still return fixed example data (stubs). They only answer with
 * PATIENT_PORTAL_STUBS on (local/acceptance), so no patient ever gets example data or a request that is not stored.
 */
class PatientPortalStub
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('patient_portal.stubs_enabled')) {
            return response()->json(['message' => 'Not implemented yet.'], 501);
        }

        return $next($request);
    }
}
