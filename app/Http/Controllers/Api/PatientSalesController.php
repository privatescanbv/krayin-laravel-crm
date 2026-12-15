<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientSalesIndexRequest;
use App\Services\Keycloak\KeycloakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/**
 * Patient sales (tickets PatientPortaal 01, 02, 17, 18).
 *
 * ponytail: STUB — returns fixed data in the final format so the portal can be built against it.
 * Replace staticSales() with SalesLead data (PatientSaleStatus, OrderPayment, config features) when the tickets are built.
 */
class PatientSalesController extends Controller
{
    public function __construct(private readonly KeycloakService $keycloakService) {}

    /**
     * TODO (ticket 01): status ids/labels are examples; the stage mapping is still to be decided.
     * Also used by the counters (ticket 16) until the sales are real.
     *
     * Fixed example sales: one active Privatescan sale, one completed Herniapoli sale.
     *
     * @return list<array<string, mixed>>
     */
    public static function staticSales(): array
    {
        return [
            [
                'id'                 => '101',
                'label'              => 'Total Bodyscan Royal+',
                'description'        => 'Bodyscan bij Privatescan, ingepland op 12 jan 2027',
                'department'         => ['id' => 'privatescan', 'label' => 'Privatescan'],
                'type'               => ['id' => 'bodyscan', 'label' => 'Bodyscan'],
                'status'             => ['id' => 'scheduled', 'label' => 'Ingepland'],
                'is_closed'          => false,
                'started_at'         => '2026-11-02T10:00:00+01:00',
                'closed_at'          => null,
                'clinic'             => ['id' => '5', 'label' => 'Evidia Essen'],
                'next_appointment'   => ['id' => 'order-77', 'label' => '12 jan 2027, Evidia Essen', 'start_at' => '2027-01-12T09:00:00+01:00'],
                'counts'             => ['documents' => 2, 'appointments' => 1],
                'payment_status'     => ['id' => 'partially_paid', 'label' => 'Deels betaald'],
                'outstanding_amount' => ['amount' => 125000, 'currency' => 'EUR'],
                'features'           => ['forms', 'payments', 'results'],
            ],
            [
                'id'                 => '87',
                'label'              => 'Hernia-operatie',
                'description'        => 'Herniabehandeling bij Herniapoli, afgerond',
                'department'         => ['id' => 'herniapoli', 'label' => 'Herniapoli'],
                'type'               => ['id' => 'hernia_treatment', 'label' => 'Herniabehandeling'],
                'status'             => ['id' => 'completed', 'label' => 'Afgerond'],
                'is_closed'          => true,
                'started_at'         => '2026-03-10T09:00:00+01:00',
                'closed_at'          => '2026-08-20T16:00:00+02:00',
                'clinic'             => null,
                'next_appointment'   => null,
                'counts'             => ['documents' => 5, 'appointments' => 3],
                'payment_status'     => ['id' => 'paid', 'label' => 'Betaald'],
                'outstanding_amount' => ['amount' => 0, 'currency' => 'EUR'],
                'features'           => ['forms', 'insurance', 'aftercare'],
            ],
        ];
    }

    /**
     * List the sales (trajecten) of a patient, newest first.
     *
     * Stub: returns fixed example data; the format is final.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].id string Sale id.
     * @responseField data[].label string Patient-facing title of the sale.
     * @responseField data[].description string Short patient-facing description to show in the list.
     *
     * @response 200 scenario="Success" {"data":[{"id":"101","label":"Total Bodyscan Royal+","description":"Bodyscan bij Privatescan, ingepland op 12 jan 2027"}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientSalesIndexRequest $request, string $keycloakUserId): JsonResponse
    {
        $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $page = (int) ($validated['page'] ?? 1);

        $sales = collect(self::staticSales());

        if (isset($validated['status'])) {
            $sales = $sales->where('is_closed', $validated['status'] === 'closed');
        }

        return response()->json([
            'data' => $sales->forPage($page, $perPage)->map(fn (array $sale) => Arr::only($sale, ['id', 'label', 'description']))->values(),
            'meta' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $sales->count()],
        ]);
    }

    /**
     * Detail of one sale of the patient.
     *
     * Stub: returns fixed example data; the format is final, more fields follow later.
     * TODO (ticket 01): the status values and their mapping from the internal sales stages are not decided yet;
     * the ids below are examples so the portal can start.
     *
     * @responseField data.id string Sale id.
     * @responseField data.label string Patient-facing title of the sale.
     * @responseField data.description string Short patient-facing description.
     * @responseField data.department object Department `{id, label}`. Ids: privatescan, herniapoli.
     * @responseField data.type object Sale type `{id, label}`.
     * @responseField data.status object Patient status `{id, label}`. Example ids (not final): received, in_review, decision, scheduled, aftercare, completed, closed.
     * @responseField data.is_closed boolean True for completed or closed sales.
     * @responseField data.started_at string ISO 8601 start of the sale.
     * @responseField data.closed_at string|null ISO 8601 end of the sale, null while active.
     * @responseField data.clinic object|null Clinic `{id, label}` of the next appointment, null without a future appointment.
     * @responseField data.next_appointment object|null Next appointment `{id, label, start_at}`; id matches the appointments API.
     * @responseField data.counts object Number of published `documents` and `appointments` in this sale.
     * @responseField data.payment_status object|null Payment status `{id, label}`. Ids: open, partially_paid, paid, refunded. Null without an order.
     * @responseField data.outstanding_amount object|null Amount still to pay `{amount, currency}`; amount in cents, currency EUR. Null without an order.
     * @responseField data.features string[] Portal blocks for this sale. Values: forms, payments, results, insurance, aftercare.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam saleId string required The sale id, as returned by the list endpoint. Example: 101
     *
     * @response 200 scenario="Success" {"data":{"id":"101","label":"Total Bodyscan Royal+","description":"Bodyscan bij Privatescan, ingepland op 12 jan 2027","department":{"id":"privatescan","label":"Privatescan"},"type":{"id":"bodyscan","label":"Bodyscan"},"status":{"id":"scheduled","label":"Ingepland"},"is_closed":false,"started_at":"2026-11-02T10:00:00+01:00","closed_at":null,"clinic":{"id":"5","label":"Evidia Essen"},"next_appointment":{"id":"order-77","label":"12 jan 2027, Evidia Essen","start_at":"2027-01-12T09:00:00+01:00"},"counts":{"documents":2,"appointments":1},"payment_status":{"id":"partially_paid","label":"Deels betaald"},"outstanding_amount":{"amount":125000,"currency":"EUR"},"features":["forms","payments","results"]}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Unknown patient, or sale of another patient" {"message":"Not Found"}
     */
    public function show(string $keycloakUserId, string $saleId): JsonResponse
    {
        $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $sale = collect(self::staticSales())->firstWhere('id', $saleId) ?? abort(404);

        return response()->json(['data' => $sale]);
    }

    /**
     * Milestones of one sale, oldest first: patient status changes, appointments and published results.
     * Never internal stages.
     *
     * Stub (ticket PatientPortaal 20): returns fixed example data; the format is final.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam saleId string required The sale id. Example: 101
     *
     * @responseField data[].at string ISO 8601 moment.
     * @responseField data[].label string Patient-facing text.
     * @responseField data[].kind string Kind: status, appointment, result.
     * @responseField data[].target object|null Where to go `{id, label}`: appointment id, document id or null for a status.
     *
     * @response 200 scenario="Success" {"data":[{"at":"2026-11-02T10:00:00+01:00","label":"Aanvraag ontvangen","kind":"status","target":null},{"at":"2027-01-12T09:00:00+01:00","label":"Afspraak bij Evidia Essen","kind":"appointment","target":{"id":"order-77","label":"12 jan 2027, Evidia Essen"}}]}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Unknown patient, or sale of another patient" {"message":"Not Found"}
     */
    public function timeline(string $keycloakUserId, string $saleId): JsonResponse
    {
        $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        collect(self::staticSales())->firstWhere('id', $saleId) ?? abort(404);

        return response()->json(['data' => [
            ['at' => '2026-11-02T10:00:00+01:00', 'label' => 'Aanvraag ontvangen', 'kind' => 'status', 'target' => null],
            ['at' => '2026-11-20T15:30:00+01:00', 'label' => 'Ingepland', 'kind' => 'status', 'target' => null],
            ['at' => '2027-01-12T09:00:00+01:00', 'label' => 'Afspraak bij Evidia Essen', 'kind' => 'appointment', 'target' => ['id' => 'order-77', 'label' => '12 jan 2027, Evidia Essen']],
        ]]);
    }
}
