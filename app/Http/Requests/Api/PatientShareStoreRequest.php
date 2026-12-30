<?php

namespace App\Http\Requests\Api;

use App\Http\Middleware\ResolvePatientPerson;
use App\Models\PatientShare;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new share (ticket PatientPortaal 26). The recipient is a name and address, or an own address book contact (ticket
 * 24), never both. Whether each document can be shared is checked in PatientShareService, per `document_ids.N`.
 */
class PatientShareStoreRequest extends FormRequest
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
            'document_ids'   => ['required', 'array', 'min:1', 'max:'.(int) config('patient_portal.shares.max_documents')],
            'document_ids.*' => ['integer', 'min:1', 'distinct'],
            'contact_id'     => [
                'nullable', 'integer', 'prohibits:name,email',
                // A closure, so the patient is read when validating, not when Scribe reads the rules.
                Rule::exists('patient_address_book_contacts', 'id')->where(fn ($query) => $query->where('person_id', ResolvePatientPerson::person($this)->id)),
            ],
            'name'           => ['required_without:contact_id', 'string', 'max:255'],
            'email'          => ['required_without:contact_id', 'string', 'email', 'max:255'],
            'purpose'        => ['required', 'string', 'max:500'],
            'actions'        => ['required', 'array', 'min:1', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_array($value) && ! in_array(PatientShare::ACTION_VIEW, $value, true)) {
                    $fail('Bekijken hoort altijd bij delen; downloaden is optioneel.');
                }
            }],
            'actions.*'      => ['string', 'distinct', Rule::in(PatientShare::ACTIONS)],
            // Range (today up to the maximum) is checked in PatientShareService against the moment of creating.
            'valid_until'    => ['nullable', 'date_format:Y-m-d'],
            'confirmed'      => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirmed.accepted' => 'Bevestig dat u deze documenten wilt delen.', 'confirmed.required' => 'Bevestig dat u deze documenten wilt delen.'];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'document_ids'   => ['description' => 'Ids of `GET documents` (max '.(int) config('patient_portal.shares.max_documents').') with `is_shareable` true: published reports of this patient. Anything else gives 422 on `document_ids.N`.', 'example' => [456, 457]],
            'document_ids.*' => ['description' => 'Document id.', 'example' => 456],
            'contact_id'     => ['description' => 'Address book contact to share with, instead of `name` and `email`; name and address are copied.', 'example' => null],
            'name'           => ['description' => 'Name of the recipient: any person (GP, specialist, partner, family member, ...).', 'example' => 'Fictieve Huisarts'],
            'email'          => ['description' => 'Address of the recipient. The invitation and every one-time code go only to this address. No portal account needed.', 'example' => 'huisarts@example.com'],
            'purpose'        => ['description' => 'Why the patient shares (stored encrypted; never in mails or logs).', 'example' => 'Bespreken bij de huisarts'],
            'actions'        => ['description' => 'What the recipient may do: `view` (always) and optionally `download`.', 'example' => ['view', 'download']],
            'actions.*'      => ['description' => 'view or download.', 'example' => 'view'],
            'valid_until'    => ['description' => 'Optional last day (Y-m-d) from today up to 7 days from now; the share ends at 23:59:59 Europe/Amsterdam that day. Without it: exactly 7×24 hours.', 'example' => null],
            'confirmed'      => ['description' => 'Explicit confirmation of the patient; recorded as `confirmed_at`. Without it 422.', 'example' => true],
        ];
    }
}
