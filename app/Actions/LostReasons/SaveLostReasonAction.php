<?php

namespace App\Actions\LostReasons;

use App\Models\LostReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * Adds or renames a lost reason and writes the append-only audit record (system activity)
 * in the same transaction.
 */
class SaveLostReasonAction
{
    public function __construct(protected ActivityRepository $activityRepository) {}

    public function create(string $label): LostReason
    {
        return DB::transaction(function () use ($label) {
            $reason = LostReason::create(['code' => $this->uniqueCode($label), 'label' => $label]);

            $this->audit($reason, 'created', 'Verliesreden toegevoegd', null);

            return $reason;
        });
    }

    public function rename(LostReason $reason, string $label): LostReason
    {
        if ($reason->label === $label) {
            return $reason;
        }

        return DB::transaction(function () use ($reason, $label) {
            $oldLabel = $reason->label;

            $reason->update(['label' => $label]);

            $this->audit($reason, 'updated', 'Verliesreden hernoemd', $oldLabel);

            return $reason;
        });
    }

    private function uniqueCode(string $label): string
    {
        $base = Str::limit(Str::slug($label, '_'), 45, '') ?: 'reden';
        // Compared case-insensitively: the database collation does not distinguish case.
        $taken = LostReason::pluck('code')->map(fn (string $code) => mb_strtolower($code));
        $code = $base;

        for ($suffix = 2; $taken->contains($code); $suffix++) {
            $code = $base.'_'.$suffix;
        }

        return $code;
    }

    private function audit(LostReason $reason, string $action, string $title, ?string $oldLabel): void
    {
        $userId = auth()->guard('user')->id();

        $this->activityRepository->createSystem([
            'title'      => $title,
            'user_id'    => $userId,
            'additional' => [
                'audit'            => Activity::AUDIT_LOST_REASON,
                'category'         => 'Instellingen',
                'action'           => $action,
                'channel'          => 'web',
                'actor'            => ['type' => 'user', 'id' => $userId],
                'occurred_at'      => now()->utc()->toIso8601String(),
                'lost_reason_id'   => $reason->id,
                'lost_reason_code' => $reason->code,
                'attribute'        => 'Label',
                'old'              => ['value' => $oldLabel, 'label' => $oldLabel ?? 'Leeg'],
                'new'              => ['value' => $reason->label, 'label' => $reason->label],
            ],
        ]);
    }
}
