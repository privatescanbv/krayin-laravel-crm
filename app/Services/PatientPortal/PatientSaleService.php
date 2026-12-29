<?php

namespace App\Services\PatientPortal;

use App\Enums\AppointmentTimeFilter;
use App\Enums\Departments;
use App\Enums\PatientSaleStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SalesLead;
use App\Repositories\ActivityRepository;
use App\Repositories\OrderRepository;
use App\Services\OrderCheckService;
use App\Support\AppointmentReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Webkul\Contact\Models\Person;

/**
 * The sales (trajecten) of a patient as the patient portal shows them (tickets PatientPortaal 01, 02).
 */
class PatientSaleService
{
    /** Relations the sale label and status need; eager load them wherever a sale reference is shown. */
    public const RELATIONS = ['department', 'lead.department', 'orders.activeOrderItems'];

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly ActivityRepository $activityRepository,
        private readonly OrderCheckService $orderCheckService,
    ) {}

    /**
     * Newest first; $closed filters on active (false) or completed/closed (true) sales.
     *
     * @return LengthAwarePaginator<int, SalesLead>
     */
    public function paginateForPerson(Person $person, int $perPage, ?bool $closed = null): LengthAwarePaginator
    {
        return SalesLead::query()
            ->forPerson($person)
            ->with(self::RELATIONS)
            ->when($closed !== null, fn (Builder $query) => $query->closedStage($closed))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForPerson(Person $person, string $saleId): ?SalesLead
    {
        return ctype_digit($saleId)
            ? SalesLead::query()->forPerson($person)->with(self::RELATIONS)->find((int) $saleId)
            : null;
    }

    /**
     * The first future appointment (order) per sale id, for one patient.
     *
     * @return Collection<int, Order>
     */
    public function nextAppointmentsBySale(Person $person): Collection
    {
        return $this->orderRepository
            ->getPatientAppointmentOrdersForPerson($person, AppointmentTimeFilter::FUTURE, now())
            ->groupBy('sales_lead_id')
            ->map(fn (Collection $orders) => $orders->first());
    }

    /**
     * @return array{id: string, label: string, description: string}
     */
    public function summary(SalesLead $sale, ?Order $nextAppointment): array
    {
        $status = PatientSaleStatus::forSale($sale->pipeline_stage_id, $nextAppointment !== null);
        $date = $nextAppointment?->firstExaminationCarbon()?->locale('nl')->translatedFormat('j M Y');

        return [
            'id'          => (string) $sale->id,
            'label'       => $this->title($sale),
            'description' => $status->label($sale->getDepartment()).($date ? ", afspraak op {$date}" : ''),
        ];
    }

    /**
     * Active sales for the dashboard.
     *
     * @return list<array{id: string, label: string, status: array{id: string, label: string}}>
     */
    public function activeForDashboard(Person $person): array
    {
        $next = $this->nextAppointmentsBySale($person);

        return SalesLead::query()
            ->forPerson($person)
            ->with(self::RELATIONS)
            ->closedStage(false)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SalesLead $sale) => [
                'id'     => (string) $sale->id,
                'label'  => $this->title($sale),
                'status' => $this->status($sale, $next->get($sale->id)),
            ])
            ->all();
    }

    /**
     * Full detail of one sale. type, payment_status, outstanding_amount and features follow in tickets 17 and 18.
     *
     * @return array<string, mixed>
     */
    public function detail(SalesLead $sale, Person $person, ?Order $nextAppointment): array
    {
        $status = PatientSaleStatus::forSale($sale->pipeline_stage_id, $nextAppointment !== null);
        $department = $sale->getDepartment();
        $appointment = $this->appointmentLink($nextAppointment, $person);

        return $this->summary($sale, $nextAppointment) + [
            'department'         => $department ? ['id' => Departments::tryFrom($department->name)?->key() ?? (string) $department->id, 'label' => $department->name] : null,
            'type'               => null,
            'status'             => $this->status($sale, $nextAppointment),
            'is_closed'          => $status->isClosed(),
            'started_at'         => $sale->created_at?->toIso8601String(),
            'closed_at'          => $status->isClosed() ? ($sale->closed_at ?? $sale->updated_at)?->toIso8601String() : null,
            'clinic'             => $appointment['clinic'] ?? null,
            'next_appointment'   => $appointment['appointment'] ?? null,
            'counts'             => [
                'documents'    => $this->activityRepository->paginateDocumentFilesForPerson($person, 1, saleIdFilter: $sale->id)->total(),
                'appointments' => $this->orderRepository->getPatientAppointmentOrdersForPerson($person, null, now(), $sale->id)->count(),
            ],
            'payment_status'     => null,
            'outstanding_amount' => null,
            'features'           => [],
        ];
    }

    /**
     * The appointment reference `{id, label, start_at}` and its clinic `{id, label}`, as on the dashboard.
     *
     * @return array{appointment: array{id: string, label: string, start_at: string|null}, clinic: array{id: string, label: string}|null}|null
     */
    public function appointmentLink(?Order $order, Person $person): ?array
    {
        if ($order === null) {
            return null;
        }

        $booking = $this->orderCheckService->retrieveFirstBookingForOrder($order, $person);
        $start = $order->firstExaminationCarbon();
        $clinic = $booking?->resource?->clinic;

        return [
            'appointment' => [
                'id'       => AppointmentReference::encode($order, $booking),
                'label'    => implode(', ', array_filter([$start?->locale('nl')->translatedFormat('j M Y'), $clinic?->name])),
                'start_at' => $start?->toIso8601String(),
            ],
            'clinic' => $clinic ? ['id' => (string) $clinic->id, 'label' => $clinic->name] : null,
        ];
    }

    /**
     * The sale reference `{id, label}` with the same label as GET sales/{id}. Load {@see self::RELATIONS} first.
     *
     * @return array{id: string, label: string}
     */
    public function link(SalesLead $sale): array
    {
        return ['id' => (string) $sale->id, 'label' => $this->title($sale)];
    }

    /**
     * @return array{id: string, label: string}
     */
    private function status(SalesLead $sale, ?Order $nextAppointment): array
    {
        $status = PatientSaleStatus::forSale($sale->pipeline_stage_id, $nextAppointment !== null);

        return ['id' => $status->value, 'label' => $status->label($sale->getDepartment())];
    }

    /**
     * Patient-facing title: the products of the first order. Never SalesLead::name, that is the patient's name.
     */
    private function title(SalesLead $sale): string
    {
        $names = $sale->orders
            ->sortBy('id')
            ->map(fn (Order $order) => $order->activeOrderItems->map(fn (OrderItem $item) => trim((string) $item->name))->filter()->unique())
            ->first(fn (Collection $names) => $names->isNotEmpty());

        return $names?->implode(', ') ?: ($sale->getDepartment()?->name ?? 'Traject');
    }
}
