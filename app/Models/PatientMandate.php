<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Casts\UtcDateTime;
use App\Enums\PatientMandateStatus;
use App\Services\PatientPortal\PatientSaleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Contact\Models\Person;

/**
 * A mandate (machtiging, ticket PatientPortaal 23): a patient (person_id) gives one other portal user
 * (recipient_person_id) limited access to one sale. The invitation is the phase before acceptance.
 *
 * Not the same as:
 * - consent (toestemming): agreeing to an exchange of data, gives no portal access (ticket 25);
 * - share: access to single documents (ticket 26).
 *
 * @mixin IdeHelperPatientMandate
 */
class PatientMandate extends Model
{
    use HasFactory;

    protected $fillable = [
        'person_id', 'sales_lead_id', 'recipient_person_id', 'address_book_contact_id', 'recipient_name', 'recipient_email',
        'purpose', 'permissions', 'can_act', 'token_hash', 'invitation_expires_at', 'valid_until',
        'accepted_at', 'declined_at', 'cancelled_at', 'revoked_at', 'last_reminded_at',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'purpose'               => EncryptedString::class,
        'permissions'           => 'array',
        'can_act'               => 'boolean',
        'invitation_expires_at' => 'immutable_datetime',
        // Optional end (null: until revoked) and the last reminder, both stored in UTC.
        'valid_until'           => UtcDateTime::class,
        'accepted_at'           => 'immutable_datetime',
        'declined_at'           => 'immutable_datetime',
        'cancelled_at'          => 'immutable_datetime',
        'revoked_at'            => 'immutable_datetime',
        'last_reminded_at'      => UtcDateTime::class,
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'recipient_person_id');
    }

    public function salesLead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class);
    }

    public function status(): PatientMandateStatus
    {
        return match (true) {
            $this->cancelled_at !== null                                               => PatientMandateStatus::Cancelled,
            $this->declined_at !== null                                                => PatientMandateStatus::Declined,
            $this->revoked_at !== null                                                 => PatientMandateStatus::Revoked,
            $this->valid_until?->isPast() === true                                     => PatientMandateStatus::Expired,
            $this->accepted_at === null && $this->invitation_expires_at->isPast()      => PatientMandateStatus::Expired,
            $this->accepted_at === null                                                => PatientMandateStatus::Pending,
            default                                                                    => PatientMandateStatus::Active,
        };
    }

    public function access(): PatientSaleAccess
    {
        return new PatientSaleAccess(PatientSaleAccess::RELATION_DELEGATE, $this->permissions, $this->can_act);
    }

    /**
     * Pending or active, the same rule as {@see self::status()}. Without `valid_until` a mandate runs until it is revoked.
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull(['cancelled_at', 'declined_at', 'revoked_at'])
            ->where(fn (Builder $end) => $end->whereNull('valid_until')->orWhere('valid_until', '>', now('UTC')->format('Y-m-d H:i:s')))
            ->where(fn (Builder $phase) => $phase->whereNotNull('accepted_at')->orWhere('invitation_expires_at', '>', now()));
    }

    public function scopeActive(Builder $query): void
    {
        $query->open()->whereNotNull('accepted_at');
    }
}
