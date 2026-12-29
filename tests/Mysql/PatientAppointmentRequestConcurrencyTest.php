<?php

use App\Enums\ActivityType;
use App\Enums\PipelineStage;
use App\Models\ClinicDepartment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Resource;
use App\Models\ResourceOrderItem;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Tests\MysqlTestCase;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

uses(MysqlTestCase::class);

/*
 * Ticket PatientPortaal 19, criterion 2: two simultaneous appointment requests (one with the booking id, one with the
 * legacy order-{id}) end in exactly one open task. Run against a throwaway MySQL database, see
 * PrivatescanSalesConcurrencyTest for the command.
 */
test('two simultaneous requests for one appointment create exactly one task', function () {
    $this->seed(TestSeeder::class);

    $cases = [];

    foreach (range(1, 6) as $round) {
        $person = Person::factory()->create();
        $sale = SalesLead::factory()->create();
        $sale->persons()->attach($person->id);
        $resource = Resource::factory()->create(['clinic_department_id' => ClinicDepartment::factory()->create()->id]);
        $order = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => PipelineStage::ORDER_INGEPLAND->id()]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'person_id' => $person->id]);
        $booking = ResourceOrderItem::factory()->create([
            'orderitem_id' => $item->id,
            'resource_id'  => $resource->id,
            'from'         => now()->addDays(10),
            'to'           => now()->addDays(10)->addHour(),
        ]);
        $cases[] = [$person->id, $order->id, (string) $booking->id];
    }

    $env = $this->childProcessEnvironment();
    $script = base_path('tests/fixtures/request-appointment-change-concurrently.php');

    foreach ($cases as [$personId, $orderId, $bookingId]) {
        $startSignal = sys_get_temp_dir().'/p19-start-'.$orderId.'-'.uniqid();
        $processes = [];

        foreach ([[$bookingId, 'change'], ["order-{$orderId}", 'cancel']] as [$appointmentId, $type]) {
            $process = proc_open([PHP_BINARY, $script, $startSignal, (string) $personId, $appointmentId, $type], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $processes[] = [$process, $pipes];
        }

        usleep(1_500_000);
        touch($startSignal);

        $results = [];

        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            expect(proc_close($process))->toBe(0, $output.$errors);
            $results[] = json_decode($output, true);
        }

        @unlink($startSignal);

        $tasks = Activity::query()->where('order_id', $orderId)->where('type', ActivityType::TASK->value)->get();

        expect($tasks)->toHaveCount(1)
            ->and(array_column($results, 'id'))->toBe([$tasks->sole()->id, $tasks->sole()->id])
            ->and(collect($results)->where('created', true))->toHaveCount(1)
            ->and($tasks->sole()->additional['appointment_id'])->toBe($bookingId);
    }
});
