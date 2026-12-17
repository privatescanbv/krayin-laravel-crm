<?php

namespace Webkul\Admin\Http\Controllers\Lead;

use App\Actions\Activities\CreateActivityForLeadAction;
use App\Actions\Activities\DuplicateException;
use App\Enums\EntityType;
use App\Enums\ActivityType;
use App\Models\Department;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Resources\ActivityResource;
use Webkul\Email\Models\Email;
use Webkul\Email\Repositories\AttachmentRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Admin\Http\Controllers\Concerns\ConcatsEmailActivities;

class ActivityController extends Controller
{
    use ConcatsEmailActivities;
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ActivityRepository   $activityRepository,
        protected EmailRepository      $emailRepository,
        protected AttachmentRepository $attachmentRepository,
        protected LeadRepository       $leadRepository,
        private readonly CreateActivityForLeadAction $createActivityAction
    )
    {
    }

    /**
     * Get the default group for a lead based on its department.
     */
    public function getDefaultGroup(int $id)
    {
        $lead = $this->leadRepository->findOrFail($id);
        $groupId = Department::getGroupIdForLead($lead);

        return response()->json([
            'group_id' => $groupId,
        ]);
    }

    /**
     * Store a newly created activity in storage.
     */
    public function store(Request $request, int $id)
    {
        try {
            $this->validate($request, [
                'type' => 'required|in:task,meeting,call',
                'comment' => 'required_if:type,note',
                'description' => 'nullable|string',
                'user_id' => 'nullable|exists:users,id',
                'schedule_to' => 'required_unless:type,note,file|date_format:Y-m-d H:i:s',
                'file' => 'required_if:type,file',
            ]);
            // Prefer explicitly provided comment; otherwise, fall back to description
            $request->merge([
                'comment' => $request->has('comment') && $request->input('comment') !== ''
                    ? $request->input('comment')
                    : $request->input('description')
            ]);

            // Ensure person_id is not saved when storing activity for a lead
            $request->request->remove('person_id');

            $data = $request->all();
            unset($data['schedule_from']);
            Activity::normalizeForeignKeys($data);

            // Always load the lead for department validation
            try {
                $activity = $this->createActivityAction->executeForId(
                    $id,
                    $request->type == 'note' ? true : false,
                    $data
                );
            } catch (DuplicateException $e) {
                return response()->json([
                    'message' => __('messages.activity.duplicate_lead'),
                    'errors'  => ['title' => [__('messages.activity.duplicate_lead')]]
                ], 409);
            }
            return response()->json([
                'data' => new ActivityResource($activity),
                'message' => trans('admin::app.activities.create-success'),
            ]);
        } catch (Exception $e) {
            Log::error('Lead activities store: exception', [
                'lead_id' => $id,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Display a listing of the resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(string $leadId)
    {
        if (request('tab') === ActivityType::SYSTEM->value) {
            return $this->paginateSystemActivities(Activity::where('lead_id', $leadId), deadlineSubjects: [EntityType::LEAD->value => [$leadId]]);
        }

        $isDoneFilter = request()->has('is_done') ? (int) request('is_done') : null;

        $query = Activity::where('lead_id', $leadId);
        if (! is_null($isDoneFilter)) {
            $query->where('is_done', $isDoneFilter);
        }

        return ActivityResource::collection(
            $this->concatEmailActivitiesFor('lead', (int) $leadId, $query->with('documentType')->get(), $this->attachmentRepository, $isDoneFilter)
        );
    }

    public function countOpen(string $leadId)
    {
        $count = $this->activityRepository
            ->where('lead_id', $leadId)
            ->where('is_done', 0)
            ->count();
        $unreadEmail = Email::forLeadThreadAndUnread($leadId)
            ->count();
        return response()->json([
            'data' => $count + $unreadEmail,
        ]);
    }

    /**
     * Add email as activities
     */
    public function concatEmailAsActivities($leadId, $activities)
    {
        return $this->concatEmailActivitiesFor('lead', (int) $leadId, $activities, $this->attachmentRepository);
    }
}
