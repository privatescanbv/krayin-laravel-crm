<?php

namespace App\Http\Requests\Api;

use App\Http\Middleware\ResolvePatientPerson;
use App\Services\PatientPortal\PatientSaleAccess;
use Closure;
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
            'permissions'   => ['required', 'array', 'min:1', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_array($value) && in_array(PatientSaleAccess::SCOPE_FINANCIAL, $value, true) && ! in_array(PatientSaleAccess::SCOPE_DOSSIER, $value, true)) {
                    $fail('Financiële gegevens kunnen alleen samen met het dossier worden gedeeld.');
                }
            }],
            'permissions.*' => ['string', 'distinct', Rule::in(PatientSaleAccess::SCOPES)],
            'can_act'       => ['sometimes', 'boolean'],
            // Optional and without a maximum (decision of 29-12): no end means until revoked. "today" in app.timezone.
            'valid_until'   => ['nullable', 'date_format:Y-m-d', 'after:today'],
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
            'email'         => ['description' => 'Address of the recipient. With a portal account: the address of that account. Without one the CRM creates an account for it and mails the activation link with the invitation; the answer is the same in both cases.', 'example' => 'gemachtigde@example.com'],
            'purpose'       => ['description' => 'Why the patient gives access.', 'example' => 'Meekijken met mijn onderzoek'],
            'permissions'   => ['description' => 'What the recipient can see: `dossier` (dates, status, appointments, forms), `documents`, `messages`, and `financial` (payment status and outstanding amount, and with `documents` also documents of type "Financieel"; only together with `dossier`, off unless given, read only).', 'example' => ['dossier', 'documents']],
            'permissions.*' => ['description' => 'dossier, documents, messages or financial.', 'example' => 'dossier'],
            'can_act'       => ['description' => 'True: also upload documents and send messages, within the permissions. Default false (read only).', 'example' => false],
            'valid_until'   => ['description' => 'Optional last day of the mandate (Y-m-d, after today, no maximum); it ends at the end of that day in Europe/Amsterdam. Leave out for a mandate until it is revoked.', 'example' => null],
        ];
    }
}
