<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\Departments;
use App\Services\Activities\ActivityDepartmentFilter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ActivityQueueRepository
{
    public function __construct(
        protected ActivityQueueRegistry $registry,
    ) {}

    /**
     * Get open and overdue counts for a given queue.
     *
     * @return array{open:int,overdue:int}
     */
    public function counts(string $queueKey, ?string $department = null): array
    {
        // No joins here: none are needed for counting (the department filter adds `groups` itself).
        $baseQuery = DB::table('activities')
            ->where('activities.is_done', false)
            ->whereIn('type', [
                'call',
                'meeting',
                'task',
                ActivityType::PATIENT_MESSAGE->value,
                ActivityType::FILE->value,
            ]);

        // Apply ACL: same authorization logic as ActivityDataGrid.
        $user = auth()->guard('user')->user();
        if ($user && ! $user->isGlobalAdmin()) {
            $baseQuery->where(function ($query) {
                if ($userIds = bouncer()->getAuthorizedUserIds()) {
                    $query->whereIn('activities.user_id', $userIds)
                        ->orWhere(function ($query) use ($userIds) {
                            $query->whereNotNull('activities.group_id')
                                ->whereExists(function ($query) use ($userIds) {
                                    $query->select(DB::raw(1))
                                        ->from('user_groups')
                                        ->whereColumn('user_groups.group_id', 'activities.group_id')
                                        ->whereIn('user_groups.user_id', $userIds);
                                });
                        });
                }
            });
        }

        // Apply queue-specific filters.
        $this->registry->applyFilters($baseQuery, $queueKey, $user?->id);

        // Department filter — same logic as ActivityDataGrid.
        if ($department && in_array($department, Departments::allValues(), true)) {
            ActivityDepartmentFilter::applyToQuery($baseQuery, $department);
        }

        $counts = $baseQuery
            ->selectRaw(
                'COUNT(activities.id) as open_count, SUM(CASE WHEN activities.schedule_to < ? THEN 1 ELSE 0 END) as overdue_count',
                [Carbon::now()]
            )
            ->first();

        return [
            'open'    => (int) $counts->open_count,
            'overdue' => (int) $counts->overdue_count,
        ];
    }
}
