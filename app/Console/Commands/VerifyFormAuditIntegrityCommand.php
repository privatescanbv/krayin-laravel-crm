<?php

namespace App\Console\Commands;

use App\Services\Anamnesis\FormAuditChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Controleert de hashketens van de formulier-auditregels (#732): gewijzigde, ingevoegde, verwijderde of verplaatste
 * regels, een verwijderde laatste regel en een gewijzigd keteneindpunt. Dagelijks ingepland. Een afwijking geeft een
 * kritieke logregel en exitcode 1. De log bevat alleen regel-id's, ketens en per keten het laatste volgnummer en de
 * laatste hash (nooit inhoud): zo staat het eindpunt ook buiten de database.
 */
class VerifyFormAuditIntegrityCommand extends Command
{
    protected $signature = 'crm:verify-form-audit-integrity';

    protected $description = 'Controleer de integriteit van de formulier-auditregels (hashketen).';

    public function handle(FormAuditChain $chain): int
    {
        $result = $chain->verify();
        $broken = count($result['records']) + count($result['chains']);

        $this->table(['Controle', 'Afwijkingen'], [
            ['Regels niet passend in de keten', count($result['records'])],
            ['Ketens met ontbrekend of afwijkend eindpunt', count($result['chains'])],
        ]);

        foreach ($result['records'] as $id) {
            $this->error(" - regel {$id}");
        }

        foreach ($result['chains'] as $name) {
            $this->error(" - keten {$name}");
        }

        Log::log($broken === 0 ? 'info' : 'critical', 'crm:verify-form-audit-integrity uitgevoerd', [
            'actor'  => 'console:crm:verify-form-audit-integrity',
            'broken' => ['records' => count($result['records']), 'chains' => count($result['chains'])],
            'ids'    => $result,
            'heads'  => $chain->heads(),
        ]);

        return $broken === 0 ? self::SUCCESS : self::FAILURE;
    }
}
