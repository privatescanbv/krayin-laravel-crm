<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Enums\AppointmentTimeFilter;
use App\Enums\PatientMessageSenderType;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PatientMessage;
use App\Repositories\OrderRepository;
use App\Services\FormService;
use App\Services\Keycloak\KeycloakService;
use App\Services\OrderCheckService;
use App\Support\AppointmentReference;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

class PatientCounterController extends Controller
{
    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly OrderRepository $orderRepository,
        private readonly FormService $formService,
        private readonly OrderCheckService $orderCheckService,
    ) {}

    /**
     * Counters and dashboard data for the patient portal (ticket PatientPortaal 16).
     *
     * `new_messages_count`, `new_appointments_count` and `new_docs_count` stay for the current portal.
     * `open_actions` and `sales` are fixed example data until tickets 15 and 02 are built; `contact` comes from config.
     *
     * @group Patient counters
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField new_messages_count integer Unread messages from the team (current portal; same as unread_messages).
     * @responseField new_appointments_count integer Number of future appointments (current portal).
     * @responseField new_docs_count integer Deprecated: this is the number of open forms, use open_forms. -1 when Forms is unavailable.
     * @responseField unread_messages integer Unread messages from the team.
     * @responseField open_forms integer Open forms; -1 when Forms is unavailable.
     * @responseField new_documents integer Published documents the patient has not marked as seen.
     * @responseField next_appointment object|null Next appointment `{id, label, start_at}`; id matches the appointments API.
     * @responseField open_actions object `{count, items}`: number of open actions and the first 3 (same format as GET actions). Stub data.
     * @responseField sales object[] Active sales `{id, label, status: {id, label}}`. Stub data.
     * @responseField contact object Contact block `{phone, email, opening_hours}`.
     *
     * @response 200 scenario="Success" {"new_messages_count":3,"new_appointments_count":2,"new_docs_count":1,"unread_messages":3,"open_forms":1,"new_documents":2,"next_appointment":{"id":"order-77","label":"12 jan 2027, Evidia Essen","start_at":"2027-01-12T09:00:00+01:00"},"open_actions":{"count":3,"items":[{"id":"form-5501","type":"form","label":"Vul de gezondheidsvragenlijst in","sale":{"id":"101","label":"Total Bodyscan Royal+"},"due_at":"2027-01-05T23:59:00+01:00","target":{"id":"5501","label":"Gezondheidsvragenlijst"}}]},"sales":[{"id":"101","label":"Total Bodyscan Royal+","status":{"id":"scheduled","label":"Ingepland"}}],"contact":{"phone":"+31 20 000 0000","email":"info@example.com","opening_hours":"Ma-vr 8:30-17:00"}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Not found" {"message":"Not Found"}
     */
    public function __invoke(string $keycloakUserId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $now = now();

        $messagesCount = PatientMessage::where('person_id', $person->id)
            ->whereIn('sender_type', [PatientMessageSenderType::STAFF->value, PatientMessageSenderType::SYSTEM->value])
            ->where('is_read', false)
            ->count();

        $futureAppointments = $this->orderRepository
            ->getPatientAppointmentOrdersForPerson($person, AppointmentTimeFilter::FUTURE, $now);

        // De forms-teller is alleen een badge: een haperende Forms API mag de andere tellers niet breken.
        try {
            $openForms = $this->formService->getOpenForms($person->id);
        } catch (Throwable $e) {
            Log::warning('PatientCounter: open forms count unavailable, falling back to 0', [
                'person_id' => $person->id,
                'error'     => $e->getMessage(),
            ]);
            $openForms = -1;
        }

        $actions = PatientActionController::staticActions();

        return response()->json([
            'new_messages_count'     => $messagesCount,
            'new_appointments_count' => $futureAppointments->count(),
            'new_docs_count'         => $openForms,
            'unread_messages'        => $messagesCount,
            'open_forms'             => $openForms,
            'new_documents'          => $this->unseenDocumentsCount($person),
            'next_appointment'       => $this->nextAppointment($futureAppointments->first(), $person),
            'open_actions'           => ['count' => count($actions), 'items' => array_slice($actions, 0, 3)],
            'sales'                  => collect(PatientSalesController::staticSales())
                ->reject(fn (array $sale) => $sale['is_closed'])
                ->map(fn (array $sale) => ['id' => $sale['id'], 'label' => $sale['title'], 'status' => $sale['status']])
                ->values(),
            'contact'                => config('patient_portal.contact'),
        ]);
    }

    /**
     * Published documents (files) the patient has not marked as seen; same scope as the documents list.
     */
    private function unseenDocumentsCount(Person $person): int
    {
        return ActivityFile::query()
            ->whereHas('activity', fn ($q) => $q->ofType(ActivityType::FILE)
                ->publishedToPortalForPerson($person)
                ->visibleInPatientPortal()
                ->whereHas('portalPersons', fn ($p) => $p->where('persons.id', $person->id)->whereNull('activity_portal_persons.seen_at')))
            ->count();
    }

    /**
     * @return array{id: string, label: string, start_at: string|null}|null
     */
    private function nextAppointment(?Order $order, Person $person): ?array
    {
        if ($order === null) {
            return null;
        }

        $booking = $this->orderCheckService->retrieveFirstBookingForOrder($order, $person);
        $start = $order->firstExaminationCarbon();
        $clinicName = $booking?->resource?->clinic?->name;

        return [
            'id'       => AppointmentReference::encode($order, $booking),
            'label'    => implode(', ', array_filter([$start?->locale('nl')->translatedFormat('j M Y'), $clinicName])),
            'start_at' => $start?->toIso8601String(),
        ];
    }
}
