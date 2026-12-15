<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientCorrectionRequest extends FormRequest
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
            'fields'   => ['required', 'array', 'min:1'],
            'fields.*' => ['string', Rule::in(PatientDetailsUpdateRequest::CORE_FIELDS)],
            'message'  => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'fields'  => ['description' => 'Core fields to correct. Values: '.implode(', ', PatientDetailsUpdateRequest::CORE_FIELDS).'.', 'example' => ['last_name']],
            'message' => ['description' => 'What is wrong and what it should be.', 'example' => 'Mijn achternaam is Bergh, met h.'],
        ];
    }
}
