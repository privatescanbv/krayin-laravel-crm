<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientConversationStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ownership of `sale_id` is checked in StartPatientConversationAction, where the patient is known.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'subject'       => ['required', 'string', 'max:150'],
            'category'      => ['required', 'integer', Rule::exists('patient_message_categories', 'id')->where('is_active', true)],
            'sale_id'       => ['nullable', 'integer', 'min:1'],
            'body'          => ['required', 'string'],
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
            'subject'       => ['description' => 'Subject of the conversation.', 'example' => 'Vraag over de voorbereiding'],
            'category'      => ['description' => 'Id of an active category from GET message-categories.', 'example' => 1],
            'sale_id'       => ['description' => 'Optional: the sale this conversation is about. Must be a sale of this patient.', 'example' => 101],
            'body'          => ['description' => 'The first message.', 'example' => 'Moet ik nuchter komen?'],
            'attachments'   => ['description' => 'Optional: up to 5 files (multipart), same rules as POST messages.', 'example' => null],
            'attachments.*' => ['description' => 'A file.', 'example' => null],
        ];
    }
}
