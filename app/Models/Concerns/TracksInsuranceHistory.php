<?php

namespace App\Models\Concerns;

use App\Services\Insurance\InsuranceHistoryRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the insurance history of a model: every real change of an insurance attribute gets a history
 * version and an audit record, written atomically with the change itself.
 *
 * The previous value of a change is read from the row itself under a row lock, inside the transaction of the
 * save, not from the (possibly stale) model: two writers can therefore never log the same previous value.
 *
 * @property list<string> $insuranceAttributes
 */
trait TracksInsuranceHistory
{
    /** The row as stored (and locked) at the start of the current save; null when creating. */
    private ?Model $insuranceBaseline = null;

    public static function bootTracksInsuranceHistory(): void
    {
        // Separate events: wasRecentlyCreated stays true on the same instance after later updates.
        static::created(fn ($model) => app(InsuranceHistoryRecorder::class)->recordChanges($model, created: true));
        static::updated(fn ($model) => app(InsuranceHistoryRecorder::class)->recordChanges($model, created: false));
    }

    /**
     * One transaction around the change and its history, also when the caller has none.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if (! $this->isDirty($this->insuranceAttributes)) {
            return parent::save($options);
        }

        return DB::transaction(function () use ($options) {
            $this->insuranceBaseline = $this->exists
                ? $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->first()
                : null;

            try {
                return parent::save($options);
            } finally {
                $this->insuranceBaseline = null;
            }
        });
    }

    /**
     * The stored row as it was when this save locked it; null when creating or outside such a save.
     */
    public function insuranceBaseline(): ?Model
    {
        return $this->insuranceBaseline;
    }
}
