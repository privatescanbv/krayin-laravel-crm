<?php

use App\Enums\Departments;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Tests\MysqlTestCase;
use Webkul\Activity\Models\Activity;

uses(MysqlTestCase::class);

/*
 * Real concurrency needs real connections and row locks: SQLite in memory cannot show it. Not part of the
 * Unit/Feature suites; run explicitly against a throwaway MySQL database (all its tables are rebuilt):
 *
 * MYSQL_TEST_HOST=127.0.0.1 MYSQL_TEST_PORT=3306 MYSQL_TEST_DATABASE=crm_test MYSQL_TEST_USERNAME=root \
 *   MYSQL_TEST_PASSWORD=... vendor/bin/pest tests/Mysql
 *
 * Loading the schema dump needs the mysql client on the PATH.
 */
test('two employees closing the last two orders at the same time end in the status of all saved orders', function () {
    $this->seed(TestSeeder::class);

    $stageFor = fn (string $outcome) => ($outcome === 'won' ? PipelineStage::ORDER_GEWONNEN : PipelineStage::ORDER_VERLOREN)->id();
    // Several rounds per outcome raise the chance that both saves really overlap.
    $outcomes = [
        ['won', 'lost', PipelineStage::SALES_MET_SUCCES_AFGEROND],
        ['lost', 'won', PipelineStage::SALES_MET_SUCCES_AFGEROND],
        ['lost', 'lost', PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND],
        ['won', 'won', PipelineStage::SALES_MET_SUCCES_AFGEROND],
    ];
    $cases = [];

    foreach (array_merge($outcomes, $outcomes) as [$first, $second, $expected]) {
        $sales = SalesLead::factory()->create([
            'department_id'     => Department::where('name', Departments::PRIVATESCAN->value)->value('id'),
            'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
        ]);
        $orders = Order::factory()->count(2)->create([
            'sales_lead_id'     => $sales->id,
            'pipeline_stage_id' => PipelineStage::ORDER_CONFIRM->id(),
        ]);
        $cases[] = [$sales->id, $orders[0]->id, $orders[1]->id, $first, $second, $expected];
    }

    $env = $this->childProcessEnvironment();
    $script = base_path('tests/fixtures/close-order-concurrently.php');

    foreach ($cases as [$salesId, $firstOrderId, $secondOrderId, $first, $second, $expected]) {
        $startSignal = sys_get_temp_dir().'/f770-start-'.$salesId.'-'.uniqid();
        $processes = [];

        foreach ([[$firstOrderId, $stageFor($first)], [$secondOrderId, $stageFor($second)]] as [$orderId, $stageId]) {
            $process = proc_open([PHP_BINARY, $script, $startSignal, (string) $orderId, (string) $stageId], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $processes[] = [$process, $pipes];
        }

        usleep(1_500_000);
        touch($startSignal);

        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
            expect(proc_close($process))->toBe(0, $output);
        }

        @unlink($startSignal);

        $savedOrderStages = Order::where('sales_lead_id', $salesId)->pluck('pipeline_stage_id')->sort()->values()->all();
        expect($savedOrderStages)->toBe(collect([$stageFor($first), $stageFor($second)])->sort()->values()->all())
            ->and((int) SalesLead::findOrFail($salesId)->pipeline_stage_id)->toBe($expected->id())
            ->and(Activity::where('sales_lead_id', $salesId)->where('additional->audit', Activity::AUDIT_SALES_AUTO_STAGE)->count())->toBe(1);
    }
});
