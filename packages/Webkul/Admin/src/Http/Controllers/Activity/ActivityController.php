<?php

namespace Webkul\Admin\Http\Controllers\Activity;

use App\Actions\Activities\CreatePatientMessageFromActivityAction;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\EntityType;
use App\Enums\WebhookType;
use App\Http\Controllers\Concerns\HandlesReturnUrl;
use App\Models\ActivityAction;
use App\Models\Department;
use App\Models\DocumentType;
use Illuminate\Validation\Rule;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\ActivityStatusService;
use App\Services\Anamnesis\GvlAuditLogger;
use App\Services\patientmessages\PatientMessageService;
use App\Services\WebhookService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Activity\Repositories\FileRepository;
use Webkul\Activity\Services\ViewService;
use Webkul\Admin\DataGrids\Activity\ActivityDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\MassDestroyRequest;
use Webkul\Admin\Http\Requests\MassUpdateRequest;
use Webkul\Admin\Http\Resources\ActivityResource;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Repositories\GroupRepository;

class ActivityController extends Controller
{
    use HandlesReturnUrl;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ActivityRepository $activityRepository,
        protected FileRepository $fileRepository,
        protected AttributeRepository $attributeRepository,
        protected WebhookService $webhookService,
        protected ?ViewService $viewService,
        private readonly PatientMessageService $patientMessageService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        $views = [];
        $currentView = 'for_me';

        if ($this->viewService) {
            $views = $this->viewService->getAvailableViews();
            $currentView = request()->get('view', $this->viewService->getDefaultView()['key']);
        }

        return view('admin::activities.index', compact('views', 'currentView'));
    }

    /**
     * Returns a listing of the resource.
     */
    public function get(): JsonResponse
    {
        // Calendar view was removed; always return datagrid payload.
        // Intentionally ignore any `view_type` query param (e.g. `calendar`).
        return datagrid(ActivityDataGrid::class)->process();
    }

    /**
     * Return open (is_done = 0) activities for a given lead.
     */
    public function openByLead(int $leadId): JsonResponse
    {
        $activities = $this->activityRepository
            ->where('lead_id', $leadId)
            ->where('is_done', 0)
            ->orderBy('schedule_to', 'asc')
            ->get();

        return response()->json([
            'data' => ActivityResource::collection($activities),
        ]);
    }

    /**
     * Return persons linked to a given entity (lead, sales_lead, or order).
     * Used by the file-upload dialog to let users pick which person to share with.
     */
    public function personsForEntity(Request $request): JsonResponse
    {
        $entityType = $request->query('entity_type');
        $entityId = (int) $request->query('entity_id');

        $nameSelect = array_map(fn ($f) => "persons.{$f}", array_merge(['id'], Person::NAME_FIELDS));

        $persons = match ($entityType) {
            'lead'       => Lead::findOrFail($entityId)->persons()->select($nameSelect)->get(),
            'sales_lead' => SalesLead::findOrFail($entityId)->persons()->select($nameSelect)->get(),
            'order'      => optional(Order::findOrFail($entityId)->salesLead)?->persons()->select($nameSelect)->get() ?? collect(),
            default      => collect(),
        };

        return response()->json([
            'data' => $persons->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
        ]);
    }

    /**
     * Get available views.
     */
    public function getViews(): JsonResponse
    {
        $views = $this->viewService->getAvailableViews();

        return response()->json([
            'views' => $views,
        ]);
    }

    /**
     * Display the specified activity — redirects to the combined edit screen.
     */
    public function view(int $id): \Illuminate\Http\RedirectResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        if (ActivityType::PATIENT_MESSAGE->value == $activity->type?->value) {
            $this->patientMessageService->markAllMessagesAsReadForEmployee($activity);
        }

        return $this->redirectToRoutePreservingReturnUrl('admin.activities.edit', $id);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(): RedirectResponse|JsonResponse
    {
        $this->validate(request(), [
            'type'              => 'required',
            'title'             => 'required_if:type,note|nullable|string|max:255',
            'group_id'          => 'nullable|exists:groups,id',
            'comment'           => 'required_if:type,note',
            'schedule_to'       => 'required_unless:type,note,file|date',
            'file'              => 'required_if:type,file',
            'document_type_id'  => ['nullable', 'integer', Rule::exists('document_types', 'id')->where(
                fn ($q) => $q->whereNull('key')->orWhere('key', '!=', DocumentType::KEY_TO_MIGRATE)
            )],
        ]);

        Event::dispatch('activity.create.before');

        // Auto-assign group if not specified but user has a group
        $data = request()->all();
        unset($data['schedule_from']);
        logger()->info('Activity store data', $data);

        // If lead_id is set, ensure we do not also bind a person via pivot
        if (! empty($data['lead_id'])) {
            unset($data['person_id']);
        }

        // Extract person_ids before passing data to repository (not a column on activities)
        $personIds = array_filter(array_map('intval', (array) ($data['person_ids'] ?? [])));
        unset($data['person_ids']);

        $publishToPortal = filter_var($data['publish_to_portal'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($data['publish_to_portal']);

        Activity::normalizeForeignKeys($data);

        $activity = $this->activityRepository->create(array_merge($data, [
            'is_done' => (request('type') == ActivityType::NOTE->value || request('type') == ActivityType::FILE->value) ? 1 : 0,
        ]));

        // Set person_id FK when explicitly provided
        if (! empty($personIds) && ! $activity->person_id) {
            $activity->update(['person_id' => $personIds[0]]);
        }

        // Sync portal persons pivot and notify
        if ($publishToPortal) {
            $portalPersonIds = ! empty($personIds) ? $personIds : $activity->getPatientsFromActivity()->pluck('id')->all();

            if (! empty($portalPersonIds)) {
                $activity->syncPortalPersons($portalPersonIds);
                CreatePatientMessageFromActivityAction::notifyPortalPersons($activity);
            }
        }

        $didChange = $this->updateStatus($activity);
        if ($didChange) {
            $activity->save();
        }

        Event::dispatch('activity.create.after', $activity);

        if (request()->ajax()) {
            return response()->json([
                'data'    => new ActivityResource($activity),
                'message' => trans('admin::app.activities.create-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.create-success'));

        return redirect()->back();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        $activity = $this->activityRepository->with([
            'lead', 'salesLead', 'clinic', 'order', 'person',
            'files', 'portalPersons', 'documentType', 'group', 'emails',
        ])->findOrFail($id);

        abort_if($activity->isRestrictedAudit() && ! auth()->guard('user')->user()?->isGlobalAdmin(), 403);

        if (in_array($activity->additional['audit'] ?? null, [Activity::AUDIT_FORM_DEADLINE, Activity::AUDIT_FORM_DEADLINE_SETTING], true)) {
            app(GvlAuditLogger::class)->deadlineHistoryViewed(GvlAuditLogger::SUBJECT_ACTIVITY, $activity->id);
        }

        $groups = app(GroupRepository::class)->all();

        $leadId = old('lead_id') ?? $activity->lead_id;

        $lookUpEntityData = $this->attributeRepository->getLookUpEntity('leads', $leadId);

        // Determine which entity this activity belongs to — driven by EntityType enum
        $relatedEntityType = EntityType::resolveFromActivity($activity);
        $relatedEntity = $relatedEntityType
            ? $activity->{$relatedEntityType->getRelation()}
            : null;

        if ($relatedEntityType && ! $relatedEntity) {
            Log::error('Activity entity relation resolved to null', [
                'activity_id'   => $activity->id,
                'entity_type'   => $relatedEntityType->value,
                'foreign_key'   => $relatedEntityType->getForeignKey(),
                'foreign_value' => $activity->{$relatedEntityType->getForeignKey()},
            ]);
        }
        $user = auth()->guard('user')->user();
        $canTakeover = $user->hasPermission('activities.takeover');

        $actions = ActivityAction::where('activity_id', $activity->id)
            ->with('creator')
            ->orderByDesc('created_at')
            ->get();

        return view('admin::activities.edit', compact('activity', 'groups', 'lookUpEntityData', 'relatedEntity', 'relatedEntityType', 'canTakeover', 'actions'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update($id): RedirectResponse|JsonResponse
    {
        // Get the current activity to check permissions
        $activity = $this->activityRepository->findOrFail($id);

        if ($this->isLockedDocument($activity)) {
            return $this->lockedDocumentResponse();
        }

        request()->validate(['document_type_id' => 'sometimes|required|integer|exists:document_types,id']);

        if (request()->filled('document_type_id')) {
            $newType = DocumentType::find(request('document_type_id'));

            if ($newType?->key === DocumentType::KEY_PRESCRIPTION) {
                return $this->lockedDocumentResponse();
            }
        }

        // Files are created as done and are never reopened, so they stay editable.
        if ($activity->is_done && $activity->type !== ActivityType::FILE) {
            return $this->completedActivityResponse();
        }

        // Check if user_id is being changed and if user has permission
        if (request()->has('user_id') && request('user_id') != $activity->user_id) {
            $currentUser = auth()->guard('user')->user();

            // Only allow user_id change if:
            // 1. Current user is the assigned user, OR
            // 2. Current user has takeover permission
            if ($activity->user_id && $activity->user_id != $currentUser->id && ! $currentUser->hasPermission('activities.takeover')) {
                if (request()->ajax()) {
                    return response()->json([
                        'message' => 'Je hebt geen rechten om de toewijzing van deze activiteit te wijzigen.',
                    ], 403);
                }

                session()->flash('error', 'Je hebt geen rechten om de toewijzing van deze activiteit te wijzigen.');

                return redirect()->back();
            }
        }

        // Validate that assigned user is active
        if (request()->has('user_id') && request('user_id')) {
            $validator = Validator::make(
                ['user_id' => request('user_id')],
                ['user_id' => 'active_user']
            );

            if ($validator->fails()) {
                if (request()->ajax()) {
                    return response()->json([
                        'message' => $validator->errors()->first('user_id'),
                    ], 422);
                }

                session()->flash('error', $validator->errors()->first('user_id'));

                return redirect()->back();
            }
        }

        $this->validate(request(), [
            'group_id'    => 'required|exists:groups,id',
            'schedule_to' => 'nullable|date',
        ]);

        Event::dispatch('activity.update.before', $id);

        $data = request()->all();
        unset($data['schedule_from']);

        // Only allow type changes between user-selectable types (CALL, TASK).
        // For non-user-selectable types (FILE, NOTE, SYSTEM, PATIENT_MESSAGE), ignore the submitted type.
        if (isset($data['type'])) {
            $newType = ActivityType::tryFrom($data['type']);
            if (! $newType || ! $newType->isUserSelectable() || ! $activity->type?->isUserSelectable()) {
                $data['type'] = $activity->type?->value;
            }
        }

        // Non-admins cannot change the description of CALL or TASK activities.
        $restrictedTypes = [ActivityType::CALL->value, ActivityType::TASK->value];
        if (in_array($activity->type?->value, $restrictedTypes, true)
            && ! auth()->guard('user')->user()?->isGlobalAdmin()
        ) {
            $data['comment'] = $activity->comment;
        }

        Activity::normalizeForeignKeys($data);

        $publishToPortal = null;
        if (array_key_exists('publish_to_portal', $data)) {
            $publishToPortal = filter_var($data['publish_to_portal'], FILTER_VALIDATE_BOOLEAN);
            unset($data['publish_to_portal']);
        }

        $requestedStatus = isset($data['status']) ? (string) $data['status'] : null;

        $activity = $this->activityRepository->update($data, $id);

        if ($publishToPortal === true && ! $activity->isPublishedToPortal()) {
            $portalPersonIds = $activity->getPatientsFromActivity()->pluck('id')->all();
            if (! empty($portalPersonIds)) {
                $activity->syncPortalPersons($portalPersonIds);
                CreatePatientMessageFromActivityAction::notifyPortalPersons($activity);
            }
        } elseif ($publishToPortal === false) {
            $activity->portalPersons()->detach();
        }

        // Synchronize is_done and status both ways
        $didChange = false;

        // If is_done explicitly provided, take precedence
        if (array_key_exists('is_done', $data)) {
            $didChange = $this->updateStatus($activity);
        } elseif ($requestedStatus !== null) {
            // TODO refactor this code, simplify
            // If status explicitly provided
            if ($requestedStatus === ActivityStatus::DONE->value) {
                if (! $activity->is_done) {
                    $activity->is_done = 1;
                    $didChange = true;
                }
                if (($activity->status?->value ?? null) !== ActivityStatus::DONE->value) {
                    $activity->status = ActivityStatus::DONE;
                    $didChange = true;
                }
            } elseif ($requestedStatus === ActivityStatus::IN_PROGRESS->value) {
                // In progress is always allowed
                if ($activity->is_done) {
                    $activity->is_done = 0;
                    $didChange = true;
                }
                if (($activity->status?->value ?? null) !== ActivityStatus::IN_PROGRESS->value) {
                    $activity->status = ActivityStatus::IN_PROGRESS;
                    $didChange = true;
                }
            } else {
                // Other statuses must match computed
                if ($activity->is_done) {
                    $activity->is_done = 0;
                    $didChange = true;
                }
                $computed = ActivityStatusService::computeStatus(null, $activity->schedule_to, $activity->status);
                if ($computed->value !== $requestedStatus) {
                    // Reject with computed suggestion
                    if (($activity->status?->value ?? null) !== $computed->value) {
                        $activity->status = $computed;
                        $didChange = true;
                    }
                    if (request()->ajax()) {
                        $labels = [
                            ActivityStatus::ACTIVE->value      => 'Actief',
                            ActivityStatus::IN_PROGRESS->value => 'In behandeling',
                            ActivityStatus::ON_HOLD->value     => 'On hold',
                            ActivityStatus::EXPIRED->value     => 'Verlopen',
                            ActivityStatus::DONE->value        => 'Afgerond',
                        ];

                        return response()->json([
                            'message'      => 'Deze status is niet mogelijk voor de huidige datumrange.',
                            'status'       => $computed->value,
                            'status_label' => $labels[$computed->value] ?? $computed->value,
                        ], 422);
                    }
                } else {
                    if (($activity->status?->value ?? null) !== $computed->value) {
                        $activity->status = $computed;
                        $didChange = true;
                    }
                }
            }
        } else {
            // No explicit flags, keep consistent automatically (respect IN_PROGRESS sticky and DONE sticky via service)
            $computed = ActivityStatusService::computeStatus(null, $activity->schedule_to, $activity->status);
            if (($activity->status?->value ?? null) !== $computed->value) {
                $activity->status = $computed;
                $didChange = true;
            }
        }

        if ($didChange) {
            $activity->save();
        }

        // Send webhook if activity is marked as done
        if (isset($data['is_done']) && $data['is_done']) {
            $this->webhookService->sendWebhook([
                'type'     => WebhookType::LEAD_ACTIVITY_IS_DONE->value,
                'activity' => [
                    'id'            => $activity->id,
                    'type'          => $activity->type,
                    'title'         => $activity->title,
                    'comment'       => $activity->comment,
                    'schedule_from' => $activity->schedule_from,
                    'schedule_to'   => $activity->schedule_to,
                    'lead_id'       => $activity->lead_id,
                ],
            ],
                WebhookType::LEAD_ACTIVITY_IS_DONE);
        }

        Event::dispatch('activity.update.after', $activity);

        if (request()->ajax()) {
            return response()->json([
                'data'    => new ActivityResource($activity),
                'message' => trans('admin::app.activities.update-success'),
                'status'  => $activity->status?->value,
            ]);
        }

        session()->flash('success', trans('admin::app.activities.update-success'));

        if ($redirect = $this->redirectIfResolvedReturnUrl()) {
            return $redirect;
        }

        // Fallback: when completing an activity without a return_url, redirect to the related entity
        $isCompleting = (isset($data['is_done']) && $data['is_done'])
            || ($requestedStatus !== null && $requestedStatus === ActivityStatus::DONE->value);

        if ($isCompleting) {
            if ($activity->order_id) {
                return redirect()->route('admin.orders.view', $activity->order_id);
            }

            if ($activity->lead_id) {
                return redirect()->route('admin.leads.view', $activity->lead_id);
            }

            if ($activity->person_id) {
                return redirect()->route('admin.contacts.persons.view', $activity->person_id);
            }
        }

        return redirect()->route('admin.activities.index');
    }

    /**
     * Mark a single activity as done without requiring a full update payload.
     */
    public function markDone(int $id): RedirectResponse|JsonResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        Event::dispatch('activity.update.before', $id);

        $activity->is_done = 1;
        $activity->status  = ActivityStatus::DONE;
        $activity->save();

        $this->webhookService->sendWebhook([
            'type'     => WebhookType::LEAD_ACTIVITY_IS_DONE->value,
            'activity' => [
                'id'            => $activity->id,
                'type'          => $activity->type,
                'title'         => $activity->title,
                'comment'       => $activity->comment,
                'schedule_from' => $activity->schedule_from,
                'schedule_to'   => $activity->schedule_to,
                'lead_id'       => $activity->lead_id,
            ],
        ], WebhookType::LEAD_ACTIVITY_IS_DONE);

        Event::dispatch('activity.update.after', $activity);

        if (request()->ajax()) {
            return response()->json([
                'data'    => new ActivityResource($activity),
                'message' => trans('admin::app.activities.update-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.update-success'));

        if ($redirect = $this->redirectIfResolvedReturnUrl()) {
            return $redirect;
        }

        if ($activity->order_id) {
            return redirect()->route('admin.orders.view', $activity->order_id);
        }

        if ($activity->lead_id) {
            return redirect()->route('admin.leads.view', $activity->lead_id);
        }

        return redirect()->route('admin.activities.index');
    }

    /**
     * Reopen a completed activity (set is_done = 0).
     */
    public function reopen(int $id): RedirectResponse|JsonResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        Event::dispatch('activity.update.before', $id);

        $activity->is_done = 0;
        $activity->status  = ActivityStatusService::computeStatus(null, $activity->schedule_to, null);
        $activity->save();

        Event::dispatch('activity.update.after', $activity);

        if (request()->ajax()) {
            return response()->json([
                'data'    => new ActivityResource($activity),
                'message' => trans('admin::app.activities.update-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.update-success'));

        if ($redirect = $this->redirectIfResolvedReturnUrl()) {
            return $redirect;
        }

        return redirect()->route('admin.activities.edit', $id);
    }

    /**
     * Mass Update the specified resources.
     */
    public function massUpdate(MassUpdateRequest $massUpdateRequest): JsonResponse
    {
        $activities = $this->activityRepository->findWhereIn('id', $massUpdateRequest->input('indices'));

        foreach ($activities as $activity) {
            Event::dispatch('activity.update.before', $activity->id);

            $activity = $this->activityRepository->update([
                'is_done' => $massUpdateRequest->input('value'),
            ], $activity->id);

            // Send webhook if activity is marked as done
            if ($massUpdateRequest->input('value')) {
                $this->webhookService->sendWebhook([
                    'type'     => WebhookType::LEAD_ACTIVITY_IS_DONE->value,
                    'activity' => [
                        'id'            => $activity->id,
                        'type'          => $activity->type,
                        'title'         => $activity->title,
                        'comment'       => $activity->comment,
                        'schedule_from' => $activity->schedule_from,
                        'schedule_to'   => $activity->schedule_to,
                        'lead_id'       => $activity->lead_id,
                    ],
                ],
                    WebhookType::LEAD_ACTIVITY_IS_DONE);
            }

            Event::dispatch('activity.update.after', $activity);
        }

        return response()->json([
            'message' => trans('admin::app.activities.mass-update-success'),
        ]);
    }

    /**
     * Download file from storage.
     */
    public function download(int $id): StreamedResponse
    {
        try {
            $file = $this->fileRepository->findOrFail($id);

            $disk = $file->resolveDisk();

            if ($disk === null) {
                logger()->error('Activity file download failed: file missing on all disks', [
                    'activity_file_id' => $file->id,
                    'path'             => $file->path,
                ]);
                abort(404);
            }

            $downloadName = basename($file->path);

            return Storage::disk($disk)->download($file->path, $downloadName);
        } catch (Exception $exception) {
            Log::warning('Activity file download failed: '.$exception->getMessage(), [
                'activity_file_id' => $id,
            ]);
            abort(404);
        }
    }

    /*
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): RedirectResponse|JsonResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        if ($this->isLockedDocument($activity)) {
            return $this->lockedDocumentResponse();
        }

        abort_if($activity->type === ActivityType::SYSTEM, 403, 'Systeemlogregels kunnen niet worden verwijderd.');

        $leadId = $activity->lead_id;
        $orderId = $activity->order_id;
        $salesLeadId = $activity->sales_lead_id;
        $firstPersonId = $activity->person_id;

        try {
            Event::dispatch('activity.delete.before', $id);
            $activity->delete();

            Event::dispatch('activity.delete.after', $id);

            // ✅ JSON request (AJAX / API)
            if (request()->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Activiteit is verwijderd.',
                    'data'    => [
                        'activity_id' => $id,
                    ],
                ]);
            }

            session()->flash('success', 'Activiteit is verwijderd.');

            if ($redirect = $this->redirectIfResolvedReturnUrl()) {
                return $redirect;
            }

            if ($leadId) {
                return redirect()->route('admin.leads.view', $leadId);
            }

            if ($orderId) {
                return redirect()->route('admin.orders.view', $orderId);
            }

            if ($salesLeadId) {
                return redirect()->route('admin.sales_leads.view', $salesLeadId);
            }

            if ($firstPersonId) {
                return redirect()->route('admin.contacts.persons.view', $firstPersonId);
            }

            return redirect()->route('admin.activities.index');
        } catch (Exception $exception) {
            logger()->error('Could not delete activity: '.$exception->getMessage());

            return response()->json([
                'message' => trans('admin::app.activities.destroy-failed'),
            ], 400);
        }
    }

    /**
     * Mass Delete the specified resources.
     */
    public function massDestroy(MassDestroyRequest $massDestroyRequest): JsonResponse
    {
        $activities = $this->activityRepository->findWhereIn('id', $massDestroyRequest->input('indices'));

        abort_if(
            $activities->contains(fn ($activity) => $activity->type === ActivityType::SYSTEM),
            403,
            'Systeemlogregels kunnen niet worden verwijderd.'
        );

        try {
            foreach ($activities as $activity) {
                Event::dispatch('activity.delete.before', $activity->id);

                $this->activityRepository->delete($activity->id);

                Event::dispatch('activity.delete.after', $activity->id);
            }

            return response()->json([
                'message' => trans('admin::app.activities.mass-destroy-success'),
            ]);
        } catch (Exception $exception) {
            return response()->json([
                'message' => trans('admin::app.activities.mass-delete-failed'),
            ], 400);
        }
    }

    /**
     * Resolve default user group for an entity (lead, order, sales lead).
     */
    public function getDefaultGroupForEntity(): JsonResponse
    {
        $entity = request('entity');
        $entityId = (int) request('entity_id');

        try {
            $groupId = match ($entity) {
                'lead' => Department::getGroupIdForLead(
                    app(LeadRepository::class)->findOrFail($entityId)
                ),
                'order' => $this->resolveDefaultGroupIdForOrder($entityId),
                'sales_lead' => $this->resolveDefaultGroupIdForSalesLead($entityId),
                default => throw new Exception("Unknown entity type: {$entity}"),
            };
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Kan geen standaardgroep bepalen voor deze entiteit.',
            ], 422);
        }

        return response()->json([
            'group_id' => $groupId,
        ]);
    }

    private function resolveDefaultGroupIdForOrder(int $orderId): int
    {
        $order = Order::with('salesLead.lead')->findOrFail($orderId);
        $department = $order->salesLead?->getDepartment();

        if ($department) {
            return Department::getGroupIdForDepartmentId($department->id);
        }

        if ($order->salesLead?->lead) {
            return Department::getGroupIdForLead($order->salesLead->lead);
        }

        return Department::getGroupIdForDepartmentId(Department::findPrivateScanId());
    }

    private function resolveDefaultGroupIdForSalesLead(int $salesLeadId): int
    {
        $salesLead = SalesLead::with('lead.department', 'department')->findOrFail($salesLeadId);
        $department = $salesLead->getDepartment();

        if ($department) {
            return Department::getGroupIdForDepartmentId($department->id);
        }

        if ($salesLead->lead) {
            return Department::getGroupIdForLead($salesLead->lead);
        }

        return Department::getGroupIdForDepartmentId(Department::findPrivateScanId());
    }

    /**
     * @return bool true, if entity has changed and needs saving
     */
    private function updateStatus(Activity $activity): bool
    {
        if ($activity->is_done) {
            if (($activity->status?->value ?? null) !== ActivityStatus::DONE->value) {
                $activity->status = ActivityStatus::DONE;

                return true;
            }
        } else {
            // Un-done: compute status based on dates
            $computed = ActivityStatusService::computeStatus(null, $activity->schedule_to, ActivityStatus::ACTIVE);
            if (($activity->status?->value ?? null) !== $computed->value) {
                $activity->status = $computed;

                return true;
            }
        }

        return false;

    }


    /**
     * Link or unlink entity FKs on an activity (person, lead, sales_lead, order, clinic).
     * Accepts only nullable FK fields — all other activity fields are ignored.
     */
    public function linkEntity(int $id): JsonResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        if ($activity->is_done) {
            return response()->json([
                'message' => 'Deze activiteit is afgerond. Heropen de activiteit om deze te wijzigen.',
            ], 422);
        }

        $allowed = ['person_id', 'lead_id', 'sales_lead_id', 'order_id', 'clinic_id'];

        $data = array_intersect_key(request()->all(), array_flip($allowed));

        Activity::normalizeForeignKeys($data);

        $activity->update($data);

        return response()->json([
            'data'    => new ActivityResource($activity->refresh()),
            'message' => 'Koppeling bijgewerkt.',
        ]);
    }

    /**
     * A Recept (prescription) document is locked after creation: it cannot be edited or
     * deleted, and its type cannot be swapped to/from "Recept" to bypass the rule (G-6a).
     */
    private function isLockedDocument(Activity $activity): bool
    {
        return $activity->type === ActivityType::FILE
            && $activity->documentType?->key === DocumentType::KEY_PRESCRIPTION;
    }

    private function lockedDocumentResponse(): RedirectResponse|JsonResponse
    {
        $message = 'Dit document is een recept en kan niet gewijzigd of verwijderd worden.';

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json(['message' => $message], 422);
        }

        session()->flash('error', $message);

        return redirect()->back();
    }

    private function completedActivityResponse(): RedirectResponse|JsonResponse
    {
        $message = 'Deze activiteit is afgerond. Heropen de activiteit om deze te wijzigen.';

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json(['message' => $message], 422);
        }

        session()->flash('error', $message);

        return redirect()->back();
    }
}
