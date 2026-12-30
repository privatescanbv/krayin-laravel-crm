<?php

namespace App\Http\Requests\Admin\InfoCards;

use App\Enums\InfoCardTemplate;
use App\Enums\PreferredLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (with the first language) or edit an info card. Access is checked per route by the ACL (Bouncer).
 */
class InfoCardRequest extends FormRequest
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
        $rules = [
            'name'                => ['required', 'string', 'max:255'],
            'description'         => ['nullable', 'string', 'max:500'],
            'template'            => ['required', Rule::enum(InfoCardTemplate::class)],
            'product_ids'         => ['nullable', 'array'],
            'product_ids.*'       => ['integer', 'distinct', Rule::exists('products', 'id')],
            'product_group_ids'   => ['nullable', 'array'],
            'product_group_ids.*' => ['integer', 'distinct', Rule::exists('product_groups', 'id')],
        ];

        if ($this->isMethod('post')) {
            $rules['language'] = ['required', Rule::enum(PreferredLanguage::class)];
            $rules['content'] = ['nullable', 'string', 'max:200000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'              => 'Vul een naam in.',
            'name.max'                   => 'De naam mag maximaal 255 tekens zijn.',
            'description.max'            => 'De omschrijving mag maximaal 500 tekens zijn.',
            'template.required'          => 'Kies een template.',
            'template.enum'              => 'Kies Privatescan of Herniapoli als template.',
            'product_ids.*.exists'       => 'Kies een bestaand product.',
            'product_group_ids.*.exists' => 'Kies een bestaande productgroep.',
            'language.required'          => 'Kies een taal.',
            'language.enum'              => 'Kies Nederlands, Duits of Engels.',
            'content.max'                => 'De inhoud is te lang.',
        ];
    }
}
