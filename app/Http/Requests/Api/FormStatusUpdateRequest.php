<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class FormStatusUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status'  => ['required', 'string', 'in:submitted'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'status'  => ['description' => 'Allowed values: submitted.', 'example' => 'submitted'],
            'version' => ['description' => 'Version of the submitted answers. Checked, not stored.', 'example' => 1],
        ];
    }
}
