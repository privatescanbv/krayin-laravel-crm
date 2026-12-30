<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Activity\Models\File as ActivityFile;

/**
 * One shared document (an activity_files row: the published version at the moment of sharing) of a {@see PatientShare}.
 *
 * No foreign key to the file: the share stays readable when the file is deleted; the document is then unavailable.
 *
 * @mixin IdeHelperPatientShareDocument
 */
class PatientShareDocument extends Model
{
    public $timestamps = false;

    protected $fillable = ['patient_share_id', 'activity_file_id', 'activity_id', 'sales_lead_id'];

    protected $casts = [
        'activity_file_id' => 'integer',
        'activity_id'      => 'integer',
        'sales_lead_id'    => 'integer',
    ];

    public function share(): BelongsTo
    {
        return $this->belongsTo(PatientShare::class, 'patient_share_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ActivityFile::class, 'activity_file_id');
    }
}
