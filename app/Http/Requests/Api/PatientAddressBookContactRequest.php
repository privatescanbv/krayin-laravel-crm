<?php

namespace App\Http\Requests\Api;

use App\Http\Middleware\ResolvePatientPerson;
use App\Support\EmailNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or change an own address book contact (ticket PatientPortaal 24). The duplicate check only looks in the own
 * address book, so the answer never tells whether an address is known elsewhere.
 */
class PatientAddressBookContactRequest extends FormRequest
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
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name'  => [$presence, 'required', 'string', 'max:255'],
            'email' => [
                $presence, 'required', 'string', 'email', 'max:255',
                Rule::unique('patient_address_book_contacts', 'email')
                    // A closure, so the patient is read when validating, not when Scribe reads the rules.
                    ->where(fn ($query) => $query->where('person_id', ResolvePatientPerson::person($this)->id))
                    ->ignore($this->route('contactId')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.unique' => 'Dit e-mailadres staat al in uw adresboek.'];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'name'  => ['description' => 'Name of the contact.', 'example' => 'Fictieve Gemachtigde'],
            'email' => ['description' => 'Address of the contact, unique within the address book.', 'example' => 'gemachtigde@example.com'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => EmailNormalizer::normalize($this->input('email'))]);
        }
    }
}
