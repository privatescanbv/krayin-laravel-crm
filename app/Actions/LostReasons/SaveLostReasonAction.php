<?php

namespace App\Actions\LostReasons;

use App\Enums\ActivityStatus;
use App\Models\LostReason;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * Adds or renames a lost reason and writes the append-only audit record (system activity)
 * in the same transaction.
 */
class SaveLostReasonAction
{
    public function __construct(protected ActivityRepository $activityRepository) {}

    /**
     * A concurrent request can pass validation too; the unique indexes then decide.
     */
    public function create(string $label): LostReason
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($label) {
                    $reason = LostReason::create(['code' => $this->uniqueCode($label), 'label' => $label]);

                    $this->audit($reason, 'created', 'Verliesreden toegevoegd', null);

                    return $reason;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if (LostReason::where('label', $label)->exists()) {
                    throw $this->duplicateLabel();
                }

                // Another label took the same code: try the next one.
                if ($attempt === 5) {
                    throw $exception;
                }
            }
        }
    }

    public function rename(LostReason $reason, string $label): LostReason
    {
        if ($reason->label === $label) {
            return $reason;
        }

        try {
            return DB::transaction(function () use ($reason, $label) {
                $oldLabel = $reason->label;

                $reason->update(['label' => $label]);

                $this->audit($reason, 'updated', 'Verliesreden hernoemd', $oldLabel);

                return $reason;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateLabel();
        }
    }

    private function duplicateLabel(): ValidationException
    {
        return ValidationException::withMessages([
            'label' => trans('admin::app.settings.lost_reasons.validation.label-unique'),
        ]);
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

        Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => $title,
            'status'     => ActivityStatus::DONE,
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
        ]));
    }
}
