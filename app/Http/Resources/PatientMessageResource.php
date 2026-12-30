<?php

namespace App\Http\Resources;

use App\Enums\PatientMessageSenderType;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Models\DocumentType;
use App\Models\PatientMessage;
use App\Services\PatientPortal\PatientSaleAccess;
use App\Support\PatientPortal\SaleLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PatientMessage
 */
class PatientMessageResource extends JsonResource
{
    /**
     * Attachments of a message; download via GET documents/{id}/download. A delegate sees them only with the documents
     * scope, and attachments of type "Financieel" only with the financial right as well (ticket PatientPortaal 23). A
     * purchase invoice is never an attachment for the patient (ticket PatientPortaal 29).
     *
     * @return list<array{id: int, file_name: string, download_url: string}>
     */
    public static function attachmentsOf(PatientMessage $message): array
    {
        $access = AuthorizePatientMandate::access(request());

        if (! $access->allows(PatientSaleAccess::SCOPE_DOCUMENTS)
            || $message->attachmentActivity?->purchaseInvoice !== null
            || (! $access->allowsFinancialDocuments() && $message->attachmentActivity?->documentType?->key === DocumentType::KEY_FINANCIAL)) {
            return [];
        }

        return ($message->attachmentActivity?->files ?? collect())
            ->map(fn ($file) => [
                'id'           => $file->id,
                'file_name'    => (string) $file->name,
                'download_url' => PatientDocumentResource::downloadUrl(request(), (int) $file->id),
            ])
            ->values()
            ->all();
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->sender_type == PatientMessageSenderType::STAFF) {
            $sendName = $this->sender ? $this->sender->name : 'Onbekend';
        } elseif ($this->sender_type == PatientMessageSenderType::SYSTEM) {
            $sendName = 'Systeem';
        } else {
            $sendName = $this->patientSenderName();
        }

        return [
            'id'              => $this->id,
            'person_id'       => $this->person_id,
            'sender_type'     => $this->sender_type,
            'sender_id'       => $this->sender_id,
            'body'            => $this->body,
            'is_read'         => $this->is_read,
            'conversation_id' => $this->activity_id,
            'category'        => $this->categoryLink(),
            'attachments'     => self::attachmentsOf($this->resource),
            'sale'            => SaleLink::of($this->salesLead),
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
            // The full CRM user; not for a delegate, who only needs the name.
            'sender'          => $this->when(AuthorizePatientMandate::mandate($request) === null, fn () => $this->whenLoaded('sender')),
            'sender_name'     => $sendName,
        ];
    }

    /**
     * @return array{id: int, label: string}|null
     */
    private function categoryLink(): ?array
    {
        $category = $this->activity?->patientMessageCategory;

        return $category ? ['id' => $category->id, 'label' => $category->name] : null;
    }
}
