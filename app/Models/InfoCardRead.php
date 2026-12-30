<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A read registration of one published info card version by a patient or delegate in one sale (ticket #789). Not proof
 * of understanding or consent, and apart from access logging. Append-only: earlier registrations stay, so a row is never
 * changed or deleted by the application.
 *
 * @mixin IdeHelperInfoCardRead
 */
class InfoCardRead extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'person_id', 'sales_lead_id', 'info_card_version_id', 'actor_person_id', 'relation', 'patient_mandate_id', 'read_at',
    ];

    protected $casts = [
        'person_id'            => 'integer',
        'sales_lead_id'        => 'integer',
        'info_card_version_id' => 'integer',
        'actor_person_id'      => 'integer',
        'patient_mandate_id'   => 'integer',
        'read_at'              => UtcDateTime::class,
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Een leesregistratie van een infokaart kan niet worden gewijzigd.'));
        static::deleting(fn () => throw new LogicException('Een leesregistratie van een infokaart kan niet worden verwijderd.'));
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(InfoCardVersion::class, 'info_card_version_id');
    }
}
