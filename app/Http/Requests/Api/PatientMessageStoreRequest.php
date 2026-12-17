<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class PatientMessageStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A message is always a reply in a conversation (POST conversations starts one, with its category).
     * The old portal does not use the chat, so there are no body-only messages to support.
     * Ownership of `sale_id` is checked in the controller, where the patient is known.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body'            => ['required', 'string'],
            'conversation_id' => ['required', 'integer', 'min:1'],
            'sale_id'         => ['nullable', 'integer', 'min:1'],
            'attachments'     => ['nullable', 'array', 'max:5'],
            'attachments.*'   => PatientFileUploadRequest::FILE_RULES,
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'body'            => ['description' => 'The message text.', 'example' => 'Kan ik mijn afspraak verzetten?'],
            'conversation_id' => ['description' => 'The conversation to reply in (id from GET conversations). Start a new conversation with POST conversations.', 'example' => 12],
            'sale_id'         => ['description' => 'Optional: the sale this message is about. Must be a sale of this patient.', 'example' => 101],
            'attachments'     => ['description' => 'Optional: up to 5 files (multipart). Same rules as POST documents: max 20 MB each. They become one document with type "own upload", also listed under GET documents?source=own.', 'example' => null],
            'attachments.*'   => ['description' => 'A file.', 'example' => null],
        ];
    }
}
