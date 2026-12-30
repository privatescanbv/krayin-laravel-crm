<?php

namespace App\Http\Requests\Admin\InfoCards;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Publish the draft of one language. Whether the relevance is required (from version 2) is decided inside the
 * publication transaction, see InfoCardService::publish().
 */
class InfoCardPublishRequest extends FormRequest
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
        return [
            'is_relevant_change' => ['nullable', 'boolean'],
        ];
    }

    public function isRelevantChange(): ?bool
    {
        $value = $this->validated('is_relevant_change');

        return $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
