<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientMandateInviteRequest;
use App\Http\Requests\Api\PatientMandatesIndexRequest;
use App\Http\Resources\PatientMandateResource;
use App\Services\PatientPortal\PatientMandateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Mandates of the logged-in patient (ticket PatientPortaal 23). Rules in {@see PatientMandateService}.
 */
class PatientMandateController extends Controller
{
    public function __construct(private readonly PatientMandateService $mandates) {}

    /**
     * Mandates the patient gave or accepted, newest first, including ended ones.
     *
     * A mandate gives one other portal user access to one sale. With an active incoming mandate the delegate calls
     * `patient/me/mandates/{mandateId}/sales/{saleId}/context`; that answer holds the links the mandate allows.
     *
     * @group Patient mandates
     *
     * @responseField data[].name string The other party: the recipient (outgoing) or the patient (incoming).
     * @responseField data[].status string pending, active, declined, cancelled, revoked or expired.
     *
     * @response 200 scenario="Success" {"data":[{"id":7,"direction":"outgoing","name":"Fictieve Gemachtigde","email":"gemachtigde@example.com","contact_id":null,"purpose":"Meekijken met mijn onderzoek","sale":{"id":"101","label":"Privatescan"},"permissions":["dossier","documents"],"can_act":false,"status":"active","status_label":"Actief","invitation_expires_at":null,"since":"2026-12-30T10:00:00+01:00","valid_until":"2027-12-30T23:59:59+01:00"}]}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized"}
     */
    public function index(PatientMandatesIndexRequest $request): AnonymousResourceCollection
    {
        return PatientMandateResource::collection(
            $this->mandates->listFor(ResolvePatientPerson::person($request), $request->validated('direction', 'outgoing')),
        );
    }

    /**
     * One mandate the patient gave or accepted.
     *
     * @group Patient mandates
     *
     * @urlParam mandateId integer required Example: 7
     *
     * @response 404 scenario="Unknown, or a mandate of others" {"message":"Not Found"}
     */
    public function show(Request $request, string $mandateId): PatientMandateResource
    {
        return new PatientMandateResource($this->mandates->findForParty(ResolvePatientPerson::person($request), $mandateId));
    }

    /**
     * Invite someone by mail for access to one sale.
     *
     * No access until the invited person accepts, logged in with the invited address. The answer never tells whether the
     * address has an account. The same request again returns the open mandate (200) without a second mail.
     *
     * @group Patient mandates
     *
     * @response 201 scenario="Invited" {"data":{"id":7,"direction":"outgoing","name":"Fictieve Gemachtigde","email":"gemachtigde@example.com","contact_id":null,"purpose":"Meekijken met mijn onderzoek","sale":{"id":"101","label":"Privatescan"},"permissions":["dossier","documents"],"can_act":false,"status":"pending","status_label":"In afwachting","invitation_expires_at":"2027-01-06T10:00:00+01:00","since":null,"valid_until":"2027-12-30T23:59:59+01:00"}}
     * @response 409 scenario="Open mandate for this recipient and sale with other rights" {"message":"Deze persoon heeft al een machtiging of uitnodiging voor dit dossier. Trek die eerst in."}
     * @response 422 scenario="Sale of another patient" {"message":"The selected sale id is invalid.","errors":{"sale_id":["The selected sale id is invalid."]}}
     * @response 429 scenario="Too many invitations today" {"message":"U hebt vandaag het maximale aantal uitnodigingen verstuurd."}
     */
    public function store(PatientMandateInviteRequest $request): JsonResponse
    {
        $result = $this->mandates->invite(ResolvePatientPerson::person($request), $request->validated());

        return (new PatientMandateResource($result['mandate']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    /**
     * Send the invitation again with a new link; the previous link stops working.
     *
     * @group Patient mandates
     *
     * @urlParam mandateId integer required Example: 7
     *
     * @response 409 scenario="No longer open" {"message":"Deze uitnodiging staat niet meer open."}
     */
    public function resend(Request $request, string $mandateId): PatientMandateResource
    {
        return new PatientMandateResource($this->mandates->resend(ResolvePatientPerson::person($request), $mandateId));
    }

    /**
     * Cancel an invitation that is not accepted yet. Repeating gives the same answer.
     *
     * @group Patient mandates
     *
     * @urlParam mandateId integer required Example: 7
     *
     * @response 409 scenario="Already accepted or declined" {"message":"Deze uitnodiging staat niet meer open."}
     */
    public function cancel(Request $request, string $mandateId): PatientMandateResource
    {
        return new PatientMandateResource($this->mandates->cancel(ResolvePatientPerson::person($request), $mandateId));
    }

    /**
     * End an accepted mandate at once, as the patient or as the delegate. Repeating gives the same answer.
     *
     * @group Patient mandates
     *
     * @urlParam mandateId integer required Example: 7
     *
     * @response 409 scenario="Not accepted yet" {"message":"Deze uitnodiging is nog niet geaccepteerd. Annuleer de uitnodiging."}
     */
    public function revoke(Request $request, string $mandateId): PatientMandateResource
    {
        return new PatientMandateResource($this->mandates->revoke(ResolvePatientPerson::person($request), $mandateId));
    }
}
