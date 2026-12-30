<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class PatientMandateTokenRequest extends FormRequest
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
        return ['token' => ['required', 'string', 'max:255']];
    }

    /**
     * The address of the logged-in account, from the bearer token.
     */
    public function accountEmail(): string
    {
        return (string) $this->attributes->get('keycloak_token_email');
    }

    /**
     * False only when the token says the address of the account is not verified; a token without the claim counts as
     * verified (accounts made by the CRM are created verified).
     */
    public function accountEmailVerified(): bool
    {
        return $this->attributes->get('keycloak_token_email_verified') !== false;
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return ['token' => ['description' => 'The `token` from the link in the invitation mail.', 'example' => 'fictief-token']];
    }
}
