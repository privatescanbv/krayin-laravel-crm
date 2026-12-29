<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\Core\Contracts\Validations\EmailValidator;

/**
 * Start of a change of the login address (ticket PatientPortaal 30). The password is only passed on to Keycloak.
 */
class PatientEmailChangeStoreRequest extends FormRequest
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
            'new_email'        => ['required', 'string', 'max:255', new EmailValidator],
            'current_password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'new_email'        => ['description' => 'The new login address. Gets a mail with a confirmation link.', 'example' => 'nieuw-adres@example.com'],
            'current_password' => ['description' => 'Current password of the portal account (re-authentication). Never stored or logged.', 'example' => 'Fictief-Wachtwoord1!'],
        ];
    }
}
