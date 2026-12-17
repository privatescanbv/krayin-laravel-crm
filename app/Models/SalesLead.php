<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\PipelineDefaultKeys;
use App\Models\Concerns\HasAiSummary;
use App\Traits\HasAuditTrail;
use App\Traits\SelectsBestContactPerson;
use BackedEnum;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Email\Models\Email;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Stage;
use Webkul\Lead\Models\StageProxy;
use Webkul\User\Models\User as PortalUser;

// Quote entity removed

/**
 * @mixin IdeHelperSalesLead
 */
class SalesLead extends Model
{
    use HasAiSummary, HasAuditTrail, HasFactory, SelectsBestContactPerson;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'salesleads';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'description',
        'lost_reason',
        'assessment_outcome',
        'additional_research_required',
        'closed_at',
        'pipeline_stage_id',
        'lead_id',
        'department_id',
        'user_id',
        'doctor_user_id',
        'contact_person_id',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'created_by'                   => 'integer',
        'updated_by'                   => 'integer',
        'closed_at'                    => 'date',
        'additional_research_required' => 'boolean',
    ];

    /**
     * @return bool true if department of this sales lead is hernia (own department takes precedence over lead's department).
     */
    public static function isHerniaPoli(int $salesId): bool
    {
        $salesLead = static::with('department')->find($salesId);

        return $salesLead?->getDepartment()?->isHernia() ?? false;
    }

    /**
     * Get the pipeline stage that owns the lead.
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(StageProxy::modelClass(), 'pipeline_stage_id')->withTrashed();
    }

    /**
     * Get the lead associated with the workflow.
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Label for selects/lists: sales name plus lead name in parentheses only when it adds disambiguation.
     */
    public function labelWithLeadSuffix(): string
    {
        $salesName = trim((string) ($this->name ?? ''));
        $lead = $this->lead;

        if (! $lead) {
            return $salesName !== '' ? $salesName.' (Geen lead)' : 'Geen lead';
        }

        $leadName = trim((string) ($lead->name ?? ''));

        if ($leadName === '' || $leadName === $salesName) {
            return $salesName !== '' ? $salesName : $leadName;
        }

        return $salesName.' ('.$leadName.')';
    }

    // Quote relation removed

    /**
     * Get the user associated with the workflow.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Behandelend arts (rol Arts). Optioneel, alleen Herniapoli.
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_user_id');
    }

    /**
     * Get the contact person for this sales lead.
     */
    public function contactPerson(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'contact_person_id');
    }

    public function hasContactPerson(): bool
    {
        return $this->contact_person_id !== null && $this->contactPerson()->exists();
    }

    /**
     * Get the activities associated with the workflow lead.
     */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'sales_lead_id');
    }

    /**
     * Team chat messages (doctor <-> CRM staff); separate from patient messages and notes.
     */
    public function teamChatMessages(): HasMany
    {
        return $this->hasMany(Activity::class, 'sales_lead_id')->where('type', ActivityType::TEAM_CHAT->value);
    }

    /**
     * Get the emails associated with the sales lead.
     */
    public function emails(): HasMany
    {
        return $this->hasMany(Email::class, 'sales_lead_id');
    }

    /**
     * Count open activities for this sales lead.
     */
    public function getOpenActivitiesCountAttribute(): int
    {
        if (isset($this->attributes['open_activities_count'])) {
            return (int) $this->attributes['open_activities_count'];
        }

        return (int) $this->activities()->where('is_done', 0)->count();
    }

    /**
     * Count unread emails for this sales lead.
     */
    public function getUnreadEmailsCountAttribute(): int
    {
        if (isset($this->attributes['unread_emails_count'])) {
            return (int) $this->attributes['unread_emails_count'];
        }

        return (int) $this->emails()->where('is_read', 0)->count();
    }

    /**
     * Check if this sales lead has duplicates.
     */
    public function getHasDuplicatesAttribute(): bool
    {
        return false; // Placeholder - implement duplicate detection logic if needed
    }

    /**
     * Get the count of duplicates for this sales lead.
     */
    public function getDuplicatesCountAttribute(): int
    {
        return 0; // Placeholder - implement duplicate counting logic if needed
    }

    /**
     * Get the number of rotten days for this sales lead.
     */
    public function getRottenDaysAttribute(): int
    {
        return 0; // Placeholder - implement rotten days logic if needed
    }

    /**
     * Get the days until due date for this sales lead.
     */
    public function getDaysUntilDueDateAttribute(): ?int
    {
        return null; // Placeholder - implement due date logic if needed
    }

    /**
     * Get the MRI status for this sales lead.
     */
    public function getMriStatusAttribute(): ?string
    {
        return null; // Placeholder - implement MRI status logic if needed
    }

    /**
     * Get the MRI status label for this sales lead.
     */
    public function getMriStatusLabelAttribute(): ?string
    {
        return null; // Placeholder - implement MRI status label logic if needed
    }

    /**
     * Check if this sales lead has a diagnosis form.
     */
    public function getHasDiagnosisFormAttribute(): bool
    {
        return false; // Placeholder - implement diagnosis form logic if needed
    }

    /**
     * Get the lost reason label for this sales lead.
     */
    public function getLostReasonLabelAttribute(): ?string
    {
        return LostReason::labelFor($this->lost_reason);
    }

    /**
     * Normalize lost reason assignment to allow empty strings and enums.
     */
    public function setLostReasonAttribute($value): void
    {
        if ($value === '' || $value === null) {
            $this->attributes['lost_reason'] = null;

            return;
        }

        if ($value instanceof BackedEnum) {
            $this->attributes['lost_reason'] = $value->value;

            return;
        }

        $this->attributes['lost_reason'] = $value;
    }

    /**
     * Herniapoli assessment outcome; assessment_outcome holds the outcome's immutable code.
     */
    public function assessmentOutcome(): BelongsTo
    {
        return $this->belongsTo(AssessmentOutcome::class, 'assessment_outcome', 'code');
    }

    public function setAssessmentOutcomeAttribute($value): void
    {
        $this->attributes['assessment_outcome'] = $value === '' ? null : $value;
    }

    /**
     * Persons related to this sales lead (many-to-many via saleslead_persons).
     */
    public function persons(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'saleslead_persons', 'saleslead_id', 'person_id');
    }

    /**
     * Sales the patient (Person) is linked to.
     */
    public function scopeForPerson(Builder $query, Person $person): Builder
    {
        return $query->whereHas('persons', fn (Builder $q) => $q->whereKey($person->id));
    }

    /**
     * Legacy alias to support filters like person.name used by RequestCriteria.
     * Returns the same relation as persons().
     */
    public function person()
    {
        return $this->persons();
    }

    public function defaultEmailContactPerson(): ?string
    {
        $person = $this->getContactPersonOrFirstPerson();

        return $person?->findDefaultEmail();
    }

    /**
     * Attach persons to this sales lead.
     */
    public function attachPersons(array $personIds): void
    {
        foreach ($personIds as $personId) {
            DB::table('saleslead_persons')->insertOrIgnore([
                'saleslead_id' => $this->id,
                'person_id'    => $personId,
            ]);
        }

        $this->createMissingAnamnesis($personIds);
    }

    /**
     * Sync persons to this sales lead (replace all existing).
     */
    public function syncPersons(array $personIds): void
    {
        // Remove existing relationships
        DB::table('saleslead_persons')->where('saleslead_id', $this->id)->delete();

        // Add new relationships
        if (! empty($personIds)) {
            $this->attachPersons($personIds);
        }
    }

    /**
     * Get the count of persons associated with this sales lead.
     */
    public function getPersonsCountAttribute(): int
    {
        if ($this->relationLoaded('persons')) {
            return $this->persons->count();
        }

        if (isset($this->attributes['persons_count'])) {
            return (int) $this->attributes['persons_count'];
        }

        return (int) $this->persons()->count();
    }

    /**
     * Check if this sales lead has multiple persons.
     */
    public function hasMultiplePersons(): bool
    {
        if ($this->relationLoaded('persons')) {
            return $this->persons->count() > 1;
        }

        return $this->persons()->count() > 1;
    }

    /**
     * Files of this sale that the clinic portal may show: file activities on the sale itself or on one of its
     * orders, whose document type has show_in_clinic_portal = true.
     *
     * @return Builder<ActivityFile>
     */
    public function clinicPortalFiles(): Builder
    {
        return ActivityFile::query()->whereHas('activity', fn (Builder $activity) => $activity
            ->ofType(ActivityType::FILE)
            ->visibleInClinicPortal()
            ->where(fn (Builder $scope) => $scope
                ->where('sales_lead_id', $this->id)
                ->orWhereIn('order_id', $this->orders()->select('id'))));
    }

    /**
     * Get the orders associated with this sales lead.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * SalesLeads that this sales lead refers to (e.g. Preventie referrals from Herniapoli).
     */
    public function outgoingRelations(): HasMany
    {
        return $this->hasMany(SalesLeadRelation::class, 'source_saleslead_id');
    }

    /**
     * SalesLeads that refer to this sales lead (reverse side of the relation).
     */
    public function incomingRelations(): HasMany
    {
        return $this->hasMany(SalesLeadRelation::class, 'target_saleslead_id');
    }

    /**
     * Whether this sales lead is already linked to another sales lead, in either direction
     * and regardless of relation type. We only support a single sales-to-sales relation per
     * sales lead for now, so this gates both "create linked sales" actions.
     */
    public function hasLinkedSales(): bool
    {
        return $this->outgoingRelations()->exists() || $this->incomingRelations()->exists();
    }

    /**
     * Preventie SalesLeads created from this Herniapoli sales lead.
     */
    public function linkedPreventieSales(): BelongsToMany
    {
        return $this->belongsToMany(
            SalesLead::class,
            'saleslead_relations',
            'source_saleslead_id',
            'target_saleslead_id'
        )->wherePivot('relation_type', 'preventie_referral');
    }

    /**
     * Herniapoli SalesLeads that created this Preventie sales lead.
     */
    public function linkedHerniaSales(): BelongsToMany
    {
        return $this->belongsToMany(
            SalesLead::class,
            'saleslead_relations',
            'target_saleslead_id',
            'source_saleslead_id'
        )->wherePivot('relation_type', 'preventie_referral');
    }

    /**
     * Hernia SalesLeads created from this Preventie sales lead (reverse referral).
     */
    public function referredHerniaSales(): BelongsToMany
    {
        return $this->belongsToMany(
            SalesLead::class,
            'saleslead_relations',
            'source_saleslead_id',
            'target_saleslead_id'
        )->wherePivot('relation_type', 'hernia_referral');
    }

    /**
     * Preventie SalesLeads that created this Hernia sales lead (reverse referral).
     */
    public function referredFromPreventieSales(): BelongsToMany
    {
        return $this->belongsToMany(
            SalesLead::class,
            'saleslead_relations',
            'target_saleslead_id',
            'source_saleslead_id'
        )->wherePivot('relation_type', 'hernia_referral');
    }

    /**
     * Copy persons and contact person from a lead to this sales lead.
     */
    public function copyFromLead(Lead $lead): void
    {
        // Copy persons
        if ($lead->persons()->count() > 0) {
            $personIds = $lead->persons()->pluck('persons.id')->toArray();
            $this->syncPersons($personIds);
        }

        // Copy contact person
        if ($lead->contact_person_id) {
            $this->update(['contact_person_id' => $lead->contact_person_id]);
        }
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function getDepartment(): ?Department
    {
        return $this->department ?? $this->lead?->department;
    }

    /**
     * Anamnesis records linked directly to this sales lead (via anamnesis.sales_id).
     */
    public function anamnesisRecords(): HasMany
    {
        return $this->hasMany(Anamnesis::class, 'sales_id');
    }

    /**
     * Get the anamnesis records associated with the lead.
     */
    public function getAnamnesisAttribute()
    {
        try {
            return Anamnesis::query()
                ->where('sales_id', $this->id)
                ->when(
                    ! empty($this->lead_id),
                    fn ($query) => $query->orWhere('lead_id', $this->lead_id)
                )
                ->with('gvlForms')
                ->get();
        } catch (Exception $e) {
            Log::warning('Could not load anamnesis for sales', ['sales_id' => $this->id, 'error' => $e->getMessage()]);

            return collect();
        }
    }

    /**
     * Sales die een arts in het kliniekportaal mag zien: toegekend aan de arts, in de Herniapoli-salespipeline
     * en in een stage die zichtbaar is voor de rol van de arts.
     */
    public function scopeForPortalDoctor($query, PortalUser $doctor)
    {
        $visibleStages = Stage::query()
            ->where('lead_pipeline_id', PipelineDefaultKeys::PIPELINE_HERNIA_SALES_ID->value)
            ->visibleForRole($doctor->role_id)
            ->select('id');

        return $query->where('doctor_user_id', $doctor->id)->whereIn('pipeline_stage_id', $visibleStages);
    }

    /**
     * Alleen afgeronde (fase is_won of is_lost) of juist alleen open sales.
     */
    public function scopeClosedStage($query, bool $closed = true)
    {
        $closedStages = Stage::query()->where(fn ($q) => $q->where('is_won', true)->orWhere('is_lost', true))->select('id');

        return $closed
            ? $query->whereIn('pipeline_stage_id', $closedStages)
            : $query->whereNotIn('pipeline_stage_id', $closedStages);
    }

    /**
     * Zoekt op voor- en/of achternaam van één gekoppelde persoon: elk woord moet in de voor- of achternaam
     * voorkomen (deelwoorden, hoofdletterongevoelig). Leeg zoekwoord filtert niet.
     */
    public function scopeWherePersonNameMatches($query, ?string $term)
    {
        $words = preg_split('/\s+/', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY);

        if (! $words) {
            return $query;
        }

        return $query->whereHas('persons', function ($persons) use ($words) {
            foreach ($words as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $persons->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like));
            }
        });
    }

    /**
     * Adds `stage_entered_at`: the newest "Status gewijzigd" audit activity that moved this sale into its
     * current stage. Null when no such activity exists (e.g. created in this stage and never moved, or moved
     * before the audit trail existed): updated_at is no substitute, any dossier edit changes it.
     */
    public function scopeWithStageEnteredAt($query)
    {
        return $query->addSelect([
            'salesleads.*',
            'stage_entered_at' => Activity::query()
                ->select('created_at')
                ->whereColumn('sales_lead_id', 'salesleads.id')
                ->where('type', ActivityType::SYSTEM->value)
                ->where('title', 'Status gewijzigd')
                ->whereColumn('additional->new->value', 'salesleads.pipeline_stage_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(1),
        ]);
    }

    public function scopeResolveDepartment($query, int $salesId)
    {
        return $query
            ->join('leads', 'salesleads.lead_id', '=', 'leads.id')
            ->join('departments', 'leads.department_id', '=', 'departments.id')
            ->where('salesleads.id', $salesId)
            ->value('departments.name');
    }

    /**
     * Default organization for an order form: the lead's organization first, otherwise the
     * organization of {@see getContactPersonOrFirstPerson()} when set.
     */
    public function resolveDefaultOrganizationForOrder(): ?Organization
    {
        $this->loadMissing(['lead.organization']);

        if ($this->lead?->organization_id) {
            return $this->lead->organization;
        }

        $person = $this->getContactPersonOrFirstPerson();

        if ($person?->organization_id) {
            $person->loadMissing('organization');

            return $person->organization;
        }

        return null;
    }

    /**
     * Resolve the effective anamnesis per person for this sales lead.
     * Per person: sales-level override wins over lead-level.
     */
    public function resolveAnamnesisPerPerson(): Collection
    {
        $allAnamneses = $this->anamnesis;
        $persons = $this->persons;

        return $persons->mapWithKeys(function ($person) use ($allAnamneses) {
            $personAnamneses = $allAnamneses->where('person_id', $person->id);

            $effective = $personAnamneses->firstWhere(fn ($a) => $a->sales_id && ! $a->order_id)
                ?? $personAnamneses->firstWhere(fn ($a) => $a->lead_id && ! $a->sales_id && ! $a->order_id);

            return [$person->id => [
                'person'       => $person,
                'anamnesis'    => $effective,
                'source'       => $effective?->source_level ?? 'lead',
                'has_override' => $effective?->sales_id === $this->id,
            ]];
        });
    }

    protected function getLeadForScoring(): ?Lead
    {
        return $this->lead;
    }

    /**
     * Create missing anamnesis records for this sales lead and the given person IDs.
     * Uses firstOrCreate to prevent duplicates.
     */
    private function createMissingAnamnesis(array $personIds): void
    {
        $existingPersonIds = $this->lead->persons
            ->pluck('id')
            ->all();
        $missingPersonIds = array_diff($personIds, $existingPersonIds);
        foreach ($missingPersonIds as $personId) {
            $personName = Person::findOrFail($personId)->name;
            try {
                Anamnesis::firstOrCreate(
                    [
                        'sales_id'  => $this->id,
                        'person_id' => $personId,
                    ],
                    [
                        'id'         => (string) Str::uuid(),
                        'name'       => 'Anamnese voor '.$personName,
                        'created_by' => auth()->id() ?? $this->user_id ?? 1,
                        'updated_by' => auth()->id() ?? $this->user_id ?? 1,
                    ]
                );
            } catch (Exception $e) {
                Log::error('Failed to create anamnesis for saleslead-person combination', [
                    'sales_id'  => $this->id,
                    'person_id' => $personId,
                    'error'     => $e->getMessage(),
                ]);
            }
        }
    }
}
