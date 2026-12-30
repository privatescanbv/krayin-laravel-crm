<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Casts\UtcDateTime;
use App\Enums\PreferredLanguage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Webkul\User\Models\User;

/**
 * One language of an info card: the draft (editable, never shown to patients) and its published versions. Editing after
 * a publication only changes the draft; the latest version stays active until the next publication.
 *
 * @mixin IdeHelperInfoCardVariant
 */
class InfoCardVariant extends Model
{
    use HasFactory;

    protected $fillable = ['info_card_id', 'language', 'draft_content', 'has_draft_changes', 'created_by', 'updated_by'];

    protected $casts = [
        'draft_content'     => EncryptedString::class,
        'has_draft_changes' => 'boolean',
        'created_by'        => 'integer',
        'updated_by'        => 'integer',
        'created_at'        => UtcDateTime::class,
        'updated_at'        => UtcDateTime::class,
    ];

    public function infoCard(): BelongsTo
    {
        return $this->belongsTo(InfoCard::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(InfoCardVersion::class)->orderByDesc('version');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(InfoCardVersion::class)->ofMany('version', 'max');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function languageLabel(): string
    {
        return PreferredLanguage::tryFrom($this->language)?->label() ?? $this->language;
    }

    public function draftIsUnreadable(): bool
    {
        return $this->draft_content === null && filled($this->getRawOriginal('draft_content'));
    }
}
