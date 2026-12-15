<?php

namespace App\Http\Requests\Api;

class PatientFormsIndexRequest extends PatientPaginatedIndexRequest
{
    protected function additionalRules(): array
    {
        return [
            'status'  => ['sometimes', 'string', 'in:open,submitted'],
            'sale_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    protected function additionalQueryParameters(): array
    {
        return [
            'status' => [
                'description' => 'Filter. Allowed values: open, submitted.',
                'example'     => 'open',
            ],
            'sale_id' => [
                'description' => 'Optional: only forms of this sale.',
                'example'     => 101,
            ],
        ];
    }
}
