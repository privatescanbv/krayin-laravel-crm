<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Services\Keycloak\KeycloakService;
use App\Services\PatientPortal\PatientPortalPasswordResetTokenVerifier;
use App\Services\PatientPortal\PatientPortalPasswordService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

class PatientPasswordController extends Controller
{
    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly PatientPortalPasswordResetTokenVerifier $patientPortalPasswordResetTokenVerifier,
        private readonly PatientPortalPasswordService $patientPortalPasswordService,
    ) {}

    /**
     * Update the password for a patient.
     *
     * @group Patient Password
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @bodyParam current_password string required The current password. Example: OudWachtwoord1!
     * @bodyParam password string required The new password (min 8 characters). Example: NieuwWachtwoord1!
     * @bodyParam password_confirmation string required Confirmation of the new password. Example: NieuwWachtwoord1!
     *
     * @response 204 scenario="Success"
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 422 scenario="Validation error" {"message":"The given data was invalid.","errors":{"current_password":["Het huidige wachtwoord is onjuist."]}}
     * @response 503 scenario="Keycloak unavailable, nothing changed" {"message":"Het wachtwoord kan nu niet worden gewijzigd. Probeer het later opnieuw."}
     */
    public function update(Request $request): Response
    {
        $person = ResolvePatientPerson::person($request);

        // current_password is always required, also with a Keycloak Bearer token (ticket PatientPortaal 05, K4):
        // a stolen token alone must not be enough to change the password.
        $validated = $request->validate([
            'current_password'      => ['required', 'string'],
            'password'              => ['required', 'string', Password::defaults(), 'confirmed'],
            'password_confirmation' => 'required|string',
        ]);

        // The password lives only in Keycloak: the current one is checked there and the new one is set there.
        $this->patientPortalPasswordService->change($person, $validated['current_password'], $validated['password']);

        return response()->noContent();
    }

    /**
     * Reset the password for a patient without requiring the current password.
     *
     * Intended for the forgot-password flow where the patient portal has already
     * verified the reset token. Must be called service-to-service (X-API-KEY).
     *
     * @group Patient Password
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @bodyParam password string required The new password (min 8 characters). Example: NieuwWachtwoord1!
     * @bodyParam password_confirmation string required Confirmation of the new password. Example: NieuwWachtwoord1!
     *
     * @response 204 scenario="Success"
     * @response 403 scenario="Bearer token used (must be API key), or caller is not a patient" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 503 scenario="Keycloak unavailable, nothing changed" {"message":"Het wachtwoord kan nu niet worden gewijzigd. Probeer het later opnieuw."}
     */
    public function reset(Request $request): Response
    {
        $person = ResolvePatientPerson::person($request);
        $password = $this->validatedTokenReset($request, (string) $person->keycloak_user_id);

        $this->patientPortalPasswordService->reset($person, $password);

        return response()->noContent();
    }

    /**
     * Reset the password with a portal reset token (forgot-password flow). Successor of
     * POST patient/{id}/password/reset, outside the logged-in routes (ticket PatientPortaal 05, K6).
     * Service-to-service only (X-API-KEY).
     *
     * @group Patient Password
     *
     * @bodyParam keycloak_user_id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @bodyParam email string required Email address the reset was requested for. Example: jan@example.com
     * @bodyParam reset_token string required The reset token from the portal. Example: 8f14e45fceea167a5a36dedd4bea2543
     * @bodyParam password string required The new password (min 8 characters). Example: NieuwWachtwoord1!
     * @bodyParam password_confirmation string required Confirmation of the new password. Example: NieuwWachtwoord1!
     *
     * @response 204 scenario="Success"
     * @response 403 scenario="Bearer token used, or invalid reset token" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 422 scenario="Validation error" {"message":"The keycloak user id field is required."}
     * @response 503 scenario="Keycloak unavailable, nothing changed" {"message":"Het wachtwoord kan nu niet worden gewijzigd. Probeer het later opnieuw."}
     */
    public function resetByToken(Request $request): Response
    {
        $keycloakUserId = (string) $request->validate(['keycloak_user_id' => ['required', 'string']])['keycloak_user_id'];
        $password = $this->validatedTokenReset($request, $keycloakUserId);

        [$person] = $this->keycloakService->resolvePersonOrUser($keycloakUserId);

        if (is_null($person)) {
            abort(404);
        }

        $this->patientPortalPasswordService->reset($person, $password);

        return response()->noContent();
    }

    /**
     * Check a password reset with a portal reset token and return the new password.
     */
    private function validatedTokenReset(Request $request, string $keycloakUserId): string
    {
        // Only allow service-to-service callers (X-API-KEY). A patient Bearer token
        // should use the regular update() endpoint which also verifies current_password.
        $authHeader = (string) $request->header('Authorization', '');
        if ($authHeader !== '' && str_starts_with($authHeader, 'Bearer ')) {
            abort(403);
        }

        // Verify the portal reset token is still valid. The portal DB is the source of
        // truth so this keeps working after CRM cache flushes or redeploys.
        $validated = $request->validate([
            'email'                 => ['required', 'email'],
            'reset_token'           => ['required', 'string'],
            'password'              => ['required', 'string', Password::defaults(), 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ]);

        if (! $this->patientPortalPasswordResetTokenVerifier->verify(
            $validated['email'],
            $validated['reset_token'],
            $keycloakUserId,
        )) {
            abort(403);
        }

        return $validated['password'];
    }
}
