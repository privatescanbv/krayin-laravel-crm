<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientEmailChangeStoreRequest;
use App\Http\Requests\Api\PatientEmailChangeVerifyRequest;
use App\Http\Resources\PatientEmailChangeRequestResource;
use App\Services\PatientPortal\PatientEmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Changing the login address of the portal account (ticket PatientPortaal 30). Bearer token of the patient only: an
 * API key gets 401, a delegate never reaches these routes. Rules in {@see PatientEmailChangeService}.
 */
class PatientEmailChangeController extends Controller
{
    public function __construct(private readonly PatientEmailChangeService $emailChanges) {}

    /**
     * Start a change of the login address.
     *
     * Checks the current password and mails a one-time confirmation link to the new address
     * (`{portal}{verify_path}?token=…`, valid 24 hours). Until confirmed, the patient logs in with the current address
     * and GET details shows it as `login_email`. A new request makes the previous link invalid. The answer never tells
     * whether the address already has an account. At most 5 requests per patient per day.
     *
     * @group Patient login address
     *
     * @response 202 scenario="Started" {"data":{"id":12,"new_email":"nieuw-adres@example.com","status":"pending","status_label":"Wacht op bevestiging","expires_at":"2026-12-31T09:00:00Z","created_at":"2026-12-30T09:00:00Z","completed_at":null,"cancelled_at":null}}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized","message":"This endpoint requires a valid Keycloak Bearer token"}
     * @response 403 scenario="Not a patient (e.g. a clinic-portal account), or patient/{id} with the token of someone else" {"message":"Forbidden"}
     * @response 409 scenario="The previous change is still being processed" {"message":"Uw vorige wijziging van het e-mailadres wordt nog verwerkt. Probeer het later opnieuw."}
     * @response 422 scenario="Wrong password" {"message":"Het huidige wachtwoord is onjuist.","errors":{"current_password":["Het huidige wachtwoord is onjuist."]}}
     * @response 422 scenario="Already the login address" {"message":"U logt al in met dit e-mailadres.","errors":{"new_email":["U logt al in met dit e-mailadres."]}}
     * @response 429 scenario="Too many requests today" {"message":"U hebt vandaag het maximale aantal wijzigingsverzoeken gedaan. Probeer het morgen opnieuw."}
     * @response 503 scenario="Keycloak unreachable; nothing changed" {"message":"Het e-mailadres kan nu niet worden gewijzigd. Probeer het later opnieuw."}
     */
    public function store(PatientEmailChangeStoreRequest $request): JsonResponse
    {
        $emailChange = $this->emailChanges->start(
            ResolvePatientPerson::person($request),
            $request->validated('new_email'),
            $request->validated('current_password'),
        );

        return (new PatientEmailChangeRequestResource($emailChange))->response()->setStatusCode(202);
    }

    /**
     * The newest change request of the patient, with its status.
     *
     * Status is pending, completed, cancelled, expired, superseded (replaced by a newer request) or sync_failed (being
     * processed; the confirmation will be finished).
     *
     * @group Patient login address
     *
     * @response 200 scenario="Success" {"data":{"id":12,"new_email":"nieuw-adres@example.com","status":"pending","status_label":"Wacht op bevestiging","expires_at":"2026-12-31T09:00:00Z","created_at":"2026-12-30T09:00:00Z","completed_at":null,"cancelled_at":null}}
     * @response 401 scenario="No bearer token" {"error":"Unauthorized","message":"This endpoint requires a valid Keycloak Bearer token"}
     * @response 404 scenario="No request yet" {"message":"Not Found"}
     */
    public function current(Request $request): PatientEmailChangeRequestResource
    {
        return new PatientEmailChangeRequestResource($this->emailChanges->current(ResolvePatientPerson::person($request)));
    }

    /**
     * Confirm the new address with the token from the mail, logged in as the same patient.
     *
     * Changes the login address in Keycloak and the CRM, ends every session of the account (also the current one: log
     * in again with the new address) and sends a notice without the new address to the old one. An unknown, used,
     * cancelled, replaced or lapsed token, or the token of another patient, always gives the same 404; 5 of those per
     * hour give 429.
     *
     * @group Patient login address
     *
     * @response 200 scenario="Changed" {"data":{"id":12,"new_email":"nieuw-adres@example.com","status":"completed","status_label":"Gewijzigd","expires_at":"2026-12-31T09:00:00Z","created_at":"2026-12-30T09:00:00Z","completed_at":"2026-12-30T09:10:00Z","cancelled_at":null}}
     * @response 401 scenario="No bearer token" {"error":"Unauthorized","message":"This endpoint requires a valid Keycloak Bearer token"}
     * @response 404 scenario="Unknown, used, cancelled or lapsed token" {"message":"Not Found"}
     * @response 422 scenario="The address got another account in the meantime" {"message":"Dit e-mailadres kan niet worden gebruikt. Kies een ander e-mailadres.","errors":{"new_email":["Dit e-mailadres kan niet worden gebruikt. Kies een ander e-mailadres."]}}
     * @response 429 scenario="Too many invalid confirmations" {"message":"Te veel ongeldige bevestigingen. Probeer het over een uur opnieuw."}
     * @response 503 scenario="Keycloak unreachable; nothing changed, the same token works later" {"message":"Het e-mailadres kan nu niet worden gewijzigd. Probeer het later opnieuw."}
     */
    public function verify(PatientEmailChangeVerifyRequest $request): PatientEmailChangeRequestResource
    {
        return new PatientEmailChangeRequestResource(
            $this->emailChanges->verify(ResolvePatientPerson::person($request), $request->validated('token')),
        );
    }

    /**
     * Cancel an open request; its link stops working. Repeating gives the same answer.
     *
     * @group Patient login address
     *
     * @urlParam requestId integer required Example: 12
     *
     * @response 200 scenario="Cancelled" {"data":{"id":12,"new_email":"nieuw-adres@example.com","status":"cancelled","status_label":"Ingetrokken","expires_at":"2026-12-31T09:00:00Z","created_at":"2026-12-30T09:00:00Z","completed_at":null,"cancelled_at":"2026-12-30T09:05:00Z"}}
     * @response 401 scenario="No bearer token" {"error":"Unauthorized","message":"This endpoint requires a valid Keycloak Bearer token"}
     * @response 404 scenario="Unknown, or a request of someone else" {"message":"Not Found"}
     * @response 409 scenario="Already confirmed or lapsed" {"message":"Dit verzoek staat niet meer open."}
     */
    public function cancel(Request $request, string $requestId): PatientEmailChangeRequestResource
    {
        return new PatientEmailChangeRequestResource($this->emailChanges->cancel(ResolvePatientPerson::person($request), $requestId));
    }
}
