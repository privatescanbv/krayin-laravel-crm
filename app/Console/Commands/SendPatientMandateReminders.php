<?php

namespace App\Console\Commands;

use App\Services\PatientPortal\PatientMandateService;
use Illuminate\Console\Command;

/**
 * Daily: reminds patients of their active mandates, once per `patient_portal.mandates.reminder_interval_months` after
 * acceptance (ticket PatientPortaal 23). Running it again the same or the next day sends nothing twice.
 */
class SendPatientMandateReminders extends Command
{
    protected $signature = 'patient-portal:mandate-reminders';

    protected $description = 'Patiënten herinneren aan hun actieve machtigingen (eens per ingestelde termijn)';

    public function handle(PatientMandateService $mandates): int
    {
        $this->info('Herinneringen: '.$mandates->sendDueReminders());

        return self::SUCCESS;
    }
}
