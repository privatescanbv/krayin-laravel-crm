<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A call of the recipient with the access token. The recipient of a share (ticket PatientPortaal 26) calls through the server of the patient portal with the
 * API key; tokens and the code are always in the body, never in the URL.
 */
class PatientShareLinkAccessRequest extends FormRequest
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
            'access_token' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'access_token' => ['description' => 'The access token of POST share-links/verify; in the body, never in the URL.', 'example' => 'fictief-toegangstoken-64-tekens'],
        ];
    }
}
