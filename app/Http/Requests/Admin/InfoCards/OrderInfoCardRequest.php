<?php

namespace App\Http\Requests\Admin\InfoCards;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add an info card to an order by hand (ACL: orders.edit).
 */
class OrderInfoCardRequest extends FormRequest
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
            'info_card_id' => ['required', 'integer', Rule::exists('info_cards', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'info_card_id.required' => 'Kies een infokaart.',
            'info_card_id.integer'  => 'Kies een infokaart.',
            'info_card_id.exists'   => 'Kies een bestaande infokaart.',
        ];
    }
}
