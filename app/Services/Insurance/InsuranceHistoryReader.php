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
     * Previous insurer/policy number combinations with the period they applied, newest first. The current
     * combination is left out; a period without a start began before the history was kept.
     *
     * @return Collection<int, array{insurer: string, policy_number: string, from: ?CarbonImmutable, until: CarbonImmutable}>
     */
    public function previousPeriodsForPerson(Person $person): Collection
    {
        $insurerLabel = self::FIELD_LABELS[InsuranceHistory::FIELD_INSURER];
        $policyLabel = self::FIELD_LABELS[InsuranceHistory::FIELD_POLICY_NUMBER];

        $changes = $this->forPerson($person)
            ->filter(fn (array $entry) => in_array($entry['field'], [$insurerLabel, $policyLabel], true))
            ->groupBy(fn (array $entry) => $entry['occurred_at']->format('Y-m-d H:i:s'))
            ->values();

        $insurer = $this->display(InsuranceHistory::FIELD_INSURER, $person->healthInsurer ? ['name' => $person->healthInsurer->name] : null);
        $policyNumber = $this->display(InsuranceHistory::FIELD_POLICY_NUMBER, $person->insurance_policy_number);
        $periods = collect();

        foreach ($changes as $index => $change) {
            foreach ($change as $entry) {
                if ($entry['field'] === $insurerLabel) {
                    $insurer = $entry['old'];
                } else {
                    $policyNumber = $entry['old'];
                }
            }

            if ($insurer === 'Leeg' && $policyNumber === 'Leeg') {
                continue;
            }

            $periods->push([
                'insurer'       => $insurer === 'Leeg' ? 'Geen zorgverzekeraar' : $insurer,
                'policy_number' => $policyNumber === 'Leeg' ? '' : $policyNumber,
                'from'          => $changes->get($index + 1)?->first()['occurred_at'],
                'until'         => $change->first()['occurred_at'],
            ]);
        }

        return $periods;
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
