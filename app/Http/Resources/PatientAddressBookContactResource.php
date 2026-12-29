<?php

namespace App\Http\Resources;

use App\Models\PatientAddressBookContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PatientAddressBookContact
 */
class PatientAddressBookContactResource extends JsonResource
{
    /**
     * `mandates`: open invitations and active mandates made with this contact. They keep the name and address of the
     * moment of the invitation, also when the contact changes.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'name'     => $this->name,
            'email'    => $this->email,
            'mandates' => PatientMandateResource::collection($this->openMandates),
        ];
    }
}
