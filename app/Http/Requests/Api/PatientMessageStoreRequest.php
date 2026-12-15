<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientMessageStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `category` stays optional while the current portal sends only `body` (TODO ticket 11: required once it is gone).
     * Ownership of `sale_id` is checked in the controller, where the patient is known.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body'          => ['required', 'string'],
            'category'      => ['nullable', 'string', Rule::in(array_keys(config('patient_portal.message_categories')))],
            'sale_id'       => ['nullable', 'integer', 'min:1'],
            'attachments'   => ['nullable', 'array', 'max:5'],
            'attachments.*' => PatientFileUploadRequest::FILE_RULES,
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'body'          => ['description' => 'The message text.', 'example' => 'Kan ik mijn afspraak verzetten?'],
            'category'      => ['description' => 'Category key from GET message-categories. Optional for now; will become required.', 'example' => 'appointment'],
            'sale_id'       => ['description' => 'Optional: the sale this message is about. Must be a sale of this patient.', 'example' => 101],
            'attachments'   => ['description' => 'Optional: up to 5 files (multipart). Same rules as POST documents: max 20 MB each. They become one document with type "own upload", also listed under GET documents?source=own.', 'example' => null],
            'attachments.*' => ['description' => 'A file.', 'example' => null],
        ];
    }
}
