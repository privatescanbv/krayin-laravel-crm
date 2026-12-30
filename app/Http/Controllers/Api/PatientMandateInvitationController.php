<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientMandateTokenRequest;
use App\Http\Resources\PatientMandateResource;
use App\Services\PatientPortal\PatientMandateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The invited side of a mandate (ticket PatientPortaal 23): view, accept or decline with the token from the mail, logged
 * in with the invited address. An unknown, used, cancelled or lapsed token always gives the same 404.
 */
class PatientMandateInvitationController extends Controller
{
    public function __construct(private readonly PatientMandateService $mandates) {}

    /**
     * Who invites, why and for what, before accepting. Without the sale.
     *
     * @group Patient mandates
     *
     * @responseField data.valid_until string|null Optional end (ISO 8601); null: until revoked.
     *
     * @response 200 scenario="Success" {"data":{"name":"Fictieve Patiënt","purpose":"Meekijken met mijn onderzoek","permissions":["dossier","documents"],"can_act":false,"status":"pending","valid_until":null}}
     * @response 403 scenario="Logged in with another address" {"message":"Deze uitnodiging hoort bij een ander account."}
     * @response 403 scenario="Address of the account not verified" {"message":"Bevestig eerst het e-mailadres van uw account."}
     * @response 404 scenario="Unknown, used, cancelled or lapsed token" {"message":"Not Found"}
     */
    public function show(PatientMandateTokenRequest $request): JsonResponse
    {
        $mandate = $this->mandates->invitationFor(ResolvePatientPerson::person($request), $request->accountEmail(), $request->validated('token'), $request->accountEmailVerified());

        return response()->json(['data' => [
            'name'        => $mandate->person?->name,
            'purpose'     => $mandate->purpose,
            'permissions' => $mandate->permissions,
            'can_act'     => $mandate->can_act,
            'status'      => $mandate->status()->value,
            'valid_until' => $mandate->valid_until?->setTimezone(config('app.timezone'))->toIso8601String(),
        ]]);
    }

    /**
     * Accept the invitation; access starts now. Repeating by the same person gives the same answer.
     *
     * Two paths, one call: a recipient who already had an account logs in with it; a recipient for whom the CRM made an
     * account first activates it with the link from the same mail (screen of the portal), then logs in and accepts. No
     * age or date of birth is asked. Until this call the account gives no access to the dossier.
     *
     * @group Patient mandates
     *
     * @response 200 scenario="Accepted" {"data":{"id":7,"direction":"incoming","name":"Fictieve Patiënt","email":null,"contact_id":null,"purpose":"Meekijken met mijn onderzoek","sale":{"id":"101","label":"Privatescan"},"permissions":["dossier","documents"],"can_act":false,"status":"active","status_label":"Actief","invitation_expires_at":null,"since":"2026-12-30T10:00:00+01:00","valid_until":null}}
     * @response 403 scenario="Logged in with another address" {"message":"Deze uitnodiging hoort bij een ander account."}
     * @response 403 scenario="Address of the account not verified" {"message":"Bevestig eerst het e-mailadres van uw account."}
     * @response 404 scenario="Unknown, used, cancelled or lapsed token" {"message":"Not Found"}
     */
    public function accept(PatientMandateTokenRequest $request): PatientMandateResource
    {
        return new PatientMandateResource(
            $this->mandates->accept(ResolvePatientPerson::person($request), $request->accountEmail(), $request->validated('token'), $request->accountEmailVerified()),
        );
    }

    /**
     * Decline the invitation.
     *
     * @group Patient mandates
     *
     * @response 204 scenario="Declined"
     * @response 409 scenario="Already accepted" {"message":"Deze uitnodiging is al geaccepteerd."}
     */
    public function decline(PatientMandateTokenRequest $request): Response
    {
        $this->mandates->decline(ResolvePatientPerson::person($request), $request->accountEmail(), $request->validated('token'), $request->accountEmailVerified());

        return response()->noContent();
    }
}
