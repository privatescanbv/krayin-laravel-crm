<?php

namespace App\Http\Requests\Api;

use App\Enums\PreferredLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET info-cards, info-cards/{cardId} and info-cards/{cardId}/pdf (ticket #789): the sale (dossier) and optionally the
 * language. Whether the sale is one of the patient is checked in the controller (404, the same as an unknown sale).
 */
class PatientInfoCardRequest extends FormRequest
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
            'sale_id' => ['required', 'integer', 'min:1'],
            'locale'  => ['nullable', Rule::enum(PreferredLanguage::class)],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            'sale_id' => ['description' => 'The sale (dossier) id, as in GET sales. Required on patient/me and patient/{id}; on patient/me/mandates/{mandateId} the sale of the mandate is used.', 'example' => 101],
            'locale'  => ['description' => 'Language: nl, en or de. Without it the preferred language of the patient (GET preferences), and nl when that is empty. Another value gives 422 on locale.', 'example' => 'de'],
        ];
    }
}
