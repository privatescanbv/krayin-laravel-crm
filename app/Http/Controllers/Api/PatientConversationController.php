<?php

namespace App\Http\Controllers\Api;

use App\Actions\Patient\StartPatientConversationAction;
use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientConversationStoreRequest;
use App\Http\Resources\PatientConversationResource;
use App\Models\PatientMandate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/**
 * Conversations of the patient portal chat. A conversation is a PATIENT_MESSAGE activity with a subject,
 * category and optional sale; its messages are sent and read via the messages endpoints (conversation_id).
 */
class PatientConversationController extends Controller
{
    /**
     * @return Builder<Activity>
     */
    public static function conversationsOf(Person $person, ?PatientMandate $mandate = null): Builder
    {
        return Activity::query()
            ->where('type', ActivityType::PATIENT_MESSAGE->value)
            ->where('person_id', $person->id)
            ->when($mandate !== null, fn (Builder $query) => $query->where('sales_lead_id', $mandate->sales_lead_id));
    }

    /**
     * The patient's conversations, most recent activity first.
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].status string `open` or `closed` (handled by the team).
     * @responseField data[].unread_count integer Messages from the team the patient has not read yet.
     *
     * @response 200 scenario="Success" {"data":[{"id":12,"subject":"Vraag over de voorbereiding","category":{"id":1,"label":"Voorbereiding"},"sale":{"id":"101","label":"Total Bodyscan Royal+"},"status":"open","last_message_at":"2026-02-01T10:00:00+01:00","unread_count":1,"created_at":"2026-02-01T09:00:00+01:00"}]}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(Request $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $conversations = self::conversationsOf($person, AuthorizePatientMandate::mandate($request))
            ->with(['patientMessageCategory', 'salesLead.department', 'salesLead.lead.department'])
            ->withMax('patientMessages as last_message_at', 'created_at')
            ->withCount(['patientMessages as unread_count' => fn (Builder $query) => $query
                ->whereIn('sender_type', [PatientMessageSenderType::STAFF->value, PatientMessageSenderType::SYSTEM->value])
                ->where('is_read', false)])
            ->withCasts(['last_message_at' => 'datetime'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => PatientConversationResource::collection($conversations)]);
    }

    /**
     * Start a new conversation with a subject, category, optional sale and the first message.
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 201 scenario="Created" {"data":{"id":12,"subject":"Vraag over de voorbereiding","category":{"id":1,"label":"Voorbereiding"},"sale":null,"status":"open","last_message_at":"2026-02-01T10:00:00+01:00","unread_count":0,"created_at":"2026-02-01T10:00:00+01:00"}}
     * @response 422 scenario="Inactive or unknown category" {"message":"The selected category is invalid.","errors":{"category":["The selected category is invalid."]}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function store(PatientConversationStoreRequest $request, StartPatientConversationAction $startConversation): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $validated = $request->validated();
        $mandate = AuthorizePatientMandate::mandate($request);

        $conversation = $startConversation->handle(
            $person,
            $validated['subject'],
            (int) $validated['category'],
            isset($validated['sale_id']) ? (int) $validated['sale_id'] : null,
            $validated['body'],
            null,
            $request->file('attachments') ?? [],
            $mandate,
        );

        $conversation = self::conversationsOf($person, $mandate)
            ->with(['patientMessageCategory', 'salesLead.department', 'salesLead.lead.department'])
            ->withMax('patientMessages as last_message_at', 'created_at')
            ->withCasts(['last_message_at' => 'datetime'])
            ->findOrFail($conversation->id);

        return response()->json(['data' => new PatientConversationResource($conversation)], 201);
    }
}
