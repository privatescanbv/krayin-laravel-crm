<?php

use App\Enums\PipelineStage;
use App\Models\LostReason;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Ai\AiSubjectRegistry;
use Database\Seeders\TestSeeder;
use Webkul\Activity\Models\Activity;
use Webkul\Admin\Http\Resources\LeadKanbanResource;
use Webkul\Admin\Http\Resources\LeadResource;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Importers\Leads\Importer;
use Webkul\DataTransfer\Models\Import;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Stage;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->actingAs(getDefaultAdmin(), 'user');

    LostReason::create(['code' => 'fictieve_reden', 'label' => 'Fictieve reden']);
});

function lostStageOfPipeline(int $stageId): int
{
    return Stage::where('lead_pipeline_id', Stage::findOrFail($stageId)->lead_pipeline_id)->where('is_lost', true)->value('id');
}

test('sales stage update and lost action accept a new reason and refuse an unknown one', function (string $route) {
    $sales = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
    $payload = ['lead_pipeline_stage_id' => lostStageOfPipeline($sales->pipeline_stage_id), 'closed_at' => now()->toDateString()];

    $this->putJson(route($route, $sales->id), $payload + ['lost_reason' => 'onbekend'])->assertUnprocessable();
    $this->putJson(route($route, $sales->id), $payload + ['lost_reason' => 'fictieve_reden'])->assertOk();

    expect($sales->fresh()->lost_reason)->toBe('fictieve_reden');
})->with(['admin.sales-leads.stage.update', 'admin.sales-leads.lost']);

test('order stage update requires a known reason', function () {
    $order = Order::factory()->create(['pipeline_stage_id' => PipelineStage::ORDER_CONFIRM->id()]);
    $payload = ['lead_pipeline_stage_id' => lostStageOfPipeline($order->pipeline_stage_id), 'closed_at' => now()->toDateString()];

    $this->putJson(route('admin.orders.stage.update', $order->id), $payload)->assertUnprocessable();
    $this->putJson(route('admin.orders.stage.update', $order->id), $payload + ['lost_reason' => 'onbekend'])->assertUnprocessable();
    $this->putJson(route('admin.orders.stage.update', $order->id), $payload + ['lost_reason' => 'fictieve_reden'])->assertOk();

    expect($order->fresh()->lost_reason)->toBe('fictieve_reden');
});

test('lead import validates against the managed list', function (string $code, bool $valid) {
    $importer = app(Importer::class)->setImport(new Import(['action' => 'append']));
    $importer->setErrorHelper($errors = app(Error::class));

    $importer->validateRow(['lost_reason' => $code], 1);

    $columns = collect($errors->getAllErrors())->flatten(1)->pluck('column');

    expect($columns->contains('lost_reason'))->toBe(! $valid);
})->with([
    'new reason'      => ['fictieve_reden', true],
    'original reason' => ['geenMRI', true],
    'unknown reason'  => ['onbekend', false],
]);

test('api resources keep their shape with the fixed code and current label', function () {
    $lead = Lead::factory()->create(['lost_reason' => 'fictieve_reden']);
    LostReason::where('code', 'fictieve_reden')->firstOrFail()->update(['label' => 'Fictief nieuw label']);

    expect((new LeadResource($lead))->toArray(request()))
        ->toMatchArray(['lost_reason' => 'fictieve_reden', 'lost_reason_label' => 'Fictief nieuw label'])
        ->and((new LeadKanbanResource($lead))->toArray(request())['lost_reason_label'])->toBe('Fictief nieuw label')
        ->and((new LeadResource(Lead::factory()->create(['lost_reason' => null])))->toArray(request()))
        ->toMatchArray(['lost_reason' => null, 'lost_reason_label' => null]);
});

test('change logs and AI context use the label of a new reason', function () {
    $sales = SalesLead::factory()->create([
        'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
        'lost_reason'       => null,
    ]);
    $order = Order::factory()->create(['lost_reason' => null]);

    $sales->update([
        'pipeline_stage_id' => lostStageOfPipeline($sales->pipeline_stage_id),
        'lost_reason'       => 'fictieve_reden',
    ]);
    $order->update(['lost_reason' => 'fictieve_reden']);

    foreach (['sales_lead_id' => $sales->id, 'order_id' => $order->id] as $column => $id) {
        $log = Activity::where($column, $id)->where('additional->attribute', 'Reden verlies')->latest('id')->firstOrFail();

        expect($log->additional['new'])->toBe(['value' => 'fictieve_reden', 'label' => 'Fictieve reden']);
    }

    expect(json_encode(app(AiSubjectRegistry::class)->builder('sales_leads')->build($sales->fresh())))->toContain('Fictieve reden');
});
