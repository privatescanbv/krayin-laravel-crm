<?php

namespace App\Console\Commands;

use App\Services\Anamnesis\FormAuditChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Bewaartermijn van de afgeschermde formulier-auditregels (#732), per categorie (= hashketen) uit config
 * `anamnesis.audit_retention_years`: deadline per formulier, instelling per formuliertype en inzage. Controleert
 * eerst alle ketens en verwijdert niets als er één niet klopt. Verwijdert per keten alleen een aaneengesloten begin
 * van verlopen regels en houdt een checkpoint bij, zodat `crm:verify-form-audit-integrity` blijft kloppen. Het enige
 * pad dat deze regels verwijdert. Alleen aantallen gaan naar de log.
 */
class PurgeFormAuditCommand extends Command
{
    protected $signature = 'crm:purge-form-audit';

    protected $description = 'Verwijder formulier-auditregels (uiterste invuldatum, instelling, inzage) na de bewaartermijn (config anamnesis.audit_retention_years).';

    public function handle(FormAuditChain $chain): int
    {
        $check = $chain->verify();

        if ($check['records'] !== [] || $check['chains'] !== []) {
            $this->error('De integriteitscontrole faalt: niets verwijderd. Draai crm:verify-form-audit-integrity.');
            Log::critical('crm:purge-form-audit gestopt: integriteitscontrole faalt', ['actor' => 'console:crm:purge-form-audit', 'ids' => $check]);

            return self::FAILURE;
        }

        $purged = [];

        foreach (FormAuditChain::CHAINS as $audit) {
            $years = max(1, (int) config("anamnesis.audit_retention_years.{$audit}"));

            $purged[$audit] = $chain->purgeExpired($audit, now()->subYears($years));
        }

        $this->info('Verwijderd: '.collect($purged)->map(fn (int $count, string $audit) => "{$count} {$audit}")->implode(', ').' auditregels.');
        Log::info('crm:purge-form-audit uitgevoerd', ['actor' => 'console:crm:purge-form-audit', 'purged' => $purged]);

        return self::SUCCESS;
    }
}
