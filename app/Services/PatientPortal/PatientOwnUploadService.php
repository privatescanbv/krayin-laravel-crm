<?php

namespace App\Services\PatientPortal;

use App\Enums\ActivityType;
use App\Enums\DocumentProcessingStatus;
use App\Models\DocumentType;
use App\Models\SalesLead;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

/**
 * Files a patient sends from the portal (upload or message attachment): one FILE activity with type "own upload",
 * processing status `received`, published to the patient so the existing documents download route serves it.
 */
class PatientOwnUploadService
{
    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly PatientDocumentRequestService $documentRequests,
    ) {}

    /**
     * @throws ValidationException when the sale is not one of this patient
     */
    public function assertSaleOfPatient(?int $saleId, Person $person): void
    {
        if ($saleId !== null && ! SalesLead::query()->whereKey($saleId)->whereHas('persons', fn ($q) => $q->whereKey($person->id))->exists()) {
            throw ValidationException::withMessages(['sale_id' => __('validation.exists', ['attribute' => 'sale id'])]);
        }
    }

    /**
     * A request id must be an open document request published to this patient, so an upload is never linked to a
     * request of someone else, a closed request or an unrelated id. With $saleId (a delegate) the request must also be on that sale.
     *
     * @throws ValidationException
     */
    public function assertOpenRequestOfPatient(?int $requestId, Person $person, ?int $saleId = null): void
    {
        if ($requestId !== null && ! $this->documentRequests->isOpenForPerson($requestId, $person, $saleId)) {
            throw ValidationException::withMessages(['request_id' => __('validation.exists', ['attribute' => 'request id'])]);
        }
    }

    /**
     * @param  list<array{name: string, file: UploadedFile}>  $files
     */
    public function store(Person $person, string $title, ?string $comment, array $files, ?int $saleId = null, ?int $requestId = null): Activity
    {
        $activity = $this->activityRepository->create([
            'title'            => $title,
            'comment'          => $comment,
            'type'             => ActivityType::FILE->value,
            'is_done'          => false,
            'document_type_id' => DocumentType::idForKey(DocumentType::KEY_OWN_UPLOAD),
            'sales_lead_id'    => $saleId,
            'additional'       => array_filter([
                'processing_status' => DocumentProcessingStatus::RECEIVED->value,
                'request_id'        => $requestId,
            ]),
        ]);

        foreach ($files as $file) {
            $activity->files()->create([
                'name' => $file['name'],
                'path' => $file['file']->store('activities/'.$activity->id),
            ]);
        }

        $activity->update(['person_id' => $person->id]);
        $activity->portalPersons()->attach($person->id);

        return $activity;
    }
}
