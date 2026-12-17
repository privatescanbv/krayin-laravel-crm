<?php

namespace App\Http\Requests\Api;

class PatientMessagesIndexRequest extends PatientPaginatedIndexRequest
{
    protected function additionalRules(): array
    {
        return [
            'sale_id'         => ['sometimes', 'integer', 'min:1'],
            'conversation_id' => ['sometimes', 'integer', 'min:1'],
            'order'           => ['sometimes', 'string', 'in:asc,desc'],
            'before'          => ['sometimes', 'integer', 'min:1', 'prohibits:page'],
        ];
    }

    protected function additionalQueryParameters(): array
    {
        return [
            'sale_id' => [
                'description' => 'Optional: only messages about this sale.',
                'example'     => 101,
            ],
            'conversation_id' => [
                'description' => 'Optional: only messages of this conversation (id from GET conversations).',
                'example'     => 12,
            ],
            'order' => [
                'description' => 'Sort order by date. Default asc (current portal); the new portal uses desc (newest first).',
                'example'     => 'desc',
            ],
            'before' => [
                'description' => 'Cursor: only messages with an id lower than this one (use the last id of the previous page, with order=desc). Use either before or page, not both.',
                'example'     => 120,
            ],
        ];
    }
}
