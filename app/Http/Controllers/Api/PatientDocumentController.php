<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientDocumentsIndexRequest;
use App\Http\Resources\PatientDocumentResource;
use App\Models\DocumentType;
use App\Models\Order;
use App\Repositories\ActivityRepository;
use App\Services\PatientPortal\PatientShareService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

class PatientDocumentController extends Controller
{
    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly PatientShareService $shares,
    ) {}

    /**
     * Get all documents for a patient (FILE activities published to their portal via pivot).
     *
     * A delegate (patient/me/mandates/{mandateId}/documents) sees documents of type "Financieel" (invoices, order
     * confirmations) only with both the documents and the financial right, also when asking for that type.
     *
     * Financial documents of a dossier (invoices and offers, ticket PatientPortaal 29): an offer is the order itself,
     * there are no separate invoice or offer routes. An invoice is a PDF on an order of the sale with document type
     * "Financieel", listed only once it is published to the patient.
     * 1. `GET document-types` and take the `id` of the type with `key` = `financial` (the label can be renamed, the key not).
     * 2. `GET documents?sale_id={saleId}&type={id}`: the financial documents on the sale and on all its orders. Order
     *    confirmations are in the same list, recognisable by their `title`/`file_name`. No document: `data` is empty.
     * 3. Download through `data[].download_url`.
     * Invoice number, amount and credit status are only in the PDF, never separate fields. Payment status and
     * outstanding amount of the dossier are in `GET sales/{saleId}` (`payment_status`, `outstanding_amount`).
     * Purchase invoices of clinics are never listed.
     *
     * @group Patient documents
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @queryParam page integer Page number. Example: 1
     * @queryParam per_page integer Items per page (max 100). Example: 15
     * @queryParam order_id integer Optional: limit documents to a single Order id. Example: 987
     * @queryParam type string Optional: one or more document_types ids, comma-separated. Example: 2,5
     * @queryParam sale_id integer Optional: only documents of this sale (directly on the sale or on one of its orders). Example: 101
     * @queryParam source string Optional: own = only documents the patient uploaded, also unpublished ones. Example: own
     *
     * @responseField data[].sale object|null Sale `{id, label}` the document belongs to, null when not linked to a sale.
     * @responseField data[].is_read boolean Whether the patient marked the document as read (POST documents/{documentId}/read).
     * @responseField data[].processing_status object|null For own uploads: `{id, label}`. Ids: received, in_review, accepted, rejected. Null for other documents.
     * @responseField data[].rejection_reason string|null For a rejected own upload: patient-facing reason.
     * @responseField data[].is_shareable boolean Whether the patient can share this document (POST shares): published, of an allowed type (now only reports). Always false for a delegate. The `download_url` itself is an internal link for who already has access; it creates no share or right.
     * @responseField data[].type object|null Document type `{id, key, label}`. `key` is fixed for system types (e.g. `financial`, `report`, `own_upload`) and null for other types; `label` can be renamed.
     *
     * @response 200 scenario="Success" {"data":[{"id":456,"patient_id":123,"sale":{"id":"101","label":"Total Bodyscan Royal+"},"is_read":false,"type":{"id":2,"key":"report","label":"Verslagen"},"group":"Order MRI knie","title":"MRI uitslag knie","file_name":"mri-knie-uitslag.pdf","mime_type":"application/pdf","size":245678,"download_url":"https://api.example.com/api/patient/3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d/documents/456/download","created_at":"2025-01-20T10:15:30Z"}],"meta":{"current_page":1,"per_page":15,"total":42}}
     * @response 200 scenario="Financial documents of a dossier (documents?sale_id=101&type=3)" {"data":[{"id":512,"patient_id":123,"sale":{"id":"101","label":"Total Bodyscan Royal+"},"is_read":false,"processing_status":null,"rejection_reason":null,"type":{"id":3,"key":"financial","label":"Financieel"},"group":"Order Total Bodyscan Royal+","title":"Factuur","description":"","file_name":"factuur-fictief.pdf","mime_type":"application/pdf","size":48211,"download_url":"https://api.example.com/api/patient/3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d/documents/512/download","created_at":"2026-12-29T09:00:00.000000Z"},{"id":498,"patient_id":123,"sale":{"id":"101","label":"Total Bodyscan Royal+"},"is_read":true,"processing_status":null,"rejection_reason":null,"type":{"id":3,"key":"financial","label":"Financieel"},"group":"Order Total Bodyscan Royal+","title":"Orderbevestiging","description":"","file_name":"orderbevestiging-fictief.pdf","mime_type":"application/pdf","size":39022,"download_url":"https://api.example.com/api/patient/3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d/documents/498/download","created_at":"2026-12-01T10:00:00.000000Z"}],"meta":{"current_page":1,"per_page":15,"total":2}}
     * @response 200 scenario="Success (empty)" {"data":[],"meta":{"current_page":1,"per_page":15,"total":0}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientDocumentsIndexRequest $request): AnonymousResourceCollection
    {
        $person = ResolvePatientPerson::person($request);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $orderIdFilter = isset($validated['order_id']) ? (int) $validated['order_id'] : null;
        $saleIdFilter = isset($validated['sale_id']) ? (int) $validated['sale_id'] : null;

        $documentTypeIds = null;
        if (isset($validated['type']) && $validated['type'] !== '') {
            $documentTypeIds = array_values(array_filter(
                array_map('intval', explode(',', (string) $validated['type']))
            ));
        }

        $paginator = $this->activityRepository
            ->paginateDocumentFilesForPerson($person, $perPage, $documentTypeIds, $orderIdFilter, $saleIdFilter, ($validated['source'] ?? null) === 'own',
                AuthorizePatientMandate::access($request)->allowsFinancialDocuments())
            ->appends($request->query());

        // Build order title map lazily from the current page results.
        $orderIdsOnPage = $paginator->getCollection()
            ->map(fn (ActivityFile $file) => $file->activity?->order_id)
            ->filter()
            ->unique()
            ->all();

        $orderTitlesById = empty($orderIdsOnPage) ? [] : Order::query()
            ->whereIn('id', $orderIdsOnPage)
            ->pluck('title', 'id')
            ->map(fn ($title) => (string) $title)
            ->all();

        // Only the patient shares (ticket PatientPortaal 26); for a delegate nothing is shareable.
        $shareableIds = AuthorizePatientMandate::mandate($request) === null
            ? $this->shares->shareableIds($person, $paginator->getCollection()->map(fn (ActivityFile $file) => (int) $file->id)->all())
            : [];

        $items = $paginator->getCollection()->map(function (ActivityFile $file) use ($person, $orderTitlesById, $shareableIds) {
            $orderId = (int) ($file->activity?->order_id ?? 0);
            $orderTitle = $orderTitlesById[$orderId] ?? null;
            $group = $orderTitle ? trim('Order '.$orderTitle) : null;

            return [
                'file'         => $file,
                'description'  => $file->activity?->comment ?: '',
                'patient_id'   => (int) $person->id,
                'group'        => $group !== '' ? $group : null,
                'is_shareable' => in_array((int) $file->id, $shareableIds, true),
            ];
        });

        $mappedPaginator = new LengthAwarePaginator(
            $items,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return PatientDocumentResource::collection($mappedPaginator);
    }

    /**
     * List document types a patient can filter their documents by.
     *
     * Only types shown in the patient portal. Use `key` to find a system type, e.g. `financial` for invoices and order
     * confirmations; `label` can be renamed. Other types have `key` null.
     *
     * @group Patient documents
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].key string|null Fixed key of a system type (financial, report, own_upload, prescription), null otherwise.
     *
     * @response 200 scenario="Success" {"data":[{"id":2,"key":"report","label":"Verslagen"},{"id":3,"key":"financial","label":"Financieel"},{"id":4,"key":null,"label":"Beelden"}]}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function types(Request $request): JsonResponse
    {
        $types = DocumentType::query()
            ->where('show_in_patient_portal', true)
            ->ordered()
            ->get()
            ->map(fn (DocumentType $type) => ['id' => $type->id, 'key' => $type->key, 'label' => $type->name])
            ->values();

        return response()->json(['data' => $types]);
    }

    /**
     * Mark a document as read by the patient. Idempotent: the first moment stays recorded.
     * A download does not mark a document as read.
     *
     * @group Patient documents
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam documentId integer required The activity_files id. Example: 456
     *
     * @response 204 scenario="Marked as read"
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Unknown document, or not published to this patient" {"message":"Not Found"}
     */
    public function markAsRead(Request $request, int $documentId): Response
    {
        $person = ResolvePatientPerson::person($request);

        $activity = $this->publishedDocumentActivityOrFail($documentId, $person);

        $activity->portalPersons()
            ->wherePivotNull('seen_at')
            ->updateExistingPivot($person->id, ['seen_at' => now()]);

        return response()->noContent();
    }

    /**
     * Download a patient document (activity file).
     *
     * @group Patient documents
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam documentId integer required The activity_files id. Example: 456
     *
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account), or a delegate without both the documents and the financial right asking for a document of type Financieel" {"message":"Forbidden"}
     * @response 404 scenario="Not found, not published to this patient, of a type not shown in the portal, a purchase invoice, or for a delegate a document of another sale" {"message":"Not Found"}
     */
    public function download(Request $request, int $documentId): StreamedResponse
    {
        $person = ResolvePatientPerson::person($request);

        $file = ActivityFile::query()->findOrFail($documentId);

        $activity = $this->publishedDocumentActivityOrFail($documentId, $person);
        $mandate = AuthorizePatientMandate::mandate($request);

        if ($mandate !== null) {
            abort_unless($this->isListedForSale($activity, $mandate->sales_lead_id), 404);
            abort_if(! $mandate->access()->allowsFinancialDocuments() && $this->isFinancial($activity), 403);
        }

        $disk = $file->resolveDisk();

        if ($disk === null) {
            logger()->warning('Patient document download failed: file missing on all disks', [
                'activity_file_id' => $file->id,
                'path'             => $file->path,
            ]);
            abort(404);
        }

        $downloadName = basename($file->path);

        return Storage::disk($disk)->download($file->path, $downloadName);
    }

    /**
     * The file activity behind an activity_files id, only when it is published to this patient; 404 otherwise.
     */
    private function publishedDocumentActivityOrFail(int $documentId, Person $person): Activity
    {
        $activityId = ActivityFile::query()->whereKey($documentId)->value('activity_id') ?? abort(404);

        return Activity::query()
            ->whereKey($activityId)
            ->ofType(ActivityType::FILE)
            ->publishedToPortalForPerson($person)
            ->visibleOrOwnUploadInPatientPortal()
            ->firstOrFail();
    }

    /**
     * A delegate only downloads from the sale of the mandate: published in the portal or an own upload, on the sale or
     * one of its orders (ticket PatientPortaal 23). Another sale gives 404, whatever the type.
     */
    private function isListedForSale(Activity $activity, int $saleId): bool
    {
        return Activity::query()
            ->whereKey($activity->id)
            ->visibleOrOwnUploadInPatientPortal()
            ->where(fn (Builder $query) => $query
                ->where('sales_lead_id', $saleId)
                ->orWhereIn('order_id', Order::query()->where('sales_lead_id', $saleId)->select('id')))
            ->exists();
    }

    /**
     * Of type "Financieel" (invoice, order confirmation): a delegate needs documents and the financial right; without
     * that right a direct download is refused with 403, recorded as denied (ticket PatientPortaal 29).
     */
    private function isFinancial(Activity $activity): bool
    {
        return $activity->documentType?->key === DocumentType::KEY_FINANCIAL;
    }
}
