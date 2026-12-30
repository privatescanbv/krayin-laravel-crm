<?php

namespace App\Http\Requests\Api;

/**
 * POST info-cards/{cardId}/read (ticket #789): register that the current published version was read.
 */
class PatientInfoCardReadRequest extends PatientInfoCardRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'version_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * Body only: Scribe lists these fields as body parameters of the POST.
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return parent::queryParameters() + [
            'version_id' => ['description' => '`version_id` of the card as shown (GET info-cards or GET info-cards/{cardId}). Must be the current publication in that language: an older one gives 409 with the current version, a version of another card or language 422 on version_id.', 'example' => 9002],
        ];
    }
}
