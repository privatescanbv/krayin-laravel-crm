<?php

namespace App\Services;

use App\Rules\ActiveHealthInsurer;
use App\Validators\ContactArrayValidator;
use Webkul\Contact\Models\Person;
use Webkul\Core\Contracts\Validations\PhoneValidator;

class PersonValidationService
{
    /**
     * Get the validation rules for Person creation and updates
     */
    public static function getValidationRules($request = null): array
    {
        return array_merge(
            [
                // Required personal fields
                'first_name' => 'nullable|string|max:255',
                'last_name'  => 'required|string|max:255',
                'job_title'  => 'nullable|string|max:255',

                // Longer input does not fit the column once encrypted.
                'national_identification_number' => 'nullable|string|max:20',

            ],
            self::insuranceRules($request),
            ContactValidationRules::personalNameRules(),
            ContactValidationRules::emailRules(),
            ContactValidationRules::phoneRules(),
            ContactValidationRules::addressRules(),
            [
                // contact_numbers backwards compat (Person legacy field)
                'contact_numbers'         => ['nullable', new ContactArrayValidator('telefoon')],
                'contact_numbers.*.value' => ['nullable', new PhoneValidator],
                'contact_numbers.*.label' => 'nullable|string|max:50',

                // Huisarts en noodcontact (optioneel)
                'general_practitioner_name'      => 'nullable|string|max:255',
                'general_practitioner_practice'  => 'nullable|string|max:255',
                'general_practitioner_phone'     => ['nullable', 'string', 'max:255', new PhoneValidator],
                'emergency_contact_name'         => 'nullable|string|max:255',
                'emergency_contact_relationship' => 'nullable|string|max:255',
                'emergency_contact_phone'        => ['nullable', 'string', 'max:255', new PhoneValidator],

                // Relationships
                'user_id'         => 'nullable|numeric|exists:users,id',
                'organization_id' => 'nullable|numeric|exists:organizations,id',

                // Portal/account management
                'is_active' => 'sometimes|boolean',
                'password'  => 'nullable|string|min:8|max:255',

                // System fields
                'entity_type' => 'nullable|string',
            ]
        );
    }

    /**
     * Get validation rules for web forms.
     * Overrides address rules with strict all-or-nothing validation.
     */
    public static function getWebValidationRules($request = null): array
    {
        return array_merge(
            self::getValidationRules($request),
            ContactValidationRules::strictAddressRules(),
        );
    }

    /**
     * Insurer from the managed list; the policy number is free text (leading zeros stay).
     *
     * @return array<string, mixed>
     */
    public static function insuranceRules($request = null): array
    {
        return [
            'health_insurer_id'       => ['nullable', new ActiveHealthInsurer(self::currentInsurerId($request))],
            'insurance_policy_number' => 'nullable|string|max:50',
        ];
    }

    /**
     * The insurer the edited person is linked to now (none when creating).
     */
    private static function currentInsurerId($request): ?int
    {
        $id = $request?->route('id') ?? $request?->route('personId');

        return is_numeric($id) ? Person::whereKey((int) $id)->value('health_insurer_id') : null;
    }
}
