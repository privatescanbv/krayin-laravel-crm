<?php

namespace App\Http\Resources;

use App\Models\PatientEmailChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A request to change the login address (ticket PatientPortaal 30). Times in UTC. Never the token or the old address.
 *
 * @mixin PatientEmailChangeRequest
 */
class PatientEmailChangeRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status();

        return [
            'id'           => $this->id,
            'new_email'    => $this->new_email,
            'status'       => $status->value,
            'status_label' => $status->label(),
            'expires_at'   => $this->expires_at->toIso8601ZuluString(),
            'created_at'   => $this->created_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
        ];
    }
}
