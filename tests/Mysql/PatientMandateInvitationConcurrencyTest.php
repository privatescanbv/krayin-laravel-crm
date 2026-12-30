<?php

use App\Enums\PipelineStage;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Tests\MysqlTestCase;
use Webkul\Contact\Models\Person;

uses(MysqlTestCase::class);

/*
 * Ticket PatientPortaal 23, criterion D15: two simultaneous invitations of the same address without an account give
 * one mandate, one person and one Keycloak account, and never a 500 (the patient row lock serializes them). Run
 * against a throwaway MySQL database, see PrivatescanSalesConcurrencyTest for the command.
 */
test('two simultaneous invitations of a new address give one mandate, one person and one account', function () {
    $this->seed(TestSeeder::class);

    $env = $this->childProcessEnvironment();
    $script = base_path('tests/fixtures/invite-mandate-concurrently.php');

    foreach (range(1, 4) as $round) {
        $patient = Person::factory()->create([
            'keycloak_user_id' => "kc-patient-{$round}",
            'emails'           => [['value' => "patient-{$round}@example.com", 'label' => 'eigen', 'is_default' => true]],
        ]);
        $sale = SalesLead::factory()->create(['pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id()]);
        $sale->persons()->attach($patient->id);
        $email = "nieuw-{$round}@example.com";

        $startSignal = sys_get_temp_dir().'/p23-start-'.$sale->id.'-'.uniqid();
        $processes = [];

        foreach ([1, 2] as $ignored) {
            $process = proc_open([PHP_BINARY, $script, $startSignal, (string) $patient->id, (string) $sale->id, $email], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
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

        $mandates = PatientMandate::query()->where('person_id', $patient->id)->get();
        $recipients = Person::query()->where('emails', 'like', "%{$email}%")->get();

        expect($mandates)->toHaveCount(1)
            ->and(array_column($results, 'id'))->toBe([$mandates->sole()->id, $mandates->sole()->id])
            ->and(collect($results)->pluck('status')->sort()->values()->all())->toBe([200, 201])
            ->and(array_sum(array_column($results, 'keycloak_creates')))->toBe(1)
            ->and($recipients)->toHaveCount(1)
            ->and($recipients->sole()->keycloak_user_id)->toStartWith('kc-gelijktijdig-');
    }
});
