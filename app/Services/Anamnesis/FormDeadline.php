<?php

namespace App\Services\Anamnesis;

use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * Uiterste invuldatum van een formulier (#732).
 *
 * Deadline = lokale kalenderdatum van aanmaak + het ingestelde aantal dagen, om 23:59 lokale tijd. De termijn
 * staat per formuliertype onder Instellingen → Configuratie → Formulieren → Uiterste invuldatum. Leeg of 0 betekent
 * geen deadline; een nooit opgeslagen instelling gebruikt de standaard van het veld. Een verlopen deadline is alleen
 * een signaal: de patiënt kan blijven invullen en status, actief formulier en kliniekverzending veranderen niet.
 */
class FormDeadline
{
    public const CONFIG_PREFIX = 'forms.deadline.days.';

    /** Onderwerp van de auditregel bij het wijzigen van de instelling (geen entity-FK). */
    public const AUDIT_SUBJECT = 'form_deadline_setting';

    /** Hoogste termijn: houdt de datum opslaanbaar en voorkomt tikfouten als 14000. */
    public const MAX_DAYS = 3650;

    public const VALIDATION = 'integer|min:0|max:'.self::MAX_DAYS;

    private const DEADLINE_HOUR = 23;

    private const DEADLINE_MINUTE = 59;

    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly GvlAuditLogger $auditLogger,
    ) {}

    /**
     * De formuliertypen met een eigen instelling: de vier actuele portaaltypen (het historische
     * diagnosetype `herniapoli` wordt niet meer aangemaakt en krijgt geen instelling).
     *
     * @return list<FormType>
     */
    public static function types(): array
    {
        return array_map(fn (string $value) => FormType::from($value), FormType::patientPortalValues());
    }

    /**
     * Leesbare waarde voor het logboek.
     */
    public static function label(?CarbonInterface $deadline): string
    {
        return $deadline?->setTimezone(config('app.timezone'))->format('d-m-Y H:i') ?? 'geen deadline';
    }

    private static function daysLabel(?int $days): string
    {
        return $days === null ? 'geen deadline' : "{$days} dagen";
    }

    /**
     * Ingestelde termijn in dagen, of null als er voor dit type geen deadline geldt.
     */
    public function days(FormType $type): ?int
    {
        if (! in_array($type, self::types(), true)) {
            return null;
        }

        $value = core()->getConfigData(self::CONFIG_PREFIX.$type->value);

        if ($value === null || $value === '') {
            return null;
        }

        $isWholeNumber = is_int($value) || (is_string($value) && ctype_digit($value));

        if (! $isWholeNumber || (int) $value > self::MAX_DAYS) {
            // Kan alleen buiten het scherm om ontstaan. Niet stil als "geen deadline" lezen: de standaard geldt.
            Log::warning('FormDeadline: ongeldige termijn in de configuratie, standaard gebruikt', ['type' => $type->value]);

            $value = core()->getConfigField(self::CONFIG_PREFIX.$type->value)['default'] ?? null;
        }

        return (int) $value > 0 ? (int) $value : null;
    }

    /**
     * Huidige termijn per type (type-waarde => dagen of null).
     *
     * @return array<string, ?int>
     */
    public function settings(): array
    {
        $settings = [];

        foreach (self::types() as $type) {
            $settings[$type->value] = $this->days($type);
        }

        return $settings;
    }

    /**
     * Deadline voor een formulier dat op dit moment wordt aangemaakt, of null als het type geen termijn heeft.
     */
    public function forCreation(FormType $type, CarbonInterface $createdAt): ?CarbonImmutable
    {
        $days = $this->days($type);

        if ($days === null) {
            return null;
        }

        return CarbonImmutable::instance($createdAt)
            ->setTimezone(config('app.timezone'))
            ->startOfDay()
            ->addDays($days)
            ->setTime(self::DEADLINE_HOUR, self::DEADLINE_MINUTE);
    }

    /**
     * Een gekozen kalenderdatum (Y-m-d, lokaal) eindigt om 23:59 lokale tijd.
     */
    public function endOfLocalDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, config('app.timezone'))
            ->setTime(self::DEADLINE_HOUR, self::DEADLINE_MINUTE);
    }

    /**
     * Verlopen: open formulier waarvan het tijdstip strikt voorbij is.
     */
    public function isExpired(AnamnesisGvlForm $form, ?CarbonInterface $now = null): bool
    {
        return $form->isOpen()
            && $form->deadline_at !== null
            && ($now ?? now())->greaterThan($form->deadline_at);
    }

    /**
     * Recht dat nodig is om de deadline te wijzigen: wijzigrecht op het dossier waar het formulier bij hoort.
     */
    public function editPermission(?Anamnesis $anamnesis): string
    {
        return match (true) {
            (bool) $anamnesis?->order_id => 'orders.edit',
            (bool) $anamnesis?->sales_id => 'sales-leads.edit',
            (bool) $anamnesis?->lead_id  => 'leads.edit',
            default                      => 'contacts.persons.edit',
        };
    }

    /**
     * Wijzigrecht op het dossier én binnen de gebruikers- of groepsscope van de medewerker: wie alleen eigen (of
     * groeps-)leads ziet, wijzigt ook geen deadline op een dossier van een collega. Personen zijn in de CRM niet
     * eigenaar-gebonden, dus daar telt alleen het recht.
     *
     * @param  bool  $lockDossier  binnen een transactie: vergrendel het dossier, zodat de eigenaar niet wisselt
     */
    public function mayEdit(?Anamnesis $anamnesis, bool $lockDossier = false): bool
    {
        return $anamnesis !== null
            && bouncer()->hasPermission($this->editPermission($anamnesis))
            && $this->ownerIsAccessible($anamnesis, $lockDossier);
    }

    /**
     * Gegevens voor het veld "Invullen vóór" in de formulierenlijsten (anamnese, order, sales).
     *
     * @return array{show_deadline: bool, deadline_date: ?string, deadline_label: ?string, is_expired: bool, can_edit_deadline: bool, deadline_url: string}
     */
    public function viewData(AnamnesisGvlForm $form, Anamnesis $anamnesis): array
    {
        // Eén plek voor alle formulierenlijsten: inzage alleen vastgelegd tijdens impersonation.
        $this->auditLogger->formsViewed($anamnesis);

        return [
            'show_deadline'     => $form->isOpen(),
            'deadline_date'     => $form->deadline_at?->format('Y-m-d'),
            'deadline_label'    => $form->deadline_at?->format('d-m-Y H:i'),
            'is_expired'        => $this->isExpired($form),
            'can_edit_deadline' => $form->isOpen() && $this->mayEdit($anamnesis),
            'deadline_url'      => route('admin.anamnesis.gvl-form.deadline', [$anamnesis->id, $form->id]),
        ];
    }

    /**
     * Eén logboekregel per formuliertype waarvan de effectieve termijn veranderde. Leeg en 0 zijn gelijkwaardig.
     *
     * @param  array<string, ?int>  $before  uitkomst van settings() vóór het opslaan
     */
    public function logSettingChanges(array $before): void
    {
        $userId = auth()->guard('user')->id();

        foreach ($this->settings() as $typeValue => $days) {
            $old = $before[$typeValue] ?? null;

            if ($old === $days) {
                continue;
            }

            $type = FormType::from($typeValue);
            $oldLabel = self::daysLabel($old);
            $newLabel = self::daysLabel($days);

            Activity::recordAudit(fn () => $this->activityRepository->createSystem([
                'title'      => $old !== null && $days !== null
                    ? "Deadline {$type->label()} gewijzigd: {$old} → {$days} dagen"
                    : "Deadline {$type->label()} gewijzigd: {$oldLabel} → {$newLabel}",
                'user_id'    => $userId,
                'additional' => [
                    'audit'        => Activity::AUDIT_FORM_DEADLINE_SETTING,
                    'subject_type' => self::AUDIT_SUBJECT,
                    'subject_id'   => $typeValue,
                    'action'       => 'updated',
                    'attribute'    => "Uiterste invuldatum {$type->label()}",
                    'old'          => ['value' => $old, 'label' => $oldLabel],
                    'new'          => ['value' => $days, 'label' => $newLabel],
                    // Actor, kanaal, tijdstip en tijdens impersonation ook de nagebootste persoon (alleen id's).
                    ...$this->auditLogger->auditContext(),
                ],
            ]));
        }
    }

    /**
     * `null` van de bouncer betekent globale toegang; een (ook lege) lijst is een scope. Een groepsgebruiker zonder
     * groepsleden of een dossier zonder eigenaar valt dus buiten de scope, net als in de lead-, sales- en
     * orderschermen (alleen een toegewezen eigenaar binnen de scope telt).
     */
    private function ownerIsAccessible(Anamnesis $anamnesis, bool $lockDossier): bool
    {
        $authorizedUserIds = bouncer()->getAuthorizedUserIds();
        $hasDossier = $anamnesis->order_id || $anamnesis->sales_id || $anamnesis->lead_id;

        if ($authorizedUserIds === null && ! $lockDossier) {
            return true;
        }

        $relation = match (true) {
            (bool) $anamnesis->order_id => $anamnesis->order(),
            (bool) $anamnesis->sales_id => $anamnesis->sales(),
            (bool) $anamnesis->lead_id  => $anamnesis->lead(),
            default                     => null,
        };

        $dossier = $relation?->when($lockDossier, fn ($query) => $query->lockForUpdate())->first(['id', 'user_id']);

        if ($dossier === null) {
            // Persoonsniveau: niet eigenaar-gebonden. Verdwenen dossier: geen toegang.
            return ! $hasDossier;
        }

        if ($authorizedUserIds === null) {
            return true;
        }

        return $dossier->user_id !== null
            && in_array((int) $dossier->user_id, array_map('intval', (array) $authorizedUserIds), true);
    }
}
