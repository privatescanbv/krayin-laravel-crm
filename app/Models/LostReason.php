<?php

namespace App\Models;

use App\Traits\HasAuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use LogicException;

/**
 * Reason why a lead, sale or order was lost, managed in settings by a global admin.
 *
 * `code` is stored in the `lost_reason` columns and read by the analytics sync
 * (database/analytics/003_sync_procedure.sql): it is immutable and reasons are never deleted.
 * App\Enums\LostReason only holds the initial list and the codes the application sets itself.
 *
 * @mixin IdeHelperLostReason
 */
class LostReason extends Model
{
    use HasAuditTrail;

    /** Container key of the per request/job cache of code => label. */
    public const OPTIONS_BINDING = 'lost_reasons.options';

    protected $fillable = [
        'code',
        'label',
    ];

    /**
     * @return array<string, string> code => label, initial reasons first, new ones last.
     */
    public static function options(): array
    {
        return app(self::OPTIONS_BINDING);
    }

    /**
     * Current label; a historical code that is not on the list is shown as it is.
     */
    public static function labelFor(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return self::options()[$code] ?? $code;
    }

    /**
     * Validation rule for new input: exact (case sensitive) match on a known code.
     */
    public static function rule(): In
    {
        return Rule::in(array_keys(self::options()));
    }

    protected static function booted(): void
    {
        static::updating(function (self $reason) {
            if ($reason->isDirty('code')) {
                throw new LogicException('The code of a lost reason cannot be changed.');
            }
        });

        static::deleting(fn () => throw new LogicException('Lost reasons cannot be deleted.'));

        static::saved(fn () => app()->forgetInstance(self::OPTIONS_BINDING));
    }
}
