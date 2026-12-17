<?php

namespace App\Http\Resources;

use App\Support\PatientPortal\SaleLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Webkul\Activity\Models\Activity;

/**
 * A patient portal conversation: a PATIENT_MESSAGE activity. Expects `last_message_at` and
 * `unread_count` (messages from the team the patient has not read) as selected/counted attributes.
 *
 * @mixin Activity
 */
class PatientConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'subject'         => $this->title,
            'category'        => $this->patientMessageCategory
                ? ['id' => $this->patientMessageCategory->id, 'label' => $this->patientMessageCategory->name]
                : null,
            'sale'            => SaleLink::of($this->salesLead),
            'status'          => $this->is_done ? 'closed' : 'open',
            'last_message_at' => $this->resource->getAttribute('last_message_at'),
            'unread_count'    => (int) $this->resource->getAttribute('unread_count'),
            'created_at'      => $this->created_at,
        ];
    }
}
