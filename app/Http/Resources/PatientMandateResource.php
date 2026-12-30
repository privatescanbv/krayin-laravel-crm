<?php

namespace App\Http\Resources;

use App\Enums\PatientMandateStatus;
use App\Http\Middleware\ResolvePatientPerson;
use App\Models\PatientMandate;
use App\Support\PatientPortal\SaleLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A mandate as one of its two parties sees it: `name` is always the other party.
 *
 * @mixin PatientMandate
 */
class PatientMandateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $outgoing = $this->person_id === ResolvePatientPerson::person($request)->id;
        $status = $this->status();

        return [
            'id'                    => $this->id,
            'direction'             => $outgoing ? 'outgoing' : 'incoming',
            'name'                  => $outgoing ? $this->recipient_name : $this->person?->name,
            'email'                 => $outgoing ? $this->recipient_email : null,
            'contact_id'            => $outgoing ? $this->address_book_contact_id : null,
            'purpose'               => $this->purpose,
            // Without access the other party no longer sees which sale it was.
            'sale'                  => $outgoing || $status === PatientMandateStatus::Active ? SaleLink::of($this->salesLead) : null,
            'permissions'           => $this->permissions,
            'can_act'               => $this->can_act,
            'status'                => $status->value,
            'status_label'          => $status->label(),
            'invitation_expires_at' => $outgoing && $status === PatientMandateStatus::Pending ? $this->invitation_expires_at->toIso8601String() : null,
            'since'                 => $this->accepted_at?->toIso8601String(),
            // Null: until revoked.
            'valid_until'           => $this->valid_until?->setTimezone(config('app.timezone'))->toIso8601String(),
        ];
    }
}
