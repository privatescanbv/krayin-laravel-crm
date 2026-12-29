<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Title and message can describe an answer (health data): they are validated, never stored or logged.
 */
class FormAlertStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'alert_key' => ['required', 'string', 'max:255'],
            'title'     => ['required', 'string', 'max:255'],
            'message'   => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'alert_key' => ['description' => 'Unique key of this alert on the form, for idempotency. Stored only as a hash.', 'example' => '5501-allergy-contrast'],
            'title'     => ['description' => 'Short title (max 255). Not stored: the task gets a fixed title.', 'example' => 'Allergie voor contrastvloeistof'],
            'message'   => ['description' => 'Optional explanation (max 2000). Not stored.', 'example' => 'Patiënt meldt allergie in vraag 12.'],
        ];
    }
}
