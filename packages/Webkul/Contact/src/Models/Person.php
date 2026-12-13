<?php

namespace Webkul\Contact\Models;

use App\Casts\EncryptedString;
use App\Enums\PersonGender;
use App\Enums\PersonSalutation;
use App\Enums\PreferredLanguage;
use App\Models\Address;
use App\Models\Anamnesis;
use App\Models\Concerns\HasAiSummary;
use App\Models\Concerns\TracksInsuranceHistory;
use App\Models\HealthInsurer;
use App\Models\PatientMessage;
use App\Models\SalesLead;
use App\Traits\HasDefaultContactInfo;
use BackedEnum;
use Exception;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Activity\Traits\LogsActivity;
use Webkul\Attribute\Traits\CustomAttribute;
use Webkul\Contact\Contracts\Person as PersonContract;
use Webkul\Contact\Database\Factories\PersonFactory;
use Webkul\Contact\Traits\HasPersonName;
use Webkul\Lead\Models\Lead;
use Webkul\Tag\Models\TagProxy;
use Webkul\User\Models\UserProxy;

class Person extends Model implements PersonContract
{
    use CustomAttribute, HasAiSummary, HasDefaultContactInfo, HasFactory, HasPersonName, LogsActivity, SoftDeletes, TracksInsuranceHistory;

    /** Attributes with an insurance history (see TracksInsuranceHistory). */
    protected array $insuranceAttributes = ['health_insurer_id', 'insurance_policy_number'];

    /** Columns whose activity log entry only says that the field changed, never a value. */
    protected static array $activityFieldOnlyColumns = ['health_insurer_id', 'insurance_policy_number'];

    /** Secret columns => number of trailing characters the activity log may show. */
    protected static array $activityMaskedColumns = ['national_identification_number' => 3, 'password' => 0];

    protected static array $activityColumnLabels = [
        'national_identification_number' => 'BSN',
        'password'                       => 'Portaalwachtwoord',
        'health_insurer_id'              => 'Zorgverzekeraar',
        'insurance_policy_number'        => 'Polisnummer',
    ];

    /**
     * Database columns required to compute the name accessor (getNameAttribute).
     * Keep in sync with getNameAttribute whenever that method changes.
     */
    const NAME_FIELDS = [
        'first_name',
        'lastname_prefix',
        'last_name',
        'married_name_prefix',
        'married_name',
        'is_active',
    ];

    /**
     * Default attribute values.
     *
     * New persons should be active by default unless explicitly deactivated.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Table name.
     *
     * @var string
     */
    protected $table = 'persons';

    /**
     * Eager loading.
     *
     * @var string
     */
    protected $with = 'organization';

    /**
     * The attributes that are castable.
     *
     * @var array
     */
    protected $casts = [
        'emails'                              => 'array',
        'phones'                              => 'array',
        'date_of_birth'                       => 'date',
        'gender'                              => PersonGender::class,
        'salutation'                          => PersonSalutation::class,
        'is_active'                           => 'boolean',
        'has_duplicates'                      => 'boolean',
        'preferred_language'                  => PreferredLanguage::class,
        'national_identification_number'      => EncryptedString::class,
        'health_insurer_id'                   => 'integer',
        'insurance_policy_number'             => EncryptedString::class,
        'onboarding_completed_at'             => 'datetime',
        'patient_portal_notify_scheduled_at'  => 'datetime',
        'patient_portal_last_notify_email_at' => 'datetime',
    ];

    /**
     * Attributes that should be hidden from array/json casts.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'insurance_policy_number',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'emails',
        'phones',
        'job_title',
        'user_id',
        'organization_id',
        'external_id',
        'salutation',
        'first_name',
        'last_name',
        'lastname_prefix',
        'married_name',
        'married_name_prefix',
        'initials',
        'date_of_birth',
        'gender',
        'created_by',
        'updated_by',
        'keycloak_user_id',
        'is_active',
        'password',
        'national_identification_number',
        'health_insurer_id',
        'insurance_policy_number',
        'address_id',
        'preferred_language',
        'onboarding_completed_at',
        'patient_portal_notify_scheduled_at',
        'patient_portal_last_notify_email_at',
        'general_practitioner_name',
        'general_practitioner_practice',
        'general_practitioner_phone',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
    ];

    /**
     * Create a new factory instance for the model.
     *
     * @return Factory
     */
    protected static function newFactory()
    {
        return PersonFactory::new();
    }

    /**
     * An empty select means "no insurer".
     */
    public function setHealthInsurerIdAttribute(mixed $value): void
    {
        $this->attributes['health_insurer_id'] = $value === null || $value === '' ? null : (int) $value;
    }

    public function healthInsurer(): BelongsTo
    {
        return $this->belongsTo(HealthInsurer::class, 'health_insurer_id');
    }

    /**
     * Capitalize first character of first name.
     */
    public function setFirstNameAttribute($value): void
    {
        $this->attributes['first_name'] = $value !== null ? Str::ucfirst($value) : null;
    }

    /**
     * Capitalize first character of last name.
     */
    public function setLastNameAttribute($value): void
    {
        $this->attributes['last_name'] = $value !== null ? Str::ucfirst($value) : null;
    }

    /**
     * Lowercase lastname prefix.
     */
    public function setLastnamePrefixAttribute($value): void
    {
        $this->attributes['lastname_prefix'] = $value !== null ? Str::lower($value) : null;
    }

    /**
     * Capitalize first character of married name.
     */
    public function setMarriedNameAttribute($value): void
    {
        $this->attributes['married_name'] = $value !== null ? Str::ucfirst($value) : null;
    }

    /**
     * Lowercase married name prefix.
     */
    public function setMarriedNamePrefixAttribute($value): void
    {
        $this->attributes['married_name_prefix'] = $value !== null ? Str::lower($value) : null;
    }

    /**
     * Normalize gender assignment to allow empty strings and enums.
     */
    public function setGenderAttribute($value): void
    {
        if ($value === '' || $value === null) {
            $this->attributes['gender'] = null;

            return;
        }

        if ($value instanceof BackedEnum) {
            $this->attributes['gender'] = $value->value;

            return;
        }

        $this->attributes['gender'] = $value;
    }

    /**
     * Encrypt and store the portal password, keeping plaintext temporarily for observers.
     */
    public function setPasswordAttribute($value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['password'] = null;
            unset($this->attributes['_plaintext_password']);

            return;
        }

        $this->attributes['_plaintext_password'] = $value;
        $this->attributes['password'] = Crypt::encryptString($value);
    }

    /**
     * Provide the plaintext password to observers when available.
     */
    public function getPlaintextPassword(): ?string
    {
        if (isset($this->attributes['_plaintext_password'])) {
            return $this->attributes['_plaintext_password'];
        }

        return $this->getDecryptedPassword();
    }

    /**
     * Decrypt the stored portal password (if any).
     */
    public function getDecryptedPassword(): ?string
    {
        if (empty($this->attributes['password'])) {
            return null;
        }

        try {
            return Crypt::decryptString($this->attributes['password']);
        } catch (Exception $e) {
            Log::warning('Failed to decrypt person portal password', [
                'person_id' => $this->id,
                'error'     => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Normalize preferred_language assignment to allow empty strings and enums.
     */
    public function setPreferredLanguageAttribute($value): void
    {
        if ($value === '' || $value === null) {
            $this->attributes['preferred_language'] = null;

            return;
        }

        if ($value instanceof BackedEnum) {
            $this->attributes['preferred_language'] = $value->value;

            return;
        }

        $this->attributes['preferred_language'] = $value;
    }

    /**
     * Normalize salutation assignment to allow empty strings and enums.
     */
    public function setSalutationAttribute($value): void
    {
        if ($value === '' || $value === null) {
            $this->attributes['salutation'] = null;

            return;
        }

        if ($value instanceof BackedEnum) {
            $this->attributes['salutation'] = $value->value;

            return;
        }

        $this->attributes['salutation'] = $value;
    }

    public function hasPortalAccount(): bool
    {
        return ! empty($this->keycloak_user_id);
    }

    /**
     * Get the user that owns the lead.
     */
    public function user()
    {
        return $this->belongsTo(UserProxy::modelClass());
    }

    /**
     * Get the user who created the person.
     */
    public function createdBy()
    {
        return $this->belongsTo(UserProxy::modelClass(), 'created_by');
    }

    /**
     * Get the user who last updated the person.
     */
    public function updatedBy()
    {
        return $this->belongsTo(UserProxy::modelClass(), 'updated_by');
    }

    /**
     * Get the organization that owns the person.
     *
     * @return BelongsTo
     */
    public function organization()
    {
        return $this->belongsTo(OrganizationProxy::modelClass());
    }

    /**
     * Get activities linked directly via person_id FK.
     */
    public function primaryActivities()
    {
        return $this->hasMany(ActivityProxy::modelClass(), 'person_id');
    }

    /**
     * Get all leads gekoppeld aan deze persoon (repository-based).
     */
    public function getLeadsAttribute()
    {
        try {
            return Lead::whereIn('id',
                DB::table('lead_persons')->where('person_id', $this->id)->pluck('lead_id')
            )->get();
        } catch (Exception $e) {
            Log::warning('Could not load leads for person', ['person_id' => $this->id, 'error' => $e->getMessage()]);

            return collect();
        }
    }

    /**
     * Get all sales leads gekoppeld aan deze persoon.
     */
    public function getSalesLeadsAttribute()
    {
        try {
            return SalesLead::whereIn('id',
                DB::table('saleslead_persons')->where('person_id', $this->id)->pluck('saleslead_id')
            )->get();
        } catch (Exception $e) {
            Log::warning('Could not load sales leads for person', ['person_id' => $this->id, 'error' => $e->getMessage()]);

            return collect();
        }
    }

    /**
     * The tags that belong to the person.
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(TagProxy::modelClass(), 'person_tags');
    }

    /**
     * Activities linked directly via person_id (notes, system audit trail, etc.).
     */
    public function activities()
    {
        return $this->hasMany(ActivityProxy::modelClass(), 'person_id');
    }

    /**
     * Get the address that belongs to the person.
     */
    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /**
     * Get all anamnesis records for this person.
     */
    public function anamnesis()
    {
        return $this->hasMany(Anamnesis::class, 'person_id');
    }

    /**
     * Get the patient messages for the person.
     */
    public function patientMessages()
    {
        return $this->hasMany(PatientMessage::class, 'person_id');
    }

    /**
     * Get the full name attribute. use as name presentation within CRM for employee
     */
    public function getNameAttribute($value): string
    {
        $parts = [];

        if ($this->first_name) {
            $parts[] = trim($this->first_name);
        }
        $parts = array_merge($parts, $this->getFullLastNameParts());

        if (! $this->is_active) {
            $parts[] = '[Inactief]';
        }

        return implode(' ', array_filter($parts));
    }

    /**
     * Patient-facing salutation: "Geachte Dhr. F. van Delft"
     * Format: Geachte {salutation} {first initial}. {full last name}
     */
    public function getNamePatientAttribute(): string
    {
        $parts = [];

        if ($this->salutation) {
            $parts[] = $this->salutation->value;
        }

        if ($this->initials) {
            $parts[] = $this->initials;
        }

        $parts = array_merge($parts, $this->getFullLastNameParts());

        return implode(' ', array_filter($parts));
    }

    /**
     * Calculate and return the age of the person based on date_of_birth
     */
    public function getAgeAttribute(): ?int
    {
        if (! $this->date_of_birth) {
            return null;
        }

        return $this->date_of_birth->age;
    }

    /**
     * Ensure temporary attributes are removed before update.
     */
    protected function performUpdate($query)
    {
        if (isset($this->attributes['_plaintext_password'])) {
            unset($this->attributes['_plaintext_password']);
        }

        return parent::performUpdate($query);
    }

    /**
     * Ensure temporary attributes are removed before insert.
     */
    protected function performInsert($query)
    {
        if (isset($this->attributes['_plaintext_password'])) {
            unset($this->attributes['_plaintext_password']);
        }

        return parent::performInsert($query);
    }
}
