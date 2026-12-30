<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Casts\UtcDateTime;
use App\Enums\PatientShareStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\Contact\Models\Person;

/**
 * A share (ticket PatientPortaal 26): a patient (person_id) shares single published documents with a self-chosen
 * recipient, who opens them without an account through a link and a one-time code. Only view or download, never more.
 *
 * Not the same as a mandate ({@see PatientMandate}: access to a sale for another portal user) or consent. Link token,
 * code and access token are stored only as hash. All times are UTC.
 *
 * @mixin IdeHelperPatientShare
 */
class PatientShare extends Model
{
    use HasFactory;

    public const ACTION_VIEW = 'view';

    public const ACTION_DOWNLOAD = 'download';

    public const ACTIONS = [self::ACTION_VIEW, self::ACTION_DOWNLOAD];

    protected $fillable = [
        'person_id', 'address_book_contact_id', 'recipient_name', 'recipient_email', 'purpose', 'actions', 'token_hash',
        'valid_until', 'confirmed_at', 'revoked_at', 'code_hash', 'code_expires_at', 'code_failed_attempts',
        'access_token_hash', 'access_expires_at',
    ];

    protected $hidden = ['token_hash', 'code_hash', 'access_token_hash'];

    protected $casts = [
        'purpose'              => EncryptedString::class,
        'actions'              => 'array',
        'valid_until'          => UtcDateTime::class,
        'confirmed_at'         => UtcDateTime::class,
        'revoked_at'           => UtcDateTime::class,
        'code_expires_at'      => UtcDateTime::class,
        'code_failed_attempts' => 'integer',
        'access_expires_at'    => UtcDateTime::class,
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientShareDocument::class);
    }

    public function status(): PatientShareStatus
    {
        return match (true) {
            $this->revoked_at !== null    => PatientShareStatus::Revoked,
            $this->valid_until->isPast()  => PatientShareStatus::Expired,
            default                       => PatientShareStatus::Active,
        };
    }

    public function allows(string $action): bool
    {
        return in_array($action, $this->actions, true);
    }

    /**
     * A purpose that is stored but cannot be decrypted (wrong APP_KEY) reads as null; this tells it apart from no purpose.
     */
    public function purposeIsUnreadable(): bool
    {
        return $this->purpose === null && filled($this->getRawOriginal('purpose'));
    }

    /**
     * Not revoked and not past its end, the same rule as {@see self::status()}.
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('valid_until', '>', now('UTC')->format('Y-m-d H:i:s'));
    }

    public function scopeWithStatus(Builder $query, PatientShareStatus $status): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');

        match ($status) {
            PatientShareStatus::Active  => $query->active(),
            PatientShareStatus::Revoked => $query->whereNotNull('revoked_at'),
            PatientShareStatus::Expired => $query->whereNull('revoked_at')->where('valid_until', '<=', $now),
        };
    }
}
