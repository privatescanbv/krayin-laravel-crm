<?php

namespace App\Services\Anamnesis;

use App\Enums\ActivityType;
use App\Enums\EntityType;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * Writes a system activity ("wijzigingslogboek") whenever a GVL form is created,
 * removed, or completed, so employees can validate afterwards who did what and when.
 *
 * The log is attached to the record the anamnesis itself is coupled to
 * (order -> sales lead -> lead -> person), so the entry shows up where the
 * action was performed rather than on some unrelated open order.
 */
class GvlAuditLogger
{
    /** Onderwerp van een inzageregel (geen entity-FK, zie {@see formsViewed()}). */
    public const SUBJECT_ANAMNESIS = 'anamnesis';

    /** Onderwerpen van een inzageregel van de deadlinehistorie (zie {@see deadlineHistoryViewed()}). */
    public const SUBJECT_AUDIT_LOG = 'audit_log';

    public const SUBJECT_ACTIVITY = 'activity';

    /** Request-attribuut met de anamneses waarvan de inzage al is vastgelegd: één regel per scherm, niet per lijst. */
    private const VIEWED_ATTRIBUTE = 'gvl_audit.viewed_anamnesis_ids';

    public function __construct(
        private readonly ActivityRepository $activityRepository,
    ) {}

    /**
     * @param  'aangemaakt'|'verwijderd'|'ingetrokken'|'afgerond'|'overgenomen'|'verplaatst'|'gewijzigd'|'status gewijzigd'|'achteraf vastgelegd'|'antwoorden opgehaald'|'antwoorden verwijderd'  $verb
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function log(AnamnesisGvlForm $form, string $verb, array $changes = []): ?Activity
    {
        $anamnesis = $form->anamnesis()->with('person')->first();

        if ($anamnesis === null) {
            return null; // anamnesis already gone — nothing to attach to
        }

        $typeLabel = $form->gvl_form_type?->label() ?? 'GVL-formulier';
        $personName = $anamnesis->person?->name ?? 'onbekend';

        $fk = $this->entityKey($anamnesis);

        return $this->activityRepository->createSystem(array_merge($fk, [
            'title'      => sprintf('%s %s: %s', $typeLabel, $verb, $personName),
            'user_id'    => auth()->guard('user')->id(),
            'comment'    => $form->auditNote,
            'additional' => array_filter([
                'gvl_form_record_id' => $form->id,
                'gvl_form_id'        => $form->gvl_form_id,
                'gvl_form_type'      => $form->gvl_form_type?->value,
                'anamnesis_id'       => $anamnesis->id,
                'anamnesis_level'    => $anamnesis->order_id ? 'order' : ($anamnesis->sales_id ? 'sales' : 'lead'),
                'person_id'          => $anamnesis->person_id,
                'lead_id'            => $anamnesis->lead_id,
                'sales_id'           => $anamnesis->sales_id,
                'order_id'           => $anamnesis->order_id,
                'actor'              => $this->actor(),
                'impersonating'      => $this->auditContext()['impersonating'] ?? null,
                'changes'            => $changes,
            ], fn (mixed $value) => $value !== null && $value !== []),
        ]));
    }

    /**
     * "deadline gewijzigd" (#732) als afgeschermde, append-only auditregel in een hashketen (`additional.audit =
     * form_deadline`, {@see FormAuditChain}): alleen global admins zien de volledige regel. Zonder entity-FK (generieke
     * activiteitenlijsten en samenvoegen raken hem dan niet); het dossier staat in `subject_type`/`subject_id`, en het
     * dossierlogboek toont dossierbevoegden dezelfde regel geminimaliseerd ({@see minimizeForDossier()}). Alleen wat
     * nodig is: formulierkoppeling, type, dossier, oude en nieuwe datum, actor (tijdens impersonation ook de
     * nagebootste persoon) en tijdstip; geen patiëntnaam, geen formulierinhoud. De regel blijft staan als de
     * formulierregel later wordt opgeschoond.
     */
    public function deadlineChanged(AnamnesisGvlForm $form, ?CarbonInterface $old, ?CarbonInterface $new): ?Activity
    {
        $anamnesis = $form->anamnesis()->first();

        if ($anamnesis === null) {
            return null;
        }

        $oldLabel = FormDeadline::label($old);
        $newLabel = FormDeadline::label($new);

        return Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => sprintf('%s deadline gewijzigd: %s → %s', $form->gvl_form_type?->label() ?? 'Formulier', $oldLabel, $newLabel),
            'user_id'    => auth()->guard('user')->id(),
            'additional' => [
                'audit'              => Activity::AUDIT_FORM_DEADLINE,
                'action'             => 'deadline_updated',
                ...$this->dossierSubject($anamnesis),
                'gvl_form_record_id' => $form->id,
                'gvl_form_type'      => $form->gvl_form_type?->value,
                'anamnesis_id'       => $anamnesis->id,
                'attribute'          => 'Invullen vóór',
                'old'                => ['value' => $old?->toIso8601String(), 'label' => $oldLabel],
                'new'                => ['value' => $new?->toIso8601String(), 'label' => $newLabel],
                ...$this->auditContext(),
            ],
        ]));
    }

    /**
     * Inzage van de formulierenlijst (met deadlines) wordt alleen tijdens een impersonation-sessie vastgelegd, met
     * de medewerker en de nagebootste persoon of gebruiker (alleen id's). Afgeschermd (`additional.audit = forms`):
     * alleen global admins zien deze regels. Zonder entity-FK, anders loopt het logboek van het dossier vol.
     */
    public function formsViewed(Anamnesis $anamnesis): ?Activity
    {
        $viewed = request()->attributes->get(self::VIEWED_ATTRIBUTE, []);

        if (! $this->impersonating() || in_array($anamnesis->id, $viewed, true)) {
            return null;
        }

        request()->attributes->set(self::VIEWED_ATTRIBUTE, [...$viewed, $anamnesis->id]);

        return Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => 'Formulieren ingezien: anamnese #'.$anamnesis->id,
            'user_id'    => auth()->guard('user')->id(),
            'additional' => [
                'audit'        => Activity::AUDIT_FORMS,
                'action'       => 'viewed',
                'subject_type' => self::SUBJECT_ANAMNESIS,
                'subject_id'   => $anamnesis->id,
                ...$this->auditContext(),
            ],
        ]));
    }

    /**
     * Inzage van de deadlinehistorie (het logboek, één deadline-auditregel of het logboek van een dossier met
     * deadlineregels), alleen tijdens impersonation en met beide actor-id's. Valt onder inzage (`forms`, eigen
     * bewaartermijn), niet onder de deadlinehistorie zelf. Eén plek beslist dit; de schermen roepen alleen deze
     * methode aan.
     *
     * @param  self::SUBJECT_AUDIT_LOG|self::SUBJECT_ACTIVITY|string  $subjectType  of het dossiertype (EntityType)
     */
    public function deadlineHistoryViewed(string $subjectType, int|string|null $subjectId = null): ?Activity
    {
        if (! $this->impersonating()) {
            return null;
        }

        return Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => match ($subjectType) {
                self::SUBJECT_ACTIVITY  => "Logboekregel #{$subjectId} ingezien",
                self::SUBJECT_AUDIT_LOG => 'Logboek ingezien',
                default                 => "Wijzigingslogboek {$subjectType} #{$subjectId} ingezien",
            },
            'user_id'    => auth()->guard('user')->id(),
            'additional' => [
                'audit'        => Activity::AUDIT_FORMS,
                'action'       => 'history_viewed',
                'subject_type' => $subjectType,
                'subject_id'   => $subjectId,
                ...$this->auditContext(),
            ],
        ]));
    }

    /**
     * Id's van de deadlinewijzigingen van de gegeven dossiers, voor het dossierlogboek.
     *
     * @param  array<string, list<int|string>>  $subjects  dossiertype (EntityType-waarde) => id's
     * @return list<int>
     */
    public function deadlineEntryIdsFor(array $subjects): array
    {
        $subjects = array_filter(array_map(fn (iterable $ids) => collect($ids)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all(), $subjects));

        if ($subjects === []) {
            return [];
        }

        return DB::table('activities')
            ->where('type', ActivityType::SYSTEM->value)
            ->where('additional->audit', Activity::AUDIT_FORM_DEADLINE)
            ->where('additional->action', 'deadline_updated')
            ->where(function ($query) use ($subjects) {
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn ($subject) => $subject->where('additional->subject_type', $type)->whereIn('additional->subject_id', $ids));
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Dossierlogboek: wie geen global admin is, ziet van een deadlinewijziging alleen dát de deadline van een
     * formuliertype is gewijzigd, met actor en tijdstip; geen oude of nieuwe datum en geen ruwe `additional`.
     * Alleen in het geheugen: de opgeslagen auditregel verandert niet. Tijdens impersonation wordt de inzage van
     * het logboek met deze regels vastgelegd.
     *
     * @param  iterable<Activity>  $activities
     * @param  array{0: string, 1: int|string}|null  $dossier  dossiertype en -id voor de inzageregel
     */
    public function minimizeForDossier(iterable $activities, ?array $dossier = null): void
    {
        $isGlobalAdmin = (bool) auth()->guard('user')->user()?->isGlobalAdmin();
        $hasDeadlineEntries = false;

        foreach ($activities as $activity) {
            if (($activity->additional['audit'] ?? null) !== Activity::AUDIT_FORM_DEADLINE) {
                continue;
            }

            $hasDeadlineEntries = true;

            if ($isGlobalAdmin) {
                continue;
            }

            $type = FormType::tryFrom((string) ($activity->additional['gvl_form_type'] ?? ''));

            $activity->setRawAttributes([
                ...$activity->getAttributes(),
                'title'      => sprintf('%s deadline gewijzigd', $type?->label() ?? 'Formulier'),
                'comment'    => null,
                'additional' => null,
            ]);
        }

        if ($hasDeadlineEntries && $dossier !== null) {
            $this->deadlineHistoryViewed($dossier[0], $dossier[1]);
        }
    }

    /**
     * Gemeenschappelijke auditmetadata: actor als momentopname, kanaal, ip, tijdstip (UTC) en, tijdens een
     * impersonation-sessie, de nagebootste patiënt of kliniekgebruiker (alleen id's, nooit een naam).
     *
     * @return array{actor: array<string, mixed>, channel: string, ip: ?string, occurred_at: string, impersonating?: array<string, mixed>}
     */
    public function auditContext(): array
    {
        $impersonating = $this->impersonating();

        return array_filter([
            'actor'         => $this->actor(),
            'channel'       => $this->channel(),
            'ip'            => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
            'occurred_at'   => now('UTC')->toIso8601String(),
            'impersonating' => $impersonating ? array_filter([
                'type'      => $impersonating['type'] ?? 'patient',
                'person_id' => $impersonating['person_id'] ?? null,
                'user_id'   => $impersonating['user_id'] ?? null,
            ]) : null,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function impersonating(): ?array
    {
        $value = request()->hasSession() ? request()->session()->get('impersonating') : null;

        return is_array($value) && $value !== [] ? $value : null;
    }

    /**
     * Het dossier als onderwerp van een afgeschermde auditregel (geen entity-FK).
     *
     * @return array{subject_type: string, subject_id: int|string}
     */
    private function dossierSubject(Anamnesis $anamnesis): array
    {
        return match (true) {
            (bool) $anamnesis->order_id => ['subject_type' => EntityType::ORDER->value, 'subject_id' => $anamnesis->order_id],
            (bool) $anamnesis->sales_id => ['subject_type' => EntityType::SALES->value, 'subject_id' => $anamnesis->sales_id],
            (bool) $anamnesis->lead_id  => ['subject_type' => EntityType::LEAD->value, 'subject_id' => $anamnesis->lead_id],
            default                     => ['subject_type' => EntityType::PERSON->value, 'subject_id' => $anamnesis->person_id],
        };
    }

    /**
     * Het dossier waar de anamnese aan hangt: order, sales, lead of persoon.
     *
     * @return array<string, mixed>
     */
    private function entityKey(Anamnesis $anamnesis): array
    {
        return match (true) {
            (bool) $anamnesis->order_id => ['order_id' => $anamnesis->order_id],
            (bool) $anamnesis->sales_id => ['sales_lead_id' => $anamnesis->sales_id],
            (bool) $anamnesis->lead_id  => ['lead_id' => $anamnesis->lead_id],
            default                     => ['person_id' => $anamnesis->person_id],
        };
    }

    private function channel(): string
    {
        return app()->runningInConsole() && ! app()->runningUnitTests() ? 'console' : 'web';
    }

    /**
     * Vastgelegd als momentopname: gebruikers worden later hernoemd of verwijderd.
     *
     * @return array{type: string, id?: int, name?: string}
     */
    private function actor(): array
    {
        if ($user = auth()->guard('user')->user()) {
            return ['type' => 'user', 'id' => $user->id, 'name' => $user->name];
        }

        if ($route = request()->route()) {
            return ['type' => str_contains($route->uri(), 'webhook') ? 'webhook' : 'api'];
        }

        return ['type' => 'console:'.($_SERVER['argv'][1] ?? 'onbekend')];
    }
}
