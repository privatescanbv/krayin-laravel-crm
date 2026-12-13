<?php

namespace App\Services\Insurance;

use App\Models\InsuranceHistory;
use App\Models\Order;
use App\Support\Insurance\ReimbursementAmount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;

/**
 * Reads the business history for display. Reading is itself logged (level 3).
 * Callers must already have checked the permission for the person or order.
 */
class InsuranceHistoryReader
{
    public const FIELD_LABELS = [
        InsuranceHistory::FIELD_INSURER       => 'Zorgverzekeraar',
        InsuranceHistory::FIELD_POLICY_NUMBER => 'Polisnummer',
        InsuranceHistory::FIELD_REIMBURSEMENT => 'Vergoeding zorgverzekeraar',
    ];

    public function __construct(protected InsuranceAuditLogger $auditLogger) {}

    /**
     * @return Collection<int, array{occurred_at: CarbonImmutable, actor: string, field: string, old: string, new: string}>
     */
    public function forPerson(Person $person): Collection
    {
        return $this->read(InsuranceAuditLogger::SUBJECT_PERSON, (int) $person->id);
    }

    /**
     * @return Collection<int, array{occurred_at: CarbonImmutable, actor: string, field: string, old: string, new: string}>
     */
    public function forOrder(Order $order): Collection
    {
        return $this->read(InsuranceAuditLogger::SUBJECT_ORDER, (int) $order->id);
    }

    /**
     * @return Collection<int, array{occurred_at: CarbonImmutable, actor: string, field: string, old: string, new: string}>
     */
    protected function read(string $subjectType, int $subjectId): Collection
    {
        $rows = InsuranceHistory::where('subject_type', $subjectType)->where('subject_id', $subjectId)->orderByDesc('sequence')->get();

        $this->auditLogger->viewed($subjectType, $subjectId, history: true);

        $users = User::findMany($rows->pluck('actor_id')->filter()->unique())->keyBy('id');

        return $rows->map(fn (InsuranceHistory $row) => [
            'occurred_at' => CarbonImmutable::parse($row->occurred_at, 'UTC'),
            'actor'       => $row->actor_id ? ($users->get($row->actor_id)?->name ?? '#'.$row->actor_id) : $row->actor,
            'field'       => self::FIELD_LABELS[$row->field] ?? $row->field,
            'old'         => $this->display($row->field, $row->oldValue()),
            'new'         => $this->display($row->field, $row->newValue()),
        ]);
    }

    protected function display(string $field, mixed $value): string
    {
        return match ($field) {
            InsuranceHistory::FIELD_REIMBURSEMENT => ReimbursementAmount::format($value),
            InsuranceHistory::FIELD_INSURER       => $value === null ? 'Leeg' : ($value['name'] ?? '#'.($value['id'] ?? '?')),
            default                               => $value === null || $value === '' ? 'Leeg' : (string) $value,
        };
    }
}
