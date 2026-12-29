<?php

namespace App\Services\PatientPortal;

use App\Actions\Activities\CreateActivityForOrderAction;
use App\Enums\ActivityType;
use App\Models\Order;
use App\Models\ResourceOrderItem;
use App\Services\AppointmentDetailService;
use App\Support\AppointmentReference;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/**
 * A patient asks to change or cancel an appointment (ticket PatientPortaal 19). The open task on the order is the
 * request and its record: one open request per appointment, whatever its type.
 */
class AppointmentChangeRequestService
{
    public const SOURCE = 'patient_portal';

    /**
     * Task title per request type.
     */
    public const TITLES = [
        'change' => 'Verzoek afspraak wijzigen',
        'cancel' => 'Verzoek afspraak annuleren',
    ];

    public function __construct(
        private readonly AppointmentDetailService $appointmentDetailService,
        private readonly CreateActivityForOrderAction $createActivityForOrder,
    ) {}

    /**
     * Request type of a task created here.
     */
    public static function typeOf(Activity $task): string
    {
        return (string) ($task->additional['request_type'] ?? '');
    }

    /**
     * Returns the open request of this appointment, or creates it. Checking and creating happen in one transaction
     * with a row lock on the order, so two simultaneous requests end in one task. The id may be the booking id or the
     * legacy `order-{id}`; both point to the same appointment key. 404 for an appointment of someone else.
     *
     * @param  array{type: string, reason: string, preference?: string|null}  $data
     * @return array{task: Activity, created: bool}
     */
    public function request(Person $person, string $appointmentId, #[\SensitiveParameter] array $data): array
    {
        [$order, $booking] = $this->appointmentDetailService->resolve($appointmentId, fn ($q) => $q->forPerson($person), $person);
        $appointmentKey = AppointmentReference::encode($order, $booking);

        try {
            return DB::transaction(function () use ($order, $booking, $person, $appointmentKey, $data) {
                Order::query()->whereKey($order->id)->lockForUpdate()->first();

                $open = $this->openRequest($order, $appointmentKey);

                if ($open !== null) {
                    return ['task' => $open, 'created' => false];
                }

                $task = $this->createActivityForOrder->execute($order, false, [
                    'type'        => ActivityType::TASK,
                    'title'       => self::TITLES[$data['type']],
                    'comment'     => $this->comment($order, $booking, $data),
                    'person_id'   => $person->id,
                    'schedule_to' => now(),
                    'additional'  => [
                        'source'         => self::SOURCE,
                        'appointment_id' => $appointmentKey,
                        'request_type'   => $data['type'],
                    ],
                ], checkDuplicate: false);

                return ['task' => $task, 'created' => true];
            });
        } catch (Throwable $exception) {
            // Only the class: a query exception carries the bindings, i.e. the reason the patient typed.
            Log::error('Patient appointment request could not be saved', [
                'order_id'  => $order->id,
                'exception' => $exception::class,
            ]);

            abort(500, 'Je verzoek kon niet worden opgeslagen. Probeer het later opnieuw.');
        }
    }

    private function openRequest(Order $order, string $appointmentKey): ?Activity
    {
        return Activity::query()
            ->where('order_id', $order->id)
            ->where('type', ActivityType::TASK->value)
            ->where('is_done', false)
            ->whereIn('title', self::TITLES)
            ->orderBy('id')
            ->get()
            ->first(fn (Activity $task) => ($task->additional['source'] ?? null) === self::SOURCE
                && ($task->additional['appointment_id'] ?? null) === $appointmentKey);
    }

    /**
     * Plain text, like the other patient-portal tasks; the activity list shows it literally.
     *
     * @param  array{type: string, reason: string, preference?: string|null}  $data
     */
    private function comment(Order $order, ?ResourceOrderItem $booking, #[\SensitiveParameter] array $data): string
    {
        $start = $booking?->from ?? $order->firstExaminationCarbon();
        $date = $start instanceof CarbonInterface
            ? $start->copy()->setTimezone(config('app.timezone'))->format('d-m-Y H:i')
            : 'onbekend';

        return implode("\n", [
            'Afspraak: '.$date,
            'Reden: '.$data['reason'],
            'Voorkeur: '.(filled($data['preference'] ?? null) ? $data['preference'] : 'geen'),
        ]);
    }
}
