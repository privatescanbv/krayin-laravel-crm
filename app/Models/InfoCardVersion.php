<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A published content version of one language of an info card. Append-only: a version is never changed or deleted, so
 * the content history stays available for CRM management and for read registration per version in #789.
 *
 * @mixin IdeHelperInfoCardVersion
 */
class InfoCardVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'info_card_variant_id', 'version', 'content', 'is_relevant_change', 'published_by', 'published_by_name', 'published_at',
    ];

    protected $casts = [
        'version'            => 'integer',
        'content'            => EncryptedString::class,
        'is_relevant_change' => 'boolean',
        'published_by'       => 'integer',
        'published_at'       => UtcDateTime::class,
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Een gepubliceerde infokaartversie kan niet worden gewijzigd.'));
        static::deleting(fn () => throw new LogicException('Een gepubliceerde infokaartversie kan niet worden verwijderd.'));
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(InfoCardVariant::class, 'info_card_variant_id');
    }

    public function contentIsUnreadable(): bool
    {
        return $this->content === null && filled($this->getRawOriginal('content'));
    }
}
