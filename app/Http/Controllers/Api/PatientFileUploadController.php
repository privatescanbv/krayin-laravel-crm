<?php

namespace App\Http\Controllers\Api;

use App\Enums\DocumentProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientFileUploadRequest;
use App\Services\PatientPortal\PatientMandateService;
use App\Services\PatientPortal\PatientOwnUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientFileUploadController extends Controller
{
    public function __construct(
        private readonly PatientOwnUploadService $ownUploadService,
        private readonly PatientMandateService $mandateService,
    ) {}

    /**
     * Upload a file and attach it as a FILE activity for the patient.
     * The upload gets document type "own upload" and processing status `received`.
     *
     * @group Patient documents
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 201 scenario="Created" {"message":"File uploaded successfully","id":42,"processing_status":{"id":"received","label":"Ontvangen"}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 422 scenario="Validation error, a sale of another patient, or a request_id that is not an open document request of this patient" {"message":"The name field is required.","errors":{}}
     */
    public function store(PatientFileUploadRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $validated = $request->validated();

        $saleId = isset($validated['sale_id']) ? (int) $validated['sale_id'] : null;
        $requestId = isset($validated['request_id']) ? (int) $validated['request_id'] : null;

        $mandate = AuthorizePatientMandate::mandate($request);

        // Check and store together: a request closed in between is not answered by this upload.
        $activity = DB::transaction(function () use ($request, $validated, $person, $saleId, $requestId, $mandate) {
            $this->ownUploadService->assertSaleOfPatient($saleId, $person);
            $this->ownUploadService->assertOpenRequestOfPatient($requestId, $person, $mandate?->sales_lead_id);

            $activity = $this->ownUploadService->store(
                $person,
                $validated['name'],
                $validated['description'] ?? null,
                [['name' => $validated['name'], 'file' => $request->file('file')]],
                $saleId,
                $requestId,
            );

            if ($mandate !== null) {
                $this->mandateService->logDelegateAction($mandate, "document {$activity->id} geüpload namens de patiënt", PatientMandateService::OBJECT_DOCUMENT, $activity->id);
            }

            return $activity;
        });

        return response()->json([
            'message'           => 'File uploaded successfully',
            'id'                => $activity->id,
            'processing_status' => DocumentProcessingStatus::RECEIVED->toLink(),
        ], 201);
    }
}
