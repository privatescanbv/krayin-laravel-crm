<?php

namespace App\Models;

use App\Enums\PatientMessageSenderType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\PersonProxy;
use Webkul\User\Models\UserProxy;

/**
 * @mixin IdeHelperPatientMessage
 */
class PatientMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'person_id',
        'delegate_person_id',
        'sender_type',
        'sender_id',
        'body',
        'is_read',
        'activity_id',
        'attachment_activity_id',
        'sales_lead_id',
    ];

    protected $casts = [
        'sender_type' => PatientMessageSenderType::class,
        'is_read'     => 'boolean',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(PersonProxy::modelClass());
    }

    /**
     * The authorised representative who sent this message on behalf of the patient (ticket PatientPortaal 23).
     */
    public function delegatePerson(): BelongsTo
    {
        return $this->belongsTo(PersonProxy::modelClass(), 'delegate_person_id')->withTrashed();
    }

    /**
     * Name to show for a message from the patient's side: never the patient for a message a delegate sent.
     */
    public function patientSenderName(): string
    {
        return $this->delegate_person_id === null
            ? (string) $this->person?->name
            : trim(($this->delegatePerson?->name ?? 'Onbekend').' (gemachtigde)');
    }

    public function salesLead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class, 'sales_lead_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'sender_id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'activity_id');
    }

    /**
     * The FILE activity that holds the attachments of this message.
     */
    public function attachmentActivity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'attachment_activity_id');
    }
}
