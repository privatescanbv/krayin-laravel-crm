<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientSalesIndexRequest;
use App\Models\SalesLead;
use App\Services\Keycloak\KeycloakService;
use App\Services\PatientPortal\PatientSaleService;
use App\Services\PatientPortal\PatientSaleTimelineService;
use Illuminate\Http\JsonResponse;

/**
 * Patient sales (tickets PatientPortaal 01, 02, 17, 18) and the sale timeline (20).
 */
class PatientSalesController extends Controller
{
    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly PatientSaleService $patientSaleService,
        private readonly PatientSaleTimelineService $patientSaleTimelineService,
    ) {}

    /**
     * List the sales (trajecten) of a patient, newest first.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].id string Sale id.
     * @responseField data[].label string Patient-facing title of the sale.
     * @responseField data[].description string Short patient-facing description: the patient status, plus the date of the next appointment.
     *
     * @response 200 scenario="Success" {"data":[{"id":"101","label":"Total Bodyscan Royal+","description":"Ingepland, afspraak op 12 jan 2027"}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientSalesIndexRequest $request, string $keycloakUserId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $validated = $request->validated();
        $closed = isset($validated['status']) ? $validated['status'] === 'closed' : null;
        $paginator = $this->patientSaleService->paginateForPerson($person, (int) ($validated['per_page'] ?? 15), $closed);
        $next = $this->patientSaleService->nextAppointmentsBySale($person);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (SalesLead $sale) => $this->patientSaleService->summary($sale, $next->get($sale->id)))->values(),
            'meta' => ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
        ]);
    }

    /**
     * Detail of one sale of the patient.
     *
     * `type` is the product type of the first order with an active line that has one; `features` are the portal
     * blocks for the department of the sale, optionally per product type.
     *
     * @responseField data.id string Sale id.
     * @responseField data.label string Patient-facing title of the sale: the products of the first order.
     * @responseField data.description string Short patient-facing description.
     * @responseField data.department object|null Department `{id, label}`. Ids: privatescan, herniapoli.
     * @responseField data.type object|null Sale type `{id, label}`: the product type (e.g. Total Bodyscan, MRI scan, Operaties) of the first order, by order id, with an active (not lost) line that has a product type. Null without such a line.
     * @responseField data.status object Patient status `{id, label}`. Ids: received, in_review, decision, scheduled, aftercare, completed, closed.
     * @responseField data.is_closed boolean True for completed or closed sales.
     * @responseField data.started_at string ISO 8601 start of the sale.
     * @responseField data.closed_at string|null ISO 8601 end of the sale, null while active.
     * @responseField data.clinic object|null Clinic `{id, label}` of the next appointment, null without a future appointment.
     * @responseField data.next_appointment object|null Next appointment `{id, label, start_at}`; id matches the appointments API.
     * @responseField data.counts object Number of published `documents` and `appointments` in this sale.
     * @responseField data.payment_status object|null Payment status `{id, label}`. Ids: open, partially_paid, paid, refunded. Over all orders of the sale; overpaid counts as paid. Null without an order or when there is nothing to pay.
     * @responseField data.outstanding_amount object|null Amount still to pay `{amount, currency}`; amount in cents (never below 0), currency EUR. Null when payment_status is null.
     * @responseField data.features string[] Portal blocks to show for this sale, in a fixed order. Values: forms, payments, results, insurance, aftercare. Determined by the department and, where configured, the product type; empty for a sale without department.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam saleId string required The sale id, as returned by the list endpoint. Example: 101
     *
     * @response 200 scenario="Success" {"data":{"id":"101","label":"Total Bodyscan Royal+","description":"Ingepland, afspraak op 12 jan 2027","department":{"id":"privatescan","label":"Privatescan"},"type":{"id":"1","label":"Total Bodyscan"},"status":{"id":"scheduled","label":"Ingepland"},"is_closed":false,"started_at":"2026-11-02T10:00:00+01:00","closed_at":null,"clinic":{"id":"5","label":"Evidia Essen"},"next_appointment":{"id":"order-77","label":"12 jan 2027, Evidia Essen","start_at":"2027-01-12T09:00:00+01:00"},"counts":{"documents":2,"appointments":1},"payment_status":{"id":"partially_paid","label":"Gedeeltelijk betaald"},"outstanding_amount":{"amount":99500,"currency":"EUR"},"features":["forms","payments","results"]}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Unknown patient, or sale of another patient" {"message":"Not Found"}
     */
    public function show(string $keycloakUserId, string $saleId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);
        $sale = $this->patientSaleService->findForPerson($person, $saleId) ?? abort(404);

        return response()->json(['data' => $this->patientSaleService->detail(
            $sale,
            $person,
            $this->patientSaleService->nextAppointmentsBySale($person)->get($sale->id),
        )]);
    }

    /**
     * Milestones of one sale, oldest first: patient status changes, appointments and published results.
     * Never internal stages: a status item only appears when the patient status changes (ticket PatientPortaal 20).
     * Appointments are past and future appointments with a date; results are published reports ("Verslagen").
     * On the same moment: status before appointment before result.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam saleId string required The sale id. Example: 101
     *
     * @responseField data[].at string ISO 8601 moment in the app timezone: status change, appointment start or publication of the report.
     * @responseField data[].label string Patient-facing text.
     * @responseField data[].kind string Kind: status, appointment, result.
     * @responseField data[].target object|null Where to go `{id, label}`: appointment id (as in GET appointments), document id (as in GET documents) or null for a status.
     *
     * @response 200 scenario="Success" {"data":[{"at":"2026-11-02T10:00:00+01:00","label":"In behandeling bij Herniapoli","kind":"status","target":null},{"at":"2026-11-20T15:30:00+01:00","label":"Besluit over behandeling","kind":"status","target":null},{"at":"2027-01-12T09:00:00+01:00","label":"Afspraak bij Evidia Essen","kind":"appointment","target":{"id":"order-77","label":"12 jan 2027, Evidia Essen"}},{"at":"2027-01-15T11:00:00+01:00","label":"Uitslag beschikbaar","kind":"result","target":{"id":"456","label":"MRI uitslag knie"}}]}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Unknown patient, or sale of another patient" {"message":"Not Found"}
     */
    public function timeline(string $keycloakUserId, string $saleId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);
        $sale = $this->patientSaleService->findForPerson($person, $saleId) ?? abort(404);

        return response()->json(['data' => $this->patientSaleTimelineService->forSale($sale, $person)]);
    }
}
