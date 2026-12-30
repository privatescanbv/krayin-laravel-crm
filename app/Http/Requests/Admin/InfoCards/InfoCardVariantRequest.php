<?php

namespace App\Http\Requests\Admin\InfoCards;

use App\Enums\PreferredLanguage;
use App\Models\InfoCardVariant;
use App\Services\InfoCards\InfoCardService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a language to an info card (POST, with language) or change the draft of a language (PUT). Two requests for the
 * same language at the same time are caught by the unique index in {@see InfoCardService}.
 */
class InfoCardVariantRequest extends FormRequest
{
    use KeepsFreeTextOutOfSession;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = ['content' => ['nullable', 'string', 'max:200000']];

        if ($this->isMethod('post')) {
            $rules['language'] = ['bail', 'required', Rule::enum(PreferredLanguage::class), $this->languageIsNew()];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'language.required' => 'Kies een taal.',
            'language.enum'     => 'Kies Nederlands, Duits of Engels.',
            'content.max'       => 'De inhoud is te lang.',
        ];
    }

    private function languageIsNew(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $exists = InfoCardVariant::query()
                ->where('info_card_id', (int) $this->route('id'))
                ->where('language', $value)
                ->exists();

            if ($exists) {
                $fail(InfoCardService::MESSAGE_LANGUAGE_EXISTS);
            }
        };
    }
}
