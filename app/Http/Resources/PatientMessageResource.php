<?php

namespace App\Http\Resources;

use App\Enums\PatientMessageSenderType;
use App\Models\PatientMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PatientMessage
 */
class PatientMessageResource extends JsonResource
{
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
            $sendName = $this->person->name;
        }

        return [
            'id'          => $this->id,
            'person_id'   => $this->person_id,
            'sender_type' => $this->sender_type,
            'sender_id'   => $this->sender_id,
            'body'        => $this->body,
            'is_read'     => $this->is_read,
            'category'    => $this->categoryLink(),
            'sale'        => $this->salesLead ? ['id' => (string) $this->salesLead->id, 'label' => (string) $this->salesLead->name] : null,
            'created_at'  => $this->created_at,
            'updated_at'  => $this->updated_at,
            'sender'      => $this->whenLoaded('sender'),
            'sender_name' => $sendName,
        ];
    }

    /**
     * @return array{id: string, label: string}|null
     */
    private function categoryLink(): ?array
    {
        $label = $this->category ? config("patient_portal.message_categories.{$this->category}.label") : null;

        return $label ? ['id' => $this->category, 'label' => $label] : null;
    }
}
