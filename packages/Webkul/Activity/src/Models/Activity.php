<?php

namespace Webkul\Activity\Models;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\AppointmentTimeFilter;
use App\Enums\EntityType;
use App\Enums\PatientMessageSenderType;
use App\Models\ActivityAction;
use App\Models\Clinic;
use App\Models\DocumentType;
use App\Models\Inkoop\InkoopInvoice;
use App\Models\Order;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Models\SalesLead;
use App\Traits\HasAuditTrail;
use Carbon\Carbon;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Webkul\Activity\Contracts\Activity as ActivityContract;
use Webkul\Contact\Models\Person;
use Webkul\Contact\Models\PersonProxy;
use Webkul\Email\Models\EmailProxy;
use Webkul\Lead\Models\LeadProxy;
use Webkul\User\Models\GroupProxy;
use Webkul\User\Models\UserProxy;

class Activity extends Model implements ActivityContract
{
    use HasAuditTrail;

    private static bool $recordingAudit = false;

    public const AUDIT_LOST_REASON = 'lost_reason';

    /**
     * Automatic PrivateScan Sales status transition derived from its orders (#770).
     */
    public const AUDIT_SALES_AUTO_STAGE = 'sales_auto_stage';

    public const AUDIT_INSURANCE = 'insurance';

    /**
     * Views and downloads by a delegate of the patient portal, and calls refused on the rights of the mandate
     * (ticket PatientPortaal 25). Written by {@see \App\Services\PatientPortal\PatientMandateService::recordDelegateAccess()}.
     */
    public const AUDIT_MANDATE_ACCESS = 'mandate_access';

    /**
     * Code mails, access, views and downloads by the recipient of a share, and calls refused (ticket PatientPortaal 26).
     * Always recorded, like mandate_access. Written by {@see \App\Services\PatientPortal\PatientShareService::recordAccess()}.
     */
    public const AUDIT_SHARE_ACCESS = 'share_access';

    /**
     * Audit kinds that can only be written through {@see recordAudit()} and never be changed.
     * Every restricted audit is protected as well.
     */
    public const PROTECTED_AUDITS = [self::AUDIT_LOST_REASON, self::AUDIT_SALES_AUTO_STAGE, self::AUDIT_INSURANCE, self::AUDIT_MANDATE_ACCESS, self::AUDIT_SHARE_ACCESS];

    /**
     * Audit records that are only visible to global admins and can only be created through recordAudit().
     */
    public const RESTRICTED_AUDITS = [self::AUDIT_LOST_REASON, self::AUDIT_INSURANCE, self::AUDIT_MANDATE_ACCESS, self::AUDIT_SHARE_ACCESS];

    /**
     * Define table name of property
     *
     * @var string
     */
    protected $table = 'activities';

    /**
     * Define relationships that should be touched on save
     *
     * @var array
     */
    protected $with = ['user'];

    /**
     * Cast attributes to date time
     *
     * @var array
     */
    protected $casts = [
        'schedule_from'        => 'datetime',
        'schedule_to'          => 'datetime',
        'completed_at'         => 'datetime',
        'assigned_at'          => 'datetime',
        'additional'           => 'array',
        'document_type_id'     => 'integer',
        'patient_message_category_id' => 'integer',
        'is_done'              => 'boolean',
        'type'                 => ActivityType::class,
        'status'               => ActivityStatus::class,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'title',
        'type',
        'location',
        'comment',
        'additional',
        'document_type_id',
        'patient_message_category_id',
        'schedule_from',
        'schedule_to',
        'completed_at',
        'is_done',
        'status',
        'user_id',
        'assigned_at',
        'group_id',
        'lead_id',
        'sales_lead_id',
        'order_id',
        'clinic_id',
        'person_id',
        'external_id',
        'updated_by',
        'created_by',
    ];

    /**
     * The only way to create an audit record.
     */
    public static function recordAudit(Closure $callback): mixed
    {
        self::$recordingAudit = true;

        try {
            return $callback();
        } finally {
            self::$recordingAudit = false;
        }
    }

    /**
     * Entity foreign key columns (derived from EntityType enum).
     *
     * @return string[]
     */
    public static function entityForeignKeys(): array
    {
        return array_map(
            fn (EntityType $e) => $e->getForeignKey(),
            EntityType::cases(),
        );
    }

    /**
     * All foreign key columns on the activities table (entity + assignment).
     *
     * @return string[]
     */
    public static function foreignKeyFields(): array
    {
        return array_merge(
            self::entityForeignKeys(),
            ['user_id', 'group_id'],
        );
    }

    /**
     * Normalize FK values in a data array:
     * - empty strings / null -> null
     * - numeric strings -> int
     * - zero -> null for entity FKs
     */
    public static function normalizeForeignKeys(array &$data): void
    {
        $entityFks = self::entityForeignKeys();

        foreach (self::foreignKeyFields() as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            if ($data[$field] === '' || $data[$field] === null) {
                $data[$field] = null;

                continue;
            }

            if (is_numeric($data[$field])) {
                $data[$field] = (int) $data[$field];
            }

            if (in_array($field, $entityFks, true) && $data[$field] === 0) {
                $data[$field] = null;
            }
        }
    }

    /**
     * Systeemlogregels zijn het wijzigingslogboek: inhoud staat vast en ze worden niet verwijderd.
     * Opnieuw koppelen (lead_id, person_id, ...) bij samenvoegen mag wel.
     */
    protected static function booted(): void
    {
        static::creating(function (self $activity) {
            // Request input reaches `additional` on several routes: audit records cannot be forged that way.
            if ($activity->isProtectedAudit() && ! self::$recordingAudit) {
                throw new AccessDeniedHttpException('Auditregels kunnen niet handmatig worden aangemaakt.');
            }

            if ($activity->type === ActivityType::FILE && $activity->document_type_id === null) {
                $activity->document_type_id = DocumentType::fallbackId();

                // Callers should always send a type; this shows which ones still need fixing.
                Log::warning('File activity created without document_type_id, using fallback', [
                    'fallback'      => DocumentType::FALLBACK_NAME,
                    'route'         => request()->route()?->getName(),
                    'order_id'      => $activity->order_id,
                    'sales_lead_id' => $activity->sales_lead_id,
                    'lead_id'       => $activity->lead_id,
                    'person_id'     => $activity->person_id,
                    'clinic_id'     => $activity->clinic_id,
                    'user_id'       => $activity->user_id,
                ]);
            }
        });

        static::updating(function (self $activity) {
            // Audit records are append-only as a whole, including assignment and status.
            if ($activity->isRestrictedAudit() || in_array($activity->getOriginal('additional')['audit'] ?? null, self::RESTRICTED_AUDITS, true)) {
                throw new AccessDeniedHttpException('Auditregels kunnen niet worden gewijzigd.');
            }

            if ($activity->getOriginal('type') === ActivityType::SYSTEM
                && $activity->isDirty(['type', 'title', 'comment', 'additional', 'created_at'])) {
                throw new AuthorizationException('Systeemlogregels kunnen niet worden gewijzigd.');
            }
        });

        static::deleting(function (self $activity) {
            if ($activity->type === ActivityType::SYSTEM) {
                throw new AuthorizationException('Systeemlogregels kunnen niet worden verwijderd.');
            }
        });
    }

    /**
     * Audit records of the managed lost reasons: only visible to global admins.
     */
    public function scopeLostReasonAudit(Builder $query): Builder
    {
        return $query->where('type', ActivityType::SYSTEM)->where('additional->audit', self::AUDIT_LOST_REASON);
    }

    /**
     * Audit records of the lost reasons and the insurance data: only visible to global admins.
     */
    public function scopeRestrictedAudit(Builder $query): Builder
    {
        return $query->where('type', ActivityType::SYSTEM)->whereIn('additional->audit', self::RESTRICTED_AUDITS);
    }

    public function isRestrictedAudit(): bool
    {
        return in_array($this->additional['audit'] ?? null, self::RESTRICTED_AUDITS, true);
    }

    /**
     * Append-only audit record: not to be forged through request input, changed or deleted.
     */
    public function isProtectedAudit(): bool
    {
        return in_array($this->additional['audit'] ?? null, self::PROTECTED_AUDITS, true);
    }

    /**
     * Get the user that owns the activity.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass());
    }

    /**
     * Get the file associated with the activity.
     */
    public function files(): HasMany
    {
        return $this->hasMany(FileProxy::modelClass(), 'activity_id');
    }

    /**
     * Get the lead that owns the activity.
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(LeadProxy::modelClass());
    }

    /**
     * Get the workflow lead (sales lead) that owns the activity.
     */
    /**
     * Get the sales lead that owns the activity.
     */
    public function salesLead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class, 'sales_lead_id');
    }

    /**
     * Get the clinic that owns the activity.
     */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    /**
     * Get the order that owns the activity.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the document type of this (file) activity.
     */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    /**
     * The purchase invoice (inkoopfactuur) this file activity holds, if any: also of type "Financieel", but never for
     * patients (ticket PatientPortaal 29).
     */
    public function purchaseInvoice(): HasOne
    {
        return $this->hasOne(InkoopInvoice::class, 'activity_id');
    }

    /**
     * Category of a patient portal conversation (PATIENT_MESSAGE activity).
     */
    public function patientMessageCategory(): BelongsTo
    {
        return $this->belongsTo(PatientMessageCategory::class, 'patient_message_category_id');
    }

    /**
     * Get the patient messages associated with the activity.
     */
    public function patientMessages(): HasMany
    {
        return $this->hasMany(PatientMessage::class, 'activity_id');
    }

    /**
     * Get the primary person that owns the activity (direct FK).
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(PersonProxy::modelClass(), 'person_id');
    }

    /**
     * Persons who can see this activity in the patient portal.
     */
    public function portalPersons(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'activity_portal_persons')
            ->withPivot('seen_at')
            ->withTimestamps();
    }

    public function isPublishedToPortal(): bool
    {
        // A chat conversation is always in the patient portal (shown by person_id, not via portalPersons).
        if ($this->type === ActivityType::PATIENT_MESSAGE) {
            return true;
        }

        return $this->portalPersons()->exists();
    }

    /**
     * Sync the portal persons pivot. Replaces any existing entries.
     */
    public function syncPortalPersons(array $personIds): void
    {
        $this->portalPersons()->sync($personIds);
    }

    /**
     * All actions (notitie + belstatus) linked to this activity.
     */
    public function actions(): HasMany
    {
        return $this->hasMany(ActivityAction::class, 'activity_id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(EmailProxy::modelClass(), 'activity_id');
    }

    /**
     * Get the group that is assigned to this activity.
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(GroupProxy::modelClass(), 'group_id');
    }

    public function getPatientFromActivity(): ?Person
    {
        return ($this->person_id ? $this->person : null)
            ?? $this->lead?->persons->first()
            ?? $this->salesLead?->persons->first();
    }

    /**
     * Resolve all persons associated with this activity via any known relation:
     * direct person_id FK, lead, sales lead, or order -> sales lead.
     *
     * When person_id is explicitly set the activity is assigned to that single
     * person -- return only that person (no fallback to broader relations).
     *
     * @return Collection<int, Person>
     */
    public function getPatientsFromActivity(): Collection
    {
        if ($this->person_id) {
            return collect($this->person ? [$this->person] : [])->values();
        }

        $persons = collect();

        if ($this->lead_id) {
            $persons = $persons->merge($this->lead?->persons ?? collect());
        }

        if ($this->sales_lead_id) {
            $persons = $persons->merge($this->salesLead?->persons ?? collect());
        }

        if ($this->order_id) {
            $persons = $persons->merge($this->order?->salesLead?->persons ?? collect());
        }

        return $persons->unique('id')->values();
    }

    /**
     * Get the persons who should see this activity in the patient portal.
     * Uses the pivot if populated; falls back to getPatientsFromActivity for legacy.
     */
    public function getPortalPatients(): Collection
    {
        $pivotPersons = $this->portalPersons;

        if ($pivotPersons->isNotEmpty()) {
            return $pivotPersons;
        }

        return $this->getPatientsFromActivity();
    }

    public function getIsReadAttribute(): bool
    {
        if ($this->type === ActivityType::PATIENT_MESSAGE) {
            // Check if there are any unread messages from PATIENT for this activity
            // If any message is NOT read, the whole activity is unread.
            // Assuming messages from staff are always read or don't count.
            return ! $this->patientMessages()
                ->where('is_read', false)
                ->where('sender_type', PatientMessageSenderType::PATIENT)
                ->exists();
        }

        return true;
    }

    /**
     * Scope activities that are published to the patient portal (shared with at least one person).
     */
    public function scopePublishedToPortal(Builder $query): Builder
    {
        return $query->whereHas('portalPersons');
    }

    /**
     * Scope activities published to the portal for a specific person.
     */
    public function scopePublishedToPortalForPerson(Builder $query, Person $person): Builder
    {
        return $query->whereHas('portalPersons', fn (Builder $q) => $q->where('activity_portal_persons.person_id', $person->id));
    }

    /**
     * Team chat (doctor <-> CRM staff) is never part of timelines, grids or patient-facing data.
     */
    public function scopeWithoutTeamChat(Builder $query): Builder
    {
        return $query->where('activities.type', '!=', ActivityType::TEAM_CHAT->value);
    }

    /**
     * Scope activities by type.
     */
    public function scopeOfType(Builder $query, ActivityType $type): Builder
    {
        return $query->where('type', $type->value);
    }

    /**
     * Central visibility rule: a document is only visible in the patient portal when its
     * document type has show_in_patient_portal = true, on top of existing publication/scope.
     * A purchase invoice (inkoopfactuur) is never visible, also when published (ticket PatientPortaal 29).
     */
    public function scopeVisibleInPatientPortal(Builder $query): Builder
    {
        return $query->whereHas('documentType', fn (Builder $q) => $q->where('show_in_patient_portal', true))
            ->whereDoesntHave('purchaseInvoice');
    }

    /**
     * What a patient (or a delegate) can open or download: visible in the patient portal, or an own upload of the
     * patient (also when that type is hidden). Publication is checked separately.
     */
    public function scopeVisibleOrOwnUploadInPatientPortal(Builder $query): Builder
    {
        return $query->where(fn (Builder $visible) => $visible
            ->where(fn (Builder $portal) => $portal->visibleInPatientPortal())
            ->orWhereHas('documentType', fn (Builder $type) => $type->where('key', DocumentType::KEY_OWN_UPLOAD)));
    }

    /**
     * Without documents of type "Financieel" (invoices, order confirmations): for a delegate without the financial right
     * (ticket PatientPortaal 23). Activities without a type stay.
     */
    public function scopeWithoutFinancialDocuments(Builder $query): Builder
    {
        return $query->whereDoesntHave('documentType', fn (Builder $q) => $q->where('key', DocumentType::KEY_FINANCIAL));
    }

    /**
     * Same rule as {@see scopeVisibleInPatientPortal()} for the clinic portal.
     */
    public function scopeVisibleInClinicPortal(Builder $query): Builder
    {
        return $query->whereHas('documentType', fn (Builder $q) => $q->where('show_in_clinic_portal', true));
    }

    /**
     * Scope activities related to a person.
     *
     * When person_id is explicitly set, only that person can see the activity.
     * When person_id is null, visibility is inferred from lead, sales lead, or order.
     */
    public function scopeForPerson(Builder $query, Person $person): Builder
    {
        return $query->where(function (Builder $q) use ($person) {
            $q->where('person_id', $person->id)
                ->orWhere(function (Builder $sub) use ($person) {
                    $sub->whereNull('person_id')
                        ->where(function (Builder $inner) use ($person) {
                            $inner->whereHas('lead.persons', fn (Builder $s) => $s->whereKey($person->id))
                                ->orWhereHas('salesLead.persons', fn (Builder $s) => $s->whereKey($person->id))
                                ->orWhereHas('order.salesLead.persons', fn (Builder $s) => $s->whereKey($person->id));
                        });
                });
        });
    }

    /**
     * Scope activity time filtering based on the managed deadline.
     */
    public function scopeScheduleTimeFilter(Builder $query, ?AppointmentTimeFilter $filter, Carbon $now): Builder
    {
        return $query
            ->when($filter === AppointmentTimeFilter::FUTURE, fn (Builder $q) => $q->where('schedule_to', '>=', $now))
            ->when($filter === AppointmentTimeFilter::PAST, fn (Builder $q) => $q->where('schedule_to', '<', $now));
    }

    /**
     * Reopen activity, schedule for next 7 days.
     */
    public function reOpen(): Activity
    {
        $this->is_done = false;
        $this->status = ActivityStatus::ACTIVE;
        $this->schedule_to = Carbon::today()->addWeek();

        return $this;
    }
}
