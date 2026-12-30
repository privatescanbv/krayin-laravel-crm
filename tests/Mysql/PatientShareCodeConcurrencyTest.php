<?php

use App\Models\PatientShare;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\MysqlTestCase;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

uses(MysqlTestCase::class);

/*
 * Ticket PatientPortaal 26, criteria 8 and 12: the one-time code of a share link is checked and used in one transaction
 * with a row lock, so two requests with the same code at the same moment give exactly one access token. Run against a
 * throwaway MySQL database, see PrivatescanSalesConcurrencyTest for the command.
 */
test('two simultaneous checks of one code give exactly one access', function () {
    $this->seed(TestSeeder::class);

    $env = $this->childProcessEnvironment();
    $script = base_path('tests/fixtures/verify-share-code-concurrently.php');

    foreach (range(1, 5) as $round) {
        $person = Person::factory()->create(['keycloak_user_id' => "kc-deel-{$round}"]);
        $token = "fictief-linktoken-{$round}";
        $share = PatientShare::factory()->create([
            'person_id'       => $person->id,
            'token_hash'      => hash('sha256', $token),
            'code_hash'       => Hash::make('123456'),
            'code_expires_at' => now()->addMinutes(10),
        ]);

        $startSignal = sys_get_temp_dir().'/p26-start-'.$share->id.'-'.uniqid();
        $processes = [];

        foreach ([1, 2] as $ignored) {
            $process = proc_open([PHP_BINARY, $script, $startSignal, $token, '123456'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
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

        $opened = Activity::query()->where('additional->audit', Activity::AUDIT_SHARE_ACCESS)
            ->where('additional->share_id', $share->id)->get()->countBy(fn (Activity $row) => $row->additional['event'].':'.$row->additional['outcome']);

        expect(collect($results)->pluck('status')->sort()->values()->all())->toBe([200, 422])
            ->and($opened->all())->toBe(['share_opened:success' => 1, 'share_opened:denied' => 1])
            ->and($share->fresh()->code_hash)->toBeNull()
            ->and($share->fresh()->access_token_hash)->not->toBeNull();
    }
});
