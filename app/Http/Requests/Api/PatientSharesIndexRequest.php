<?php

namespace App\Http\Requests\Api;

use App\Enums\PatientShareStatus;
use Illuminate\Validation\Rule;

/**
 * GET patient/me/shares (ticket PatientPortaal 26): the shares of the patient, filters combine as AND.
 */
class PatientSharesIndexRequest extends PatientPaginatedIndexRequest
{
    protected function additionalRules(): array
    {
        return [
            'status'      => ['sometimes', 'string', Rule::in(PatientShareStatus::values())],
            'sale_id'     => ['sometimes', 'integer', 'min:1'],
            'document_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    protected function additionalQueryParameters(): array
    {
        return [
            'status'      => ['description' => 'Optional: '.implode(', ', PatientShareStatus::values()).'.', 'example' => 'active'],
            'sale_id'     => ['description' => 'Optional: only shares with a document of this sale.', 'example' => 101],
            'document_id' => ['description' => 'Optional: only shares of this document (id of GET documents).', 'example' => 456],
        ];
    }
}
