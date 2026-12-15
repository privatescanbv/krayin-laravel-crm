<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class PatientFileUploadRequest extends FormRequest
{
    /**
     * Rules for one patient file, also used for message attachments.
     *
     * @var list<string>
     */
    public const FILE_RULES = ['file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,csv,jpg,jpeg,png,tiff,heic,txt,zip'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ownership of `sale_id` is checked in the controller, where the patient is known.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'file'        => ['required', ...self::FILE_RULES],
            'sale_id'     => ['nullable', 'integer', 'min:1'],
            'request_id'  => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, array{description: string, example?: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'name'        => ['description' => 'Display name for the document.', 'example' => 'Bloeduitslag'],
            'description' => ['description' => 'Description / comment.', 'example' => 'Resultaten van het bloedonderzoek.'],
            'file'        => ['description' => 'The file to upload (max 20 MB).'],
            'sale_id'     => ['description' => 'Optional: the sale this document belongs to. Must be a sale of this patient.', 'example' => 101],
            'request_id'  => ['description' => 'Optional: id of the document request this upload answers (see GET actions, type document_request).', 'example' => 77],
        ];
    }
}
