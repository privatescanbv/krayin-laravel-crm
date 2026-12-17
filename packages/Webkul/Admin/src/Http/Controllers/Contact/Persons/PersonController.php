<?php

namespace Webkul\Admin\Http\Controllers\Contact\Persons;

use App\Actions\Persons\CreatePortalAccountAction;
use App\Support\EmailNormalizer;
use App\Support\PhoneNormalizer;
use App\Actions\Persons\DeletePortalAccountAction;
use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Http\Controllers\Api\PatientConversationController;
use App\Enums\ContactLabel;
use App\Enums\DuplicateEntityType;
use App\Enums\PortalRevocationReason;
use App\Helpers\Comparable;
use App\Http\Controllers\Concerns\HandlesReturnUrl;
use App\Http\Controllers\Concerns\NormalizesContactFields;
use App\Http\Requests\Admin\PersonSuggestRequest;
use App\Models\Address;
use App\Repositories\AddressRepository;
use App\Services\DuplicateFalsePositiveService;
use App\Services\Insurance\InsuranceAuditLogger;
use App\Services\Insurance\InsuranceHistoryReader;
use App\Services\PersonDuplicateCacheService;
use App\Services\PersonKeycloakService;
use App\Services\PersonSuggestionService;
use App\Services\PersonValidationService;
use App\Support\NameSimilarity;
use BackedEnum;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Prettus\Repository\Criteria\RequestCriteria;
use Throwable;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\DataGrids\Contact\PersonDataGrid;
use Webkul\Admin\Http\Controllers\Concerns\HasAdvancedSearch;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\AttributeForm;
use Webkul\Admin\Http\Requests\MassDestroyRequest;
use Webkul\Admin\Http\Resources\PersonResource;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Contact\Models\Person;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\LeadRepository;

class PersonController extends Controller
{
    use NormalizesContactFields, HasAdvancedSearch, Comparable, HandlesReturnUrl;
    private bool $enableLogging = false;

    /**
     * Create a new class instance.
     *
     * @return void
     */
    public function __construct(
        protected PersonRepository           $personRepository,
        private readonly LeadRepository      $leadRepository,
        private readonly AttributeRepository $attributeRepository,
        private readonly CreatePortalAccountAction $createPortalAccountAction,
        private readonly DeletePortalAccountAction $deletePortalAccountAction,
        private readonly ActivityRepository $activityRepository,
        private readonly PersonDuplicateCacheService $personDuplicateCacheService,
        private readonly PersonSuggestionService $personSuggestionService,
        private readonly PersonKeycloakService $personKeycloakService,
        private readonly DuplicateFalsePositiveService $falsePositiveService,
        private readonly InsuranceAuditLogger $insuranceAuditLogger,
        private readonly InsuranceHistoryReader $insuranceHistoryReader,
    )
    {
        request()->request->add(['entity_type' => 'persons']);
    }

    /**
     * Handmatige actie: maak patiëntportaal account aan.
     */
    public function createPortalAccount(int $id): RedirectResponse|JsonResponse
    {
        $person = $this->personRepository->findOrFail($id);

        $result = $this->createPortalAccountAction->execute($person);

        return $this->portalResponse($result, $person);
    }

    /**
     * Handmatige actie: verwijder patiëntportaal account.
     */
    public function deletePortalAccount(int $id): RedirectResponse|JsonResponse
    {
        $person = $this->personRepository->findOrFail($id);

        $reasonValue = request()->input('revocation_reason');
        $reason = $reasonValue ? PortalRevocationReason::tryFrom($reasonValue) : null;
        $comment = request()->input('revocation_comment');
        $deactivatePerson = request()->boolean('deactivate_person', true);

        $result = $this->deletePortalAccountAction->execute($person, $reason, $comment, $deactivatePerson);

        return $this->portalResponse($result, $person);
    }

    protected function portalResponse(array $result, Person $person): RedirectResponse|JsonResponse
    {
        $message = $result['message'] ?? ($result['success'] ? 'Actie succesvol uitgevoerd.' : 'Actie mislukt.');

        if (request()->expectsJson()) {
            $status = $result['success'] ? 200 : 422;

            return response()->json([
                'message' => $message,
                'person'  => $person->fresh(),
            ], $status);
        }

        $flashType = $result['success'] ? 'success' : 'error';

        return $this->redirectWithReturnUrl('admin.contacts.persons.view', [$person->id], $flashType, $message);
    }

    /**
     * Auto-suggest persons for a lead (edit lead, no search query).
     *
     * Candidates are a union of email, phone, and last-name matches; last-name
     * hits without a similar first name need an extra signal (DOB or postcode).
     */
    public function findPersonsBasedOnLead(mixed $lead): AnonymousResourceCollection
    {
        $authorizedUserIds = bouncer()->getAuthorizedUserIds();

        $persons = $this->personSuggestionService->findCandidates(
            $lead,
            is_array($authorizedUserIds) ? $authorizedUserIds : null
        );

        return PersonResource::collection($persons);
    }

    /**
     * Auto-suggest persons from unsaved lead form fields (create lead).
     *
     * Uses the same PersonSuggestionService + scoring as edit-lead auto-match.
     */
    public function suggest(PersonSuggestRequest $request): JsonResource|JsonResponse
    {
        $lead = $this->makeLeadFromSuggestPayload($request->validated());

        if (! $this->leadHasSuggestSignal($lead)) {
            return PersonResource::collection(collect());
        }

        $result = $this->findPersonsBasedOnLead($lead);

        return $this->attachMatchScoresToPersonResources($result, $lead);
    }

    /**
     * Build an unsaved Lead (and optional Address) from suggest form payload.
     *
     * @param  array<string, mixed>  $data
     */
    protected function makeLeadFromSuggestPayload(array $data): Lead
    {
        $addressData = is_array($data['address'] ?? null) ? $data['address'] : null;
        unset($data['address']);

        $emails = $this->normalizeEmailsArray($data['emails'] ?? []);
        $phones = $this->normalizePhonesArray($data['phones'] ?? []);

        $attrs = [
            'first_name'          => $this->nullableTrimmedString($data['first_name'] ?? null),
            'last_name'           => $this->nullableTrimmedString($data['last_name'] ?? null),
            'lastname_prefix'     => $this->nullableTrimmedString($data['lastname_prefix'] ?? null),
            'married_name'        => $this->nullableTrimmedString($data['married_name'] ?? null),
            'married_name_prefix' => $this->nullableTrimmedString($data['married_name_prefix'] ?? null),
            'initials'            => $this->nullableTrimmedString($data['initials'] ?? null),
            'date_of_birth'       => $this->nullableTrimmedString($data['date_of_birth'] ?? null),
            'emails'              => $emails ?? [],
            'phones'              => $phones ?? [],
        ];

        $salutation = $this->nullableTrimmedString($data['salutation'] ?? null);
        if ($salutation !== null) {
            $attrs['salutation'] = $salutation;
        }

        $gender = $this->nullableTrimmedString($data['gender'] ?? null);
        if ($gender !== null) {
            $attrs['gender'] = $gender;
        }

        $lead = Lead::make($attrs);

        if ($addressData !== null && $this->addressPayloadHasValue($addressData)) {
            $lead->setRelation('address', Address::make([
                'street'              => $this->nullableTrimmedString($addressData['street'] ?? null),
                'house_number'        => $this->nullableTrimmedString($addressData['house_number'] ?? null) ?? '',
                'house_number_suffix' => $this->nullableTrimmedString($addressData['house_number_suffix'] ?? null),
                'postal_code'         => $this->nullableTrimmedString($addressData['postal_code'] ?? null),
                'city'                => $this->nullableTrimmedString($addressData['city'] ?? null),
                'state'               => $this->nullableTrimmedString($addressData['state'] ?? null),
                'country'             => $this->nullableTrimmedString($addressData['country'] ?? null),
            ]));
        } else {
            $lead->setRelation('address', null);
        }

        return $lead;
    }

    /**
     * Whether the unsaved lead has at least one signal used by PersonSuggestionService.
     */
    protected function leadHasSuggestSignal(Lead $lead): bool
    {
        if (! NameSimilarity::isBlank($lead->last_name) || ! NameSimilarity::isBlank($lead->married_name)) {
            return true;
        }

        foreach ([$lead->emails, $lead->phones] as $contacts) {
            if (! is_array($contacts)) {
                continue;
            }

            foreach ($contacts as $item) {
                $value = is_array($item) ? ($item['value'] ?? '') : $item;
                if (is_string($value) && trim($value) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    protected function addressPayloadHasValue(array $address): bool
    {
        foreach (['street', 'house_number', 'house_number_suffix', 'postal_code', 'city', 'state', 'country'] as $key) {
            if ($this->nullableTrimmedString($address[$key] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    protected function nullableTrimmedString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Attach match scores to a PersonResource collection against a lead.
     */
    protected function attachMatchScoresToPersonResources(
        AnonymousResourceCollection $result,
        Lead $lead
    ): AnonymousResourceCollection {
        try {
            $personsWithScores = $result->collection->map(function ($personResource) use ($lead) {
                $person = $personResource->resource;
                $score = $this->calculateMatchScore($lead, $person);

                $personResource->match_score = $score;
                $personResource->match_score_percentage = round($score, 1);

                if ($this->enableLogging) {
                    Log::info('Person being scored', [
                        'person_id' => $person->id,
                        'person_name' => $person->name,
                        'person_first_name' => $person->first_name,
                        'person_last_name' => $person->last_name,
                        'calculated_score' => $score,
                    ]);
                }

                return $personResource;
            });

            $sorted = $personsWithScores
                ->sort(function ($a, $b) {
                    $reasonsA = $a->resource->match_reasons ?? [];
                    $reasonsB = $b->resource->match_reasons ?? [];
                    $strongA = in_array(PersonSuggestionService::REASON_EMAIL, $reasonsA, true)
                        || in_array(PersonSuggestionService::REASON_PHONE, $reasonsA, true) ? 1 : 0;
                    $strongB = in_array(PersonSuggestionService::REASON_EMAIL, $reasonsB, true)
                        || in_array(PersonSuggestionService::REASON_PHONE, $reasonsB, true) ? 1 : 0;

                    if ($strongA !== $strongB) {
                        return $strongB <=> $strongA;
                    }

                    return ($b->match_score ?? 0) <=> ($a->match_score ?? 0);
                })
                ->values();

            return PersonResource::collection($sorted);
        } catch (Exception $e) {
            logger()->warning('Could not calculate match scores for person suggestions', [
                'lead_id' => $lead->id,
                'error' => $e->getMessage(),
            ]);

            return $result;
        }
    }

    /**
     * Get search configuration for persons.
     */
    protected function getSearchConfig(): array
    {
        return [
            'name_fields' => ['first_name', 'last_name', 'married_name', 'lastname_prefix', 'married_name_prefix'],
            'supports_email_phone_search' => true,
            'supports_user_name_search' => false,
            'enable_debug_logging' => $this->enableLogging,
            'table_name' => 'persons',
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if (request()->ajax()) {
            return datagrid(PersonDataGrid::class)->process();
        }

        return view('admin::contacts.persons.index', [
            'personDuplicateCount' => $this->personDuplicateCacheService->countPersonsWithDuplicates(
                bouncer()->getAuthorizedUserIds()
            ),
            'personDuplicatesUrl'  => $this->personDuplicateCacheService->personsIndexUrlWithDuplicateFilter(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('admin::contacts.persons.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(AttributeForm $request): RedirectResponse|JsonResponse
    {
        // Normalize contact fields before validation
        $this->normalizeContactFields($request);

        $request->validate(PersonValidationService::getWebValidationRules($request));
        Event::dispatch('contacts.person.create.before');

        $data = $request->all();
        $data['entity_type'] = 'persons';

        // Normalize enum-like fields to strings for persistence
        if (isset($data['salutation']) && $data['salutation'] instanceof BackedEnum) {
            $data['salutation'] = $data['salutation']->value;
        }
        if (isset($data['gender']) && $data['gender'] instanceof BackedEnum) {
            $data['gender'] = $data['gender']->value;
        }

        // Filter out non-column fields from the attribute system
        unset($data['entity'], $data['attribute']);

        // Handle empty date fields
        if (isset($data['date_of_birth']) && empty($data['date_of_birth'])) {
            $data['date_of_birth'] = null;
        }

        // Debug logging
        Log::info('Person create request data:', Arr::except($data, ['national_identification_number', 'insurance_policy_number', 'health_insurer_id']));

        $person = $this->personRepository->create($data);

        Event::dispatch('contacts.person.create.after', $person);

        if (request()->ajax()) {
            return response()->json([
                'data' => $person,
                'message' => trans('admin::app.contacts.persons.index.create-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.contacts.persons.index.create-success'));

        $returnTo = $request->input('return_to');
        $entityId = $request->input('entity_id');

        if ($returnTo === 'lead' && $entityId) {
            $lead = Lead::find((int) $entityId);

            if ($lead) {
                $lead->attachPersons([$person->id]);
            }

            return redirect()->route('admin.leads.view', $entityId);
        }

        if ($returnTo === 'sales-lead' && $entityId) {
            $salesLead = \App\Models\SalesLead::find((int) $entityId);

            if ($salesLead) {
                $salesLead->attachPersons([$person->id]);
            }

            return redirect()->route('admin.sales-leads.view', $entityId);
        }

        return redirect()->route('admin.contacts.persons.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(int $id): View
    {
        $person = $this->personRepository->with(['address', 'organization'])->findOrFail($id);

        // Fetch and sort leads: newest first, won/lost to bottom
        try {
            $leadIds = DB::table('lead_persons')->where('person_id', $person->id)->pluck('lead_id');
            $leads = $leadIds->isEmpty()
                ? collect()
                : Lead::with('stage')->whereIn('id', $leadIds)->get();

            $sortedLeads = $leads
                ->sortBy(function($lead) {
                    $isWonLost = $lead->stage && ($lead->stage->is_won || $lead->stage->is_lost) ? 1 : 0;
                    $updatedTs = $lead->updated_at ? $lead->updated_at->getTimestamp() : 0;
                    return [$isWonLost, -$updatedTs];
                })
                ->values();
        } catch (Exception $e) {
            Log::error('Could not load/sort leads for person', ['person_id' => $person->id, 'error' => $e->getMessage()]);
            $sortedLeads = collect();
        }

        // Load anamnesis sorted by newest first
        $person->load(['anamnesis' => function ($query) {
            $query->with(['order.salesLead', 'sales', 'lead', 'gvlForms'])->orderBy('updated_at', 'desc');
        }]);

        // Precompute duplicate count (direct detection ensures indicator shows even if cache cold)
        $duplicates = $this->personRepository->findPotentialDuplicates($person);
        $duplicateCount = $duplicates->count();

        // This page just computed the real answer directly - self-heal a stale persisted flag
        // instead of waiting for the hourly index rebuild (same as DuplicateController::index).
        $this->personDuplicateCacheService->persistHasDuplicatesFlag($person->id, $duplicates->pluck('id'));
        $activitiesCount = $this->activityRepository->countOpen($person)->getData()->data;
        // Patient portal conversations (PATIENT_MESSAGE activities), most recent message first.
        $patientConversations = PatientConversationController::conversationsOf($person)
            ->with(['patientMessageCategory', 'salesLead.department', 'salesLead.lead.department'])
            ->withMax('patientMessages as last_message_at', 'created_at')
            ->withCount(['patientMessages as unread_count' => fn ($query) => $query
                ->where('sender_type', PatientMessageSenderType::PATIENT->value)
                ->where('is_read', false)])
            ->withCasts(['last_message_at' => 'datetime'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        // Persons this one was marked "not a duplicate" with, so a wrong marking can be undone from the UI.
        $falsePositivePersons = Person::whereIn(
            'id',
            $this->falsePositiveService->partnerIdsFor(DuplicateEntityType::PERSON, $person->id)
        )->get();

        // Persons wrongly merged into this one can be restored from the UI.
        $mergedPersons = $this->personRepository->mergedAwayPersons($person->id);

        // Level 3: viewing the insurance data and its history is logged.
        $this->insuranceAuditLogger->viewed(InsuranceAuditLogger::SUBJECT_PERSON, $person->id);
        $insurancePeriods = $this->insuranceHistoryReader->previousPeriodsForPerson($person);

        return view('admin::contacts.persons.view', [
            'insurancePeriods'     => $insurancePeriods,
            'person'               => $person,
            'duplicateCount'       => $duplicateCount,
            'falsePositivePersons' => $falsePositivePersons,
            'mergedPersons'        => $mergedPersons,
            'sortedLeads'     => $sortedLeads,
            'activitiesCount' => $activitiesCount,
            'patientConversations' => $patientConversations,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        $person = $this->personRepository->with('address')->findOrFail($id);
        $returnUrl = $this->resolveReturnUrl();

        $this->insuranceAuditLogger->viewed(InsuranceAuditLogger::SUBJECT_PERSON, $person->id);

        $portalEmail = $person->hasPortalAccount()
            ? $this->personKeycloakService->getAccountEmail($person)
            : null;
        $portalEmailUnverified = $person->hasPortalAccount() && $portalEmail === null;

        return view('admin::contacts.persons.edit', compact(
            'person',
            'returnUrl',
            'portalEmail',
            'portalEmailUnverified',
        ));
    }

    /**
     * Update the specified resource in storage.
     * @throws Exception when update fails
     */
    public function update(AttributeForm $request, int $id): RedirectResponse|JsonResponse
    {
        // Normalize contact fields before validation
        $this->normalizeContactFields($request);

        try {
            $request->validate(PersonValidationService::getWebValidationRules($request));
        } catch (Exception $e) {
            // for missing error displaying in the UI
            logger()->warning('Person update validation failed', [
                'person_id' => $id,
                'errors' => $e->errors(),
            ]);
            throw $e;
        }

        Event::dispatch('contacts.person.update.before', $id);

        $data = $request->all();
        $data['entity_type'] = 'persons';

        $person = $this->personRepository->findOrFail($id);

        if ($person->hasPortalAccount() && $this->personKeycloakService->emailsChanged($person->emails, $data['emails'] ?? null)) {
            $this->personKeycloakService->assertPortalEmailPreserved($person, $data['emails'] ?? null);
        }

        // Normalize enum-like fields to strings for persistence
        if (isset($data['salutation']) && $data['salutation'] instanceof BackedEnum) {
            $data['salutation'] = $data['salutation']->value;
        }
        if (isset($data['gender']) && $data['gender'] instanceof BackedEnum) {
            $data['gender'] = $data['gender']->value;
        }

        // Filter out non-column fields from the attribute system
        unset($data['entity'], $data['attribute']);

        // Handle empty date fields
        if (isset($data['date_of_birth']) && empty($data['date_of_birth'])) {
            $data['date_of_birth'] = null;
        }

        $person = $this->personRepository->update($data, $id);

        Event::dispatch('contacts.person.update.after', $person);

        if (request()->ajax()) {
            return response()->json([
                'data' => $person,
                'message' => trans('admin::app.contacts.persons.index.update-success'),
            ], 200);
        }

        return $this->redirectWithReturnUrl('admin.contacts.persons.view', [$id], 'success', trans('admin::app.contacts.persons.index.update-success'));
    }

    /**
     * Search person results.
     */
    public function search(): JsonResource|JsonResponse
    {
        $leadId = request()->get('lead_id');
        $lead = null;

        if ($leadId) {
            $lead = $this->leadRepository->with(['address'])->findOrFail($leadId);
        }

        // Check if there's a search query (search, query, or searchFields parameter)
        $hasSearchQuery = request()->filled('search') || request()->filled('query') || request()->filled('searchFields');

        // Only use findPersonsBasedOnLead when NO search query is present (auto-matching mode)
        // When user types a search query, use performAdvancedSearch and add match scores later
        if ($lead && !$hasSearchQuery) {
            $result = $this->findPersonsBasedOnLead($lead);
        } else {
            // Use performAdvancedSearch for normalization and standard search handling
            // Email detection and multi-token search are now handled in HasAdvancedSearch
            $result = $this->performAdvancedSearch(
                repository: $this->personRepository,
                getFieldsSearchable: fn() => $this->personRepository->getFieldsSearchable(),
                eagerLoadRelations: ['address'],
                getResults: function ($repository, $emailTerms = [], $phoneTerms = []) {
                    // Always apply RequestCriteria (with normalized search/searchFields)
                    $repository->pushCriteria(app(RequestCriteria::class));

                    // Apply email/phone search after RequestCriteria but before permission filter
                    // This ensures email/phone search is combined with OR to name search
                    if (!empty($emailTerms) || !empty($phoneTerms)) {
                        $this->applyEmailPhoneSearch($repository, $emailTerms, $phoneTerms);
                    }

                    // Apply permission filter via a Criteria so it composes with existing scopeQuery
                    $this->applyPermissionFilter($repository);

                    return $repository->all();
                },
                resourceClass: PersonResource::class,
                queryParams: request()->query->all()
            );
        }

        // If result is a JsonResponse (error), return it immediately
        if ($result instanceof JsonResponse) {
            return $result;
        }

        // Check if we need to calculate match scores against a lead
        if ($lead) {
            return $this->attachMatchScoresToPersonResources($result, $lead);
        }

        return $result;
    }

    /**
     * Search person results based on lead data with scoring.
     */
    public function searchByLead(Lead $lead): JsonResource
    {
        $persons = Person::query()
            ->with(['address'])
            ->when(
                !empty($lead->first_name),
                fn ($q) => $q->where(function ($sub) use ($lead) {
                    $sub->where('first_name', 'like', '%' . $lead->first_name . '%')
                        ->orWhereNull('first_name');
                })
            )
            ->where(function ($query) use ($lead) {
                $query->where('last_name', 'like', '%' . $lead->last_name . '%')
                    ->orWhere('married_name', 'like', '%' . $lead->married_name . '%');
            })
            ->limit(30)
            ->get();

        $personsWithScores = collect($persons)
            ->map(function ($person) use ($lead) {
                $score = $this->calculateMatchScore($lead, $person);

                if ($score > 0) {
                    $person->match_score = $score;
                    $person->match_score_percentage = round($score, 1);;
                    return [$person->id => $person];
                }
                return null;
            })
            ->sortByDesc(function ($item) {
                // $item is an array: [id => $person]
                // Get the person object from the array value
                if (is_array($item)) {
                    $person = reset($item);
                    return $person->match_score ?? 0;
                }
                return 0;
            })
            ->flatMap(function ($item) {
                return $item;
            })// Limit to top 10 results
            ->all();

        return PersonResource::collection($personsWithScores);
    }

    /**
     * Return match score breakdown between a lead and a person for UI tooltips.
     */
    public function matchScoreBreakdown(int $personId, int $leadId): JsonResponse
    {
        try {
            $lead = Lead::findOrFail($leadId);
            $person = Person::findOrFail($personId);

            $result = $this->buildLeadToPersonMatchBreakdown($lead, $person);

            // Compute legacy breakdown data for UI (weights and matched flags)
            $legacyBreakdown = $this->buildLegacyBreakdown($lead, $person, $result['percentage']);

            return response()->json([
                'lead_id' => $lead->id,
                'person_id' => $person->id,
                'percentage' => $result['percentage'],
                'total_fields' => $result['total_fields'],
                'matching_fields' => $result['matching_fields'],
                'field_differences' => $result['field_differences'],
                'breakdown' => $legacyBreakdown,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => __('messages.person.match_score_error'),
            ], 400);
        }
    }

    /**
     * Simplified single-person scoring API: /admin/contacts/persons/searchByLead?lead_id=..&person_id=..
     * Returns score percentage and breakdown for reuse in UI components.
     */
    public function searchByLeadSingle(): JsonResponse
    {
        $leadId = (int) request()->query('lead_id');
        $personId = (int) request()->query('person_id');
        if (! $leadId || ! $personId) {
            return response()->json(['message' => 'lead_id and person_id are required'], 422);
        }

        $lead = Lead::find($leadId);
        $person = Person::find($personId);

        if (! $lead || ! $person) {
            return response()->json(['message' => 'Lead or person not found'], 404);
        }

        try {
            $result = $this->buildLeadToPersonMatchBreakdown($lead, $person);

            // Compute legacy breakdown data for UI (weights and matched flags)
            $legacyBreakdown = $this->buildLegacyBreakdown($lead, $person, $result['percentage']);

            return response()->json([
                'person' => [
                    'id' => $person->id,
                    'name' => $person->name,
                    'match_score_percentage' => $result['percentage'],
                ],
                'breakdown' => $legacyBreakdown,
            ]);
        } catch (Throwable $e) {
            Log::error('Error in searchByLeadSingle', [
                'lead_id' => $leadId,
                'person_id' => $personId,
                'error' => $e->getMessage(),
            ]);
            return response()->json([
                'message' => __('messages.person.match_score_error'),
            ], 400);
        }
    }

    /**
     * Build match result for lead → person (one-way) comparison.
     * Only considers fields that are present on the lead.
     *
     * @return array{
     *   percentage: float,
     *   total_fields: int,
     *   matching_fields: int,
     *   field_differences: array<string, array{
     *     label: string,
     *     lead_value: null|string,
     *     person_value: null|string,
     *     type: string
     *   }>
     * }
     */
    private function buildLeadToPersonMatchBreakdown(Lead $lead, Person $person): array
    {
        $comparableFields = [
            'salutation' => 'Aanhef',
            'first_name' => 'Voornaam',
            'last_name' => 'Achternaam',
            'lastname_prefix' => 'Voorvoegsel achternaam',
            'married_name' => 'Gehuwde naam',
            'married_name_prefix' => 'Voorvoegsel gehuwde naam',
            'initials' => 'Initialen',
            'date_of_birth' => 'Geboortedatum',
            'gender' => 'Geslacht',
            'emails' => 'E-mailadressen',
            'phones' => 'Telefoonnummers',
        ];

        $addressFields = [
            'street' => 'Straat',
            'house_number' => 'Huisnummer',
            'house_number_suffix' => 'Huisnummer toevoeging',
            'postal_code' => 'Postcode',
            'city' => 'Plaats',
            'country' => 'Land',
        ];

        $fieldDifferences = [];
        $totalFields = 0;
        $matchingFields = 0;

        // Check regular fields
        foreach ($comparableFields as $field => $label) {
            $leadValue = $lead->$field ?? null;

            // Only consider fields that have a value in the lead
            if ($this->hasValue($leadValue)) {
                $totalFields++;
                $personValue = $person->$field ?? null;

                $isMatch = $this->valuesMatch($leadValue, $personValue, $field, 'lead');
                if ($isMatch) {
                    $matchingFields++;
                } else {
                    $fieldDifferences[$field] = [
                        'label' => $label,
                        'lead_value' => $this->formatValueForDisplay($leadValue, $field),
                        'person_value' => $this->formatValueForDisplay($personValue, $field),
                        'type' => $this->getFieldType($field, $leadValue, $personValue)
                    ];
                }
            }
        }

        // Check address fields
        if ($lead->address) {
            foreach ($addressFields as $field => $label) {
                $leadValue = $lead->address->$field ?? null;

                // Only consider fields that have a value in the lead
                if ($this->hasValue($leadValue)) {
                    $totalFields++;
                    $personValue = $person->address->$field ?? null;

                    $isMatch = $this->valuesMatch($leadValue, $personValue, $field);
                    if ($isMatch) {
                        $matchingFields++;
                    } else {
                        $fieldDifferences["address_{$field}"] = [
                            'label' => $label,
                            'lead_value' => $this->formatValueForDisplay($leadValue, $field),
                            'person_value' => $this->formatValueForDisplay($personValue, $field),
                            'type' => 'text'
                        ];
                    }
                }
            }
        }

        // Calculate percentage
        $percentage = $totalFields > 0 ? ($matchingFields / $totalFields) * 100 : 0;

        return [
            'percentage' => round($percentage, 1),
            'total_fields' => $totalFields,
            'matching_fields' => $matchingFields,
            'field_differences' => $fieldDifferences,
        ];
    }


    /**
     * Build match breakdown and final percentage for a lead/person pair.
     *
     * @return array{
     *     percentage: float,
     *     breakdown: array{
     *         name: array{ratio: float, weighted: float, weight: float},
     *         email: array{matched: bool, weighted: float, weight: float},
     *         phone: array{matched: bool, weighted: float, weight: float},
     *         address: array{matched: bool, weighted: float, weight: float},
     *         final: array{score: float}
     *     },
     *     breakdown_detailed: array{
     *         name: array{
     *             ratio: float,
     *             weighted: float,
     *             weight: float,
     *             fields: array<string, array{0: null|string, 1: null|string}>
     *         },
     *         email: array{matched: bool, weighted: float, weight: float, lead: array, person: array},
     *         phone: array{matched: bool, weighted: float, weight: float, lead: array, person: array},
     *         address: array{
     *             matched: bool,
     *             weighted: float,
     *             weight: float,
     *             lead: array<string, null|string>,
     *             person: array<string, null|string>
     *         },
     *         final: array{score: float}
     *     }
     * }
     */

    /**
     * Calculate match score between lead and person.
     * Only considers fields that are filled in the lead and exist in the person.
     *  If lead values match person values exactly, score is 100%.
     */
    public function calculateMatchScore(Lead $lead, Person $person): float
    {
        $comparableFields = [
            'salutation',
            'first_name',
            'last_name',
            'lastname_prefix',
            'married_name',
            'married_name_prefix',
            'initials',
            'date_of_birth',
            'gender',
            'emails',
            'phones',
        ];

        $addressFields = [
            'street',
            'house_number',
            'house_number_suffix',
            'postal_code',
            'city',
            'country',
        ];

        $totalFields = 0;
        $matchingFields = 0;

        // Check regular fields
        foreach ($comparableFields as $field) {
            $leadValue   = $lead->$field ?? null;
            $personValue = $person->$field ?? null;

            // Only compare fields where both sides have a value
            if ($this->hasValue($leadValue) && $this->hasValue($personValue)) {
                $totalFields++;

                // Use lead perspective for array subset logic on emails/phones
                if ($this->valuesMatch($leadValue, $personValue, $field, 'lead')) {
                    $matchingFields++;
                }
            }
        }

        // Check address fields
        if ($lead->address) {
            foreach ($addressFields as $field) {
                $leadValue   = $lead->address->$field ?? null;
                $personValue = $person->address->$field ?? null;

                // Only compare fields where both sides have a value
                if ($this->hasValue($leadValue) && $this->hasValue($personValue)) {
                    $totalFields++;

                    if ($this->valuesMatch($leadValue, $personValue, $field)) {
                        $matchingFields++;
                    }
                }
            }
        }

        // If no fields to compare, return 0
        if ($totalFields === 0) {
            return 0.0;
        }

        // Calculate percentage
        $percentage = ($matchingFields / $totalFields) * 100;

        return min($percentage, 100.0);
    }

    /**
     * Check if a value is considered "has value" (not empty/null).
     */
    private function hasValue($value): bool
    {
        if (is_null($value)) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (is_array($value)) {
            return !empty($value);
        }

        return true;
    }

    /**
     * Check if two values match for comparison.
     */
    private function valuesMatch($leadValue, $personValue, $field, string $perspective = 'generic'): bool
    {
        // Handle array fields (emails, phones)
        if (in_array($field, ['emails', 'phones'])) {
            return $this->arrayValuesMatch($leadValue, $personValue, $perspective, $field);
        }

        // Handle date fields
        if ($field === 'date_of_birth') {
            $leadDate = $this->formatDateForComparison($leadValue);
            $personDate = $this->formatDateForComparison($personValue);
            return $leadDate && $personDate && $leadDate === $personDate;
        }

        // Handle regular string fields
        $leadNormalized = self::normalizeValue($leadValue);
        $personNormalized = self::normalizeValue($personValue);

        return $leadNormalized === $personNormalized;
    }

    /**
     * Check if array values match (for emails/phones).
     */
    private function arrayValuesMatch($leadArray, $personArray, string $perspective = 'generic', string $field = 'emails'): bool
    {
        if (!is_array($leadArray) || !is_array($personArray)) {
            return false;
        }

        $leadValues = $this->extractArrayValues($leadArray);
        $personValues = $this->extractArrayValues($personArray);

        if ($field === 'phones') {
            $leadValues = array_values(array_filter(array_map(
                [PhoneNormalizer::class, 'toDutchLocal'],
                $leadValues
            )));
            $personValues = array_values(array_filter(array_map(
                [PhoneNormalizer::class, 'toDutchLocal'],
                $personValues
            )));
        } elseif ($field === 'emails') {
            $leadValues = array_values(array_filter(array_map(
                fn ($v) => EmailNormalizer::normalize($v) ?? strtolower($v),
                $leadValues
            )));
            $personValues = array_values(array_filter(array_map(
                fn ($v) => EmailNormalizer::normalize($v) ?? strtolower($v),
                $personValues
            )));
        }

        // For sync (lead perspective): treat as match if all lead values exist in person values (subset)
        if ($perspective === 'lead') {
            $personSet = array_map('strtolower', $personValues);
            foreach ($leadValues as $lv) {
                if (!in_array(strtolower($lv), $personSet, true)) {
                    return false;
                }
            }

            return true;
        }

        // Generic: exact match
        sort($leadValues);
        sort($personValues);
        return $leadValues === $personValues;
    }

    /**
     * Extract values from array format (emails/phones).
     */
    private function extractArrayValues($array): array
    {
        $values = [];

        foreach ($array as $item) {
            if (is_array($item) && isset($item['value'])) {
                $values[] = trim($item['value']);
            } elseif (is_string($item)) {
                $values[] = trim($item);
            }
        }

        return array_filter($values);
    }

    /**
     * Build legacy breakdown (name/email/phone/address/final) for UI widgets.
     * name.weighted derives from name fields match ratio (0..1) * 85.
     * email/phone weighted = 5 when subset matches, else 0. address weighted approx = (matches/fields)*5.
     */
    private function buildLegacyBreakdown(Lead $lead, Person $person, float $finalPercentage): array
    {
        // Name ratio: recompute from individual name fields considered on the lead
        $nameFields = ['first_name','last_name','lastname_prefix','married_name','married_name_prefix','initials','date_of_birth'];
        $nameTotal = 0; $nameMatches = 0;
        foreach ($nameFields as $nf) {
            $leadVal = $lead->$nf ?? null;
            if ($this->hasValue($leadVal)) {
                $nameTotal++;
                $personVal = $person->$nf ?? null;
                if ($this->valuesMatch($leadVal, $personVal, $nf)) {
                    $nameMatches++;
                }
            }
        }
        $nameRatio = $nameTotal > 0 ? ($nameMatches / $nameTotal) : 0.0;
        $nameWeighted = $nameRatio * 0.85 * 100; // keep original 0..100 scale for weighted

        // Email subset match
        $emailLead = $this->extractEmails($lead);
        $emailPerson = $this->extractEmails($person);
        $emailMatched = false;
        if (!empty($emailLead)) {
            $set = array_map([EmailNormalizer::class, 'normalize'], $emailPerson);
            $emailMatched = true;
            foreach ($emailLead as $e) {
                if (!in_array(EmailNormalizer::normalize($e), $set, true)) {
                    $emailMatched = false; break;
                }
            }
        }
        $emailWeighted = $emailMatched ? (0.05 * 100) : 0;

        // Phone subset match (normalized)
        $phoneLead = $this->extractPhones($lead);
        $phonePerson = $this->extractPhones($person);
        $normalizedPersonPhones = array_map(fn($p) => PhoneNormalizer::toDutchLocal($p), $phonePerson);
        $phoneMatched = false;
        if (!empty($phoneLead)) {
            $phoneMatched = true;
            foreach ($phoneLead as $p) {
                if (!in_array(PhoneNormalizer::toDutchLocal($p), $normalizedPersonPhones, true)) {
                    $phoneMatched = false; break;
                }
            }
        }
        $phoneWeighted = $phoneMatched ? (0.05 * 100) : 0;

        // Address approx matching: compare basic fields equality count
        $leadAddr = $lead->address;
        $personAddr = $person->address;
        $addressWeighted = 0;
        $addressMatched = false;
        if ($leadAddr && $personAddr) {
            $fields = ['street','house_number','postal_code','city','country'];
            $total = 0; $matches = 0;
            foreach ($fields as $f) {
                $lv = strtolower(trim((string)($leadAddr->$f ?? '')));
                $pv = strtolower(trim((string)($personAddr->$f ?? '')));
                if ($lv !== '' || $pv !== '') {
                    $total++;
                    if ($lv !== '' && $pv !== '' && $lv === $pv) {
                        $matches++;
                    } elseif ($f === 'postal_code' && $lv !== '' && $pv !== '') {
                        if (str_contains($lv, $pv) || str_contains($pv, $lv)) {
                            $matches += 0.5;
                        }
                    }
                }
            }
            if ($total > 0) {
                $ratio = $matches / $total; // 0..1
                $addressWeighted = $ratio * 0.05 * 100;
                $addressMatched = $ratio > 0; // some match
            }
        }

        return [
            'name' => [ 'ratio' => $nameRatio, 'weighted' => $nameWeighted, 'weight' => 0.85 ],
            'email' => [ 'matched' => $emailMatched, 'weighted' => $emailWeighted, 'weight' => 0.05 ],
            'phone' => [ 'matched' => $phoneMatched, 'weighted' => $phoneWeighted, 'weight' => 0.05 ],
            'address' => [ 'matched' => $addressMatched, 'weighted' => $addressWeighted, 'weight' => 0.05 ],
            'final' => [ 'score' => $finalPercentage ],
        ];
    }

    /**
     * Extract emails from lead or person.
     */
    private function extractEmails($entity): array
    {
        $emails = [];

        // Handle array format (from emails field)
        if (!empty($entity->emails) && is_array($entity->emails)) {
            foreach ($entity->emails as $email) {
                if (is_array($email) && !empty($email['value'])) {
                    $emails[] = $email['value'];
                } elseif (is_string($email)) {
                    $emails[] = $email;
                }
            }
        }

        // Handle single email field (if exists)
        if (!empty($entity->email)) {
            $emails[] = $entity->email;
        }

        return array_filter($emails);
    }

    /**
     * Extract phone numbers from lead or person.
     */
    private function extractPhones($entity): array
    {
        $phones = [];

        // Handle array format (from phones or contact_numbers field)
        if (!empty($entity->phones) && is_array($entity->phones)) {
            foreach ($entity->phones as $phone) {
                if (is_array($phone) && !empty($phone['value'])) {
                    $phones[] = $phone['value'];
                } elseif (is_string($phone)) {
                    $phones[] = $phone;
                }
            }
        }

        // Handle single phone field (if exists)
        if (!empty($entity->phone)) {
            $phones[] = $entity->phone;
        }

        return array_filter($phones);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        $person = $this->personRepository->findOrFail($id);

        if ($person->hasPortalAccount()) {
            return response()->json([
                'message' => __('messages.person.delete_blocked_portal'),
            ], 422);
        }

        try {
            Event::dispatch('contacts.person.delete.before', $id);

            $person->delete($id);

            Event::dispatch('contacts.person.delete.after', $id);

            return response()->json([
                'message' => trans('admin::app.contacts.persons.index.delete-success'),
            ], 200);
        } catch (Exception $exception) {
            Log::error('Could not delete person: ' . $exception->getMessage(), ['person_id' => $id]);
            return response()->json([
                'message' => trans('admin::app.contacts.persons.index.delete-failed'),
            ], 400);
        }
    }

    /**
     * Mass Delete the specified resources.
     */
    public function massDestroy(MassDestroyRequest $massDestroyRequest): JsonResponse
    {
        $persons = $this->personRepository->findWhereIn('id', $massDestroyRequest->get('indices'));

        $portalIds = $persons
            ->filter(fn ($person): bool => $person->hasPortalAccount())
            ->pluck('id')
            ->all();

        if ($portalIds !== []) {
            return response()->json([
                'message' => __('messages.person.mass_delete_blocked_portal', [
                    'ids' => implode(', ', $portalIds),
                ]),
            ], 422);
        }

        foreach ($persons as $person) {
            Event::dispatch('contact.person.delete.before', $person);

            $this->personRepository->delete($person->id);

            Event::dispatch('contact.person.delete.after', $person);
        }

        return response()->json([
            'message' => trans('admin::app.contacts.persons.index.delete-success'),
        ]);
    }

    /**
     * Show the form for syncing lead data to person (1-way sync).
     */
    public function syncLeadToPerson(int $leadId, int $personId): View
    {
        $lead = app(LeadRepository::class)->findOrFail($leadId);
        $person = $this->personRepository->findOrFail($personId);

        $matchBreakdown = $this->buildLeadToPersonMatchBreakdown($lead, $person);

        // Insurance data is edited here separately (never copied from the lead): showing it is logged (level 3).
        $mayEditInsurance = bouncer()->hasPermission('contacts.persons.edit');

        if ($mayEditInsurance) {
            $this->insuranceAuditLogger->viewed(InsuranceAuditLogger::SUBJECT_PERSON, $person->id);
        }

        return view('adminc::leads.sync-lead-to-person', compact('lead', 'person', 'matchBreakdown', 'mayEditInsurance'));
    }

    // Removed legacy edit-with-lead and update-with-lead in favor of sync-lead-to-person

    /**
     * Sync lead data to person (1-way sync).
     */
    public function syncLeadToPersonUpdate(int $leadId, int $personId)
    {
        $lead = $this->leadRepository->findOrFail($leadId);
        $person = $this->personRepository->findOrFail($personId);

        $data = request()->except(['health_insurer_id', 'insurance_policy_number']);
        $choices = $data['choice'] ?? [];

        // The insurance fields are separate input of this form: validated like on the person edit screen and
        // only changed when the form was submitted with them and the user may edit persons.
        $insuranceUpdate = [];

        if (request()->boolean('insurance_submitted')) {
            abort_unless(bouncer()->hasPermission('contacts.persons.edit'), 403);

            $insuranceUpdate = request()->validate(PersonValidationService::insuranceRules(request()));
        }

        try {
            $personUpdate = [];
            $personAddressUpdate = [];
            $leadUpdate = [];
            $leadAddressUpdate = [];

            foreach ($choices as $field => $which) {
                // Insurance data is never copied from or to a lead (see the separate insurance input above).
                if (in_array($field, ['health_insurer_id', 'insurance_policy_number'], true)) {
                    continue;
                }

                // Address subfields
                if (str_starts_with($field, 'address_')) {
                    $addressField = substr($field, 8);
                    if ($which === 'lead') {
                        $leadValue = $lead->address->$addressField ?? null;
                        if ($this->hasValue($leadValue)) {
                            $personAddressUpdate[$addressField] = $leadValue;
                        }
                    } else { // person chosen -> update lead
                        $personValue = $person->address->$addressField ?? null;
                        if ($this->hasValue($personValue)) {
                            $leadAddressUpdate[$addressField] = $personValue;
                        }
                    }
                    continue;
                }

                // Regular fields
                if ($which === 'lead') {
                    if (in_array($field, ['emails', 'phones'], true)) {
                        $personCurrent = is_array($person->$field) ? $person->$field : [];
                        $leadValues = is_array($lead->$field) ? $lead->$field : [];
                        $merged = $this->appendContactsSetDefault($personCurrent, $leadValues);
                        if (!empty($merged)) {
                            $personUpdate[$field] = $merged;
                        }
                    } else {
                        $value = $lead->$field ?? null;
                        if ($this->hasValue($value)) {
                            $personUpdate[$field] = $value;
                        }
                    }
                } else { // person
                    if (in_array($field, ['emails', 'phones'], true)) {
                        $leadUpdate[$field] = is_array($person->$field) ? $person->$field : [];
                    } else {
                        $leadUpdate[$field] = $person->$field ?? null;
                    }
                }
            }

            if (!empty($personUpdate)) {
                $person->update($personUpdate);
            }
            if ($insuranceUpdate !== []) {
                $person->update([
                    'health_insurer_id'       => $insuranceUpdate['health_insurer_id'] ?? null,
                    'insurance_policy_number' => $insuranceUpdate['insurance_policy_number'] ?? null,
                ]);
            }
            if (!empty($personAddressUpdate)) {
                $this->updatePersonAddress($person, $personAddressUpdate);
            }
            if (!empty($leadUpdate)) {
                $lead->update($leadUpdate);
            }
            if (!empty($leadAddressUpdate)) {
                $this->updateLeadAddress($lead, $leadAddressUpdate);
            }

            // Check if it's an AJAX request
            if (request()->expectsJson() || request()->ajax()) {
                return response()->json([
                    'message' => 'Lead gegevens succesvol overgenomen naar person.',
                    'redirect_url' => route('admin.leads.view', $lead->id)
                ]);
            }
            return redirect()->route('admin.leads.view', $lead->id);

        } catch (Exception $e) {
            logger()->error('Could not sync lead to person ' . $e->getMessage(), [
                'person_id' => $personId,
                'lead_id' => $leadId,
                'data' => $data
            ]);

            if (request()->expectsJson() || request()->ajax()) {
                return response()->json([
                    'message' => 'Er is een fout opgetreden: ' . $e->getMessage()
                ], 500);
            }

            return redirect()->back()->withErrors(['message' => 'Er is een fout opgetreden: ' . $e->getMessage()]);
        }
    }

    /**
     * Update person address with provided data.
     */
    private function updatePersonAddress($person, $addressData): void
    {
        if (empty($addressData) || !is_array($addressData)) {
            return;
        }
        // Use central repository to validate and upsert
        app(AddressRepository::class)->upsertForEntity($person, $addressData);
    }

    /**
     * Update lead address with provided data.
     */
    private function updateLeadAddress($lead, $addressData): void
    {
        if (empty($addressData) || !is_array($addressData)) {
            return;
        }
        // Use central repository to validate and upsert
        app(AddressRepository::class)->upsertForEntity($lead, $addressData);
    }

    /**
     * Append lead emails/phones to person and set the first added as default.
     * Returns normalized array of contact entries [{value,label,is_default}, ...]
     */
    private function appendContactsSetDefault(array $personContacts, array $leadContacts): array
    {
        $normalizedPerson = [];
        foreach ($personContacts as $idx => $item) {
            if (is_array($item) && isset($item['value'])) {
                $normalizedPerson[] = [
                    'value' => trim((string) $item['value']),
                    'label' => $item['label'] ?? ContactLabel::default()->value,
                    'is_default' => (bool) ($item['is_default'] ?? false),
                ];
            } elseif (is_string($item)) {
                $normalizedPerson[] = [
                    'value' => trim($item),
                    'label' => ContactLabel::default()->value,
                    'is_default' => $idx === 0,
                ];
            }
        }

        $existingValues = array_map(fn($i) => EmailNormalizer::normalize($i['value']) ?? strtolower($i['value']), $normalizedPerson);

        $addedAny = false;
        foreach ($leadContacts as $item) {
            $value = null;
            if (is_array($item) && isset($item['value'])) {
                $value = trim((string) $item['value']);
            } elseif (is_string($item)) {
                $value = trim($item);
            }
            if ($value === null || $value === '') {
                continue;
            }
            if (!in_array(EmailNormalizer::normalize($value) ?? strtolower($value), $existingValues, true)) {
                $normalizedPerson[] = [
                    'value' => $value,
                    'label' => ContactLabel::default()->value,
                    'is_default' => false, // set later
                ];
                $existingValues[] = EmailNormalizer::normalize($value) ?? strtolower($value);
                $addedAny = true;
            }
        }

        // Set default: if we added any, make the last added the default
        if ($addedAny) {
            foreach ($normalizedPerson as &$row) {
                $row['is_default'] = false;
            }
            $normalizedPerson[count($normalizedPerson) - 1]['is_default'] = true;
            unset($row);
        }

        return $normalizedPerson;
    }

    /**
     * Format date for comparison, handling invalid dates.
     */
    private function formatDateForComparison($date): ?string
    {
        if (empty($date)) {
            return null;
        }

        try {
            // Check if it's a valid Carbon instance
            if ($date instanceof Carbon) {
                // Check for invalid dates (like -0001-11-30 or 0000-00-00)
                if ($date->year <= 0 || $date->year > 2100) {
                    return null;
                }
                return $date->format('Y-m-d');
            }

            // If it's a string, try to parse it
            if (is_string($date)) {
                // Skip obviously invalid dates
                if (in_array($date, ['0000-00-00', '0000-00-00 00:00:00']) || str_starts_with($date, '-0001')) {
                    return null;
                }

                $carbonDate = Carbon::parse($date);
                if ($carbonDate->year <= 0 || $carbonDate->year > 2100) {
                    return null;
                }
                return $carbonDate->format('Y-m-d');
            }
        } catch (Exception $e) {
            logger()->error('Error parsing date for comparison', [
                'date' => $date,
                'error' => $e->getMessage()
            ]);
            // If parsing fails, treat as null
            return null;
        }

        return null;
    }



}
