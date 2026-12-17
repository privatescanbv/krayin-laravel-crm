<?php

namespace App\Models;

use App\Traits\HasAuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Category a patient picks for a portal chat message. Never deleted: inactive ones keep old messages valid.
 *
 * @mixin IdeHelperPatientMessageCategory
 */
class PatientMessageCategory extends Model
{
    use HasAuditTrail, HasFactory;

    /** `additional.subject_type` of its logboek records. */
    public const AUDIT_SUBJECT = 'patient_message_category';

    protected $fillable = [
        'name',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }
}
