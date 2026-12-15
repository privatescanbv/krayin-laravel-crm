<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Enums\DocumentProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientFileUploadRequest;
use App\Models\DocumentType;
use App\Models\SalesLead;
use App\Services\Keycloak\KeycloakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Repositories\ActivityRepository;

class PatientFileUploadController extends Controller
{
    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly ActivityRepository $activityRepository,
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
     * @response 422 scenario="Validation error, or a sale of another patient" {"message":"The name field is required.","errors":{}}
     */
    public function store(PatientFileUploadRequest $request, string $keycloakUserId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);
        $validated = $request->validated();

        if (isset($validated['sale_id']) && ! SalesLead::query()->whereKey($validated['sale_id'])->whereHas('persons', fn ($q) => $q->whereKey($person->id))->exists()) {
            throw ValidationException::withMessages(['sale_id' => __('validation.exists', ['attribute' => 'sale id'])]);
        }

        $activity = $this->activityRepository->create([
            'title'              => $request->input('name'),
            'comment'            => $request->input('description'),
            'name'               => $request->input('name'),
            'type'               => ActivityType::FILE->value,
            'is_done'            => false,
            'file'               => $request->file('file'),
            'document_type_id'   => DocumentType::idForKey(DocumentType::KEY_OWN_UPLOAD),
            'sales_lead_id'      => $validated['sale_id'] ?? null,
            'additional'         => array_filter([
                'processing_status' => DocumentProcessingStatus::RECEIVED->value,
                'request_id'        => $validated['request_id'] ?? null,
            ]),
        ]);

        $activity->update(['person_id' => $person->id]);
        $activity->portalPersons()->attach($person->id);

        return response()->json([
            'message'           => 'File uploaded successfully',
            'id'                => $activity->id,
            'processing_status' => DocumentProcessingStatus::RECEIVED->toLink(),
        ], 201);
    }
}
