<?php

namespace App\Http\Requests\Api;

use App\Enums\PatientAccessEvent;
use App\Enums\PatientAccessOutcome;
use App\Services\PatientPortal\PatientAccessHistoryService;
use Illuminate\Validation\Rule;

/**
 * GET patient/me/access-history (ticket PatientPortaal 25). Filters combine as AND; paging by cursor (`before`), not by
 * page number, so events added while paging do not shift the pages.
 */
class PatientAccessHistoryRequest extends PatientAccessRequest
{
    /** The same maximum as {@see PatientPaginatedIndexRequest}. */
    public const PER_PAGE_MAX = 100;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'from'           => ['sometimes', 'date_format:Y-m-d'],
            'to'             => array_filter(['sometimes', 'date_format:Y-m-d', $this->filled('from') ? 'after_or_equal:from' : null]),
            'actor_category' => ['sometimes', 'string', Rule::in(PatientAccessHistoryService::ACTOR_CATEGORIES)],
            'action'         => ['sometimes', 'string', Rule::in(PatientAccessEvent::values())],
            'outcome'        => ['sometimes', 'string', Rule::in(PatientAccessOutcome::values())],
            'before'         => ['sometimes', 'integer', 'min:1'],
            'per_page'       => ['sometimes', 'integer', 'min:1', 'max:'.self::PER_PAGE_MAX],
        ];
    }

    /**
     * @return array<string, array{description: string, example: mixed}>
     */
    public function queryParameters(): array
    {
        return [
            ...parent::queryParameters(),
            'from'           => ['description' => 'Optional: from this calendar day (Y-m-d, Europe/Amsterdam), inclusive.', 'example' => '2026-12-01'],
            'to'             => ['description' => 'Optional: up to and including this calendar day (Y-m-d, Europe/Amsterdam). Before `from` gives 422 on to.', 'example' => '2026-12-31'],
            'actor_category' => ['description' => 'Optional: '.implode(', ', PatientAccessHistoryService::ACTOR_CATEGORIES).'.', 'example' => 'delegate'],
            'action'         => ['description' => 'Optional: '.implode(', ', PatientAccessEvent::values()).'.', 'example' => 'viewed'],
            'outcome'        => ['description' => 'Optional: '.implode(', ', PatientAccessOutcome::values()).'.', 'example' => 'success'],
            'before'         => ['description' => 'Cursor: only events with an id lower than this one. Use `meta.next_before` of the previous page.', 'example' => 1200],
            'per_page'       => ['description' => 'Events per page (max '.self::PER_PAGE_MAX.'). Default: 15.', 'example' => 15],
        ];
    }
}
