<?php

use App\Enums\ActivityType;
use App\Enums\LostReason;
use App\Enums\PipelineStage;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\Automation\Models\Workflow;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Pipeline;
use Webkul\Lead\Models\Stage;
use Webkul\User\Models\User;

beforeEach(function () {
    $this->seed(TestSeeder::class);
});

test('lead workflow create_activity with user_id assigns that user to the created activity', function () {
    $user = User::factory()->create();

    $pipeline = Pipeline::factory()->create();
    $stageA = Stage::create([
        'name'             => 'Start',
        'lead_pipeline_id' => $pipeline->id,
        'code'             => 'start',
        'sort_order'       => 1,
        'is_won'           => false,
        'is_lost'          => false,
    ]);
    $stageB = Stage::create([
        'name'             => 'Target',
        'lead_pipeline_id' => $pipeline->id,
        'code'             => 'target',
        'sort_order'       => 2,
        'is_won'           => false,
        'is_lost'          => false,
    ]);

    Workflow::create([
        'name'           => 'Test lead user assignment',
        'description'    => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [
            [
                'value'          => (string) $stageB->id,
                'operator'       => '==',
                'attribute'      => 'lead_pipeline_stage_id',
                'attribute_type' => 'select',
            ],
        ],
        'actions' => [
            [
                'id'         => 'create_activity',
                'attributes' => [
                    'title'            => 'Assigned lead activity',
                    'type'             => ActivityType::TASK->value,
                    'deadline_in_days' => 1,
                    'user_id'          => $user->id,
                ],
            ],
        ],
    ]);

    $lead = Lead::factory()->create([
        'lead_pipeline_id'       => $pipeline->id,
        'lead_pipeline_stage_id' => $stageA->id,
    ]);

    $lead->update(['lead_pipeline_stage_id' => $stageB->id]);

    $activity = Activity::where('lead_id', $lead->id)
        ->where('type', '!=', ActivityType::SYSTEM->value)
        ->where('title', 'Assigned lead activity')
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->user_id)->toBe($user->id);
});

test('lead workflow create_activity without user_id creates activity without specific user assignment', function () {
    $pipeline = Pipeline::factory()->create();
    $stageA = Stage::create([
        'name'             => 'Start',
        'lead_pipeline_id' => $pipeline->id,
        'code'             => 'start2',
        'sort_order'       => 1,
        'is_won'           => false,
        'is_lost'          => false,
    ]);
    $stageB = Stage::create([
        'name'             => 'Target',
        'lead_pipeline_id' => $pipeline->id,
        'code'             => 'target2',
        'sort_order'       => 2,
        'is_won'           => false,
        'is_lost'          => false,
    ]);

    Workflow::create([
        'name'           => 'Test lead no user',
        'description'    => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [
            [
                'value'          => (string) $stageB->id,
                'operator'       => '==',
                'attribute'      => 'lead_pipeline_stage_id',
                'attribute_type' => 'select',
            ],
        ],
        'actions' => [
            [
                'id'         => 'create_activity',
                'attributes' => [
                    'title'   => 'Unassigned lead activity',
                    'type'    => ActivityType::TASK->value,
                    'user_id' => '',
                ],
            ],
        ],
    ]);

    $lead = Lead::factory()->create([
        'lead_pipeline_id'       => $pipeline->id,
        'lead_pipeline_stage_id' => $stageA->id,
    ]);

    $lead->update(['lead_pipeline_stage_id' => $stageB->id]);

    $activity = Activity::where('lead_id', $lead->id)
        ->where('title', 'Unassigned lead activity')
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->user_id)->toBeNull();
});

test('lead workflow create_activity skips a duplicate open activity without logging an error', function () {
    $pipeline = Pipeline::factory()->create();
    $stageA = Stage::create([
        'name'       => 'Start', 'lead_pipeline_id' => $pipeline->id, 'code' => 'start3',
        'sort_order' => 1, 'is_won' => false, 'is_lost' => false,
    ]);
    $stageB = Stage::create([
        'name'       => 'Target', 'lead_pipeline_id' => $pipeline->id, 'code' => 'target3',
        'sort_order' => 2, 'is_won' => false, 'is_lost' => false,
    ]);

    Workflow::create([
        'name'           => 'Test duplicate activity',
        'description'    => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [[
            'value'          => (string) $stageB->id,
            'operator'       => '==',
            'attribute'      => 'lead_pipeline_stage_id',
            'attribute_type' => 'select',
        ]],
        'actions' => [[
            'id'         => 'create_activity',
            'attributes' => [
                'title'   => 'Klant data bijwerken',
                'type'    => ActivityType::TASK->value,
                'user_id' => '',
            ],
        ]],
    ]);

    $lead = Lead::factory()->create([
        'lead_pipeline_id'       => $pipeline->id,
        'lead_pipeline_stage_id' => $stageA->id,
    ]);

    // An open activity with the same title already exists.
    Activity::create([
        'title'   => 'Klant data bijwerken',
        'type'    => ActivityType::TASK->value,
        'lead_id' => $lead->id,
        'is_done' => 0,
    ]);

    Log::spy();

    $lead->update(['lead_pipeline_stage_id' => $stageB->id]);

    // No second activity, and the benign duplicate is logged as a warning - not an error
    // (the `sentry` log channel would turn an error into a Bugsink issue).
    expect(Activity::where('lead_id', $lead->id)->where('title', 'Klant data bijwerken')->count())->toBe(1);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/duplicate/i')]);
    Log::shouldHaveReceived('warning')
        ->withArgs(fn ($message) => str_contains($message, 'duplicate'))
        ->once();
});

test('lead workflow create_activity is skipped when the lead is moved back from a won stage', function () {
    $pipeline = Pipeline::factory()->create();
    $wonStage = Stage::create([
        'name'       => 'Won', 'lead_pipeline_id' => $pipeline->id, 'code' => 'won4',
        'sort_order' => 1, 'is_won' => true, 'is_lost' => false,
    ]);
    $qualifyStage = Stage::create([
        'name'       => 'Qualify', 'lead_pipeline_id' => $pipeline->id, 'code' => 'qualify4',
        'sort_order' => 2, 'is_won' => false, 'is_lost' => false,
    ]);

    Workflow::create([
        'name'           => 'Test won lead reactivation',
        'description'    => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [[
            'value'          => (string) $qualifyStage->id,
            'operator'       => '==',
            'attribute'      => 'lead_pipeline_stage_id',
            'attribute_type' => 'select',
        ]],
        'actions' => [[
            'id'         => 'create_activity',
            'attributes' => [
                'title'   => 'Klant data bijwerken',
                'type'    => ActivityType::TASK->value,
                'user_id' => '',
            ],
        ]],
    ]);

    // A lead that was already won, e.g. because a new inbound lead got linked
    // to the same person and the old lead's stage got reset to "qualify".
    $lead = Lead::factory()->create([
        'lead_pipeline_id'       => $pipeline->id,
        'lead_pipeline_stage_id' => $wonStage->id,
    ]);

    $lead->update(['lead_pipeline_stage_id' => $qualifyStage->id]);

    expect(Activity::where('lead_id', $lead->id)->where('title', 'Klant data bijwerken')->count())->toBe(0);
});

test('lead workflow create_activity is skipped when the lead is moving into a won/lost stage', function () {
    $pipeline = Pipeline::factory()->create();
    $qualifyStage = Stage::create([
        'name'       => 'Qualify', 'lead_pipeline_id' => $pipeline->id, 'code' => 'qualify5',
        'sort_order' => 1, 'is_won' => false, 'is_lost' => false,
    ]);
    $lostStage = Stage::create([
        'name'       => 'Lost', 'lead_pipeline_id' => $pipeline->id, 'code' => 'lost5',
        'sort_order' => 2, 'is_won' => false, 'is_lost' => true,
    ]);

    Workflow::create([
        'name'           => 'Test lead closing into lost',
        'description'    => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [[
            'value'          => (string) $lostStage->id,
            'operator'       => '==',
            'attribute'      => 'lead_pipeline_stage_id',
            'attribute_type' => 'select',
        ]],
        'actions' => [[
            'id'         => 'create_activity',
            'attributes' => [
                'title'   => 'Should not be created',
                'type'    => ActivityType::TASK->value,
                'user_id' => '',
            ],
        ]],
    ]);

    $lead = Lead::factory()->create([
        'lead_pipeline_id'       => $pipeline->id,
        'lead_pipeline_stage_id' => $qualifyStage->id,
        'lost_reason'            => LostReason::Informative->value,
    ]);

    $lead->update(['lead_pipeline_stage_id' => $lostStage->id]);

    expect(Activity::where('lead_id', $lead->id)->where('title', 'Should not be created')->count())->toBe(0);
});

test('lead workflow condition status code is a select with pipeline and stage names', function () {
    $attribute = collect(app(Webkul\Automation\Helpers\Entity\Lead::class)->getAttributes('leads'))
        ->firstWhere('id', 'lead_pipeline_stage_id');

    $stage = PipelineStage::KLANT_ADVISEREN_START;
    $pipelineName = Pipeline::find($stage->pipeline())->name;

    expect($attribute['type'])->toBe('select')
        ->and($attribute['options']->firstWhere('id', (string) $stage->id()))
        ->toBe(['id' => (string) $stage->id(), 'name' => $pipelineName.' | '.$stage->name()])
        ->and($attribute['options']->pluck('id'))
        ->not->toContain((string) PipelineStage::ORDER_CONFIRM->id());
});

test('lead workflow create_activity runs when a user reopens a lost lead, but not on an automatic reset', function () {
    $this->actingAs(makeUser(), 'user');

    $lostStage = PipelineStage::LOST_HERNIA;
    $targetStage = PipelineStage::KLANT_ADVISEREN_WACHTEN_OP_MRI_HERNIA;

    Workflow::create([
        'name'           => 'Beelden binnen?',
        'description'    => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [[
            'value'          => (string) $targetStage->id(),
            'operator'       => '==',
            'attribute'      => 'lead_pipeline_stage_id',
            'attribute_type' => 'select',
        ]],
        'actions' => [[
            'id'         => 'create_activity',
            'attributes' => ['title' => 'Beelden binnen?', 'type' => ActivityType::TASK->value, 'user_id' => ''],
        ]],
    ]);

    // Set the lost stage directly: creating a lead resets it to its department's first stage.
    $makeLostLead = function () use ($lostStage) {
        $lead = Lead::factory()->create();
        DB::table('leads')->where('id', $lead->id)->update([
            'lead_pipeline_id'       => $lostStage->pipeline(),
            'lead_pipeline_stage_id' => $lostStage->id(),
            'lost_reason'            => LostReason::Informative->value,
        ]);

        return $lead->fresh();
    };

    $reopened = $makeLostLead();
    $reopened->persons()->attach(Person::factory()->create());
    $this->putJson(route('admin.leads.stage.update', $reopened->id), [
        'lead_pipeline_stage_id' => $targetStage->id(),
    ])->assertOk();

    $reset = $makeLostLead();
    $reset->update(['lead_pipeline_stage_id' => $targetStage->id()]);

    expect(Activity::where('lead_id', $reopened->id)->where('title', 'Beelden binnen?')->count())->toBe(1)
        ->and(Activity::where('lead_id', $reset->id)->where('title', 'Beelden binnen?')->count())->toBe(0);
});
