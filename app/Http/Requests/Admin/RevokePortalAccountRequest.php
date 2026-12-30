<?php

namespace App\Http\Requests\Admin;

use App\Enums\PortalRevocationReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Revoke the patient portal account of a person. The reason is required: the logbook line with that reason is what
 * keeps a later mandate invitation from giving this person an account again. Access is checked by the ACL (Bouncer).
 */
class RevokePortalAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'revocation_reason'  => ['required', Rule::enum(PortalRevocationReason::class)],
            'revocation_comment' => ['nullable', 'string'],
            'deactivate_person'  => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'revocation_reason.required' => 'Kies een reden van intrekking.',
            'revocation_reason.enum'     => 'Kies een geldige reden van intrekking.',
        ];
    }

    public function reason(): PortalRevocationReason
    {
        return $this->enum('revocation_reason', PortalRevocationReason::class);
    }
}
