<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employee starts a patient portal conversation from the person view. Ownership of `sale_id`
 * is checked in StartPatientConversationAction.
 */
class StartPatientConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return bouncer()->hasPermission('activities.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'subject'  => ['required', 'string', 'max:150'],
            'category' => ['required', 'integer', Rule::exists('patient_message_categories', 'id')->where('is_active', true)],
            'sale_id'  => ['nullable', 'integer', 'min:1'],
            'body'     => ['nullable', 'string'],
        ];
    }
}
