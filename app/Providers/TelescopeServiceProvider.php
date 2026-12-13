<?php

namespace App\Providers;

use App\Models\InsuranceAuditLog;
use App\Models\InsuranceHistory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

class TelescopeServiceProvider extends ServiceProvider
{
    /**
     * Input and output fields that hold patient related insurance data.
     *
     * @var list<string>
     */
    public const INSURANCE_FIELDS = ['insurance_policy_number', 'insurance_reimbursement', 'health_insurer_id'];

    /**
     * Keeps patient related insurance data out of Telescope: entries about the insurance history and audit
     * tables, and queries that touch the insurance columns, are dropped; the insurance fields of model changes
     * are removed. Request input and JSON output are hidden through hideSensitiveRequestDetails().
     *
     * @return bool false when the entry must not be recorded
     */
    public static function screenInsuranceData(IncomingEntry $entry): bool
    {
        $content = $entry->content;

        if ($entry->type === EntryType::QUERY) {
            return ! preg_match('/insurance_(policy_number|reimbursement|histories|audit_logs|chain_heads)/', (string) ($content['sql'] ?? ''));
        }

        if ($entry->type === EntryType::MODEL) {
            if (in_array($content['model'] ?? null, [InsuranceHistory::class, InsuranceAuditLog::class], true)) {
                return false;
            }

            if (is_array($content['changes'] ?? null)) {
                $entry->content['changes'] = array_diff_key($content['changes'], array_flip(self::INSURANCE_FIELDS));
            }
        }

        return true;
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Check if Telescope is enabled in config
        if (! config('telescope.enabled', false)) {
            return;
        } elseif (! class_exists('Laravel\Telescope\Telescope')) {
            logger()->error('Telescope is enabled in config but the package is not installed.');

            return;
        }

        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        $isLocal = $this->app->environment('local');

        Telescope::filter(function (IncomingEntry $entry) use ($isLocal) {
            // Insurance data is never recorded, also not in local development.
            if (! self::screenInsuranceData($entry)) {
                return false;
            }

            return $isLocal ||
                   $entry->isReportableException() ||
                   $entry->isFailedRequest() ||
                   $entry->isFailedJob() ||
                   $entry->isScheduledTask() ||
                   $entry->hasMonitoredTag();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Only boot Telescope if it's enabled and in local environment
        if (! config('telescope.enabled', false)) {
            return;
        }

        if (! $this->app->environment('local')) {
            return;
        }

        $this->gate();
    }

    /**
     * Prevent sensitive request details from being logged by Telescope, in every environment.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        if (! class_exists('Laravel\Telescope\Telescope')) {
            return;
        }

        Telescope::hideRequestParameters(['_token', ...self::INSURANCE_FIELDS]);
        Telescope::hideResponseParameters(self::INSURANCE_FIELDS);

        if ($this->app->environment('local')) {
            return;
        }

        Telescope::hideRequestHeaders([
            'cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate(): void
    {
        if (! class_exists('Laravel\Telescope\Telescope')) {
            return;
        }

        Gate::define('viewTelescope', function ($user) {
            return in_array($user->email, [
                'mark.bulthuis@privatescan.nl',
            ]);
        });
    }
}
