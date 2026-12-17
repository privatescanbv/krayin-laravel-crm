<?php

namespace App\DataGrids\Settings;

use App\Enums\ActivityType;
use App\Enums\EntityType;
use App\Helpers\DatabaseHelper;
use App\Models\PatientMessageCategory;
use App\Services\Anamnesis\FormDeadline;
use App\Services\Anamnesis\GvlAuditLogger;
use App\Services\Insurance\InsuranceAuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\DataGrid\DataGrid;
use Webkul\User\Models\User;

/**
 * Logboek: every system activity of the whole system, including the restricted audit records
 * (`additional.audit`). Only for global admins (AuditLogController). Read only, not exportable.
 *
 * The entity comes from the foreign key of the activity; audit records without one (insurance views,
 * insurer list, roles) carry it in `additional.subject_type` / `additional.subject_id`.
 */
class AuditLogDataGrid extends DataGrid
{
    public const NO_ENTITY = 'none';

    public const CHANGE_LOG = 'log';

    protected $sortColumn = 'created_at';

    protected $sortOrder = 'desc';

    /**
     * @return array<string, string>
     */
    public static function entityTypeLabels(): array
    {
        $labels = collect(EntityType::cases())
            ->mapWithKeys(fn (EntityType $type) => [$type->value => ucfirst($type->getLabel())])
            ->all();

        return [
            ...$labels,
            ...array_diff_key(InsuranceAuditLogger::SUBJECT_LABELS, $labels),
            PatientMessageCategory::AUDIT_SUBJECT => 'Chatcategorie',
            FormDeadline::AUDIT_SUBJECT           => 'Uiterste invuldatum (instelling)',
            GvlAuditLogger::SUBJECT_ANAMNESIS     => 'Anamnese',
            GvlAuditLogger::SUBJECT_ACTIVITY      => 'Logboekregel',
            self::NO_ENTITY                       => 'Geen',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function auditLabels(): array
    {
        return [
            self::CHANGE_LOG                      => 'Wijzigingslogboek',
            Activity::AUDIT_INSURANCE             => 'Verzekering',
            Activity::AUDIT_LOST_REASON           => 'Verliesreden',
            Activity::AUDIT_FORM_DEADLINE         => 'Uiterste invuldatum',
            Activity::AUDIT_FORM_DEADLINE_SETTING => 'Uiterste invuldatum (instelling)',
            Activity::AUDIT_FORMS                 => 'Formulieren (inzage)',
        ];
    }

    public function prepareQueryBuilder(): Builder
    {
        $queryBuilder = DB::table('activities')
            ->leftJoin('users', 'users.id', '=', 'activities.user_id')
            ->where('activities.type', ActivityType::SYSTEM->value)
            ->select(
                'activities.id',
                'activities.title',
                'activities.created_at',
                DB::raw(DatabaseHelper::concatUserName('users.', 'user_name')),
                DB::raw($this->entityTypeSql().' as entity_type'),
                // Raw key for the link: the entity_type column is replaced by its label before entity_id is formatted.
                DB::raw($this->entityTypeSql().' as entity_key'),
                DB::raw($this->entityIdSql().' as entity_id'),
                DB::raw($this->auditSql().' as audit'),
                DB::raw($this->json('attribute').' as attribute'),
                DB::raw($this->json('channel').' as channel'),
                DB::raw($this->json('old.label').' as old_label'),
                DB::raw($this->json('new.label').' as new_label'),
            );

        $this->addFilter('created_at', 'activities.created_at');
        $this->addFilter('title', 'activities.title');
        $this->addFilter('user_name', 'activities.user_id');
        $this->addFilter('entity_type', new Expression($this->entityTypeSql()));
        $this->addFilter('entity_id', new Expression($this->entityIdSql()));
        $this->addFilter('audit', new Expression($this->auditSql()));
        $this->addFilter('attribute', new Expression($this->json('attribute')));
        $this->addFilter('channel', new Expression($this->json('channel')));

        return $queryBuilder;
    }

    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'           => 'created_at',
            'label'           => 'Wanneer',
            'type'            => 'date',
            'searchable'      => false,
            'filterable'      => true,
            'filterable_type' => 'date_range',
            'sortable'        => true,
            'closure'         => fn ($row) => date('d-m-Y H:i:s', strtotime($row->created_at)),
        ]);

        $this->addColumn([
            'index'              => 'user_name',
            'label'              => 'Gebruiker',
            'type'               => 'string',
            'searchable'         => false,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => User::query()->orderBy('first_name')->get()
                ->map(fn (User $user) => ['label' => $user->name, 'value' => (string) $user->id])
                ->all(),
            'sortable' => true,
            'closure'  => fn ($row) => e(trim((string) $row->user_name) ?: 'Systeem'),
        ]);

        $this->addColumn([
            'index'              => 'entity_type',
            'label'              => 'Entiteittype',
            'type'               => 'string',
            'searchable'         => false,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => collect(self::entityTypeLabels())
                ->map(fn (string $label, string $value) => ['label' => $label, 'value' => $value])
                ->values()
                ->all(),
            'sortable' => true,
            'closure'  => fn ($row) => e(self::entityTypeLabels()[$row->entity_type] ?? $row->entity_type),
        ]);

        $this->addColumn([
            'index'      => 'entity_id',
            'label'      => 'Entiteit-id',
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
            'closure'    => fn ($row) => $this->entityLink($row),
        ]);

        $this->addColumn([
            'index'              => 'audit',
            'label'              => 'Soort',
            'type'               => 'string',
            'searchable'         => false,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => collect(self::auditLabels())
                ->map(fn (string $label, string $value) => ['label' => $label, 'value' => $value])
                ->values()
                ->all(),
            'sortable' => true,
            'closure'  => fn ($row) => e(self::auditLabels()[$row->audit] ?? $row->audit),
        ]);

        $this->addColumn([
            'index'      => 'title',
            'label'      => 'Omschrijving',
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
            'closure'    => fn ($row) => e($row->title),
        ]);

        $this->addColumn([
            'index'      => 'attribute',
            'label'      => 'Veld',
            'type'       => 'string',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
            'closure'    => fn ($row) => e($row->attribute),
        ]);

        $this->addColumn([
            'index'      => 'change',
            'label'      => 'Oud → nieuw',
            'type'       => 'string',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => false,
            'closure'    => fn ($row) => $row->old_label === null && $row->new_label === null
                ? ''
                : e(($row->old_label ?? '').' → '.($row->new_label ?? '')),
        ]);

        $this->addColumn([
            'index'              => 'channel',
            'label'              => 'Kanaal',
            'type'               => 'string',
            'searchable'         => false,
            'filterable'         => true,
            'filterable_type'    => 'dropdown',
            'filterable_options' => collect(['web', 'api', 'console', 'system'])
                ->map(fn (string $channel) => ['label' => $channel, 'value' => $channel])
                ->all(),
            'sortable' => true,
        ]);
    }

    /**
     * Sorting on computed columns uses the alias; the others need the table, `users` has the same names.
     */
    protected function processRequestedSorting($requestedSort)
    {
        $column = $requestedSort['column'] ?? $this->sortColumn;

        $columnMap = [
            'created_at' => 'activities.created_at',
            'title'      => 'activities.title',
        ];

        return $this->queryBuilder
            ->orderBy($columnMap[$column] ?? $column, $requestedSort['order'] ?? $this->sortOrder)
            ->orderBy('activities.id', $requestedSort['order'] ?? $this->sortOrder);
    }

    private function entityLink(object $row): string
    {
        if (! $row->entity_id) {
            return '';
        }

        $type = EntityType::tryFrom((string) $row->entity_key);

        if ($type === null) {
            return e($row->entity_id);
        }

        return sprintf('<a class="text-brandColor hover:underline" href="%s">%s</a>', e(route($type->getRoute(), $row->entity_id)), e($row->entity_id));
    }

    private function entityTypeSql(): string
    {
        $cases = collect(EntityType::cases())
            ->map(fn (EntityType $type) => "WHEN activities.{$type->getForeignKey()} IS NOT NULL THEN '{$type->value}'")
            ->implode(' ');

        return "CASE {$cases} ELSE COALESCE({$this->json('subject_type')}, '".self::NO_ENTITY."') END";
    }

    private function entityIdSql(): string
    {
        $cases = collect(EntityType::cases())
            ->map(fn (EntityType $type) => "WHEN activities.{$type->getForeignKey()} IS NOT NULL THEN activities.{$type->getForeignKey()}")
            ->implode(' ');

        // As text: the JSON subject id and the foreign keys compare the same way in MySQL and SQLite.
        return "CAST(CASE {$cases} ELSE {$this->json('subject_id')} END AS CHAR)";
    }

    private function auditSql(): string
    {
        return "COALESCE({$this->json('audit')}, '".self::CHANGE_LOG."')";
    }

    /**
     * Unquoted value of `activities.additional` at the path (NULL when absent or null), for MySQL and SQLite (tests).
     */
    private function json(string $path): string
    {
        $value = DB::connection()->getQueryGrammar()->wrap('activities.additional->'.str_replace('.', '->', $path));

        // MySQL unquotes a JSON null to the text 'null'.
        return "NULLIF({$value}, 'null')";
    }
}
