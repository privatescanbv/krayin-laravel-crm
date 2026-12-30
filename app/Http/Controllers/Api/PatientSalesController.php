<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientSalesIndexRequest;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientSaleAccess;
use App\Services\PatientPortal\PatientSaleContextService;
use App\Services\PatientPortal\PatientSaleService;
use App\Services\PatientPortal\PatientSaleTimelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Patient sales (tickets PatientPortaal 01, 02, 17, 18) and the sale timeline (20).
 */
class PatientSalesController extends Controller
{
    public function __construct(
        private readonly PatientSaleService $patientSaleService,
        private readonly PatientSaleTimelineService $patientSaleTimelineService,
        private readonly PatientSaleContextService $patientSaleContextService,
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
    public function index(PatientSalesIndexRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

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
     * @responseField data.counts object Number of published `documents` and `appointments` in this sale. For a delegate: `documents` null without the documents right, and without the financial right documents of type "Financieel" are not counted.
     * @responseField data.payment_status object|null Payment status `{id, label}`. Ids: open, partially_paid, paid, refunded. Over all orders of the sale; overpaid counts as paid. Null without an order or when there is nothing to pay. Left out (not null) for a delegate without the financial right.
     * @responseField data.outstanding_amount object|null Amount still to pay `{amount, currency}`; amount in cents (never below 0), currency EUR. Null when payment_status is null. Left out for a delegate without the financial right.
     * @responseField data.features string[] Portal blocks to show for this sale, in a fixed order. Values: forms, payments, results, insurance, aftercare. Determined by the department and, where configured, the product type; empty for a sale without department. Without `payments` for a delegate without the financial right.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam saleId string required The sale id, as returned by the list endpoint. Example: 101
     *
     * @response 200 scenario="Success" {"data":{"id":"101","label":"Total Bodyscan Royal+","description":"Ingepland, afspraak op 12 jan 2027","department":{"id":"privatescan","label":"Privatescan"},"type":{"id":"1","label":"Total Bodyscan"},"status":{"id":"scheduled","label":"Ingepland"},"is_closed":false,"started_at":"2026-11-02T10:00:00+01:00","closed_at":null,"clinic":{"id":"5","label":"Evidia Essen"},"next_appointment":{"id":"order-77","label":"12 jan 2027, Evidia Essen","start_at":"2027-01-12T09:00:00+01:00"},"counts":{"documents":2,"appointments":1},"payment_status":{"id":"partially_paid","label":"Gedeeltelijk betaald"},"outstanding_amount":{"amount":99500,"currency":"EUR"},"features":["forms","payments","results"]}}
     * @response 200 scenario="Delegate with dossier but without the financial right (patient/me/mandates/{mandateId}/sales/{saleId})" {"data":{"id":"101","label":"Total Bodyscan Royal+","description":"Ingepland, afspraak op 12 jan 2027","department":{"id":"privatescan","label":"Privatescan"},"type":{"id":"1","label":"Total Bodyscan"},"status":{"id":"scheduled","label":"Ingepland"},"is_closed":false,"started_at":"2026-11-02T10:00:00+01:00","closed_at":null,"clinic":{"id":"5","label":"Evidia Essen"},"next_appointment":{"id":"order-77","label":"12 jan 2027, Evidia Essen","start_at":"2027-01-12T09:00:00+01:00"},"counts":{"documents":1,"appointments":1},"features":["forms","results"]}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Unknown patient, or sale of another patient" {"message":"Not Found"}
     */
    public function show(Request $request, string $saleId): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $sale = $this->patientSaleService->findForPerson($person, $saleId) ?? abort(404);

        return response()->json(['data' => $this->patientSaleService->detail(
            $sale,
            $person,
            $this->patientSaleService->nextAppointmentsBySale($person)->get($sale->id),
            AuthorizePatientMandate::access($request),
        )]);
    }

    /**
     * Context of one sale (dossier): what it is, how the caller may reach it, and which modules and actions the
     * portal may show, each with the CRM call behind it. Render modules and links from this response; do not derive
     * them from the status or department yourself. A dossier is a sale: the list is GET sales.
     *
     * Derived on the server from the caller, the persons on the sale, the department and the published data. A
     * switched-on feature (ticket 18) is no right: a module or action only appears within the scopes of `access`.
     * No counters, amounts or payment fields: those are in GET dashboard and GET sales/{saleId}. Reading has no side
     * effects. Links are paths in the route group of the request (patient/me or patient/{id}).
     *
     * Values:
     * - `access.relation`: `self` (the caller is a person on the sale) or `delegate` (the caller holds a mandate, only on patient/me/mandates/{mandateId}/sales/{saleId}/context; `scopes` are those of the mandate and `actions` is empty for a read-only mandate).
     * - `access.scopes`: `dossier` (timeline, appointments, forms, results, insurance, aftercare), `documents` (documents, upload_document), `messages` (messages, start_conversation), `financial` (payments: payment status and outstanding amount; with documents also documents of type "Financieel"). The patient always has all four; a delegate only what the mandate gives, `financial` only when the patient switched it on.
     * - `modules[].id`: `timeline`, `appointments`, `documents`, `messages` (every sale), then the switched-on features `forms`, `payments`, `results`, `insurance`, `aftercare`; always in this order.
     * - `actions[].id`: `upload_document` (POST documents), `start_conversation` (POST conversations); send `params` with the other fields of that endpoint.
     *
     * @group Patient sales
     *
     * @urlParam id string required The Keycloak user ID of the patient (route patient/{id}; on patient/me the token decides). Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam saleId string required The sale id, as returned by GET sales. Example: 101
     *
     * @responseField data.sale object The sale `{id, label}`, the same label as GET sales/{saleId}.
     * @responseField data.department object|null Department `{id, label}`, as in GET sales/{saleId}. Ids: privatescan, herniapoli. Null for a sale without department.
     * @responseField data.type object|null Sale type `{id, label}`, as in GET sales/{saleId}. Null without a product type.
     * @responseField data.status object Patient status `{id, label}`, as in GET sales/{saleId}. Ids: received, in_review, decision, scheduled, aftercare, completed, closed.
     * @responseField data.is_closed boolean True for completed or closed sales, as in GET sales/{saleId}.
     * @responseField data.started_at string ISO 8601 start of the sale in the app timezone.
     * @responseField data.closed_at string|null ISO 8601 end of the sale in the app timezone, null while active.
     * @responseField data.access object Effective access `{relation, scopes}`. relation: self, delegate. scopes: subset of dossier, documents, messages, financial, in that order.
     * @responseField data.modules object[] Modules to show `{id, endpoint}`, in a fixed order. ids: timeline, appointments, documents, messages, forms, payments, results, insurance, aftercare. endpoint: path of the CRM call for this sale, or null when the module has no own call (results, insurance, aftercare). Empty when the scopes allow nothing.
     * @responseField data.actions object[] Actions allowed `{id, method, endpoint, params}`. ids: upload_document, start_conversation. params: body fields to send as given (`sale_id`).
     * @responseField data.source object Source reference `{system, type, id}`: system crm, type sale, id the sale id.
     *
     * @response 200 scenario="Privatescan sale of the patient" {"data":{"sale":{"id":"101","label":"Total Bodyscan Royal+"},"department":{"id":"privatescan","label":"Privatescan"},"type":{"id":"1","label":"Total Bodyscan"},"status":{"id":"scheduled","label":"Ingepland"},"is_closed":false,"started_at":"2026-11-02T10:00:00+01:00","closed_at":null,"access":{"relation":"self","scopes":["dossier","documents","messages","financial"]},"modules":[{"id":"timeline","endpoint":"/api/patient/me/sales/101/timeline"},{"id":"appointments","endpoint":"/api/patient/me/appointments?sale_id=101"},{"id":"documents","endpoint":"/api/patient/me/documents?sale_id=101"},{"id":"messages","endpoint":"/api/patient/me/conversations"},{"id":"forms","endpoint":"/api/patient/me/forms?sale_id=101"},{"id":"payments","endpoint":"/api/patient/me/sales/101"},{"id":"results","endpoint":null}],"actions":[{"id":"upload_document","method":"POST","endpoint":"/api/patient/me/documents","params":{"sale_id":101}},{"id":"start_conversation","method":"POST","endpoint":"/api/patient/me/conversations","params":{"sale_id":101}}],"source":{"system":"crm","type":"sale","id":"101"}}}
     * @response 200 scenario="Closed Herniapoli sale" {"data":{"sale":{"id":"102","label":"Operatie"},"department":{"id":"herniapoli","label":"Herniapoli"},"type":{"id":"4","label":"Operaties"},"status":{"id":"completed","label":"Afgerond"},"is_closed":true,"started_at":"2026-03-02T10:00:00+01:00","closed_at":"2026-06-15T16:00:00+02:00","access":{"relation":"self","scopes":["dossier","documents","messages","financial"]},"modules":[{"id":"timeline","endpoint":"/api/patient/me/sales/102/timeline"},{"id":"appointments","endpoint":"/api/patient/me/appointments?sale_id=102"},{"id":"documents","endpoint":"/api/patient/me/documents?sale_id=102"},{"id":"messages","endpoint":"/api/patient/me/conversations"},{"id":"forms","endpoint":"/api/patient/me/forms?sale_id=102"},{"id":"payments","endpoint":"/api/patient/me/sales/102"},{"id":"results","endpoint":null},{"id":"insurance","endpoint":null},{"id":"aftercare","endpoint":null}],"actions":[{"id":"upload_document","method":"POST","endpoint":"/api/patient/me/documents","params":{"sale_id":102}},{"id":"start_conversation","method":"POST","endpoint":"/api/patient/me/conversations","params":{"sale_id":102}}],"source":{"system":"crm","type":"sale","id":"102"}}}
     * @response 401 scenario="No, invalid or expired token (or an API key on patient/me)" {"error":"Invalid Keycloak token","message":"The provided Keycloak access token is invalid or expired"}
     * @response 403 scenario="Token of another patient on patient/{id}, or a clinic/CRM account" {"message":"Forbidden"}
     * @response 404 scenario="Unknown or non-numeric sale, or a sale of another patient" {"message":"Not Found"}
     */
    public function context(Request $request, string $saleId): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $mandate = AuthorizePatientMandate::mandate($request);
        $access = $this->patientSaleContextService->accessFor($person, $saleId, $mandate) ?? abort(404);
        $route = $request->route();

        return response()->json(['data' => $this->patientSaleContextService->context(
            $person,
            $access['sale'],
            $access['access'],
            match (true) {
                $mandate !== null                                               => 'api.patient.me.mandate-access.',
                str_starts_with((string) $route->getName(), 'api.patient.me.')  => 'api.patient.me.',
                default                                                         => 'api.patient.',
            },
            array_diff_key($route->originalParameters(), ['saleId' => true]),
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
    public function timeline(Request $request, string $saleId): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $sale = $this->patientSaleService->findForPerson($person, $saleId) ?? abort(404);

        $items = $this->patientSaleTimelineService->forSale($sale, $person);

        // A result names a document, so a delegate needs the documents scope for it.
        if (! AuthorizePatientMandate::access($request)->allows(PatientSaleAccess::SCOPE_DOCUMENTS)) {
            $items = array_values(array_filter($items, fn (array $item) => $item['kind'] !== PatientSaleTimelineService::KIND_RESULT));
        }

        return response()->json(['data' => $items]);
    }
}
