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
     * @response 200 scenario="Success" {"data":{"name":"Fictieve Patiënt","purpose":"Meekijken met mijn onderzoek","permissions":["dossier","documents"],"can_act":false,"status":"pending","valid_until":"2027-12-30T23:59:59+01:00"}}
     * @response 403 scenario="Logged in with another address" {"message":"Deze uitnodiging hoort bij een ander account."}
     * @response 404 scenario="Unknown, used, cancelled or lapsed token" {"message":"Not Found"}
     */
    public function show(PatientMandateTokenRequest $request): JsonResponse
    {
        $mandate = $this->mandates->invitationFor(ResolvePatientPerson::person($request), $request->accountEmail(), $request->validated('token'));

        return response()->json(['data' => [
            'name'        => $mandate->person?->name,
            'purpose'     => $mandate->purpose,
            'permissions' => $mandate->permissions,
            'can_act'     => $mandate->can_act,
            'status'      => $mandate->status()->value,
            'valid_until' => $mandate->valid_until->toIso8601String(),
        ]]);
    }

    /**
     * Accept the invitation; access starts now. Repeating by the same person gives the same answer.
     *
     * @group Patient mandates
     *
     * @response 403 scenario="Logged in with another address" {"message":"Deze uitnodiging hoort bij een ander account."}
     * @response 404 scenario="Unknown, used, cancelled or lapsed token" {"message":"Not Found"}
     * @response 422 scenario="Minor or unknown date of birth" {"message":"Een machtiging kan alleen tussen personen van 18 jaar en ouder met een bekende geboortedatum. Neem contact met ons op.","errors":{"person":["Een machtiging kan alleen tussen personen van 18 jaar en ouder met een bekende geboortedatum. Neem contact met ons op."]}}
     */
    public function accept(PatientMandateTokenRequest $request): PatientMandateResource
    {
        return new PatientMandateResource(
            $this->mandates->accept(ResolvePatientPerson::person($request), $request->accountEmail(), $request->validated('token')),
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
        $this->mandates->decline(ResolvePatientPerson::person($request), $request->accountEmail(), $request->validated('token'));

        return response()->noContent();
    }
}
