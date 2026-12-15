<?php

namespace App\Http\Requests\Api;

use Webkul\Core\Contracts\Validations\PhoneValidator;
use App\Services\ContactValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Whitelist for PATCH patient/{id}/details (ticket PatientPortaal 13): contact details, address,
 * general practitioner and emergency contact. Core data (name, date of birth, gender) goes via a correction request.
 */
class PatientDetailsUpdateRequest extends FormRequest
{
    /**
     * Core fields a patient may not change themselves.
     */
    public const CORE_FIELDS = ['salutation', 'first_name', 'lastname_prefix', 'last_name', 'married_name_prefix', 'married_name', 'initials', 'date_of_birth', 'gender'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(
            array_fill_keys(self::CORE_FIELDS, ['prohibited']),
            ContactValidationRules::strictPhoneRules(),
            ContactValidationRules::strictEmailRules(),
            ContactValidationRules::addressRulesForPerson(false),
            [
                'general_practitioner'              => ['sometimes', 'array'],
                'general_practitioner.name'         => ['nullable', 'string', 'max:255'],
                'general_practitioner.practice'     => ['nullable', 'string', 'max:255'],
                'general_practitioner.phone'        => ['nullable', 'string', 'max:255', new PhoneValidator],
                'emergency_contact'                 => ['sometimes', 'array'],
                'emergency_contact.name'            => ['nullable', 'string', 'max:255'],
                'emergency_contact.relationship'    => ['nullable', 'string', 'max:255'],
                'emergency_contact.phone'           => ['nullable', 'string', 'max:255', new PhoneValidator],
            ],
        );
    }

    /**
     * Person columns for the general practitioner and emergency contact fields that were sent.
     *
     * @return array<string, string|null>
     */
    public function contactPersonColumns(): array
    {
        $columns = [];

        foreach (['general_practitioner' => ['name', 'practice', 'phone'], 'emergency_contact' => ['name', 'relationship', 'phone']] as $group => $fields) {
            foreach ($fields as $field) {
                if (! array_key_exists($field, (array) $this->validated($group, []))) {
                    continue;
                }

                $columns["{$group}_{$field}"] = $this->validated("{$group}.{$field}");
            }
        }

        return $columns;
    }
}
