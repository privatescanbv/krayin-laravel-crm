<?php

namespace App\Http\Requests\Api;

use App\Http\Middleware\ResolvePatientPerson;
use App\Services\PatientPortal\PatientSaleAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Invitation for a mandate (ticket PatientPortaal 23). The recipient is a name and address, or an own address book
 * contact (ticket 24), never both. Ownership of `sale_id` is checked in PatientMandateService.
 */
class PatientMandateInviteRequest extends FormRequest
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
            'sale_id'       => ['required', 'integer', 'min:1'],
            'contact_id'    => [
                'nullable', 'integer', 'prohibits:name,email',
                // A closure, so the patient is read when validating, not when Scribe reads the rules.
                Rule::exists('patient_address_book_contacts', 'id')->where(fn ($query) => $query->where('person_id', ResolvePatientPerson::person($this)->id)),
            ],
            'name'          => ['required_without:contact_id', 'string', 'max:255'],
            'email'         => ['required_without:contact_id', 'string', 'email', 'max:255'],
            'purpose'       => ['required', 'string', 'max:500'],
            'permissions'   => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', 'distinct', Rule::in(PatientSaleAccess::SCOPES)],
            'can_act'       => ['sometimes', 'boolean'],
            'valid_until'   => [
                'nullable', 'date_format:Y-m-d', 'after:today',
                'before_or_equal:'.now()->addMonths((int) config('patient_portal.mandates.max_months'))->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'sale_id'       => ['description' => 'The one sale the recipient gets access to. Must be a sale of this patient.', 'example' => 101],
            'contact_id'    => ['description' => 'Address book contact to invite, instead of `name` and `email`.', 'example' => null],
            'name'          => ['description' => 'Name of the recipient.', 'example' => 'Fictieve Gemachtigde'],
            'email'         => ['description' => 'Address of the recipient; the same as the address of their portal account.', 'example' => 'gemachtigde@example.com'],
            'purpose'       => ['description' => 'Why the patient gives access.', 'example' => 'Meekijken met mijn onderzoek'],
            'permissions'   => ['description' => 'What the recipient can see: `dossier` (always useful: dates, status, forms, payment status), `documents`, `messages`.', 'example' => ['dossier', 'documents']],
            'permissions.*' => ['description' => 'dossier, documents or messages.', 'example' => 'dossier'],
            'can_act'       => ['description' => 'True: also upload documents and send messages, within the permissions. Default false (read only).', 'example' => false],
            'valid_until'   => ['description' => 'Last day of the mandate (Y-m-d), at most and by default 12 months ahead.', 'example' => null],
        ];
    }
}
