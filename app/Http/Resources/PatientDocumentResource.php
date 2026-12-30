<?php

namespace App\Http\Resources;

use App\Enums\DocumentProcessingStatus;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Support\PatientPortal\SaleLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Webkul\Activity\Models\File as ActivityFile;

/**
 * @property ActivityFile|mixed $resource
 */
class PatientDocumentResource extends JsonResource
{
    /**
     * For the patient always the {id} route (also on patient/me/*), so both routes give the same response; it accepts
     * the bearer and the API key. For a delegate the route within the mandate, without the account id of the patient.
     */
    public static function downloadUrl(Request $request, int $documentId): string
    {
        $mandate = AuthorizePatientMandate::mandate($request);

        return $mandate !== null
            ? route('api.patient.me.mandate-access.documents.download', ['mandateId' => $mandate->id, 'documentId' => $documentId])
            : route('api.patient.documents.download', ['id' => (string) ResolvePatientPerson::person($request)->keycloak_user_id, 'documentId' => $documentId]);
    }

    /**
     * Transform the resource into an array.
     *
     * The resource is expected to be an array like:
     * - file: \Webkul\Activity\Models\File
     * - patient_id: int
     * - group: string|null
     */
    public function toArray(Request $request): array
    {
        /** @var array{file: ActivityFile, patient_id: int, group?: string|null} $payload */
        $payload = is_array($this->resource) ? $this->resource : [];

        /** @var ActivityFile $file */
        $file = $payload['file'];
        $description = $payload['description'];
        $patientId = (int) ($payload['patient_id'] ?? 0);
        $group = isset($payload['group']) ? (string) $payload['group'] : null;

        $activity = $file->activity;

        $mimeType = 'application/octet-stream';
        $size = 0;

        $disk = $file->resolveDisk();

        if ($disk === null) {
            logger()->warning('PatientDocumentResource: file missing on all disks', [
                'activity_file_id' => $file->id,
                'path'             => $file->path,
            ]);
        } else {
            try {
                $mimeType = Storage::disk($disk)->mimeType($file->path) ?: $mimeType;
            } catch (Throwable $e) {
                logger()->warning('PatientDocumentResource: could not retrieve mime type', [
                    'activity_file_id' => $file->id,
                    'path'             => $file->path,
                    'error'            => $e->getMessage(),
                ]);
            }

            try {
                $size = Storage::disk($disk)->size($file->path) ?? 0;
            } catch (Throwable $e) {
                logger()->warning('PatientDocumentResource: could not retrieve file size', [
                    'activity_file_id' => $file->id,
                    'path'             => $file->path,
                    'error'            => $e->getMessage(),
                ]);
            }
        }

        $documentType = $activity?->documentType;

        $title = (string) ($activity?->title ?: $file->name);

        // Sale: directly on the activity, otherwise via its order. Relations are eager loaded by the repository.
        $salesLead = $activity?->salesLead ?? $activity?->order?->salesLead;
        // portalPersons is eager loaded for this patient only.
        $seenAt = $activity?->portalPersons->first()?->pivot?->seen_at;

        return [
            'id'                => (int) $file->id,
            'patient_id'        => $patientId,
            'sale'              => SaleLink::of($salesLead),
            'is_read'           => $seenAt !== null,
            'processing_status' => DocumentProcessingStatus::tryFrom((string) ($activity?->additional['processing_status'] ?? ''))?->toLink(),
            'rejection_reason'  => $activity?->additional['rejection_reason'] ?? null,
            'type'              => $documentType ? ['id' => $documentType->id, 'key' => $documentType->key, 'label' => $documentType->name] : null,
            'group'             => $group,
            'title'             => $title,
            'description'       => $description,
            'file_name'         => (string) $file->name,
            'mime_type'         => (string) $mimeType,
            'size'              => $size,
            'download_url'      => self::downloadUrl($request, (int) $file->id),
            'is_shareable'      => (bool) ($payload['is_shareable'] ?? false),
            'created_at'        => $file->created_at?->toISOString(),
        ];
    }
}
