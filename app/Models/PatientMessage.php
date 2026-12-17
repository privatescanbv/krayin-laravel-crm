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
        'sender_type',
        'sender_id',
        'body',
        'is_read',
        'activity_id',
        'attachment_activity_id',
        'patient_message_category_id',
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(PatientMessageCategory::class, 'patient_message_category_id');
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
