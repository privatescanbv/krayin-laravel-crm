<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDocumentRequestRequest;
use App\Models\DocumentType;
use App\Models\SalesLead;
use App\Services\PatientPortal\PatientDocumentRequestService;
use Illuminate\Http\JsonResponse;
use Webkul\Contact\Models\Person;

/**
 * "Document opvragen" on a sale (ticket PatientPortaal 15): a task published to one person of the sale; the patient
 * sees it under GET actions until they upload the document or staff close the task.
 */
class SalesLeadDocumentRequestController extends Controller
{
    public function store(StoreDocumentRequestRequest $request, PatientDocumentRequestService $documentRequests, int $id): JsonResponse
    {
        $sale = SalesLead::query()->findOrFail($id);
        $validated = $request->validated();

        $task = $documentRequests->request(
            $sale,
            Person::query()->findOrFail((int) $validated['person_id']),
            DocumentType::query()->findOrFail((int) $validated['document_type_id']),
            $validated['due_date'],
            auth()->guard('user')->id(),
        );

        return response()->json([
            'message' => 'Document opgevraagd.',
            'data'    => ['id' => $task->id],
        ], 201);
    }
}
