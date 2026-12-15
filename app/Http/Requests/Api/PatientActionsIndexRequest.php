<?php

namespace App\Http\Requests\Api;

class PatientActionsIndexRequest extends PatientPaginatedIndexRequest
{
    protected function additionalRules(): array
    {
        return [
            'sale_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    protected function additionalQueryParameters(): array
    {
        return [
            'sale_id' => [
                'description' => 'Optional: only actions of this sale.',
                'example'     => 101,
            ],
        ];
    }
}
