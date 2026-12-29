<?php

namespace App\Providers;

use App\Http\Middleware\ResolvePatientPerson;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $apiKey = (string) $request->header('X-API-KEY');

            if ($apiKey !== '' && collect(config('api.keys', []))->contains(fn ($validApiKey) => hash_equals((string) $validApiKey, $apiKey))) {
                return Limit::perMinute(1000)->by('api-key:'.hash('sha256', $apiKey));
            }

            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Per address: the portals call from their own server IP, so per IP would be one shared limit.
        foreach (['patient-forgot-password', 'clinic-forgot-password'] as $name) {
            RateLimiter::for($name, fn (Request $request) => [
                Limit::perMinute(5)->by('email:'.hash('sha256', mb_strtolower((string) json_encode($request->input('email'))))),
                Limit::perMinute(60)->by('total'),
            ]);
        }

        // Per patient: the portals call from their own server IP, so per IP would be one shared limit (ticket PatientPortaal 05, K17).
        // Counted per resolved patient by patient.throttle, after authentication, on patient/{id}/* and patient/me/* together (ticket 04).
        RateLimiter::for('patient', fn (Request $request) => Limit::perMinute(120)->by('patient:'.ResolvePatientPerson::person($request)->id));

        RateLimiter::for('two-factor-code', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->input('email'));
        });
    }
}
