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
use App\Services\PatientPortal\PatientActionService;
use App\Services\PatientPortal\PatientSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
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
        private readonly PatientSaleService $patientSaleService,
        private readonly PatientActionService $actionService,
    ) {}

    /**
     * Menu badge counters of the current patient portal (privateforms).
     *
     * New portal: do not use this endpoint, use GET patient/{id}/dashboard. That endpoint has the same counts
     * under clearer names: `new_messages_count` is `unread_messages` and `new_docs_count` is `open_forms` (it counts
     * open forms, not documents). `new_appointments_count` has no counterpart: use `next_appointment`.
     * This endpoint stays unchanged until the current portal is gone.
     *
     * @deprecated
     *
     * @group Patient counters
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 200 scenario="Success" {"new_messages_count":3,"new_appointments_count":2, "new_docs_count":0}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Not found" {"message":"Not Found"}
     */
    public function __invoke(string $keycloakUserId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        return response()->json([
            'new_messages_count'     => $this->unreadMessagesCount($person),
            'new_appointments_count' => $this->futureAppointments($person)->count(),
            'new_docs_count'         => $this->openFormsCount($person),
        ]);
    }

    /**
     * Dashboard data for the new patient portal (ticket PatientPortaal 16). Replaces GET counters for the new portal.
     *
     * `open_actions` comes from the same source as GET actions: the count and the first 3 items of that list.
     *
     * @group Patient counters
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField unread_messages integer Unread messages from the team.
     * @responseField open_forms integer Open forms; -1 when Forms is unavailable.
     * @responseField unread_documents integer Published documents the patient has not marked as read.
     * @responseField next_appointment object|null Next appointment `{id, label, start_at}`; id matches the appointments API.
     * @responseField open_actions object `{count, items}`: number of open actions and the first 3, identical to the first 3 items of GET actions.
     * @responseField sales object[] Active sales `{id, label, status: {id, label}}`, newest first.
     * @responseField contact object Contact block `{phone, email, opening_hours}`.
     *
     * @response 200 scenario="Success" {"data":{"unread_messages":3,"open_forms":1,"unread_documents":2,"next_appointment":{"id":"order-77","label":"12 jan 2027, Evidia Essen","start_at":"2027-01-12T09:00:00+01:00"},"open_actions":{"count":1,"items":[{"id":"document_request-77","type":"document_request","label":"Lever Verwijsbrief huisarts aan","sale":{"id":"101","label":"Total Bodyscan Royal+"},"due_at":"2027-01-15T23:59:00+01:00","target":{"id":"77","label":"Verwijsbrief huisarts"}}]},"sales":[{"id":"101","label":"Total Bodyscan Royal+","status":{"id":"scheduled","label":"Ingepland"}}],"contact":{"phone":"+31 20 000 0000","email":"info@example.com","opening_hours":"Ma-vr 8:30-17:00"}}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Not found" {"message":"Not Found"}
     */
    public function dashboard(string $keycloakUserId): JsonResponse
    {
        $person = $this->keycloakService->resolvePatientOrFail($keycloakUserId);
        $actions = $this->actionService->forPerson($person);

        return response()->json(['data' => [
            'unread_messages'  => $this->unreadMessagesCount($person),
            'open_forms'       => $this->openFormsCount($person),
            'unread_documents' => $this->unseenDocumentsCount($person),
            'next_appointment' => $this->patientSaleService->appointmentLink($this->futureAppointments($person)->first(), $person)['appointment'] ?? null,
            'open_actions'     => ['count' => $actions->count(), 'items' => $actions->take(3)->values()],
            'sales'            => $this->patientSaleService->activeForDashboard($person),
            'contact'          => config('patient_portal.contact'),
        ]]);
    }

    private function unreadMessagesCount(Person $person): int
    {
        return PatientMessage::where('person_id', $person->id)
            ->whereIn('sender_type', [PatientMessageSenderType::STAFF->value, PatientMessageSenderType::SYSTEM->value])
            ->where('is_read', false)
            ->count();
    }

    /**
     * @return Collection<int, Order>
     */
    private function futureAppointments(Person $person): Collection
    {
        return $this->orderRepository->getPatientAppointmentOrdersForPerson($person, AppointmentTimeFilter::FUTURE, now());
    }

    /**
     * The forms count is only a badge: a failing Forms API must not break the other counters.
     */
    private function openFormsCount(Person $person): int
    {
        try {
            return $this->formService->getOpenForms($person->id);
        } catch (Throwable $e) {
            Log::warning('PatientCounter: open forms count unavailable, falling back to -1', [
                'person_id' => $person->id,
                'error'     => $e->getMessage(),
            ]);

            return -1;
        }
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
}
