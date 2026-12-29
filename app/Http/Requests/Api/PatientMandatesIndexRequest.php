<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class PatientMandatesIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['direction' => ['sometimes', 'in:outgoing,incoming']];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return ['direction' => ['description' => '`outgoing` (given by the patient, default) or `incoming` (accepted by the patient).', 'example' => 'outgoing']];
    }
}
