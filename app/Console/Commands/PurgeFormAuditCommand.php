<?php

namespace App\Console\Commands;

use App\Enums\ActivityType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;

/**
 * Bewaartermijn van de afgeschermde formulier-auditregels (#732): deadlinehistorie (`additional.audit =
 * form_deadline`) en inzage tijdens impersonation (`forms`), per categorie uit config
 * `anamnesis.audit_retention_years`. Dit commando is het enige pad dat ze verwijdert (query builder: het
 * Activity-model weigert systeemregels te verwijderen). Verwijdert nooit iets dat nog binnen de termijn valt.
 * Alleen aantallen gaan naar de log.
 */
class PurgeFormAuditCommand extends Command
{
    protected $signature = 'crm:purge-form-audit';

    protected $description = 'Verwijder formulier-auditregels (uiterste invuldatum, inzage) na de bewaartermijn (config anamnesis.audit_retention_years).';

    public function handle(): int
    {
        $purged = [];

        foreach ([Activity::AUDIT_FORM_DEADLINE, Activity::AUDIT_FORMS] as $audit) {
            $years = max(1, (int) config("anamnesis.audit_retention_years.{$audit}"));

            $purged[$audit] = DB::table('activities')
                ->where('type', ActivityType::SYSTEM->value)
                ->where('additional->audit', $audit)
                ->where('created_at', '<', now()->subYears($years))
                ->delete();
        }

        $this->info('Verwijderd: '.collect($purged)->map(fn (int $count, string $audit) => "{$count} {$audit}")->implode(', ').' auditregels.');
        Log::info('crm:purge-form-audit uitgevoerd', ['actor' => 'console:crm:purge-form-audit', 'purged' => $purged]);

        return self::SUCCESS;
    }
}
