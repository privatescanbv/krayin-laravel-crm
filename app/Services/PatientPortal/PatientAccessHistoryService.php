<?php

namespace App\Services\PatientPortal;

use App\Enums\ActivityType;
use App\Enums\PatientAccessEvent;
use App\Enums\PatientAccessOutcome;
use App\Enums\PatientMandateStatus;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\Insurance\InsuranceAuditLogger;
use App\Support\PatientPortal\SaleLink;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/**
 * Who may see a dossier now, and who did what with it before (ticket PatientPortaal 25), for the patient only.
 *
 * - Current access is derived from the sales and mandates, never from the history.
 * - The history is read from the logbook (system activities): mandate records on the patient, the impersonation
 *   sessions on the patient and the restricted audit of views by delegates. Nothing of its own, so the retention is
 *   that of the logbook. Restricted insurance audits are never read.
 * - Staff are never named: only "Medewerker Privatescan" or "Medewerker Herniapoli". No IP, user agent, session id,
 *   purpose, message text or document name leaves this class.
 */
class PatientAccessHistoryService
{
    /** Calendar days and times of the patient portal. */
    public const TIMEZONE = 'Europe/Amsterdam';

    public const ACTOR_PATIENT = 'patient';

    public const ACTOR_DELEGATE = 'delegate';

    public const ACTOR_STAFF = 'staff';

    /** The recipient of a share (ticket PatientPortaal 26), named as the patient entered it. */
    public const ACTOR_SHARE_RECIPIENT = 'share_recipient';

    public const ACTOR_CATEGORIES = [self::ACTOR_PATIENT, self::ACTOR_DELEGATE, self::ACTOR_STAFF, self::ACTOR_SHARE_RECIPIENT];

    public const STAFF_PRIVATESCAN = 'Medewerker Privatescan';

    public const STAFF_HERNIAPOLI = 'Medewerker Herniapoli';

    public const NOT_RECORDED = 'Inzage door de patiënt zelf en gewone inzage door medewerkers wordt niet vastgelegd en staat daarom niet in deze historie. Wel vastgelegd: uitnodigingen en machtigingen, inzage, downloads en wijzigingen door gemachtigden, geweigerde aanroepen van gemachtigden, delen en intrekken van documenten, codes, inzage en downloads via een gedeelde link en sessies waarin een medewerker het portaal als de patiënt bekeek.';

    public const RETENTION = 'Deze historie komt uit het logboek van Privatescan en wordt even lang bewaard als dat logboek; er wordt niets automatisch verwijderd.';

    public const ACTOR_LABELS = 'Een gemachtigde of ontvanger van een gedeelde link staat met de naam die de patiënt heeft opgegeven. Een medewerker staat nooit met naam, alleen als "Medewerker Privatescan" of "Medewerker Herniapoli".';

    private const IMPERSONATION_TITLES = ['Patiëntsessie gestart', 'Patiëntsessie gestopt'];

    /** Rows read per query while filling one page; the filters on actor, action and outcome are applied per row. */
    private const CHUNK = 200;

    /**
     * Older mandate records (before ticket 25) have no code: the end of the title tells the kind.
     *
     * @var array<string, array{0: PatientAccessEvent, 1: PatientAccessOutcome}>
     */
    private const LEGACY_TITLES = [
        'uitnodiging opnieuw verstuurd' => [PatientAccessEvent::Invitation, PatientAccessOutcome::Resent],
        'uitnodiging verstuurd'         => [PatientAccessEvent::Invitation, PatientAccessOutcome::Sent],
        'uitnodiging geannuleerd'       => [PatientAccessEvent::Invitation, PatientAccessOutcome::Cancelled],
        'uitnodiging afgewezen'         => [PatientAccessEvent::Invitation, PatientAccessOutcome::Declined],
        'geaccepteerd'                  => [PatientAccessEvent::MandateGranted, PatientAccessOutcome::Success],
        'ingetrokken'                   => [PatientAccessEvent::MandateRevoked, PatientAccessOutcome::Success],
    ];

    /**
     * Current access per sale of the patient: the patient, active delegates, open invitations (no access yet) and staff.
     *
     * @return list<array<string, mixed>>
     */
    public function currentAccess(Person $patient, ?int $saleId): array
    {
        $sales = SalesLead::query()->forPerson($patient)
            ->when($saleId !== null, fn (Builder $query) => $query->whereKey($saleId))
            ->with(['department', 'lead.department'])
            ->orderByDesc('id')
            ->get();

        $mandates = PatientMandate::query()->open()
            ->where('person_id', $patient->id)
            ->whereIn('sales_lead_id', $sales->modelKeys())
            ->orderBy('id')
            ->get()
            ->groupBy('sales_lead_id');

        return $sales->map(function (SalesLead $sale) use ($patient, $mandates) {
            [$active, $pending] = ($mandates[$sale->id] ?? collect())
                ->partition(fn (PatientMandate $mandate) => $mandate->status() === PatientMandateStatus::Active);

            return [
                'sale'    => SaleLink::of($sale),
                'patient' => [
                    'person_id'   => $patient->id,
                    'name'        => (string) $patient->name,
                    'permissions' => PatientSaleAccess::SCOPES,
                    'can_act'     => true,
                ],
                'delegates' => $active->map(fn (PatientMandate $mandate) => [
                    'mandate_id'  => $mandate->id,
                    'name'        => $mandate->recipient_name,
                    'permissions' => $mandate->permissions,
                    'can_act'     => $mandate->can_act,
                    'since'       => $this->time($mandate->accepted_at),
                    'valid_until' => $this->time($mandate->valid_until),
                ])->values()->all(),
                'pending_invitations' => $pending->map(fn (PatientMandate $mandate) => [
                    'mandate_id'            => $mandate->id,
                    'name'                  => $mandate->recipient_name,
                    'permissions'           => $mandate->permissions,
                    'can_act'               => $mandate->can_act,
                    'invitation_expires_at' => $this->time($mandate->invitation_expires_at),
                    'valid_until'           => $this->time($mandate->valid_until),
                ])->values()->all(),
                'staff' => ['label' => $this->staffLabel(collect([$sale]))],
            ];
        })->values()->all();
    }

    /**
     * One page of the history, newest first. `before` is the id of the last event of the previous page: events that are
     * added while paging come before the first page and never shift a later page.
     *
     * @param  array{sale_id?: int, from?: string, to?: string, actor_category?: string, action?: string, outcome?: string, before?: int, per_page?: int}  $filters
     * @return array{data: list<array<string, mixed>>, next_before: int|null}
     */
    public function history(Person $patient, array $filters): array
    {
        $perPage = (int) ($filters['per_page'] ?? 15);
        $query = $this->historyQuery($patient, $filters);
        $sales = SalesLead::query()->forPerson($patient)->with(['department', 'lead.department'])->get()->keyBy('id');
        $mandateNames = PatientMandate::query()->where('person_id', $patient->id)->pluck('recipient_name', 'id');
        $staffLabel = $this->staffLabel($sales);

        $items = [];
        $before = isset($filters['before']) ? (int) $filters['before'] : null;
        $more = false;

        while (true) {
            $rows = (clone $query)->when($before !== null, fn (Builder $q) => $q->where('id', '<', $before))
                ->orderByDesc('id')
                ->limit(self::CHUNK)
                ->get();

            foreach ($rows as $row) {
                $event = $this->event($row, $patient, $sales, $mandateNames, $staffLabel);

                if ($event === null || ! $this->matches($event, $filters)) {
                    continue;
                }

                if (count($items) === $perPage) {
                    $more = true;

                    break 2;
                }

                $items[] = $event;
            }

            if ($rows->count() < self::CHUNK) {
                break;
            }

            $before = (int) $rows->last()->id;
        }

        return [
            'data'        => $items,
            'next_before' => $more ? end($items)['id'] : null,
        ];
    }

    /**
     * The system activities that make up the history of the patient. Sale and dates in SQL; actor, action and outcome
     * per row, because older records only carry them in the title.
     *
     * @param  array{sale_id?: int, from?: string, to?: string}  $filters
     */
    private function historyQuery(Person $patient, array $filters): Builder
    {
        return Activity::query()
            ->setEagerLoads([])
            ->select(['id', 'title', 'person_id', 'additional', 'created_at'])
            ->where('type', ActivityType::SYSTEM->value)
            ->where(fn (Builder $sources) => $sources
                ->where(fn (Builder $own) => $own
                    ->where('person_id', $patient->id)
                    ->where(fn (Builder $kind) => $kind
                        ->whereNotNull('additional->mandate_id')
                        ->orWhereNotNull('additional->share_id')
                        ->orWhereIn('title', self::IMPERSONATION_TITLES)))
                ->orWhere(fn (Builder $audit) => $audit
                    ->where('audit_subject', InsuranceAuditLogger::SUBJECT_PERSON.':'.$patient->id)
                    ->whereIn('additional->audit', [Activity::AUDIT_MANDATE_ACCESS, Activity::AUDIT_SHARE_ACCESS])))
            // An impersonation session covers every sale of the patient, so it stays in a sale filter.
            ->when(isset($filters['sale_id']), fn (Builder $query) => $query->where(fn (Builder $sale) => $sale
                ->where('additional->sales_lead_id', (int) $filters['sale_id'])
                // A share can hold documents of several sales.
                ->orWhereJsonContains('additional->sales_lead_ids', (int) $filters['sale_id'])
                ->orWhereIn('title', self::IMPERSONATION_TITLES)))
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('created_at', '>=', $this->dayStart($filters['from'])))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('created_at', '<', $this->dayStart($filters['to'])->addDay()));
    }

    /**
     * @param  Collection<int, SalesLead>  $sales
     * @param  Collection<int, string>  $mandateNames
     * @return array<string, mixed>|null
     */
    private function event(Activity $row, Person $patient, Collection $sales, Collection $mandateNames, string $staffLabel): ?array
    {
        $additional = $row->additional ?? [];

        if (in_array($row->title, self::IMPERSONATION_TITLES, true)) {
            $started = ($additional['action'] ?? null) === 'start' || $row->title === self::IMPERSONATION_TITLES[0];

            return $this->item($row, $patient, 'impersonation_log', [self::ACTOR_STAFF, $staffLabel], PatientAccessEvent::Impersonation,
                $started ? PatientAccessOutcome::Started : PatientAccessOutcome::Stopped,
                ['category' => PatientMandateService::OBJECT_PORTAL_SESSION, 'id' => null], null, []);
        }

        $kind = $this->kind($row);

        if ($kind === null) {
            return null;
        }

        [$event, $outcome, $object] = $kind;

        if (isset($additional['share_id'])) {
            return $this->shareItem($row, $patient, $event, $outcome, $object, $sales, $staffLabel);
        }

        $mandateId = isset($additional['mandate_id']) ? (int) $additional['mandate_id'] : null;
        $actorPersonId = $additional['actor']['person_id'] ?? null;
        $isPatient = ($additional['audit'] ?? null) !== Activity::AUDIT_MANDATE_ACCESS && (int) $actorPersonId === $patient->id;
        // Ended by staff or the system (the portal account of the patient was revoked): never with a name.
        $byStaff = in_array($additional['actor']['type'] ?? null, [PatientMandateService::ACTOR_STAFF, PatientMandateService::ACTOR_SYSTEM], true);
        $actor = match (true) {
            $byStaff   => [self::ACTOR_STAFF, $staffLabel],
            $isPatient => [self::ACTOR_PATIENT, (string) $patient->name],
            default    => [self::ACTOR_DELEGATE, (string) ($additional['recipient_name'] ?? $mandateNames[$mandateId] ?? $this->nameFromTitle($row->title))],
        };

        return $this->item($row, $patient, ($additional['audit'] ?? null) === Activity::AUDIT_MANDATE_ACCESS ? 'access_log' : 'mandate_log',
            $actor, $event, $outcome, $object, $sales[(int) ($additional['sales_lead_id'] ?? 0)] ?? null, [
                'mandate_id'  => $mandateId,
                'permissions' => $additional['permissions'] ?? null,
                'can_act'     => $additional['can_act'] ?? null,
                'valid_until' => isset($additional['valid_until']) ? $this->time(CarbonImmutable::parse($additional['valid_until'])) : null,
            ]);
    }

    /**
     * A share record: created or revoked by the patient (logbook), or a code, access, view, download or refusal of the
     * recipient (restricted audit share_access). The recipient by the name the patient gave; no document title.
     *
     * @param  array{category: string, id: int|null}  $object
     * @param  Collection<int, SalesLead>  $sales
     * @return array<string, mixed>
     */
    private function shareItem(Activity $row, Person $patient, PatientAccessEvent $event, PatientAccessOutcome $outcome, array $object, Collection $sales, string $staffLabel): array
    {
        $additional = $row->additional ?? [];
        $byRecipient = ($additional['audit'] ?? null) === Activity::AUDIT_SHARE_ACCESS;
        $actor = match (true) {
            $byRecipient                                                                                                                    => [self::ACTOR_SHARE_RECIPIENT, (string) ($additional['recipient_name'] ?? '')],
            in_array($additional['actor']['type'] ?? null, [PatientMandateService::ACTOR_STAFF, PatientMandateService::ACTOR_SYSTEM], true) => [self::ACTOR_STAFF, $staffLabel],
            default                                                                                                                         => [self::ACTOR_PATIENT, (string) $patient->name],
        };
        $saleIds = (array) ($additional['sales_lead_ids'] ?? []);

        return $this->item($row, $patient, $byRecipient ? 'access_log' : 'share_log', $actor, $event, $outcome, $object,
            count($saleIds) === 1 ? ($sales[(int) $saleIds[0]] ?? null) : null, [
                'share_id'    => (int) $additional['share_id'],
                'permissions' => $additional['actions'] ?? null,
                'valid_until' => isset($additional['valid_until']) ? $this->time(CarbonImmutable::parse($additional['valid_until'])) : null,
            ]);
    }

    /**
     * Event, outcome and object of a mandate record: from the code, or for older records from the title.
     *
     * @return array{0: PatientAccessEvent, 1: PatientAccessOutcome, 2: array{category: string, id: int|null}}|null
     */
    private function kind(Activity $row): ?array
    {
        $additional = $row->additional ?? [];
        $event = PatientAccessEvent::tryFrom((string) ($additional['event'] ?? ''));
        $outcome = PatientAccessOutcome::tryFrom((string) ($additional['outcome'] ?? ''));

        if ($event !== null && $outcome !== null) {
            return [$event, $outcome, [
                'category' => (string) ($additional['object']['category'] ?? PatientMandateService::OBJECT_MANDATE),
                'id'       => isset($additional['object']['id']) ? (int) $additional['object']['id'] : null,
            ]];
        }

        $mandate = ['category' => PatientMandateService::OBJECT_MANDATE, 'id' => isset($additional['mandate_id']) ? (int) $additional['mandate_id'] : null];

        foreach (self::LEGACY_TITLES as $suffix => [$legacyEvent, $legacyOutcome]) {
            if (str_ends_with((string) $row->title, ": {$suffix}")) {
                return [$legacyEvent, $legacyOutcome, $mandate];
            }
        }

        if (preg_match('/: (?:bericht verstuurd in gesprek (\d+)|gesprek (\d+) gestart|document (\d+) geüpload) namens de patiënt$/u', (string) $row->title, $match)) {
            $document = ($match[3] ?? '') !== '';
            $id = $document ? $match[3] : (($match[1] ?? '') !== '' ? $match[1] : $match[2]);

            return [PatientAccessEvent::Changed, PatientAccessOutcome::Success, [
                'category' => $document ? PatientMandateService::OBJECT_DOCUMENT : PatientMandateService::OBJECT_CONVERSATION,
                'id'       => (int) $id,
            ]];
        }

        return null;
    }

    /**
     * @param  array{0: string, 1: string}  $actor
     * @param  array{category: string, id: int|null}  $object
     * @param  array<string, mixed>  $mandate
     * @return array<string, mixed>
     */
    private function item(Activity $row, Person $patient, string $source, array $actor, PatientAccessEvent $event, PatientAccessOutcome $outcome, array $object, ?SalesLead $sale, array $mandate): array
    {
        return [
            'id'             => $row->id,
            'source'         => ['type' => $source, 'id' => $row->id],
            'occurred_at'    => $this->time($row->created_at),
            'dossier_holder' => ['person_id' => $patient->id, 'name' => (string) $patient->name],
            'actor'          => ['category' => $actor[0], 'label' => $actor[1]],
            'action'         => $event->value,
            'outcome'        => $outcome->value,
            'object'         => $object,
            'sale'           => SaleLink::of($sale),
            'mandate_id'     => $mandate['mandate_id'] ?? null,
            'share_id'       => $mandate['share_id'] ?? null,
            'permissions'    => $mandate['permissions'] ?? null,
            'can_act'        => $mandate['can_act'] ?? null,
            'valid_until'    => $mandate['valid_until'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array{actor_category?: string, action?: string, outcome?: string}  $filters
     */
    private function matches(array $event, array $filters): bool
    {
        return (! isset($filters['actor_category']) || $event['actor']['category'] === $filters['actor_category'])
            && (! isset($filters['action']) || $event['action'] === $filters['action'])
            && (! isset($filters['outcome']) || $event['outcome'] === $filters['outcome']);
    }

    /**
     * Staff of the department of the sales: Herniapoli only when every sale is Herniapoli, otherwise Privatescan.
     *
     * @param  Collection<int, SalesLead>  $sales
     */
    private function staffLabel(Collection $sales): string
    {
        $allHernia = $sales->isNotEmpty() && $sales->every(fn (SalesLead $sale) => $sale->getDepartment()?->isHernia() === true);

        return $allHernia ? self::STAFF_HERNIAPOLI : self::STAFF_PRIVATESCAN;
    }

    /**
     * "Machtiging {recipient_name}: …" of the older records.
     */
    private function nameFromTitle(?string $title): string
    {
        return (string) preg_replace('/^Machtiging (.*): [^:]*$/su', '$1', (string) $title);
    }

    private function dayStart(string $day): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $day, self::TIMEZONE)->setTimezone(config('app.timezone'));
    }

    private function time(?\DateTimeInterface $time): ?string
    {
        return $time === null ? null : CarbonImmutable::instance($time)->setTimezone(self::TIMEZONE)->toIso8601String();
    }
}
