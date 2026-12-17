<?php

use Database\Seeders\TestSeeder;
use Webkul\Automation\Models\Workflow;
use Webkul\Lead\Models\Stage;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->actingAs(makeUser(), 'user');
});

function workflowWithConditions(array $conditions): Workflow
{
    return Workflow::create([
        'name'           => 'Test',
        'entity_type'    => 'leads',
        'event'          => 'lead.update_stage.after',
        'condition_type' => 'or',
        'conditions'     => $conditions,
        'actions'        => [],
    ]);
}

test('workflow datagrid summarizes conditions as stage names', function () {
    [$first, $second] = Stage::with('pipeline')->take(2)->get();
    $name = fn (Stage $stage) => $stage->pipeline->name.' | '.$stage->name;
    $stageCondition = fn (Stage $stage) => [
        'attribute' => 'lead_pipeline_stage_id', 'operator' => '==', 'value' => (string) $stage->id, 'attribute_type' => 'select',
    ];

    $single = workflowWithConditions([$stageCondition($first)]);
    $multiple = workflowWithConditions([
        $stageCondition($first),
        $stageCondition($second),
        ['attribute' => 'description', 'operator' => '{}', 'value' => 'MRI', 'attribute_type' => 'text'],
    ]);
    $none = workflowWithConditions([]);

    $records = collect($this->getJson(route('admin.settings.workflows.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records'))
        ->pluck('conditions', 'id');

    expect($records[$single->id])->toBe($name($first))
        ->and($records[$multiple->id])->toBe($name($first).', '.$name($second).', description {} MRI')
        ->and($records[$none->id])->toBe('');
});

test('workflow datagrid shows entity and event name', function () {
    $workflow = workflowWithConditions([]);

    $records = collect($this->getJson(route('admin.settings.workflows.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records'))
        ->pluck('event', 'id');

    expect($records[$workflow->id])->toBe('Leads: Status');
});

test('workflow datagrid filters on event', function () {
    $leadWorkflow = workflowWithConditions([]);
    $orderWorkflow = Workflow::create([
        'name'           => 'Order', 'entity_type' => 'orders', 'event' => 'order.update_stage.after',
        'condition_type' => 'and', 'conditions' => [], 'actions' => [],
    ]);

    $ids = getDatagridIds($this->getJson(
        route('admin.settings.workflows.index', ['filters' => ['event' => ['lead.update_stage.after']]]),
        ['X-Requested-With' => 'XMLHttpRequest'],
    )->assertOk());

    expect($ids)->toContain($leadWorkflow->id)->not->toContain($orderWorkflow->id);
});
