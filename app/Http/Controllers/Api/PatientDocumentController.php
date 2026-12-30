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
    ) {}

    /**
     * Get all documents for a patient (FILE activities published to their portal via pivot).
     *
     * A delegate (patient/me/mandates/{mandateId}/documents) sees documents of type "Financieel" (invoices, order
     * confirmations) only with both the documents and the financial right, also when asking for that type.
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
     *
     * @response 200 scenario="Success" {"data":[{"id":456,"patient_id":123,"sale":{"id":"101","label":"Total Bodyscan Royal+"},"is_read":false,"type":{"id":2,"label":"Verslagen"},"group":"Order MRI knie","title":"MRI uitslag knie","file_name":"mri-knie-uitslag.pdf","mime_type":"application/pdf","size":245678,"download_url":"https://api.example.com/api/patient/3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d/documents/456/download","created_at":"2025-01-20T10:15:30Z"}],"meta":{"current_page":1,"per_page":15,"total":42}}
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

        $items = $paginator->getCollection()->map(function (ActivityFile $file) use ($person, $orderTitlesById) {
            $orderId = (int) ($file->activity?->order_id ?? 0);
            $orderTitle = $orderTitlesById[$orderId] ?? null;
            $group = $orderTitle ? trim('Order '.$orderTitle) : null;

            return [
                'file'        => $file,
                'description' => $file->activity?->comment ?: '',
                'patient_id'  => (int) $person->id,
                'group'       => $group !== '' ? $group : null,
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
     * @group Patient documents
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 200 scenario="Success" {"data":[{"id":2,"label":"Verslagen"},{"id":4,"label":"Beelden"}]}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function types(Request $request): JsonResponse
    {
        $types = DocumentType::query()
            ->where('show_in_patient_portal', true)
            ->ordered()
            ->get()
            ->map(fn (DocumentType $type) => ['id' => $type->id, 'label' => $type->name])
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
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Not found, or for a delegate a document of type Financieel without the financial right" {"message":"Not Found"}
     */
    public function download(Request $request, int $documentId): StreamedResponse
    {
        $person = ResolvePatientPerson::person($request);

        $file = ActivityFile::query()->findOrFail($documentId);

        $activity = $this->publishedDocumentActivityOrFail($documentId, $person);
        $mandate = AuthorizePatientMandate::mandate($request);
        abort_if($mandate !== null && ! $this->isListedForSale($activity, $mandate->sales_lead_id, $mandate->access()->allowsFinancialDocuments()), 404);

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
            ->firstOrFail();
    }

    /**
     * A delegate only downloads what the document list of the sale shows: published in the portal or an own upload, on
     * the sale or one of its orders, and of type "Financieel" only with the financial right (ticket PatientPortaal 23).
     */
    private function isListedForSale(Activity $activity, int $saleId, bool $withFinancial): bool
    {
        return Activity::query()
            ->whereKey($activity->id)
            ->when(! $withFinancial, fn (Builder $query) => $query->withoutFinancialDocuments())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $visible) => $visible->visibleInPatientPortal())
                ->orWhereHas('documentType', fn (Builder $type) => $type->where('key', DocumentType::KEY_OWN_UPLOAD)))
            ->where(fn (Builder $query) => $query
                ->where('sales_lead_id', $saleId)
                ->orWhereIn('order_id', Order::query()->where('sales_lead_id', $saleId)->select('id')))
            ->exists();
    }
}
