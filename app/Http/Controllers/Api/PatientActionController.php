<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientActionsIndexRequest;
use App\Services\Keycloak\KeycloakService;
use Illuminate\Http\JsonResponse;

/**
 * "Door jou te doen": open actions of a patient (ticket PatientPortaal 15).
 *
 * ponytail: STUB — fixed data in the final format. Build from forms (14), document requests (09),
 * payments (17) and appointment confirmations when ticket 15 is built.
 */
class PatientActionController extends Controller
{
    public function __construct(private readonly KeycloakService $keycloakService) {}

    /**
     * Also used by the counters stub (ticket 16) until ticket 15 is built.
     *
     * @return list<array<string, mixed>>
     */
    public static function staticActions(): array
    {
        $sale = ['id' => '101', 'label' => 'Total Bodyscan Royal+'];

        return [
            [
                'id'     => 'form-5501',
                'type'   => 'form',
                'label'  => 'Vul de gezondheidsvragenlijst in',
                'sale'   => $sale,
                'due_at' => '2027-01-05T23:59:00+01:00',
                'target' => ['id' => '5501', 'label' => 'Gezondheidsvragenlijst'],
            ],
            [
                'id'     => 'document_request-77',
                'type'   => 'document_request',
                'label'  => 'Lever de verwijsbrief van uw huisarts aan',
                'sale'   => $sale,
                'due_at' => '2027-01-08T23:59:00+01:00',
                'target' => ['id' => '77', 'label' => 'Verwijsbrief huisarts'],
            ],
            [
                'id'     => 'payment-101',
                'type'   => 'payment',
                'label'  => 'Betaal het openstaande bedrag',
                'sale'   => $sale,
                'due_at' => '2027-01-10T23:59:00+01:00',
                'target' => ['id' => '101', 'label' => 'Total Bodyscan Royal+'],
            ],
        ];
    }

    /**
     * Open actions for the patient, soonest due first. A completed action disappears from the list.
     *
     * Stub: returns fixed example data; the format is final.
     *
     * @group Patient actions
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].id string Action id, unique within the list.
     * @responseField data[].type string Action type: form, document_request, payment, appointment_confirm.
     * @responseField data[].label string Patient-facing text.
     * @responseField data[].sale object|null Sale `{id, label}`.
     * @responseField data[].due_at string|null ISO 8601 deadline.
     * @responseField data[].target object Where the action is done `{id, label}`; the id belongs to the API of the type (form id, document request id, appointment id).
     *
     * @response 200 scenario="Success" {"data":[{"id":"form-5501","type":"form","label":"Vul de gezondheidsvragenlijst in","sale":{"id":"101","label":"Total Bodyscan Royal+"},"due_at":"2027-01-05T23:59:00+01:00","target":{"id":"5501","label":"Gezondheidsvragenlijst"}}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientActionsIndexRequest $request, string $keycloakUserId): JsonResponse
    {
        $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $page = (int) ($validated['page'] ?? 1);

        $actions = collect(self::staticActions())
            ->when(isset($validated['sale_id']), fn ($actions) => $actions->where('sale.id', (string) $validated['sale_id']))
            ->values();

        return response()->json([
            'data' => $actions->forPage($page, $perPage)->values(),
            'meta' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $actions->count()],
        ]);
    }
}
