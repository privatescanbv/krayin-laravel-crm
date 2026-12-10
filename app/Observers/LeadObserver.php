<?php

namespace App\Observers;

use App\Actions\Leads\LeadToLostAction;
use App\Actions\Leads\RecordLeadContactAction;
use App\Enums\PipelineDefaultKeys;
use App\Enums\WebhookType;
use App\Jobs\GenerateAiSummaryJob;
use App\Repositories\SalesLeadRepository;
use App\Services\Ai\AiSubjectRegistry;
use App\Services\Ai\AiSummaryService;
use App\Services\Anamnesis\GvlFormService;
use App\Services\LeadDuplicateCacheService;
use App\Services\WebhookService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Stage;
use Webkul\Lead\Repositories\LeadRepository;

/**
 * Because some attributes of leads will be set by CRM workflows, we created @LeadWorkflowListener.
 * This Observer will be called before the CRM workflows.
 */
class LeadObserver
{
    /**
     * Fields that decide which other leads this lead matches (see JsonDuplicateMatcher).
     */
    private const DUPLICATE_MATCH_FIELDS = ['first_name', 'last_name', 'married_name', 'emails', 'phones'];

    /**
     * Create a new observer instance.
     */
    public function __construct(
        protected WebhookService $webhookService,
        protected ActivityRepository $activityRepository,
        private readonly LeadRepository $leadRepository,
        private readonly SalesLeadRepository $salesLeadRepository,
        private readonly LeadToLostAction $leadToLostAction
    ) {}

    /**
     * Handle the Lead "updating" event.
     */
    public function updating(Lead $lead): void
    {
        // Check if the stage has changed
        if ($lead->isDirty('lead_pipeline_stage_id')) {
            // Resolve the NEW stage code explicitly from the incoming stage id, as the relation may be stale during updating
            $newStageCode = Stage::find($lead->lead_pipeline_stage_id)?->code;

            Event::dispatch('lead.update_stage.after', $lead);

            // If changing to any 'lost' stage, check if lost_reason is provided
            if ($newStageCode && Stage::find($lead->lead_pipeline_stage_id)?->is_lost) {
                if (empty($lead->lost_reason)) {
                    Log::warning('Cannot update lead: missing lost_reason for lost stage', [
                        'lead_id' => $lead->id,
                    ]);
                    throw new HttpException(422, 'Reden van verlies is verplicht bij status "Verloren"');
                }
                $this->leadToLostAction->execute($lead);
            }
        }
    }

    /**
     * Handle the Lead "created" event.
     */
    public function created(Lead $lead): void
    {
        // Set created_by if not already set
        if (is_null($lead->created_by) && auth()->check()) {
            DB::table('leads')->where('id', $lead->id)->update(['created_by' => auth()->id()]);
        }

        Log::info('CREATE lead', [
            'lead_id' => $lead->id,
            'stage'   => $lead->stage?->name,
        ]);

        // Check if pipeline will be updated to avoid duplicate webhooks
        $willUpdatePipeline = $this->willPipelineBeUpdated($lead);

        $this->setDefaultPipelineState($lead);
        Event::dispatch('lead.update_stage.after', $lead);

        // Only send webhook if pipeline wasn't updated (to avoid duplicate)
        // The updated observer will handle the webhook if pipeline changed
        if (! $willUpdatePipeline) {
            $this->sendWebhook($lead, 'LeadObserver@created');
        }

        // Invalidate duplicate cache for new lead
        $this->invalidateDuplicateCache($lead);

        $this->queueAiSummary($lead);
    }

    /**
     * Handle the Lead "updated" event.
     */
    public function updated(Lead $lead): void
    {
        // Set updated_by if authenticated user exists
        if (auth()->check()) {
            DB::table('leads')->where('id', $lead->id)->update(['updated_by' => auth()->id()]);
        }

        // Send webhook if stage has changed and the stage is actually different
        if ($lead->isDirty('lead_pipeline_stage_id') && $lead->lead_pipeline_stage_id !== $lead->getOriginal('lead_pipeline_stage_id') && $lead->stage) {

            logger()->info('lead update', [
                'lead_id'            => $lead->id,
                'original'           => $lead->getOriginal('lead_pipeline_stage_id'),
                'new'                => $lead->lead_pipeline_stage_id,
                'wasChanged'         => $lead->wasChanged('lead_pipeline_stage_id'),
                'changed_attributes' => $lead->getChanges(),
                'dirty_attributes'   => $lead->getDirty(),
            ]);
            // 'stack_trace' => (new \Exception())->getTraceAsString(),
            $this->sendWebhook($lead, 'LeadObserver@updated');

            // If stage transitioned to a "won" stage, create SalesLead and initial Order
            // Reload the stage relationship to get the fresh data
            $lead->load('stage');
            if ($lead->stage?->is_won) {
                // Choice from the "won" modal; null/true (default, other paths) = also create the order.
                $createOrder = $lead->create_order_after_won ?? true;
                $this->salesLeadRepository->createFromWonLead($lead, createOrder: $createOrder);

                // One-off choice: reset so a later won transition without the modal creates an order again.
                // Direct query: saving the model here would overwrite its changes (wasChanged() below).
                if (! $createOrder) {
                    DB::table('leads')->where('id', $lead->id)->update(['create_order_after_won' => true]);
                }
            }
        }

        if ($lead->wasChanged('lead_pipeline_stage_id')) {
            $this->recordContact($lead);
        }

        // Log activities for fixed fields
        $this->logFixedFieldsActivity($lead);

        // Invalidate duplicate cache when lead is updated
        $this->invalidateDuplicateCache($lead);
    }

    public function deleted(Lead $lead): void
    {
        // Na de commit: een teruggedraaide merge mag niets uit het portaal hebben gehaald.
        DB::afterCommit(fn () => app(GvlFormService::class)->releaseNewFormsOfDeletedLead((int) $lead->id));
    }

    /**
     * Lost leads record whether the person was ever reached; that must never block a stage change.
     */
    private function recordContact(Lead $lead): void
    {
        try {
            app(RecordLeadContactAction::class)->execute($lead);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function setDefaultPipelineState(Lead $lead): void
    {
        if (is_null($lead->department)) {
            logger()->error('lead has no department, cannot set default pipeline', [
                'lead_id' => $lead->id,
            ]);

            return;
        }
        [$leadPipelineId, $leadPipelineStageId] = $this->leadRepository->mapLeadPipelineLineByDepartment($lead->department);
        if ($lead->lead_pipeline_id != $leadPipelineId) {
            $lead = $this->leadRepository->findOrFail($lead->id);
            logger()->info('lead pipeline updated');
            $lead->update([
                'lead_pipeline_id'       => $leadPipelineId,
                'lead_pipeline_stage_id' => $leadPipelineStageId,
            ]);
        }
    }

    /**
     * Check if the pipeline will be updated for this lead
     */
    private function willPipelineBeUpdated(Lead $lead): bool
    {
        if (is_null($lead->department)) {
            return false;
        }

        $expectedPipelineId = PipelineDefaultKeys::PIPELINE_PRIVATESCAN_ID->value;
        // Department names are stored as enum values (e.g. "Herniapoli"), so avoid hard-coded labels.
        if ($lead->department->isHernia()) {
            $expectedPipelineId = PipelineDefaultKeys::PIPELINE_HERNIA_ID->value;
        }

        return $lead->lead_pipeline_id != $expectedPipelineId;
    }

    private function sendWebhook(Lead $lead, string $caller): void
    {
        // Eager load the source relation
        $lead->load('source');

        $departmentValue = $this->getDepartmentValue($lead);

        $this->webhookService->sendWebhook([
            'entity_id'      => $lead->id,
            'status'         => $lead->stage?->code,
            'source_code'    => $lead->source?->name,
            'source_code_id' => $lead->source?->id,
            'department'     => $departmentValue,
        ],
            WebhookType::LEAD_PIPELINE_STAGE_CHANGE,
            $caller);
    }

    private function getDepartmentValue(Lead $lead): ?string
    {
        return $lead->department?->name;
    }

    /**
     * Log activities for fixed fields (first_name, last_name, maiden_name)
     */
    private function logFixedFieldsActivity(Lead $lead): void
    {
        $fixedFields = ['first_name', 'last_name', 'maiden_name', 'description'];
        $fieldLabels = [
            'first_name'  => 'Voornaam',
            'last_name'   => 'Achternaam',
            'maiden_name' => 'Aangetrouwde naam',
            'description' => 'omschrijving',
        ];

        foreach ($fixedFields as $field) {
            if ($lead->wasChanged($field)) {
                $oldValue = $lead->getOriginal($field);
                $newValue = $lead->$field;

                // Skip if both values are empty/null
                if (empty($oldValue) && empty($newValue)) {
                    continue;
                }

                $fieldLabel = $fieldLabels[$field];

                $activity = $this->activityRepository->createSystem([
                    'title'      => "$fieldLabel gewijzigd",
                    'additional' => [
                        'attribute' => $fieldLabel,
                        'new'       => ['value' => $newValue ?: '-', 'label' => $newValue ?: '-'],
                        'old'       => ['value' => $oldValue ?: '-', 'label' => $oldValue ?: '-'],
                    ],
                    'user_id' => auth()->id() ?? 1,
                    'lead_id' => $lead->id,
                ]);
            }
        }
    }

    /**
     * Queue the first AI summary for a fresh lead so the right-hand panel is filled
     * by the time somebody opens it.
     */
    private function queueAiSummary(Lead $lead): void
    {
        $registry = app(AiSubjectRegistry::class);
        $definition = $registry->findForModel($lead);

        if (! $definition || ! $registry->isEnabled($definition)) {
            return;
        }

        app(AiSummaryService::class)->summaryFor($lead, $definition);

        GenerateAiSummaryJob::dispatch($definition->key, $lead->id, 'lead_created')->afterCommit();
    }

    /**
     * Invalidate duplicate cache for a lead and related leads.
     * Skipped during bulk imports to avoid thousands of individual cache calls;
     * a single rebuild runs after the import completes.
     */
    private function invalidateDuplicateCache(Lead $lead): void
    {
        if (config('import.skip_duplicate_cache', false)) {
            return;
        }

        try {
            $cacheService = app(LeadDuplicateCacheService::class);
            $cacheService->invalidateLeadCache($lead->id);

            // Also drop the counterparts' caches: their (possibly empty) result was computed before
            // this lead existed/changed/closed, which is what made the duplicate show up on one side
            // only. Only worth the extra detection queries when the lead is new, its matching fields
            // changed, or it crossed into/out of a won/lost stage - applyDuplicateFilters() hides
            // closed leads from duplicate results, so a stage move does change who sees this lead.
            $enteredOrLeftClosedStage = $lead->wasChanged('lead_pipeline_stage_id')
                && ($this->isStageClosed($lead->lead_pipeline_stage_id) || $this->isStageClosed($lead->getOriginal('lead_pipeline_stage_id')));

            if (! $lead->wasRecentlyCreated && ! $lead->wasChanged(self::DUPLICATE_MATCH_FIELDS) && ! $enteredOrLeftClosedStage) {
                return;
            }

            // Raw candidates, not findPotentialDuplicatesDirectly(): that applies applyDuplicateFilters()
            // against $lead itself first, which would return nothing once $lead is closed - exactly
            // the case we need to reach the counterpart in.
            foreach ($this->leadRepository->findRawDuplicateCandidates($lead) as $related) {
                $cacheService->invalidateLeadCache((int) $related->id);
            }
        } catch (Exception $e) {
            Log::warning('Failed to invalidate duplicate cache for lead '.$lead->id.': '.$e->getMessage());
        }
    }

    private function isStageClosed(?int $stageId): bool
    {
        if (! $stageId) {
            return false;
        }

        $stage = Stage::find($stageId);

        return (bool) ($stage?->is_won || $stage?->is_lost);
    }
}
