<?php

namespace App\Console\Commands;

use App\Models\InsuranceAuditLog;
use App\Models\InsuranceHistory;
use App\Services\Insurance\InsuranceAuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Retention of the insurance history and audit log (config insurance.retention_years). Expired rows are removed
 * from the start of each hash chain and the chain keeps a checkpoint, so `crm:verify-insurance-integrity` still
 * passes for the remaining rows. Never removes anything that is not past its term. Counts only are logged.
 */
class PurgeInsuranceHistoryCommand extends Command
{
    protected $signature = 'crm:purge-insurance-history';

    protected $description = 'Verwijder verzekeringshistorie en auditlog na de bewaartermijn (config insurance.retention_years).';

    public function handle(InsuranceAuditLogger $auditLogger): int
    {
        // Never purge on top of a chain that is already broken: that would hide the evidence.
        if (InsuranceHistory::brokenRecordIds() !== [] || InsuranceHistory::brokenChains() !== []
            || InsuranceAuditLog::brokenRecordIds() !== [] || InsuranceAuditLog::brokenChains() !== []) {
            $this->error('De integriteitscontrole faalt: niets verwijderd. Draai crm:verify-insurance-integrity.');

            return self::FAILURE;
        }

        $years = config('insurance.retention_years');

        $history = InsuranceHistory::purgeExpired(fn (string $subjectType): CarbonInterface => now('UTC')->subYears(
            max(1, (int) ($subjectType === InsuranceAuditLogger::SUBJECT_ORDER ? $years['order_history'] : $years['person_history']))
        ));

        $audit = InsuranceAuditLog::purgeExpired(fn (): CarbonInterface => now('UTC')->subYears(max(1, (int) $years['audit_log'])));

        $this->info("Verwijderd: {$history} historieregels, {$audit} auditregels.");
        Log::info('crm:purge-insurance-history uitgevoerd', ['actor' => 'console:crm:purge-insurance-history', 'history' => $history, 'audit' => $audit]);

        // After the purge, so the record itself stays in the chain.
        $auditLogger->record('retention_purged', InsuranceAuditLogger::SUBJECT_AUDIT_LOG, null, [], ['history_rows' => $history, 'audit_rows' => $audit]);

        return self::SUCCESS;
    }
}
