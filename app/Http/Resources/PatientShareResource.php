<?php

namespace App\Http\Resources;

use App\Models\PatientShare;
use App\Models\PatientShareDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A share as the patient who made it sees it (ticket PatientPortaal 26). Times in ISO 8601, Europe/Amsterdam.
 *
 * @mixin PatientShare
 */
class PatientShareResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status();
        $timezone = config('app.timezone');

        return [
            'id'                 => $this->id,
            'recipient'          => [
                'name'       => $this->recipient_name,
                'email'      => $this->recipient_email,
                'contact_id' => $this->address_book_contact_id,
            ],
            'purpose'            => $this->purpose,
            // Stored but not readable (wrong APP_KEY): shown as such, never as an empty purpose.
            'purpose_unreadable' => $this->purposeIsUnreadable(),
            'actions'            => $this->actions,
            'documents'          => $this->documents->map(fn (PatientShareDocument $document) => [
                'id'        => $document->activity_file_id,
                // The own document of the patient; null when the file no longer exists.
                'label'     => $document->file !== null ? (string) ($document->file->activity?->title ?: $document->file->name) : null,
                'sale_id'   => $document->sales_lead_id,
                'available' => (bool) $document->getAttribute('available'),
            ])->values()->all(),
            'granted_at'         => $this->created_at?->setTimezone($timezone)->toIso8601String(),
            'confirmed_at'       => $this->confirmed_at->setTimezone($timezone)->toIso8601String(),
            'valid_until'        => $this->valid_until->setTimezone($timezone)->toIso8601String(),
            'status'             => $status->value,
            'status_label'       => $status->label(),
            'revoked_at'         => $this->revoked_at?->setTimezone($timezone)->toIso8601String(),
        ];
    }
}
