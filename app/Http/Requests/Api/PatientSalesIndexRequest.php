<?php

namespace App\Http\Requests\Api;

class PatientSalesIndexRequest extends PatientPaginatedIndexRequest
{
    protected function additionalRules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:active,closed'],
        ];
    }

    protected function additionalQueryParameters(): array
    {
        return [
            'status' => [
                'description' => 'Filter sales. Allowed values: active, closed. Default: all.',
                'example'     => 'active',
            ],
        ];
    }
}
