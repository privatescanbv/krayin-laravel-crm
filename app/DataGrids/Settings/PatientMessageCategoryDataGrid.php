<?php

namespace App\DataGrids\Settings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;

class PatientMessageCategoryDataGrid extends DataGrid
{
    protected $sortColumn = 'patient_message_categories.sort_order';

    protected $sortOrder = 'asc';

    public function prepareQueryBuilder(): Builder
    {
        $queryBuilder = DB::table('patient_message_categories')
            ->addSelect(
                'patient_message_categories.id',
                'patient_message_categories.name',
                'patient_message_categories.is_active',
                'patient_message_categories.sort_order',
            );

        $this->addFilter('name', 'patient_message_categories.name');
        $this->addFilter('is_active', 'patient_message_categories.is_active');

        return $queryBuilder;
    }

    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'      => 'name',
            'label'      => trans('admin::app.settings.patient_message_categories.name'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'is_active',
            'label'      => trans('admin::app.settings.patient_message_categories.is_active'),
            'type'       => 'boolean',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'sort_order',
            'label'      => trans('admin::app.settings.patient_message_categories.sort_order'),
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => true,
        ]);
    }

    public function prepareActions(): void
    {
        if (bouncer()->hasPermission('settings.patient_message_categories.edit')) {
            $this->addAction([
                'index'  => 'edit',
                'icon'   => 'icon-edit',
                'title'  => trans('admin::app.settings.patient_message_categories.edit-title'),
                'method' => 'GET',
                'url'    => fn ($row) => route('admin.settings.patient_message_categories.edit', $row->id),
            ]);
        }
    }
}
