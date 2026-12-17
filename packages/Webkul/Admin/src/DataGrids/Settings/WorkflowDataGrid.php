<?php

namespace Webkul\Admin\DataGrids\Settings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Lead\Models\Stage;

class WorkflowDataGrid extends DataGrid
{
    /**
     * Condition attributes that hold a pipeline stage id.
     */
    private const STAGE_ATTRIBUTES = ['lead_pipeline_stage_id', 'pipeline_stage_id'];

    /**
     * @var array<int, string>|null stage id => "Pipeline | Stage"
     */
    private ?array $stageNames = null;

    /**
     * Prepare query builder.
     */
    public function prepareQueryBuilder(): Builder
    {
        $queryBuilder = DB::table('workflows')
            ->addSelect(
                'workflows.id',
                'workflows.name',
                'workflows.entity_type',
                'workflows.event',
                'workflows.conditions'
            );

        $this->addFilter('id', 'workflows.id');
        $this->addFilter('event', 'workflows.event');

        return $queryBuilder;
    }

    /**
     * Prepare Columns.
     */
    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'      => 'id',
            'label'      => trans('admin::app.settings.workflows.index.datagrid.id'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'name',
            'label'      => trans('admin::app.settings.workflows.index.datagrid.name'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'              => 'event',
            'label'              => trans('admin::app.settings.workflows.index.datagrid.event'),
            'type'               => 'string',
            'searchable'         => false,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => collect(config('workflows.trigger_entities'))
                ->flatMap(fn (array $entity, string $entityType) => collect($entity['events'] ?? [])
                    ->map(fn (array $event) => [
                        'label' => $this->eventLabel($entityType, $event['event']),
                        'value' => $event['event'],
                    ]))
                ->values()
                ->all(),
            'sortable'           => true,
            'closure'            => fn ($row) => $this->eventLabel($row->entity_type, $row->event),
        ]);

        $this->addColumn([
            'index'      => 'conditions',
            'label'      => trans('admin::app.settings.workflows.index.datagrid.conditions'),
            'type'       => 'string',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => false,
            'closure'    => fn ($row) => $this->summarizeConditions($row->conditions),
        ]);
    }

    /**
     * Prepare actions.
     */
    public function prepareActions(): void
    {
        if (bouncer()->hasPermission('settings.automation.workflows.edit')) {
            $this->addAction([
                'index'  => 'edit',
                'icon'   => 'icon-edit',
                'title'  => trans('admin::app.settings.workflows.index.datagrid.edit'),
                'method' => 'GET',
                'url'    => fn ($row) => route('admin.settings.workflows.edit', $row->id),
            ]);
        }

        if (bouncer()->hasPermission('settings.automation.workflows.delete')) {
            $this->addAction([
                'index'        => 'delete',
                'icon'         => 'icon-delete',
                'title'        => trans('admin::app.settings.workflows.index.datagrid.delete'),
                'method'       => 'DELETE',
                'url'          => fn ($row) => route('admin.settings.workflows.delete', $row->id),
            ]);
        }
    }

    /**
     * "Entity: event" with the names from config/workflows.php, e.g. "Leads: Status".
     */
    private function eventLabel(?string $entityType, ?string $event): string
    {
        $entity = config('workflows.trigger_entities.'.$entityType);
        $eventName = collect($entity['events'] ?? [])->firstWhere('event', $event)['name'] ?? $event;

        return isset($entity['name']) ? $entity['name'].': '.$eventName : (string) $eventName;
    }

    /**
     * Comma-separated summary: stage conditions show the stage name, others "attribute operator value".
     */
    private function summarizeConditions(?string $conditions): string
    {
        return collect(json_decode($conditions ?? '[]', true) ?: [])
            ->filter(fn (array $condition) => ($condition['value'] ?? '') !== '')
            ->map(function (array $condition) {
                if (in_array($condition['attribute'] ?? null, self::STAGE_ATTRIBUTES, true)) {
                    return $this->stageNames()[(int) $condition['value']] ?? $condition['value'];
                }

                $value = is_array($condition['value']) ? implode('/', $condition['value']) : $condition['value'];

                return trim(($condition['attribute'] ?? '').' '.($condition['operator'] ?? '').' '.$value);
            })
            ->implode(', ');
    }

    /**
     * @return array<int, string>
     */
    private function stageNames(): array
    {
        return $this->stageNames ??= Stage::with('pipeline')->get()
            ->mapWithKeys(fn (Stage $stage) => [$stage->id => ($stage->pipeline?->name ? $stage->pipeline->name.' | ' : '').$stage->name])
            ->all();
    }
}
