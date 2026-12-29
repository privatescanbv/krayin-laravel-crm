<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientActionsIndexRequest;
use App\Services\Keycloak\KeycloakService;
use App\Services\PatientPortal\PatientActionService;
use Illuminate\Http\JsonResponse;

/**
 * "Door jou te doen": open actions of a patient (ticket PatientPortaal 15).
 */
class PatientActionController extends Controller
{
    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly PatientActionService $actionService,
    ) {}

    /**
     * Open actions for the patient, soonest due first (without deadline last). A completed action disappears.
     *
     * Types now: `document_request` (a document the team asked for; done after an upload with `request_id`, or when
     * the team closes the request). `form`, `payment` and `appointment_confirm` follow.
     *
     * @group Patient actions
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].id string Action id, unique within the list.
     * @responseField data[].type string Action type: document_request (later also form, payment, appointment_confirm).
     * @responseField data[].label string Patient-facing text.
     * @responseField data[].sale object|null Sale `{id, label}`, same label as GET sales/{id}.
     * @responseField data[].due_at string|null ISO 8601 deadline (end of the day, local time).
     * @responseField data[].target object Where the action is done `{id, label}`; for document_request the id is the `request_id` of POST documents.
     *
     * @response 200 scenario="Success" {"data":[{"id":"document_request-77","type":"document_request","label":"Lever Verwijsbrief huisarts aan","sale":{"id":"101","label":"Total Bodyscan Royal+"},"due_at":"2027-01-15T23:59:00+01:00","target":{"id":"77","label":"Verwijsbrief huisarts"}}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientActionsIndexRequest $request, string $keycloakUserId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $page = (int) ($validated['page'] ?? 1);

        $actions = $this->actionService->forPerson($person, isset($validated['sale_id']) ? (int) $validated['sale_id'] : null);

        return response()->json([
            'data' => $actions->forPage($page, $perPage)->values(),
            'meta' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $actions->count()],
        ]);
    }
}
