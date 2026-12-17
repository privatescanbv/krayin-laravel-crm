<?php

namespace Webkul\Admin\Http\Controllers\Contact\Persons;

use App\Actions\Patient\StartPatientConversationAction;
use App\Enums\EntityType;
use App\Enums\ActivityType;
use App\Http\Requests\StartPatientConversationRequest;
use App\Models\Anamnesis;
use App\Models\Order;
use App\Support\LeadReference;
use App\Models\SalesLead;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Resources\ActivityResource;
use Webkul\Contact\Models\Person;
use Webkul\Email\Repositories\AttachmentRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Lead\Models\Lead;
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
        protected ActivityRepository $activityRepository,
        protected EmailRepository $emailRepository,
        protected AttachmentRepository $attachmentRepository
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index($id)
    {
        if (request('tab') === ActivityType::SYSTEM->value) {
            $leadIds      = DB::table('lead_persons')->where('person_id', $id)->pluck('lead_id');
            $salesLeadIds = DB::table('saleslead_persons')->where('person_id', $id)->pluck('saleslead_id');
            $orderIds     = $salesLeadIds->isNotEmpty()
                ? Order::whereIn('sales_lead_id', $salesLeadIds)->pluck('id')
                : collect();

            $leadNames   = $leadIds->isNotEmpty()      ? Lead::whereIn('id', $leadIds)->get(['id', 'first_name', 'last_name', 'lastname_prefix'])->pluck('name', 'id') : collect();
            $salesNames  = $salesLeadIds->isNotEmpty() ? SalesLead::whereIn('id', $salesLeadIds)->pluck('name', 'id') : collect();
            $orderTitles = $orderIds->isNotEmpty()     ? Order::whereIn('id', $orderIds)->pluck('title', 'id') : collect();

            $query = Activity::withoutTeamChat()->where(function ($q) use ($id, $leadIds, $salesLeadIds, $orderIds) {
                $q->where('person_id', $id);
                if ($leadIds->isNotEmpty())      $q->orWhereIn('lead_id', $leadIds);
                if ($salesLeadIds->isNotEmpty()) $q->orWhereIn('sales_lead_id', $salesLeadIds);
                if ($orderIds->isNotEmpty())     $q->orWhereIn('order_id', $orderIds);
            });

            return $this->paginateSystemActivities($query, function ($items) use ($salesNames, $orderTitles) {
                $items->each(function ($a) use ($salesNames, $orderTitles) {
                    if ($a->lead_id) {
                        $a->entity_source = LeadReference::activityEntitySource((int) $a->lead_id);
                    } elseif ($a->sales_lead_id && $salesNames->has($a->sales_lead_id)) {
                        $a->entity_source = ['type' => 'sales', 'label' => 'Sales: '.$salesNames[$a->sales_lead_id],  'url' => route('admin.sales-leads.view', $a->sales_lead_id)];
                    } elseif ($a->order_id && $orderTitles->has($a->order_id)) {
                        $a->entity_source = ['type' => 'order', 'label' => 'Order: '.$orderTitles[$a->order_id],      'url' => route('admin.orders.view', $a->order_id)];
                    }
                });
            }, [EntityType::PERSON->value => [$id], EntityType::LEAD->value => $leadIds, EntityType::SALES->value => $salesLeadIds, EntityType::ORDER->value => $orderIds]);
        }

        $isDoneFilter = request()->has('is_done') ? (int) request('is_done') : null;

        // 1. Eigen person-activiteiten — geen label
        $personQuery = Activity::where('person_id', $id);
        if (! is_null($isDoneFilter)) {
            $personQuery->where('is_done', $isDoneFilter);
        }
        $personActivities = $personQuery->get();

        // 2. Lead-activiteiten — label "Lead: naam" (ook leads met anamnese of verwijderde lead)
        $leadIds = DB::table('lead_persons')->where('person_id', $id)->pluck('lead_id')
            ->merge(Anamnesis::query()->where('person_id', $id)->whereNotNull('lead_id')->pluck('lead_id'))
            ->unique()
            ->values();
        $leadActivities = collect();
        if ($leadIds->isNotEmpty()) {
            LeadReference::preload($leadIds->all());
            $leadQuery = Activity::whereIn('lead_id', $leadIds);
            if (! is_null($isDoneFilter)) {
                $leadQuery->where('is_done', $isDoneFilter);
            }
            $leadActivities = $leadQuery->get();
            $leadActivities->each(fn ($a) => $a->entity_source = LeadReference::activityEntitySource((int) $a->lead_id));
        }

        // 3. SalesLead-activiteiten — label "Sales: naam"
        $salesLeadIds = DB::table('saleslead_persons')->where('person_id', $id)->pluck('saleslead_id');
        $salesActivities = collect();
        if ($salesLeadIds->isNotEmpty()) {
            $salesNames = SalesLead::whereIn('id', $salesLeadIds)->pluck('name', 'id');
            $salesQuery = Activity::withoutTeamChat()->whereIn('sales_lead_id', $salesLeadIds);
            if (! is_null($isDoneFilter)) {
                $salesQuery->where('is_done', $isDoneFilter);
            }
            $salesActivities = $salesQuery->get();
            $salesActivities->each(fn ($a) => $a->entity_source = [
                'type'  => 'sales',
                'label' => 'Sales: '.($salesNames[$a->sales_lead_id] ?? $a->sales_lead_id),
                'url'   => route('admin.sales-leads.view', $a->sales_lead_id),
            ]);
        }

        // 4. Order-activiteiten — label "Order: titel"
        $orderActivities = collect();
        if ($salesLeadIds->isNotEmpty()) {
            $orderIds = Order::whereIn('sales_lead_id', $salesLeadIds)->pluck('id');
            if ($orderIds->isNotEmpty()) {
                $orderTitles = Order::whereIn('id', $orderIds)->pluck('title', 'id');
                $orderQuery = Activity::whereIn('order_id', $orderIds);
                if (! is_null($isDoneFilter)) {
                    $orderQuery->where('is_done', $isDoneFilter);
                }
                $orderActivities = $orderQuery->get();
                $orderActivities->each(fn ($a) => $a->entity_source = [
                    'type'  => 'order',
                    'label' => 'Order: '.($orderTitles[$a->order_id] ?? $a->order_id),
                    'url'   => route('admin.orders.view', $a->order_id),
                ]);
            }
        }

        $all = $personActivities
            ->merge($leadActivities)
            ->merge($salesActivities)
            ->merge($orderActivities)
            ->unique('id')
            ->values();

        return ActivityResource::collection(
            $this->concatEmailActivitiesFor('person', (int) $id, $all, $this->attachmentRepository)
        );
    }

    /**
     * Start a new patient portal conversation (subject, category, optional sale) for this person.
     */
    public function store(StartPatientConversationRequest $request, StartPatientConversationAction $startConversation, int $id): RedirectResponse
    {
        $person = Person::query()->findOrFail($id);
        $validated = $request->validated();

        $conversation = $startConversation->handle(
            $person,
            $validated['subject'],
            (int) $validated['category'],
            isset($validated['sale_id']) ? (int) $validated['sale_id'] : null,
            $validated['body'] ?? null,
            auth()->guard('user')->id(),
        );

        return redirect()->route('admin.activities.view', $conversation->id);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function concatEmailAsActivities($personId, $activities)
    {
        return $this->concatEmailActivitiesFor('person', (int) $personId, $activities, $this->attachmentRepository);
    }

}
