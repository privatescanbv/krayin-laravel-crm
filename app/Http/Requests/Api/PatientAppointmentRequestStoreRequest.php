<?php

namespace App\Http\Requests\Api;

use App\Services\PatientPortal\AppointmentChangeRequestService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientAppointmentRequestStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Maxima equal to the former stub (ticket PatientPortaal 19).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type'       => ['required', 'string', Rule::in(array_keys(AppointmentChangeRequestService::TITLES))],
            'reason'     => ['required', 'string', 'max:2000'],
            'preference' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'type'       => ['description' => 'Allowed values: change, cancel.', 'example' => 'change'],
            'reason'     => ['description' => 'Why the patient wants this (max 2000 characters).', 'example' => 'Ik ben die week op vakantie.'],
            'preference' => ['description' => 'Optional preferred moment, free text (max 2000 characters).', 'example' => 'Liefst in de ochtend, week 3.'],
        ];
    }
}
