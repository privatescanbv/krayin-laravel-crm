<?php

namespace App\Models\Concerns;

use App\Services\Insurance\InsuranceHistoryRecorder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the insurance history of a model: every real change of an insurance attribute gets a history
 * version and an audit record, written atomically with the change itself.
 *
 * @property list<string> $insuranceAttributes
 */
trait TracksInsuranceHistory
{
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

        return DB::transaction(fn () => parent::save($options));
    }
}
