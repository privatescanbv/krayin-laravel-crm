<?php

namespace Webkul\Admin\DataGrids\Activity;

use App\Enums\ActivityActionType;
use App\Enums\CallStatus;
use App\Enums\Departments;
use App\Enums\EntityType;
use App\Helpers\DatabaseHelper;
use App\Services\Activities\ActivityDepartmentFilter;
use App\Services\ActivityQueueRegistry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\Activity\Services\ViewService;
use Webkul\Admin\Traits\ProvideDropdownOptions;
use Webkul\DataGrid\DataGrid;

class ActivityDataGrid extends DataGrid
{
    use ProvideDropdownOptions;

    /**
     * Prepare query builder.
     */
    public function prepareQueryBuilder(): Builder
    {
        $typeCases = implode(' ', array_map(
            fn (EntityType $t) => "WHEN activities.{$t->getForeignKey()} IS NOT NULL THEN \"{$t->value}\"",
            EntityType::cases()
        ));
        $idCases = implode(' ', array_map(
            fn (EntityType $t) => "WHEN activities.{$t->getForeignKey()} IS NOT NULL THEN activities.{$t->getForeignKey()}",
            EntityType::cases()
        ));

        $queryBuilder = DB::table('activities')
            ->distinct()
            ->select(
                'activities.*',
                'leads.lead_pipeline_id',
                'users.id as assigned_user_id',
                DB::raw(DatabaseHelper::concatUserName('users.', 'assigned_user_name')),
                'groups.name as group_name',
                // Also select related entity names where possible
                'persons.name as person_name',
                // Cross-DB days until deadline: use different SQL per driver
                DB::raw((function () {
                    $driver = DB::connection()->getDriverName();
                    if ($driver === 'sqlite') {
                        // julianday returns day fractions; round to integer difference
                        return "CAST((julianday(activities.schedule_to) - julianday('now')) AS INTEGER) as days_until_deadline";
                    }
                    if ($driver === 'pgsql') {
                        return '(DATE(activities.schedule_to) - CURRENT_DATE) as days_until_deadline';
                    }

                    // default MySQL/MariaDB
                    return 'DATEDIFF(activities.schedule_to, CURDATE()) as days_until_deadline';
                })()),
                // Add entity information — built dynamically from EntityType enum
                DB::raw("CASE {$typeCases} ELSE NULL END as entity_type"),
                DB::raw("CASE {$idCases} ELSE NULL END as entity_id"),
                DB::raw($this->lastCallSummarySql()),
                DB::raw($this->lastTaskSummarySql()),
            )

            ->leftJoin('leads', 'activities.lead_id', '=', 'leads.id')
            ->leftJoin('orders', 'activities.order_id', '=', 'orders.id')
            ->leftJoin('users', 'activities.user_id', '=', 'users.id')
            ->leftJoin('groups', 'activities.group_id', '=', 'groups.id')
            // Join persons directly via the person_id FK
            ->leftJoin('persons', 'activities.person_id', '=', 'persons.id')
            // Audit records of the lost reason settings are for global admins only.
            ->when(! auth()->guard('user')->user()?->isGlobalAdmin(), fn ($query) => $query->whereNull('activities.additional->audit'))
            ->when(! auth()->guard('user')->user()?->isGlobalAdmin(), function ($query) {
                $query->where(function ($query) {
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
            })->groupBy('activities.id', 'leads.id', 'users.id', 'groups.id', 'persons.id');

        $queryBuilder->whereNotIn('activities.type', ['patient_message', 'team_chat']);

        $queueKey = request()->get('queue');

        // Apply department filter when in queue mode
        $department = request()->get('department');
        if ($queueKey && $department && in_array($department, Departments::allValues(), true)) {
            ActivityDepartmentFilter::applyToQuery($queryBuilder, $department);
        }

        if (! $queueKey) {
            // Apply view filters - use default view if none specified
            $viewService = app(ViewService::class);
            $view = request()->get('view');
            if (! $view) {
                $defaultView = $viewService->getDefaultView();
                $view = $defaultView['key'];
            }

            // Get view configuration to add filters to the interface
            $viewConfig = $viewService->getView($view);
            if ($viewConfig) {
                // Always apply view filters on the query (supports custom filters and OR logic)
                $queryBuilder = $viewService->applyViewFilters($queryBuilder, $view);

                // Additionally, mirror simple filters into the datagrid request 'filters' so both paths behave consistently
                $requestedFilters = request()->input('filters', []);
                foreach ($viewConfig['filters'] as $filter) {
                    // Only mirror non-custom filters; custom ones are handled server-side only
                    if (($filter['operator'] ?? 'eq') !== 'custom') {
                        $columnKey = $filter['column'];
                        $value = $filter['value'];
                        if (! isset($requestedFilters[$columnKey]) || ! is_array($requestedFilters[$columnKey])) {
                            $requestedFilters[$columnKey] = [];
                        }
                        // Avoid duplicate entries
                        if (! in_array($value, $requestedFilters[$columnKey], true)) {
                            $requestedFilters[$columnKey][] = $value;
                        }
                    }
                }
                request()->merge(['filters' => $requestedFilters]);
            }
        } else {
            /** @var ActivityQueueRegistry $queueRegistry */
            $queueRegistry = app(ActivityQueueRegistry::class);

            // Operational dashboard queues: never show completed activities.
            $queryBuilder->where('activities.is_done', false);

            $queueRegistry->applyFilters($queryBuilder, $queueKey, auth()->guard('user')->id());
        }

        // Default sorting: urgent tasks first, then newest
        // Only skip when an actual sort column is provided (front-end may send empty sort object)
        $requestedSort = request()->input('sort');
        if (! is_array($requestedSort) || empty($requestedSort['column'])) {
            $queryBuilder->orderByRaw('
                CASE WHEN days_until_deadline IS NULL THEN 1 ELSE 0 END,
                days_until_deadline ASC
            ');
        }

        $this->addFilter('id', 'activities.id');
        $this->addFilter('title', 'activities.title');
        $this->addFilter('type', 'activities.type');
        $this->addFilter('status', 'activities.status');
        $this->addFilter('is_done', 'activities.is_done');
        $this->addFilter('created_by', DB::raw(DatabaseHelper::concatUserName('users.')));
        $this->addFilter('assigned_user_id', 'users.id');
        $this->addFilter('days_until_deadline', 'days_until_deadline');
        $this->addFilter('lead_pipeline_stage_id', 'leads.lead_pipeline_stage_id');
        $this->addFilter('lead_pipeline_id', 'leads.lead_pipeline_id');
        $this->addFilter('group', 'groups.name');

        /**
         * Special handling for "Gerelateerd aan" (entity_type) filter.
         * The column is a SELECT alias from a CASE expression; MySQL does not allow
         * referencing a SELECT alias in the WHERE clause. We therefore translate any
         * incoming filter for `entity_type` into a HAVING clause and remove it from
         * the generic datagrid filters so the core engine does not try to add a WHERE.
         */
        $filters = request()->input('filters', []);
        if (isset($filters['entity_type'])) {
            $values = $filters['entity_type'];
            if (! is_array($values)) {
                $values = [$values];
            }
            // Clean empty values
            $values = array_values(array_filter($values, static fn ($v) => $v !== null && $v !== ''));

            if (! empty($values)) {
                $queryBuilder->having(function ($q) use ($values) {
                    foreach ($values as $i => $value) {
                        if ($i === 0) {
                            $q->having('entity_type', '=', $value);
                        } else {
                            $q->orHaving('entity_type', '=', $value);
                        }
                    }
                });
            }

            // Remove to avoid WHERE on alias by the generic filter application
            unset($filters['entity_type']);
        }

        /**
         * Special handling for "Toegewezen aan" (assigned_user_id) filter.
         * Uses entity selector filter method from base class.
         */
        $this->applyEntitySelectorFilter($queryBuilder, $filters, 'assigned_user_id', 'users.id');

        // Update request with cleaned filters
        $originalFilters = request()->input('filters');
        if (! empty($filters)) {
            request()->merge(['filters' => $filters]);
        } elseif ($originalFilters !== null) {
            // If filters was present but is now empty, remove it entirely to avoid validation issues
            request()->request->remove('filters');
            request()->query->remove('filters');
        }

        return $queryBuilder;
    }

    /**
     * Prepare columns.
     */
    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'      => 'id',
            'label'      => trans('admin::app.activities.index.datagrid.id'),
            'type'       => 'integer',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
            'visibility' => false, // Hide ID column from view
        ]);

        $this->addColumn([
            'index'      => 'title',
            'label'      => trans('admin::app.activities.index.datagrid.title'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        // Place "Gerelateerd aan" (entity_type) before "type"
        $this->addColumn([
            'index'              => 'entity_type',
            'label'              => 'Gerelateerd aan',
            'type'               => 'string',
            'searchable'         => false,
            'sortable'           => true,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => array_merge(
                [['label' => 'Alles', 'value' => '']],
                array_map(
                    fn (EntityType $type) => ['label' => $type->getLabel(), 'value' => $type->value],
                    EntityType::cases()
                )
            ),
            'closure'    => function ($row) {
                if (! $row->entity_type || ! $row->entity_id) {
                    return "<span class='text-gray-800 dark:text-gray-300'>N/A</span>";
                }

                $type = EntityType::tryFrom($row->entity_type);
                if (! $type) {
                    return "<span class='text-gray-800 dark:text-gray-300'>Onbekend</span>";
                }

                try {
                    $modelClass = $type->getModel();
                    $entity = $modelClass::find($row->entity_id);
                    $display = $entity ? ($entity->name ?? ('#'.$row->entity_id)) : ('#'.$row->entity_id);
                } catch (Throwable $e) {
                    logger()->warning('Unable to locate entity', [
                        'type'  => $row->entity_type,
                        'id'    => $row->entity_id,
                        'error' => $e->getMessage(),
                    ]);
                    $display = '#'.$row->entity_id;
                }

                return "<a class='text-brandColor hover:underline' target='_blank' href='"
                    .route($type->getRoute(), $row->entity_id)
                    ."'>".e($display).'</a>';
            },
        ]);

        $this->addColumn([
            'index'              => 'type',
            'label'              => trans('admin::app.activities.index.datagrid.type'),
            'type'               => 'string',
            'searchable'         => false,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => $this->getActivityTypeDropdownOptions(),
            'sortable'           => true,
            // Show as icon instead of text label
            'closure'            => function ($row) {
                $map = [
                    'call'    => 'icon-call',
                    'email'   => 'icon-mail',
                    'note'    => 'icon-note',
                    'meeting' => 'icon-activity',
                    'task'    => 'icon-activity',
                    'file'    => 'icon-file',
                    'system'  => 'icon-system-generate',
                ];
                $icon = $map[$row->type] ?? 'icon-activity';

                return "<span class='".$icon." text-lg'></span>";
            },
            'width'              => '20px',
        ]);

        $this->addColumn([
            'index'              => 'assigned_user_id',
            'label'              => trans('admin::app.activities.index.datagrid.assigned_to'),
            'type'               => 'string',
            'searchable'         => false,
            'sortable'           => true,
            'filterable'         => true,
            'filterable_type'    => 'entity_selector',
            'filterable_options' => [
                'search_route' => route('admin.settings.users.search'),
                'entity_type'  => 'user',
            ],
            'closure'    => function ($row) {
                $route = urldecode(route('admin.settings.users.index', ['id[eq]' => $row->assigned_user_id]));
                if (bouncer()->hasPermission('settings.user.users.view')) {
                    return "<a class='text-brandColor hover:underline' href='".$route."'>".$row->assigned_user_name.'</a>';
                } else {
                    return $row->assigned_user_name;
                }
            },
        ]);

        // Removed comment column as requested

        // Status column removed from UI (kept in DB/entity)

        $this->addColumn([
            'index'      => 'schedule_to',
            'label'      => 'Deadline',
            'type'       => 'datetime',
            'sortable'   => true,
            'searchable' => true,
            'filterable' => false,
            'closure'    => function ($row) {
                if (empty($row->schedule_to)) {
                    return "<span class='text-gray-500'>N/A</span>";
                }

                $timestamp = strtotime($row->schedule_to);
                if ($timestamp === false) {
                    return "<span class='text-gray-500'>N/A</span>";
                }

                $date = date('d-m-Y H:i', $timestamp);
                $days = (int) ($row->days_until_deadline ?? 0);
                if ($days < 0) {
                    $classes = 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300';
                } elseif ($days === 0) {
                    $classes = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300';
                } else {
                    $classes = 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300';
                }

                return "<span class='px-2 py-0.5 rounded-full text-xs ".$classes."'>".$date.'</span>';
            },
        ]);

        $this->addColumn([
            'index'      => 'created_at',
            'label'      => 'Aangemaakt',
            'type'       => 'datetime',
            'sortable'   => true,
            'searchable' => false,
            'filterable' => false,
            'closure'    => function ($row) {
                if (empty($row->created_at)) {
                    return '';
                }
                $timestamp = strtotime($row->created_at);
                if ($timestamp === false) {
                    return '';
                }

                return "<span class='text-xs text-gray-400 dark:text-gray-500'>".date('d-m-Y', $timestamp).'</span>';
            },
        ]);

        // Hidden technical column remains for filtering
        $this->addColumn([
            'index'      => 'is_done',
            'label'      => 'Afgerond',
            'type'       => 'boolean',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => false,
            'visibility' => false,
        ]);

        // Only show visual "Gereed" indicator in standard activities screens (not on operational dashboard queues).
        if (! request()->get('queue')) {
            $this->addColumn([
                'index'      => 'is_done_symbol',
                'label'      => 'Gereed',
                'type'       => 'string',
                'searchable' => false,
                'filterable' => false,
                'sortable'   => false,
                'closure'    => function ($row) {
                    if ((int) ($row->is_done ?? 0) === 1) {
                        return "<span class='icon-tick text-status-active-text text-xl' title='Afgerond'></span>";
                    }

                    return '';
                },
            ]);
        }
    }

    /**
     * Prepare actions.
     */
    public function prepareActions(): void
    {
        $returnUrl = request()->query('return_url');
        $returnSuffix = $returnUrl ? ('?return_url='.urlencode($returnUrl)) : '';

        if (bouncer()->hasPermission('activities.edit')) {
            $this->addAction([
                'index'  => 'edit',
                'icon'   => 'icon-edit',
                'title'  => trans('admin::app.activities.index.datagrid.edit'),
                'method' => 'GET',
                'url'    => fn ($row) => route('admin.activities.edit', $row->id).$returnSuffix,
            ]);
        }

        // Remove delete action from datagrid as requested

        // Add unassign action for activities assigned to current user
        $currentUserId = auth()->guard('user')->id();
        $this->addAction([
            'index'     => 'unassign',
            'icon'      => 'icon-undo',
            'title'     => 'Ontkoppelen',
            'method'    => 'POST',
            'url'       => fn ($row) => route('admin.activities.unassign', $row->id),
            'condition' => fn ($row) => $row->user_id == $currentUserId,
        ]);
    }

    /**
     * Prepare mass actions.
     */
    public function prepareMassActions(): void
    {
        // Intentionally left blank: no bulk/mass actions; also hides bulk selection UI
    }

    private function lastCallSummarySql(): string
    {
        $userName = DatabaseHelper::concat(['cu.first_name', 'cu.last_name'], ' ', true, true);
        $select = DatabaseHelper::concat([
            $this->formatActivitySummaryDate('cs'),
            "' · '",
            $userName,
            "': '",
            $this->callStatusCaseSql('cs.call_status'),
            $this->optionalDescriptionSuffixSql('cs.body'),
        ], '', false, false);

        return $this->latestActivitySubquery('activity_actions cs', 'cu', $select, 'last_call_summary', "cs.type = '".ActivityActionType::Belstatus->value."'");
    }

    private function lastTaskSummarySql(): string
    {
        $userName = DatabaseHelper::concat(['tu.first_name', 'tu.last_name'], ' ', true, true);
        $select = DatabaseHelper::concat([
            $this->formatActivitySummaryDate('ac'),
            "' · '",
            $userName,
            "': '",
            'ac.body',
        ], '', false, false);

        return $this->latestActivitySubquery('activity_actions ac', 'tu', $select, 'last_task_summary', "ac.type = '".ActivityActionType::Notitie->value."'");
    }

    private function callStatusCaseSql(string $column = 'cs.status'): string
    {
        $cases = implode(' ', array_map(
            fn (CallStatus $status) => "WHEN '{$status->value}' THEN '{$status->label()}'",
            CallStatus::cases()
        ));

        return "CASE {$column} {$cases} ELSE {$column} END";
    }

    private function optionalDescriptionSuffixSql(string $column): string
    {
        return 'CASE WHEN TRIM(COALESCE('.$column.", '')) != '' THEN "
            .DatabaseHelper::concat(["' — '", $column], '', false, false)
            ." ELSE '' END";
    }

    private function formatActivitySummaryDate(string $tableAlias): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%d-%m', {$tableAlias}.created_at)"
            : "DATE_FORMAT({$tableAlias}.created_at, '%e %b')";
    }

    private function latestActivitySubquery(string $from, string $userAlias, string $select, string $resultAlias, ?string $extraCondition = null): string
    {
        [, $alias] = explode(' ', $from, 2);
        $extra = $extraCondition ? " AND {$extraCondition}" : '';

        return "(
            SELECT {$select}
            FROM {$from}
            LEFT JOIN users {$userAlias} ON {$userAlias}.id = {$alias}.created_by
            WHERE {$alias}.activity_id = activities.id{$extra}
            ORDER BY {$alias}.created_at DESC
            LIMIT 1
        ) as {$resultAlias}";
    }
}
