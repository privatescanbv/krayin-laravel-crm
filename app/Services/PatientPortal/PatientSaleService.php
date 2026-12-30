<?php

namespace App\Services\PatientPortal;

use App\Enums\AppointmentTimeFilter;
use App\Enums\Currency;
use App\Enums\Departments;
use App\Enums\PatientPaymentStatus;
use App\Enums\PatientSaleStatus;
use App\Enums\PaymentType;
use App\Enums\ProductType as ProductTypeEnum;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\ProductType;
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

    /** Portal blocks the sale detail may name; other values in config('patient_portal.features') are ignored. */
    public const FEATURES = ['forms', 'payments', 'results', 'insurance', 'aftercare'];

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
     * The first future appointment (order) of one sale, as {@see self::nextAppointmentsBySale()} gives it for that sale.
     */
    public function nextAppointmentForSale(Person $person, SalesLead $sale): ?Order
    {
        return $this->orderRepository
            ->getPatientAppointmentOrdersForPerson($person, AppointmentTimeFilter::FUTURE, now(), $sale->id)
            ->first();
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
     * Full detail of one sale, within the access of the caller (ticket PatientPortaal 23): without the documents scope
     * `counts.documents` is null; without the financial scope `payment_status`, `outstanding_amount` and the `payments`
     * feature are left out and documents of type "Financieel" are not counted.
     *
     * @return array<string, mixed>
     */
    public function detail(SalesLead $sale, Person $person, ?Order $nextAppointment, ?PatientSaleAccess $access = null): array
    {
        $access ??= PatientSaleAccess::self();
        $appointment = $this->appointmentLink($nextAppointment, $person);

        $detail = $this->summary($sale, $nextAppointment) + $this->classification($sale, $nextAppointment) + [
            'clinic'             => $appointment['clinic'] ?? null,
            'next_appointment'   => $appointment['appointment'] ?? null,
            'counts'             => [
                'documents'    => $access->allows(PatientSaleAccess::SCOPE_DOCUMENTS)
                    ? $this->activityRepository->paginateDocumentFilesForPerson($person, 1, saleIdFilter: $sale->id, withFinancial: $access->allowsFinancialDocuments())->total()
                    : null,
                'appointments' => $this->orderRepository->getPatientAppointmentOrdersForPerson($person, null, now(), $sale->id)->count(),
            ],
            'features'           => $this->featuresFor($sale),
        ];

        if (! $access->allowsFinancial()) {
            $detail['features'] = array_values(array_diff($detail['features'], ['payments']));

            return $detail;
        }

        $payment = $this->payment($sale);

        return array_merge(array_diff_key($detail, ['features' => true]), [
            'payment_status'     => $payment['payment_status'],
            'outstanding_amount' => $payment['outstanding_amount'],
            'features'           => $detail['features'],
        ]);
    }

    /**
     * Department, type, patient status and period of the sale: the fields the detail and the context
     * (ticket PatientPortaal 22) share, so both always say the same.
     *
     * @return array{department: array{id: string, label: string}|null, type: array{id: string, label: string}|null, status: array{id: string, label: string}, is_closed: bool, started_at: string|null, closed_at: string|null}
     */
    public function classification(SalesLead $sale, ?Order $nextAppointment): array
    {
        $status = PatientSaleStatus::forSale($sale->pipeline_stage_id, $nextAppointment !== null);
        $department = $sale->getDepartment();
        $productType = $this->productType($sale);

        return [
            'department' => $department ? ['id' => Departments::tryFrom($department->name)?->key() ?? (string) $department->id, 'label' => $department->name] : null,
            'type'       => $productType ? ['id' => (string) $productType->id, 'label' => $productType->name] : null,
            'status'     => $this->status($sale, $nextAppointment),
            'is_closed'  => $status->isClosed(),
            'started_at' => $sale->created_at?->toIso8601String(),
            'closed_at'  => $status->isClosed() ? ($sale->closed_at ?? $sale->updated_at)?->toIso8601String() : null,
        ];
    }

    /**
     * Portal blocks switched on for the sale (ticket 18). A switched-on block is no right: what the actor may
     * see follows from {@see PatientSaleContextService}.
     *
     * @return list<string>
     */
    public function featuresFor(SalesLead $sale): array
    {
        return $this->features($sale->getDepartment(), $this->productType($sale));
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
     * Payment status and outstanding amount over all orders of the sale; both null when there is nothing to pay.
     * Outstanding is determined per order (never below 0, so overpaying one order does not lower another) and then summed.
     * Only these two values go to the patient: no prices, purchase prices or payment lines (FIN-005).
     *
     * @return array{payment_status: array{id: string, label: string}|null, outstanding_amount: array{amount: int, currency: string}|null}
     */
    private function payment(SalesLead $sale): array
    {
        $sale->loadMissing(['orders.payments', 'orders.orderItems', 'orders.stage']);

        $outstandingCents = 0;
        $hasPayable = $hasReceived = $hasPaidOutRefund = false;

        foreach ($sale->orders as $order) {
            $payable = $order->payableTotal();
            $received = $order->netReceivedAmount();

            $outstandingCents += (int) round(max(0.0, $payable - $received) * 100);
            $hasPayable = $hasPayable || $payable > 0;
            $hasReceived = $hasReceived || $received > 0;
            $hasPaidOutRefund = $hasPaidOutRefund || $order->payments->contains(
                fn (OrderPayment $payment) => $payment->type === PaymentType::REFUND && $payment->paid_at !== null
            );
        }

        $status = PatientPaymentStatus::forSale($hasPayable, $outstandingCents, $hasReceived, $hasPaidOutRefund);

        return [
            'payment_status'     => $status ? ['id' => $status->value, 'label' => $status->label()] : null,
            'outstanding_amount' => $status ? ['amount' => $outstandingCents, 'currency' => Currency::default()->value] : null,
        ];
    }

    /**
     * The sale type: the product type of the first order (lowest id) with an active line that has one,
     * within that order by sort_order then id (the same order as the title). Null without such a line.
     */
    private function productType(SalesLead $sale): ?ProductType
    {
        $sale->loadMissing('orders.activeOrderItems.product.productType');

        return $sale->orders
            ->sortBy('id')
            ->flatMap(fn (Order $order) => $order->activeOrderItems)
            ->map(fn (OrderItem $item) => $item->resolvedProductType())
            ->first(fn (?ProductType $type) => $type !== null);
    }

    /**
     * Portal blocks for the sale (ticket 18): config('patient_portal.features') per department key, overridden per
     * product type (enum value). No department: none. Only values in {@see self::FEATURES}, in config order.
     *
     * @return list<string>
     */
    private function features(?Department $department, ?ProductType $productType): array
    {
        $departmentKey = $department ? Departments::tryFrom($department->name)?->key() : null;

        if ($departmentKey === null) {
            return [];
        }

        $typeKey = $productType ? ProductTypeEnum::fromLabel((string) $productType->name)?->value : null;
        $configured = ($typeKey !== null ? config("patient_portal.features.{$departmentKey}.types.{$typeKey}") : null)
            ?? config("patient_portal.features.{$departmentKey}.default", []);

        return array_values(array_unique(array_intersect((array) $configured, self::FEATURES)));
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
