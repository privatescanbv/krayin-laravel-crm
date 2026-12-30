<?php

namespace App\Http\Controllers\Api;

use App\Enums\PatientMessageSenderType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientMessagesIndexRequest;
use App\Http\Requests\Api\PatientMessageStoreRequest;
use App\Http\Resources\PatientMessageResource;
use App\Http\Resources\PatientMessagesCollection;
use App\Models\PatientMessage;
use App\Models\PatientMessageCategory;
use App\Services\patientmessages\PatientMessageService;
use App\Services\PatientPortal\PatientMandateService;
use App\Services\PatientPortal\PatientOwnUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Webkul\Admin\Http\Resources\ActivityResource;

/**
 * Controller for managing person activities, specifically patient messages.
 */
class PersonActivityController extends Controller
{
    public function __construct(
        private readonly PatientMessageService $patientMessageService,
        private readonly PatientOwnUploadService $ownUploadService,
        private readonly PatientMandateService $mandateService,
    ) {}

    /**
     * Get all patient messages for a person, grouped by thread.
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].conversation_id integer|null The conversation (GET conversations) the message belongs to.
     * @responseField data[].category object|null Category `{id, label}` of the conversation, null for a conversation without a category.
     * @responseField data[].sale object|null Sale `{id, label}` the message is about.
     *
     * @response 200 scenario="Success" {"data":[{"id":1,"person_id":123,"sender_type":"patient","sender_id":null,"body":"Hallo","is_read":false,"conversation_id":12,"category":{"id":2,"label":"Afspraak"},"attachments":[{"id":456,"file_name":"verwijsbrief.pdf","download_url":"https://api.example.com/api/patient/3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d/documents/456/download"}],"sale":{"id":"101","label":"Total Bodyscan Royal+"},"created_at":"2026-02-01T10:00:00+01:00","updated_at":"2026-02-01T10:00:00+01:00","sender":null,"sender_name":"Patient"}],"meta":{"current_page":1,"per_page":15,"total":42}}
     * @response 200 scenario="Success (empty)" {"data":[],"meta":{"current_page":1,"per_page":15,"total":0}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientMessagesIndexRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $direction = $validated['order'] ?? 'asc';

        if (isset($validated['conversation_id'])) {
            PatientConversationController::conversationsOf($person, AuthorizePatientMandate::mandate($request))->findOrFail($validated['conversation_id']);
        }

        $paginator = PatientMessage::query()
            ->where('person_id', $person->id)
            ->with(['sender', 'person', 'delegatePerson', 'activity.patientMessageCategory', 'salesLead.department', 'salesLead.lead.department', 'attachmentActivity.files', 'attachmentActivity.documentType', 'attachmentActivity.purchaseInvoice'])
            ->when(isset($validated['sale_id']), fn ($q) => $q->where('sales_lead_id', $validated['sale_id']))
            ->when(isset($validated['conversation_id']), fn ($q) => $q->where('activity_id', $validated['conversation_id']))
            ->when(isset($validated['before']), fn ($q) => $q->where('id', '<', $validated['before']))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate($perPage)
            ->appends($request->query());

        return PatientMessagesCollection::fromPaginator($paginator, $paginator->getCollection())->response();
    }

    /**
     * Message categories a patient can choose from when sending a message.
     *
     * Only active categories, in their set order; managed in the CRM under Instellingen → Chatcategorieën.
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 200 scenario="Success" {"data":[{"id":2,"label":"Afspraak"}]}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function categories(Request $request): JsonResponse
    {
        $categories = PatientMessageCategory::query()->active()->get()
            ->map(fn (PatientMessageCategory $category) => ['id' => $category->id, 'label' => $category->name]);

        return response()->json(['data' => $categories]);
    }

    /**
     * Reply in a conversation (start one with POST conversations).
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 201 scenario="Created (data is the message activity, kept for the current portal)" {"message":"Message created successfully.","data":{"id":12,"type":"patient_message"},"attachments":[{"id":456,"file_name":"verwijsbrief.pdf","download_url":"https://api.example.com/api/patient/3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d/documents/456/download"}]}
     * @response 404 scenario="Conversation of another patient" {"message":"Not Found"}
     * @response 422 scenario="Sale of another patient" {"message":"The selected sale id is invalid.","errors":{"sale_id":["The selected sale id is invalid."]}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function store(PatientMessageStoreRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);
        $validated = $request->validated();

        $this->ownUploadService->assertSaleOfPatient($validated['sale_id'] ?? null, $person);

        $mandate = AuthorizePatientMandate::mandate($request);
        $conversation = PatientConversationController::conversationsOf($person, $mandate)->findOrFail($validated['conversation_id']);

        $patientMessage = DB::transaction(function () use ($request, $validated, $person, $conversation, $mandate) {
            $attachmentActivity = $request->hasFile('attachments')
                ? $this->ownUploadService->store(
                    $person,
                    'Bijlage bij bericht',
                    null,
                    array_map(fn ($file) => ['name' => $file->getClientOriginalName(), 'file' => $file], $request->file('attachments')),
                    $validated['sale_id'] ?? null,
                )
                : null;

            if ($mandate !== null) {
                $this->mandateService->logDelegateAction($mandate, "bericht verstuurd in gesprek {$conversation->id} namens de patiënt", PatientMandateService::OBJECT_CONVERSATION, $conversation->id);
            }

            return PatientMessage::create([
                'sender_type'                 => PatientMessageSenderType::PATIENT->value,
                'body'                        => $validated['body'],
                'person_id'                   => $person->id,
                'delegate_person_id'          => $mandate?->recipient_person_id,
                'activity_id'                 => $conversation->id,
                'sales_lead_id'               => $validated['sale_id'] ?? $conversation->sales_lead_id,
                'attachment_activity_id'      => $attachmentActivity?->id,
            ]);
        });

        // Refresh to get activity_id set by observer
        $patientMessage->refresh();

        return response()->json([
            'message'     => 'Message created successfully.',
            // The activity holds the full person record of the patient; a delegate gets only the message.
            'data' => $mandate !== null
                ? new PatientMessageResource($patientMessage)
                : new ActivityResource($patientMessage->activity->load('user', 'person')),
            'attachments' => PatientMessageResource::attachmentsOf($patientMessage->load('attachmentActivity.files', 'attachmentActivity.documentType', 'attachmentActivity.purchaseInvoice')),
        ], 201);
    }

    /**
     * Mark messages from the team as read, up to and including the given message id. Newer messages stay unread.
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @bodyParam up_to_id integer required Id of the newest message the patient has seen. Example: 120
     *
     * @response 200 scenario="Success" {"data":{"marked_count":3}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function markReadUpTo(Request $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $validated = $request->validate(['up_to_id' => ['required', 'integer', 'min:1']]);

        $markedCount = $this->patientMessageService->markAllMessagesReadForPatient($person, (int) $validated['up_to_id']);

        return response()->json(['data' => ['marked_count' => $markedCount]]);
    }

    /**
     * Mark all messages as read by patient (not employee). Kept for the current portal; the new portal uses POST messages/read.
     *
     * @group Patient messages
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 200 scenario="Success" {"message":"Messages marked as read.","data":{"marked_count":3}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function markAsRead(Request $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $markedCount = $this->patientMessageService->markAllMessagesReadForPatient($person);

        return response()->json([
            'message' => 'Messages marked as read.',
            'data'    => [
                'marked_count' => $markedCount,
            ],
        ]);
    }
}
