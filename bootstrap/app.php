<?php

use App\Exceptions\Mail\EmailSendingBlockedException;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\ApiKeyAuth;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\BouncerPermissionMiddleware;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EnsureKeycloakPatientMatchesRoute;
use App\Http\Middleware\HealthGuard;
use App\Http\Middleware\LogApiHttpTraffic;
use App\Http\Middleware\PatientPortalStub;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RequirePatientBearer;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Middleware\ThrottlePatientRequests;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Afb\AfbDispatchService;
use App\Support\LogRedactor;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @var Application $app */
$app = Application::configure(basePath: dirname(__DIR__))
    ->withEvents(false)
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        // Buiten de web-groep: geen sessie of cookies op health-checks.
        then: function () {
            Route::get('health/live', [HealthController::class, 'live']);
            Route::get('health/ready', [HealthController::class, 'ready'])->middleware('health.guard:probe');
            Route::get('health/report', [HealthController::class, 'report'])->middleware('health.guard:report');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => route('admin.session.create'));

        $middleware->replace(
            Illuminate\Http\Middleware\TrustProxies::class,
            TrustProxies::class,
        );

        $middleware->replace(
            Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class,
            PreventRequestsDuringMaintenance::class,
        );

        $middleware->replace(
            Illuminate\Foundation\Http\Middleware\TrimStrings::class,
            TrimStrings::class,
        );

        $middleware->remove(ConvertEmptyStringsToNull::class);

        $middleware->replaceInGroup(
            'web',
            Illuminate\Cookie\Middleware\EncryptCookies::class,
            EncryptCookies::class,
        );

        $middleware->replaceInGroup(
            'web',
            PreventRequestForgery::class,
            VerifyCsrfToken::class,
        );

        $middleware->statefulApi();
        $middleware->throttleApi('api');

        $middleware->alias([
            'auth'               => Authenticate::class,
            'guest'              => RedirectIfAuthenticated::class,
            'log.api.http'       => LogApiHttpTraffic::class,
            'api.key'            => ApiKeyAuth::class,
            'health.guard'       => HealthGuard::class,
            'patient.self'       => EnsureKeycloakPatientMatchesRoute::class,
            'patient.person'     => ResolvePatientPerson::class,
            'patient.mandate'    => AuthorizePatientMandate::class,
            'patient.bearer'     => RequirePatientBearer::class,
            'patient.stub'       => PatientPortalStub::class,
            'patient.throttle'   => ThrottlePatientRequests::class,
            'bouncer.permission' => BouncerPermissionMiddleware::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule) {
        // First: schedule:run executes due events sequentially, so anything listed above this
        // would delay the AFB mail (on 2026-10-01 it started at 11:19 instead of 11:00).
        $schedule->command('afb:send-daily')->dailyAt(AfbDispatchService::AFB_LATE_BOOKING_CUTOFF_HOUR.':00')->withoutOverlapping()->runInBackground();
        $schedule->command('crm:verify-insurance-integrity')->dailyAt('03:30')->withoutOverlapping();
        $schedule->command('crm:purge-insurance-history')->monthlyOn(1, '04:00')->withoutOverlapping();
        $schedule->command('emails:sync-graph')->everyTwoMinutes()->withoutOverlapping();
        $schedule->command('activities:release-overdue')->hourly();
        $schedule->command('activities:sync-statuses')->hourly();
        $schedule->command('patient-portal:email-change-requests')->hourly()->withoutOverlapping();
        $schedule->command('patient-portal:mandate-reminders')->dailyAt('09:00')->withoutOverlapping();
        // The index is what the duplicate counters and the persons list read, so it is rebuilt
        // hourly now that a rebuild is one pass instead of a detection per person.
        $schedule->command('duplicates:refresh-cache --index')->hourly()->withoutOverlapping()->runInBackground();
        $schedule->command('emails:cleanup-logs')->daily();
        $schedule->command('emails:cleanup-graph-inbox')->daily();
        $schedule->command('patient:send-notification-email')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('revops:check-lead-activity')->hourly()->withoutOverlapping();
        $schedule->command('forms:sync-anamnesis-status')->hourly()->withoutOverlapping();
        $schedule->command('forms:reconcile')->dailyAt('06:00')->withoutOverlapping();
        // Vangnet voor gemiste ophaalacties; de hele historie haal je eenmalig zonder --days op.
        $schedule->command('anamnesis:fetch-form-answers --days=7')->hourly()->withoutOverlapping();
        $schedule->command('email-templates:verify-codes')->hourly();
        $schedule->command('queue:monitor-failed-jobs')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('ai:refresh-summaries')->daily()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'insurance_policy_number',
            'insurance_reimbursement',
        ]);

        $exceptions->dontReport([
            NotFoundHttpException::class,
            EmailSendingBlockedException::class,
        ]);

        // Long-running workers (queue:work / schedule:work) lose their idle MySQL
        // connection when the server times it out or restarts. Laravel detects this,
        // stops the worker and supervisor restarts it with a fresh connection, so the
        // "MySQL server has gone away" PDOException is self-healing noise, not a bug.
        $exceptions->dontReportWhen(
            fn (Throwable $e) => app()->runningInConsole()
                && (new LostConnectionDetector)->causedByLostConnection($e)
        );

        // l5-repository's RequestCriteria throws a plain \Exception (not a
        // dedicated class) when a request's `searchFields` param names no
        // field accepted by the repository. That is a bad request, not a
        // server error, so render it as 422 instead of a 500 and keep it
        // out of error monitoring noise.
        $exceptions->dontReportWhen(
            fn (Throwable $e) => str_contains($e->getFile(), '/vendor/prettus/l5-repository/')
        );

        $exceptions->renderable(function (Exception $e, $request) {
            if (str_contains($e->getFile(), '/vendor/prettus/l5-repository/')) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], 422);
            }
        });

        $exceptions->reportable(function (Throwable $e) {
            if (app()->runningInConsole()) {
                return false;
            }

            try {
                // Request data and headers are redacted: no passwords, tokens or API keys in the log.
                $request = request();
                if ($e instanceof NotFoundHttpException) {
                    Log::warning('Exception not found', [
                        'exception'    => get_class($e),
                        'message'      => $e->getMessage(),
                        'file'         => $e->getFile(),
                        'line'         => $e->getLine(),
                        'trace'        => $e->getTraceAsString(),
                        'url'          => $request ? LogRedactor::url($request) : null,
                        'method'       => optional($request)->method(),
                    ]);
                } elseif ($e instanceof ClientException && $e->getResponse()?->getStatusCode() === 401) {
                    Log::warning('Exception reported - token expired (401)', [
                        'exception' => get_class($e),
                        'message'   => $e->getMessage(),
                        'url'       => $request ? LogRedactor::url($request) : null,
                    ]);
                } else {
                    Log::error('Exception reported', [
                        'exception'    => get_class($e),
                        'message'      => $e->getMessage(),
                        'file'         => $e->getFile(),
                        'line'         => $e->getLine(),
                        'trace'        => $e->getTraceAsString(),
                        'url'          => $request ? LogRedactor::url($request) : null,
                        'method'       => optional($request)->method(),
                        'ip'           => optional($request)->ip(),
                        'user_id'      => optional(optional(auth()->guard('user'))->user())->id,
                        // Also the keys that are only sensitive on this route (api-http-log.redact_input_keys_by_route).
                        'request_data' => $request ? LogRedactor::input(
                            $request->all(),
                            config('api-http-log.redact_input_keys_by_route', [])[$request->route()?->getName() ?? ''] ?? [],
                        ) : null,
                        'headers'      => $request ? LogRedactor::headers($request->headers->all()) : null,
                        'session_id'   => rescue(fn () => session()->getId()),
                    ]);
                }
            } catch (Exception $logException) {
                Log::error('Could not log reported exception', ['exception' => $logException->getMessage()]);
            }

            return false;
        });
    })
    ->create();

return $app;
