<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the patient with their own Keycloak Bearer token; an API key alone (service-to-service, e.g. the current
 * portal on `patient/{id}/*`) gets 401. `ApiKeyAuth` sets `keycloak_token_sub` only for a valid Bearer token.
 */
class RequirePatientBearer
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((string) $request->attributes->get('keycloak_token_sub', '') === '') {
            return response()->json([
                'error'   => 'Unauthorized',
                'message' => 'This endpoint requires a valid Keycloak Bearer token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
