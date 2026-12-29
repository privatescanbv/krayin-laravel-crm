<?php

namespace App\Services\PatientPortal;

use App\Enums\ActivityType;
use App\Enums\PatientSaleStatus;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\SalesLead;
use App\Repositories\OrderRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/**
 * Milestones of one sale for the patient portal (ticket PatientPortaal 20), derived, no own table:
 * patient status changes (from the "Status gewijzigd" system activities), appointments and published reports.
 * Never internal stage names, user names, prices or comments.
 */
class PatientSaleTimelineService
{
    public const KIND_STATUS = 'status';

    public const KIND_APPOINTMENT = 'appointment';

    public const KIND_RESULT = 'result';

    /** Ties on the same moment: status before appointment before result. */
    private const KIND_ORDER = [self::KIND_STATUS => 0, self::KIND_APPOINTMENT => 1, self::KIND_RESULT => 2];

    private const STATUS_CHANGED_TITLE = 'Status gewijzigd';

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly PatientSaleService $patientSaleService,
    ) {}

    /**
     * Oldest first.
     *
     * @return list<array{at: string, label: string, kind: string, target: array{id: string, label: string}|null}>
     */
    public function forSale(SalesLead $sale, Person $person): array
    {
        return collect([
            ...$this->statusItems($sale),
            ...$this->appointmentItems($sale, $person),
            ...$this->resultItems($sale, $person),
        ])
            ->sortBy([
                fn (array $a, array $b) => $a['moment']->getTimestamp() <=> $b['moment']->getTimestamp(),
                fn (array $a, array $b) => self::KIND_ORDER[$a['kind']] <=> self::KIND_ORDER[$b['kind']],
            ])
            ->map(fn (array $item) => [
                'at'     => $item['moment']->copy()->setTimezone(config('app.timezone'))->toIso8601String(),
                'label'  => $item['label'],
                'kind'   => $item['kind'],
                'target' => $item['target'],
            ])
            ->values()
            ->all();
    }

    /**
     * One item per change of the patient status; the first is the status of the starting stage at the start of the sale.
     * Internal stage changes within the same patient status give no item; an unknown stage id gives no item.
     *
     * @return list<array{moment: CarbonInterface, label: string, kind: string, target: null}>
     */
    private function statusItems(SalesLead $sale): array
    {
        $changes = Activity::query()
            ->where('sales_lead_id', $sale->id)
            ->where('type', ActivityType::SYSTEM->value)
            ->where('title', self::STATUS_CHANGED_TITLE)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'created_at', 'additional']);

        $department = $sale->getDepartment();

        $start = $changes->isEmpty()
            ? PatientSaleStatus::forSale($sale->pipeline_stage_id, false)
            : $this->historyStatus($changes->first()->additional['old']['value'] ?? null);

        $candidates = [[$sale->created_at, $start]];

        foreach ($changes as $change) {
            $candidates[] = [$change->created_at, $this->historyStatus($change->additional['new']['value'] ?? null)];
        }

        $items = [];
        $previous = null;

        foreach ($candidates as [$moment, $status]) {
            if ($status === null || $moment === null || $status === $previous) {
                continue;
            }

            $items[] = ['moment' => $moment, 'label' => $status->label($department), 'kind' => self::KIND_STATUS, 'target' => null];
            $previous = $status;
        }

        return $items;
    }

    /**
     * Past and future appointments of the sale; orders without a date are left out by the repository.
     *
     * @return list<array{moment: CarbonInterface, label: string, kind: string, target: array{id: string, label: string}}>
     */
    private function appointmentItems(SalesLead $sale, Person $person): array
    {
        return $this->orderRepository
            ->getPatientAppointmentOrdersForPerson($person, null, now(), $sale->id)
            ->map(function (Order $order) use ($person) {
                $link = $this->patientSaleService->appointmentLink($order, $person);
                $clinic = $link['clinic']['label'] ?? null;

                return [
                    'moment' => $order->firstExaminationCarbon(),
                    'label'  => $clinic ? "Afspraak bij {$clinic}" : 'Afspraak',
                    'kind'   => self::KIND_APPOINTMENT,
                    'target' => ['id' => $link['appointment']['id'], 'label' => $link['appointment']['label']],
                ];
            })
            ->filter(fn (array $item) => $item['moment'] !== null)
            ->values()
            ->all();
    }

    /**
     * Reports ("Verslagen", by system key) published to this patient and visible in the patient portal, on the sale
     * or on an order of the sale. The moment is the publication to this patient; one item per file, as in GET documents.
     *
     * @return list<array{moment: CarbonInterface, label: string, kind: string, target: array{id: string, label: string}}>
     */
    private function resultItems(SalesLead $sale, Person $person): array
    {
        /** @var Collection<int, ActivityFile> $files */
        $files = ActivityFile::query()
            ->join('activities', 'activities.id', '=', 'activity_files.activity_id')
            ->join('document_types', 'document_types.id', '=', 'activities.document_type_id')
            ->join('activity_portal_persons', fn ($join) => $join
                ->on('activity_portal_persons.activity_id', '=', 'activities.id')
                ->where('activity_portal_persons.person_id', $person->id))
            ->where('activities.type', ActivityType::FILE->value)
            ->where('document_types.key', DocumentType::KEY_REPORT)
            ->where('document_types.show_in_patient_portal', true)
            ->where(fn (Builder $query) => $query
                ->where('activities.sales_lead_id', $sale->id)
                ->orWhereIn('activities.order_id', Order::query()->where('sales_lead_id', $sale->id)->select('id')))
            ->select([
                'activity_files.id',
                'activity_files.name',
                'activities.title as activity_title',
                'activity_portal_persons.created_at as published_at',
                'activities.created_at as activity_created_at',
            ])
            ->withCasts(['published_at' => 'datetime', 'activity_created_at' => 'datetime'])
            ->get();

        return $files
            ->map(fn (ActivityFile $file) => [
                'moment' => $file->published_at ?? $file->activity_created_at,
                'label'  => 'Uitslag beschikbaar',
                'kind'   => self::KIND_RESULT,
                'target' => ['id' => (string) $file->id, 'label' => (string) ($file->activity_title ?: $file->name)],
            ])
            ->filter(fn (array $item) => $item['moment'] !== null)
            ->values()
            ->all();
    }

    /**
     * Status for a stage id from the history: no stage is received, an unknown or malformed id is null (no item).
     */
    private function historyStatus(mixed $stageId): ?PatientSaleStatus
    {
        if ($stageId === null) {
            return PatientSaleStatus::Received;
        }

        return is_numeric($stageId) ? PatientSaleStatus::forKnownStage((int) $stageId) : null;
    }
}
