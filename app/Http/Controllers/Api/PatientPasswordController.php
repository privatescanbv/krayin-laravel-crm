<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Keycloak\KeycloakService;
use App\Services\PatientPortal\PatientPortalPasswordResetTokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;
use Webkul\User\Models\User;

class PatientPasswordController extends Controller
{
    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly PatientPortalPasswordResetTokenVerifier $patientPortalPasswordResetTokenVerifier,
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
     */
    public function update(Request $request, string $keycloakUserId): Response
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        // current_password is always required, also with a Keycloak Bearer token (ticket PatientPortaal 05, K4):
        // a stolen token alone must not be enough to change the password.
        $validated = $request->validate([
            'current_password'      => ['required', 'string'],
            'password'              => ['required', 'string', Password::defaults(), 'confirmed'],
            'password_confirmation' => 'required|string',
        ]);

        $currentDecrypted = $person->getDecryptedPassword();

        if ($currentDecrypted !== null && $validated['current_password'] !== $currentDecrypted) {
            abort(response()->json([
                'message' => 'The given data was invalid.',
                'errors'  => [
                    'current_password' => ['Het huidige wachtwoord is onjuist.'],
                ],
            ], 422));
        }

        $person->password = $validated['password'];
        $person->save();

        $linkedUser = User::where('keycloak_user_id', $keycloakUserId)->first();

        if ($linkedUser) {
            $linkedUser->password = $validated['password'];
            $linkedUser->save();
        }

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
     * @response 403 scenario="Bearer token used (must be API key)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function reset(Request $request, string $keycloakUserId): Response
    {
        return $this->resetWithToken($request, $keycloakUserId);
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
     */
    public function resetByToken(Request $request): Response
    {
        $keycloakUserId = (string) $request->validate(['keycloak_user_id' => ['required', 'string']])['keycloak_user_id'];

        return $this->resetWithToken($request, $keycloakUserId);
    }

    private function resetWithToken(Request $request, string $keycloakUserId): Response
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

        [$person] = $this->keycloakService->resolvePersonOrUser($keycloakUserId);

        if (is_null($person)) {
            abort(404);
        }

        $person->password = $validated['password'];
        $person->save();

        $linkedUser = User::where('keycloak_user_id', $keycloakUserId)->first();

        if ($linkedUser) {
            $linkedUser->password = $validated['password'];
            $linkedUser->save();
        }

        return response()->noContent();
    }
}
