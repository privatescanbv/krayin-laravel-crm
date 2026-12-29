<?php

use App\Enums\PatientEmailChangeStatus;
use App\Exceptions\PatientPortal\PatientEmailChangeUnavailableException;
use App\Models\PatientEmailChangeRequest;
use App\Services\PatientPortal\PatientEmailChangeService;
use Database\Seeders\TestSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\MysqlTestCase;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

uses(MysqlTestCase::class);

/*
 * Ticket PatientPortaal 30, criterion 9: the token is checked and used in one transaction with a row lock, so two
 * confirmations at the same moment give exactly one change; a failed CRM update puts Keycloak back. Run against a
 * throwaway MySQL database, see PrivatescanSalesConcurrencyTest for the command.
 */
function emailChangePatient(int $round): Person
{
    return Person::factory()->create([
        'keycloak_user_id' => "kc-gelijktijdig-{$round}",
        'emails'           => [['value' => 'p@example.com', 'label' => 'eigen', 'is_default' => true]],
    ]);
}

test('two simultaneous confirmations of one token give exactly one change', function () {
    $this->seed(TestSeeder::class);

    $env = $this->childProcessEnvironment();
    $script = base_path('tests/fixtures/verify-email-change-concurrently.php');

    foreach (range(1, 5) as $round) {
        $person = emailChangePatient($round);
        $token = "fictief-token-{$round}";
        $request = PatientEmailChangeRequest::factory()->create([
            'person_id' => $person->id, 'new_email' => 'nieuw@example.com', 'token_hash' => hash('sha256', $token),
        ]);

        $startSignal = sys_get_temp_dir().'/p30-start-'.$request->id.'-'.uniqid();
        $processes = [];

        foreach ([1, 2] as $ignored) {
            $process = proc_open([PHP_BINARY, $script, $startSignal, (string) $person->id, $token], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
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

        $confirmed = Activity::query()->where('person_id', $person->id)->where('title', 'Loginadres patiëntportaal: wijziging bevestigd')->count();

        expect(collect($results)->pluck('status')->sort()->values()->all())->toBe([200, 404])
            ->and(collect($results)->sum('keycloak_changes'))->toBe(1)
            ->and($confirmed)->toBe(1)
            ->and($request->fresh()->status)->toBe(PatientEmailChangeStatus::Completed)
            ->and(array_column($person->fresh()->emails, 'value'))->toBe(['nieuw@example.com']);
    }
});

test('a failed CRM update rolls back on MySQL and puts Keycloak back; the request stays pending', function () {
    $this->seed(TestSeeder::class);
    Mail::fake();
    config([
        'services.keycloak.admin_password'    => 'fictief-admin',
        'services.keycloak.realm'             => 'patients',
        'services.keycloak.base_url_internal' => 'http://keycloak.test',
    ]);

    $login = ['username' => 'p@example.com', 'email' => 'p@example.com'];
    $puts = [];
    Http::preventStrayRequests();
    Http::fake(function (HttpRequest $request) use (&$login, &$puts) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($request->method() === 'PUT') {
            $puts[] = $request->data();
            $login = ['username' => $request['username'], 'email' => $request['email']];

            return Http::response(null, 204);
        }

        return match (true) {
            str_ends_with($path, '/openid-connect/token') => Http::response(['access_token' => 'fictief']),
            $path === '/admin/realms/patients/users'      => Http::response([]),
            str_ends_with($path, '/logout')               => Http::response(null, 204),
            default                                       => Http::response(['id' => basename($path)] + $login),
        };
    });

    $person = emailChangePatient(99);
    $request = PatientEmailChangeRequest::factory()->create([
        'person_id' => $person->id, 'new_email' => 'nieuw@example.com', 'token_hash' => hash('sha256', 'fictief-token'),
    ]);
    Person::saving(function (Person $saving) {
        if ($saving->isDirty('emails')) {
            throw new RuntimeException('fictieve databasefout');
        }
    });

    expect(fn () => app(PatientEmailChangeService::class)->verify($person, 'fictief-token'))
        ->toThrow(PatientEmailChangeUnavailableException::class);

    expect($login)->toBe(['username' => 'p@example.com', 'email' => 'p@example.com'])
        ->and($puts)->toHaveCount(2)
        ->and($request->fresh()->status)->toBe(PatientEmailChangeStatus::Pending)
        ->and(Activity::query()->where('person_id', $person->id)->where('title', 'like', '%bevestigd')->exists())->toBeFalse();
});
