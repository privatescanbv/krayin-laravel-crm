<?php

namespace App\Http\Middleware;

use App\Services\Keycloak\KeycloakService;
use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Contact\Models\Person;

/**
 * Put the patient (Person) of a patient-portal call on the request (ticket PatientPortaal 04).
 *
 * - Bearer token: the patient of the token subject (`keycloak_token_sub`, set by `ApiKeyAuth`). On `patient/{id}/*`
 *   `patient.self` has already checked that {id} is that subject. A bearer counts as bearer, also next to an API key.
 * - API key: the patient of {id}, service-to-service. `patient/me/*` has no {id} and answers 401 to an API key.
 * - CRM user without person: 403, unknown id: 404 (`KeycloakService::resolvePatientOrFail()`).
 *
 * {id} is removed from the route parameters afterwards, so the controllers get the same parameters on
 * `patient/{id}/*` and `patient/me/*`.
 */
class ResolvePatientPerson
{
    public const ATTRIBUTE = 'patient_person';

    public function __construct(private readonly KeycloakService $keycloakService) {}

    /**
     * The patient of the current patient-portal request.
     */
    public static function person(Request $request): Person
    {
        $person = $request->attributes->get(self::ATTRIBUTE);

        if (! $person instanceof Person) {
            throw new LogicException('No patient on the request: the route lacks the patient.person middleware.');
        }

        return $person;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $routeKeycloakUserId = (string) ($route->parameter('id') ?? '');

        if (str_starts_with((string) $request->header('Authorization', ''), 'Bearer ')) {
            $keycloakUserId = (string) $request->attributes->get('keycloak_token_sub', '');
        } else {
            $keycloakUserId = $routeKeycloakUserId;
        }

        if ($keycloakUserId === '') {
            return response()->json([
                'error'   => 'Unauthorized',
                'message' => 'This endpoint requires a valid Keycloak Bearer token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $request->attributes->set(self::ATTRIBUTE, $this->keycloakService->resolvePatientOrFail($keycloakUserId));
        $route->forgetParameter('id');

        return $next($request);
    }
}
