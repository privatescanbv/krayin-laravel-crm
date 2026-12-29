<?php

namespace App\Console\Commands;

use App\Services\PatientPortal\PatientEmailChangeService;
use Illuminate\Console\Command;

/**
 * Login address changes of the patient portal (ticket PatientPortaal 30): stores lapsed requests as expired (with a
 * logbook line) and finishes requests in sync_failed (Keycloak has the new address, the CRM not yet).
 */
class ProcessPatientEmailChangeRequests extends Command
{
    protected $signature = 'patient-portal:email-change-requests';

    protected $description = 'Verlopen wijzigingsverzoeken voor het loginadres afsluiten en mislukte synchronisaties opnieuw uitvoeren';

    public function handle(PatientEmailChangeService $emailChanges): int
    {
        $result = $emailChanges->processOpenRequests();

        $this->info("Verlopen: {$result['expired']}, afgerond: {$result['completed']}, mislukt: {$result['failed']}");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
