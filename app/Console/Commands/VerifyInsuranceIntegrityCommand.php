<?php

namespace App\Console\Commands;

use App\Models\InsuranceAuditLog;
use App\Models\InsuranceHistory;
use App\Services\Insurance\InsuranceAuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Checks the hash chains of the insurance history and audit log: changed, inserted, removed or reordered
 * rows (including values of the history) and removed last rows. Scheduled daily; the result is logged
 * (counts and row ids only, never values) and recorded in the audit log.
 */
class VerifyInsuranceIntegrityCommand extends Command
{
    protected $signature = 'crm:verify-insurance-integrity';

    protected $description = 'Controleer de integriteit van de verzekeringshistorie en het auditlog (hashketen).';

    public function handle(InsuranceAuditLogger $auditLogger): int
    {
        $result = [
            'history_rows'    => InsuranceHistory::brokenRecordIds(),
            'history_chains'  => InsuranceHistory::brokenChains(),
            'audit_rows'      => InsuranceAuditLog::brokenRecordIds(),
            'audit_chains'    => InsuranceAuditLog::brokenChains(),
        ];

        $broken = array_sum(array_map('count', $result));

        $this->table(['Controle', 'Afwijkingen'], [
            ['Historie: rijen niet passend in de keten', count($result['history_rows'])],
            ['Historie: ketens met ontbrekende laatste rij', count($result['history_chains'])],
            ['Auditlog: rijen niet passend in de keten', count($result['audit_rows'])],
            ['Auditlog: ontbrekende laatste rij', count($result['audit_chains'])],
        ]);

        foreach ($result as $label => $items) {
            foreach ($items as $item) {
                $this->error(" - {$label}: {$item}");
            }
        }

        Log::log($broken === 0 ? 'info' : 'critical', 'crm:verify-insurance-integrity uitgevoerd', [
            'actor'  => 'console:crm:verify-insurance-integrity',
            'broken' => array_map('count', $result),
            'ids'    => $result,
        ]);

        // After the check, so the record itself does not influence it.
        $auditLogger->record('integrity_checked', InsuranceAuditLogger::SUBJECT_AUDIT_LOG, null, [], ['broken' => array_map('count', $result)]);

        return $broken === 0 ? self::SUCCESS : self::FAILURE;
    }
}
