<?php

namespace Webkul\Automation\Helpers\Entity;

use App\Actions\Activities\CreateActivityForLeadAction;
use App\Actions\Activities\DuplicateException;
use App\Enums\ActivityType;
use App\Enums\PipelineStage;
use Exception;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\Notifications\Common;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Repositories\AttributeValueRepository;
use Webkul\Automation\Repositories\WebhookRepository;
use Webkul\Automation\Services\WebhookService;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\EmailTemplate\Repositories\EmailTemplateRepository;
use Webkul\Lead\Contracts\Lead as ContractsLead;
use Webkul\Lead\Models\Pipeline;
use Webkul\Lead\Models\Stage;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Tag\Repositories\TagRepository;
use Webkul\User\Repositories\UserRepository;

class Lead extends AbstractEntity
{
    /**
     * Hidden context key: set while a user changes the stage themselves (lead view, kanban).
     */
    public const MANUAL_STAGE_CHANGE = 'lead.manual_stage_change';

    /**
     * Define the entity type.
     */
    protected string $entityType = 'leads';

    /**
     * Create a new repository instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
        protected EmailTemplateRepository $emailTemplateRepository,
        protected LeadRepository $leadRepository,
        protected ActivityRepository $activityRepository,
        protected PersonRepository $personRepository,
        protected TagRepository $tagRepository,
        protected WebhookRepository $webhookRepository,
        protected WebhookService $webhookService,
        protected AttributeValueRepository $attributeValueRepository,
        private readonly CreateActivityForLeadAction $createActivityForLeadOrSalesAction
    ) {}

    /**
     * Listing of the entities.
     */
    public function getEntity(mixed $entity)
    {
        if (! $entity instanceof ContractsLead) {
            $entity = $this->leadRepository->find($entity);
        }

        return $entity;
    }

    /**
     * Returns attributes.
     */
    public function getAttributes(string $entityType, array $skipAttributes = ['textarea', 'image', 'file', 'address']): array
    {
        $pipelines = Pipeline::all()->pluck('name', 'id');
        $stages = collect(PipelineStage::cases())
            ->filter(fn ($stage) => $stage->isLead() && $pipelines->has($stage->pipeline()))
            ->map(fn ($stage) => [
                'id'   => (string) $stage->id(),
                'name' => $pipelines[$stage->pipeline()].' | '.$stage->name(),
            ])
            ->values();

        $attributes = [
            [
                'id'          => 'lead_pipeline_stage_id',
                'type'        => 'select',
                'name'        => 'Status code',
                'lookup_type' => null,
                'options'     => $stages,
            ],
            [
                'id'          => 'description',
                'type'        => 'text',
                'name'        => 'Omschrijving',
            ],
        ];

        return array_merge($attributes, parent::getAttributes($entityType, $skipAttributes));

    }

    /**
     * Returns workflow actions.
     */
    public function getActions(): array
    {
        $emailTemplates = $this->emailTemplateRepository->all(['id', 'name']);

        $webhooksOptions = $this->webhookRepository->all(['id', 'name']);

        $userOptions = app(UserRepository::class)->allAsOptions();

        return [
            [
                'id'         => 'update_lead',
                'name'       => trans('admin::app.settings.workflows.helpers.update-lead'),
                'attributes' => $this->getAttributes('leads'),
            ], [
                'id'         => 'update_person',
                'name'       => trans('admin::app.settings.workflows.helpers.update-person'),
                'attributes' => $this->getAttributes('persons'),
            ], [
                'id'      => 'send_email_to_person',
                'name'    => trans('admin::app.settings.workflows.helpers.send-email-to-person'),
                'options' => $emailTemplates,
            ], [
                'id'      => 'send_email_to_sales_owner',
                'name'    => trans('admin::app.settings.workflows.helpers.send-email-to-sales-owner'),
                'options' => $emailTemplates,
            ], [
                'id'   => 'add_note_as_activity',
                'name' => trans('admin::app.settings.workflows.helpers.add-note-as-activity'),
            ], [
                'id'      => 'trigger_webhook',
                'name'    => trans('admin::app.settings.workflows.helpers.add-webhook'),
                'options' => $webhooksOptions,
            ],
            [
                'id'         => 'create_activity',
                'name'       => 'Activiteit aanmaken',
                'attributes' => [
                    [
                        'id'   => 'title',
                        'name' => 'Titel',
                        'type' => 'text',
                    ],
                    [
                        'id'   => 'description',
                        'name' => 'Beschrijving',
                        'type' => 'textarea',
                    ],
                    [
                        'id'      => 'type',
                        'name'    => 'Type',
                        'type'    => 'select',
                        'options' => [
                            ['id' => ActivityType::CALL->value, 'name' => ActivityType::CALL->label()],
                            ['id' => ActivityType::TASK->value, 'name' => ActivityType::TASK->label()],
                        ],
                    ],
                    [
                        'id'   => 'deadline_in_days',
                        'name' => 'Deadline in dagen (optioneel)',
                        'type' => 'integer',
                    ],
                    [
                        'id'      => 'user_id',
                        'name'    => 'Toewijzen aan',
                        'type'    => 'select',
                        'options' => array_merge(
                            [['id' => '', 'name' => '— Geen specifieke gebruiker —']],
                            $userOptions
                        ),
                    ],
                ],
            ],
        ];
    }

    /**
     * Execute workflow actions.
     */
    public function executeActions(mixed $workflow, mixed $sales): void
    {
        foreach ($workflow->actions as $action) {
            Log::info("workflow start leads, {$action['id']}", ['action'=>$action]);
            switch ($action['id']) {
                case 'create_activity':
                    if ($this->isLeadWonOrLost($sales)) {
                        logger()->info('Skipped automatic activity: lead is won/lost (or transitioning to/from it)', [
                            'lead_id' => $sales->id ?? null,
                            'action'  => $action['id'],
                        ]);

                        break;
                    }

                    $title = $action['attributes']['title'];
                    $type = $action['attributes']['type'];
                    $comment = $action['attributes']['comment'] ?? '';
                    $deadlineDays = $action['attributes']['deadline_in_days'] ?? null;
                    $assignedUserId = ($action['attributes']['user_id'] ?? null) ?: null;
                    $scheduleFrom = now();
                    $scheduleTo = (is_numeric($deadlineDays) && (int) $deadlineDays >= 0)
                        ? now()->addDays((int) $deadlineDays)
                        : now()->addWeek();
                    try {
                        $this->createActivityForLeadOrSalesAction->execute($sales, false,
                            [
                                'title'         => $title,
                                'type'          => $type,
                                'comment'       => $comment,
                                'user_id'       => $assignedUserId,
                                'schedule_from' => $scheduleFrom,
                                'schedule_to'   => $scheduleTo,
                                'file'          => null,
                            ]
                        );
                    } catch (DuplicateException $e) {
                        // Expected: an open activity with this title already exists, so we correctly skip creating a second one.
                        logger()->warning('Skipped automatic activity for lead - duplicate', ['error' => $e->getMessage()]);
                    }
                    break;
                case 'update_lead':
                    // Check if the value is actually different from current value
                    $currentValue = $sales->{$action['attribute']};
                    $newValue = $action['value'];

                    if ($currentValue != $newValue) {
                        Log::info('Updating lead attribute', [
                            'lead_id'   => $sales->id,
                            'attribute' => $action['attribute'],
                            'old_value' => $currentValue,
                            'new_value' => $newValue,
                        ]);

                        $sales = $this->leadRepository->update(
                            [
                                'entity_type'        => 'leads',
                                $action['attribute'] => $action['value'],
                            ],
                            $sales->id,
                            [$action['attribute']]
                        );

                        Event::dispatch('lead.workflows.after', $sales);
                    } else {
                        Log::info('Skipping lead update - no change detected', [
                            'lead_id'   => $sales->id,
                            'attribute' => $action['attribute'],
                            'value'     => $newValue,
                        ]);
                    }

                    break;

                case 'update_person':
                    $this->personRepository->update([
                        'entity_type'        => 'persons',
                        $action['attribute'] => $action['value'],
                    ], $sales->person_id);

                    break;

                case 'send_email_to_person':
                    $emailTemplate = $this->emailTemplateRepository->find($action['value']);

                    if (! $emailTemplate) {
                        break;
                    }

                    try {
                        // Get all email addresses from all associated persons
                        $emailAddresses = [];
                        foreach ($sales->persons as $person) {
                            $emailAddresses = array_merge($emailAddresses, data_get($person->emails, '*.value', []));
                        }

                        if (! empty($emailAddresses)) {
                            Mail::queue(new Common([
                                'to'      => $emailAddresses,
                                'subject' => $this->replacePlaceholders($sales, $emailTemplate->subject),
                                'body'    => $this->replacePlaceholders($sales, $emailTemplate->content),
                            ]));
                        }
                    } catch (Exception $e) {
                        logger()->error('Could not send email to person; '.$e->getMessage(), $e);
                    }

                    break;

                case 'send_email_to_sales_owner':
                    $emailTemplate = $this->emailTemplateRepository->find($action['value']);

                    if (! $emailTemplate) {
                        break;
                    }

                    try {
                        Mail::queue(new Common([
                            'to'      => $sales->user->email,
                            'subject' => $this->replacePlaceholders($sales, $emailTemplate->subject),
                            'body'    => $this->replacePlaceholders($sales, $emailTemplate->content),
                        ]));
                    } catch (Exception $e) {
                        logger()->error('Could not send email to person; '.$e->getMessage(), $e);
                    }
                    break;

                case 'add_note_as_activity':
                    $activity = $this->activityRepository->create([
                        'type'    => 'note',
                        'comment' => $action['value'],
                        'is_done' => 1,
                        'user_id' => auth()->guard('user')->user()->id,
                        'lead_id' => $sales->id,
                    ]);

                    break;

                case 'trigger_webhook':
                    try {
                        $this->triggerWebhook($action['value'], $sales);
                    } catch (Exception $e) {
                        report($e);
                    }

                    break;
                default:
                    Log::warning('Unknown action type encountered in workflow', [
                        'action_id'   => $action['id'],
                        'workflow_id' => $workflow->id,
                        'lead_id'     => $sales->id,
                    ]);
                    break;
            }
        }
    }

    /**
     * Whether the lead currently sits in a won/lost stage, or this update is
     * transitioning it into (or out of) one. Automated tasks like "Klant data
     * bijwerken" must never be created in either case - e.g. when a new lead
     * gets linked to a person who already has an old, won lead, that old lead
     * must not get its stage reset and a fresh task created.
     */
    private function isLeadWonOrLost(mixed $sales): bool
    {
        if (! $sales instanceof ContractsLead) {
            return false;
        }

        // Query fresh rather than via the `stage` relation: that relation may already be
        // cached on the model (e.g. LeadObserver::created() reads it for logging), and a
        // cached relation is not invalidated when lead_pipeline_stage_id changes in-flight.
        $currentStage = Stage::find($sales->lead_pipeline_stage_id);

        if ($currentStage?->is_won || $currentStage?->is_lost) {
            return true;
        }

        // A user reopening a won/lost lead wants its workflow activities; only automatic resets are skipped.
        if (Context::getHidden(self::MANUAL_STAGE_CHANGE)) {
            return false;
        }

        $originalStageId = $sales->getOriginal('lead_pipeline_stage_id');

        if ($originalStageId && $originalStageId != $sales->lead_pipeline_stage_id) {
            $originalStage = Stage::find($originalStageId);

            if ($originalStage?->is_won || $originalStage?->is_lost) {
                return true;
            }
        }

        return false;
    }
}
