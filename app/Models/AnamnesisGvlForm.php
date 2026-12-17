<?php

namespace App\Models;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Traits\HasAuditTrail;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin IdeHelperAnamnesisGvlForm
 */
class AnamnesisGvlForm extends Model
{
    use HasAuditTrail;

    /** Werkwoord voor de logregel bij aanmaken (bv. "overgenomen"). */
    public ?string $auditVerb = null;

    /** Toelichting voor de eerstvolgende logregel. */
    public ?string $auditNote = null;

    protected $fillable = [
        'anamnesis_id',
        'gvl_form_id',
        'gvl_form_status',
        'gvl_form_type',
        'completed_at',
        'deadline_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'gvl_form_status' => FormStatus::class,
        'gvl_form_type'   => FormType::class,
        'completed_at'    => 'immutable_datetime',
        'withdrawn_at'    => 'immutable_datetime',
        'duplicate_seq'   => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            if (! empty($model->gvl_form_id) && $model->gvl_form_status === null) {
                $model->gvl_form_status = FormStatus::New;
            }

            $model->gvl_form_type ??= FormType::PrivateScan;
            $model->assignOpenSlot();
        });
    }

    public function getGvlFormLinkAttribute(): ?string
    {
        if (empty($this->gvl_form_id)) {
            return null;
        }

        return rtrim(config('services.portal.patient.web_url'), '/').'/patient/forms/'.$this->gvl_form_id.'/step/1';
    }

    /**
     * Ingetrokken: de antwoorden blijven bewaard, maar het formulier telt nergens meer mee.
     */
    public function isWithdrawn(): bool
    {
        return $this->withdrawn_at !== null;
    }

    /**
     * Open: nog niet voltooid en niet ingetrokken (nieuw of deels ingevuld).
     */
    public function isOpen(): bool
    {
        return $this->gvl_form_status !== FormStatus::Completed && ! $this->isWithdrawn();
    }

    public function anamnesis(): BelongsTo
    {
        return $this->belongsTo(Anamnesis::class);
    }

    /**
     * Uiterste invuldatum. Opgeslagen in UTC; gelezen in de tijdzone van de applicatie.
     */
    protected function deadlineAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null
                ? null
                : CarbonImmutable::parse($value, 'UTC')->setTimezone(config('app.timezone')),
            set: fn (DateTimeInterface|string|null $value) => $value === null || $value === ''
                ? null
                : ($value instanceof DateTimeInterface
                    ? CarbonImmutable::instance($value)
                    : CarbonImmutable::parse($value, config('app.timezone')))->utc()->format('Y-m-d H:i:s'),
        );
    }

    /**
     * De unieke sleutel waarmee de database een tweede open formulier per patient en type weigert.
     * Bij aanmaken botst een dubbele; bij verplaatsen van een bestaande dubbele blijft hij leeg.
     */
    private function assignOpenSlot(): void
    {
        if ($this->gvl_form_status === FormStatus::Completed || $this->isWithdrawn()) {
            $this->open_slot = null;

            return;
        }

        if ($this->exists && ! $this->isDirty(['anamnesis_id', 'gvl_form_type'])) {
            return;
        }

        $personId = Anamnesis::whereKey($this->anamnesis_id)->value('person_id');
        $slot = $personId && ! $this->duplicate_seq ? $personId.':'.$this->gvl_form_type->value : null;

        if ($slot && $this->exists && static::where('open_slot', $slot)->whereKeyNot($this->getKey())->exists()) {
            $slot = null;
        }

        $this->open_slot = $slot;
    }
}
