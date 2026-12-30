<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Asks for a one-time code for a share link. The recipient of a share (ticket PatientPortaal 26) calls through the server of the patient portal with the
 * API key; tokens and the code are always in the body, never in the URL.
 */
class PatientShareLinkCodeRequest extends FormRequest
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
            'token' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'token' => ['description' => 'The token from the link in the invitation mail (query parameter `token` of the portal page).', 'example' => 'fictief-linktoken-64-tekens'],
        ];
    }
}
