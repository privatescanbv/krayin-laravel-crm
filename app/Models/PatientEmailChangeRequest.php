<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\PatientEmailChangeStatus;
use App\Services\PatientPortal\PatientEmailChangeService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Webkul\Contact\Models\Person;

/**
 * A request of a patient to change the login address of the portal account (ticket PatientPortaal 30). The old address
 * stays the login until the new one is confirmed with the token from the mail. Rules in
 * {@see PatientEmailChangeService}.
 *
 * @property PatientEmailChangeStatus $status
 *
 * @mixin IdeHelperPatientEmailChangeRequest
 */
class PatientEmailChangeRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'person_id', 'new_email', 'old_email', 'token_hash', 'status', 'expires_at', 'completed_at', 'cancelled_at',
    ];

    protected $hidden = ['token_hash'];

    /** All times in UTC (ticket PatientPortaal 30, criterion 17). */
    protected $casts = [
        'status'       => PatientEmailChangeStatus::class,
        'expires_at'   => UtcDateTime::class,
        'completed_at' => UtcDateTime::class,
        'cancelled_at' => UtcDateTime::class,
        'created_at'   => UtcDateTime::class,
        'updated_at'   => UtcDateTime::class,
    ];

    public function freshTimestamp(): Carbon
    {
        return Carbon::now('UTC');
    }

    /**
     * No Eloquent date handling for the timestamps: it would format them in `app.timezone` before {@see UtcDateTime}.
     *
     * @return array<int, string>
     */
    public function getDates(): array
    {
        return [];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    /**
     * The stored status, with a pending request past its expiry as expired.
     */
    public function status(): PatientEmailChangeStatus
    {
        return $this->status === PatientEmailChangeStatus::Pending && $this->expires_at->isPast()
            ? PatientEmailChangeStatus::Expired
            : $this->status;
    }
}
