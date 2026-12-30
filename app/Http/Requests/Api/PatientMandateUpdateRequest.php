<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Change of a mandate by the patient who gave it (ticket PatientPortaal 23): only the financial right. Other rights:
 * revoke and invite again.
 */
class PatientMandateUpdateRequest extends FormRequest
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
        return ['financial' => ['required', 'boolean']];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return ['financial' => [
            'description' => 'True: the delegate also sees the payment status, the outstanding amount and (with `documents`) documents of type "Financieel"; read only. False: not any more, from the next call. Only for a mandate with `dossier`.',
            'example'     => true,
        ]];
    }
}
