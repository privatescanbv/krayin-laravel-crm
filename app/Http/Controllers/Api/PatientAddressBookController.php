<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientAddressBookContactRequest;
use App\Http\Resources\PatientAddressBookContactResource;
use App\Models\PatientAddressBookContact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Address book of the logged-in patient (ticket PatientPortaal 24): own contacts to pick a mandate recipient from.
 * A contact gives no access, and changing or deleting it changes no mandate.
 */
class PatientAddressBookController extends Controller
{
    /**
     * Own contacts by name, each with its open invitations and active mandates.
     *
     * @group Patient address book
     *
     * @response 200 scenario="Success" {"data":[{"id":3,"name":"Fictieve Gemachtigde","email":"gemachtigde@example.com","mandates":[]}]}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized"}
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PatientAddressBookContactResource::collection($this->contactsOf($request)->orderBy('name')->orderBy('id')->get());
    }

    /**
     * Add a contact. Nobody is notified and the answer never tells whether the address has an account.
     *
     * @group Patient address book
     *
     * @response 201 scenario="Created" {"data":{"id":3,"name":"Fictieve Gemachtigde","email":"gemachtigde@example.com","mandates":[]}}
     * @response 422 scenario="Already in the own address book" {"message":"Dit e-mailadres staat al in uw adresboek.","errors":{"email":["Dit e-mailadres staat al in uw adresboek."]}}
     */
    public function store(PatientAddressBookContactRequest $request): JsonResponse
    {
        $contact = PatientAddressBookContact::query()->create(
            $request->validated() + ['person_id' => ResolvePatientPerson::person($request)->id],
        );

        return (new PatientAddressBookContactResource($contact))->response()->setStatusCode(201);
    }

    /**
     * Change a contact. Existing mandates keep the address they were given to.
     *
     * @group Patient address book
     *
     * @urlParam contactId integer required Example: 3
     *
     * @response 404 scenario="Unknown, or a contact of another patient" {"message":"Not Found"}
     */
    public function update(PatientAddressBookContactRequest $request, string $contactId): PatientAddressBookContactResource
    {
        $contact = $this->contactsOf($request)->findOrFail((int) $contactId);
        $contact->update($request->validated());

        return new PatientAddressBookContactResource($contact);
    }

    /**
     * Delete a contact. Mandates given with it stay active; end those with the mandate itself.
     *
     * @group Patient address book
     *
     * @urlParam contactId integer required Example: 3
     *
     * @response 204 scenario="Deleted"
     * @response 404 scenario="Unknown, or a contact of another patient" {"message":"Not Found"}
     */
    public function destroy(Request $request, string $contactId): Response
    {
        $this->contactsOf($request)->findOrFail((int) $contactId)->delete();

        return response()->noContent();
    }

    /**
     * @return Builder<PatientAddressBookContact>
     */
    private function contactsOf(Request $request): Builder
    {
        return PatientAddressBookContact::query()
            ->where('person_id', ResolvePatientPerson::person($request)->id)
            ->with(['openMandates.salesLead.department', 'openMandates.salesLead.lead.department']);
    }
}
