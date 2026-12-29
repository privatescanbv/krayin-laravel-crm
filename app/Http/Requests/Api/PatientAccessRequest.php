<?php

namespace App\Http\Requests\Api;

use App\Http\Middleware\ResolvePatientPerson;
use App\Models\SalesLead;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET patient/me/access (ticket PatientPortaal 25): optionally one sale, which must be one of the patient.
 */
class PatientAccessRequest extends FormRequest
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
            'sale_id' => ['sometimes', 'integer', 'min:1', $this->saleOfPatient()],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            'sale_id' => ['description' => 'Optional: only this sale (dossier) of the patient. A sale of someone else gives 422 on sale_id.', 'example' => 101],
        ];
    }

    /**
     * The same answer for an unknown sale and a sale of another patient.
     */
    protected function saleOfPatient(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $person = ResolvePatientPerson::person($this);

            if (! SalesLead::query()->forPerson($person)->whereKey((int) $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => 'sale id']));
            }
        };
    }
}
