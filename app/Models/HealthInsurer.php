<?php

namespace App\Models;

use App\Traits\HasAuditTrail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Webkul\Contact\Models\Person;

/**
 * Health insurer a person can be insured with, managed in settings.
 *
 * Insurers are never deleted and `code` never changes: renaming or deactivating keeps every existing
 * link and all history (the history stores the name as it was at that moment).
 *
 * @mixin IdeHelperHealthInsurer
 */
class HealthInsurer extends Model
{
    use HasAuditTrail;

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Insurers a user can choose for a person: the active ones, plus the one the person is already linked to.
     *
     * @return Collection<int, self>
     */
    public static function selectable(?int $currentId = null): Collection
    {
        return self::query()
            ->where(fn ($query) => $query->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)))
            ->orderBy('name')
            ->get();
    }

    protected static function booted(): void
    {
        static::updating(function (self $insurer) {
            if ($insurer->isDirty('code')) {
                throw new LogicException('The code of a health insurer cannot be changed.');
            }
        });

        static::deleting(fn () => throw new LogicException('Health insurers cannot be deleted, deactivate them instead.'));
    }

    public function persons(): HasMany
    {
        return $this->hasMany(Person::class, 'health_insurer_id');
    }
}
