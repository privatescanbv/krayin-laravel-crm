<?php

namespace App\Services\Insurance;

use App\Models\HealthInsurer;
use App\Models\InsuranceHistory;
use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Models\Person;

/**
 * Records a history version (and the audit record "field changed") for every real change of the insurer,
 * policy number or reimbursement. Called after a model is saved, inside the transaction of that save, so
 * a rollback leaves neither a version nor an audit record.
 */
class InsuranceHistoryRecorder
{
    public function __construct(protected InsuranceAuditLogger $auditLogger) {}

    public function recordChanges(Model $model, bool $created): void
    {
        if ($model instanceof Person) {
            $this->recordField($model, InsuranceHistory::FIELD_INSURER, 'health_insurer_id', $created, fn ($id, $previous) => $this->insurerPayload($id, $previous));
            $this->recordField($model, InsuranceHistory::FIELD_POLICY_NUMBER, 'insurance_policy_number', $created, fn ($value, $previous) => $value);
        } elseif ($model instanceof Order) {
            $this->recordField($model, InsuranceHistory::FIELD_REIMBURSEMENT, 'insurance_reimbursement', $created, fn ($value, $previous) => $value);
        }
    }

    protected function recordField(Model $model, string $field, string $attribute, bool $created, callable $payload): void
    {
        $new = $model->getAttribute($attribute);

        // Under the row lock taken by the save; the model's own original may be stale after a concurrent save.
        $baseline = $created ? null : ($model->insuranceBaseline() ?? $model);
        $old = $baseline === null ? null : ($baseline === $model ? $model->getOriginal($attribute) : $baseline->getAttribute($attribute));

        if ($created ? $new === null : (! $model->wasChanged($attribute) || $this->sameValue($old, $new))) {
            return;
        }

        $subjectType = $model instanceof Person ? InsuranceAuditLogger::SUBJECT_PERSON : InsuranceAuditLogger::SUBJECT_ORDER;

        DB::transaction(function () use ($model, $field, $old, $new, $payload, $subjectType, $created) {
            // The last version of this field: renaming an insurer does not rewrite what was recorded then.
            $previous = InsuranceHistory::where('subject_type', $subjectType)->where('subject_id', $model->getKey())->where('field', $field)
                ->orderByDesc('sequence')->first()?->newValue();

            InsuranceHistory::appendRecord([
                'subject_type' => $subjectType,
                'subject_id'   => $model->getKey(),
                'field'        => $field,
                'old_value'    => InsuranceHistory::encode($payload($old, $previous)),
                'new_value'    => InsuranceHistory::encode($payload($new, null)),
            ]);

            $this->auditLogger->record(
                $created ? InsuranceAuditLogger::ACTION_CREATED : InsuranceAuditLogger::ACTION_UPDATED,
                $subjectType,
                $model->getKey(),
                [$field],
            );
        });
    }

    protected function sameValue(mixed $old, mixed $new): bool
    {
        return ($old === null || $old === '') ? ($new === null || $new === '') : (string) $old === (string) $new;
    }

    /**
     * @return array{id: int, name: ?string}|null
     */
    protected function insurerPayload(mixed $id, mixed $previous): ?array
    {
        if ($id === null) {
            return null;
        }

        if (is_array($previous) && ($previous['id'] ?? null) === (int) $id) {
            return $previous;
        }

        return ['id' => (int) $id, 'name' => HealthInsurer::whereKey($id)->value('name')];
    }
}
