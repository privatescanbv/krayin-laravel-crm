<?php

namespace App\Console\Commands;

use App\Services\PatientPortal\SyntheticPatientPortalDataset;
use Illuminate\Console\Command;

/**
 * Fictitious dataset for the API acceptance of the patient portal (ticket #792); see {@see SyntheticPatientPortalDataset}.
 * Refuses in production; repeating it changes nothing.
 */
class CreateSyntheticPatientPortalData extends Command
{
    protected $signature = 'patient-portal:synthetic-dataset
                            {--patient-a-keycloak= : Keycloak-subject van testaccount A (anders een plaatshouder)}
                            {--patient-b-keycloak= : Keycloak-subject van testaccount B (anders een plaatshouder)}';

    protected $description = 'Maakt fictieve testdata voor de API-acceptatie van het patiëntenportaal (2 patiënten, 2 sales, machtiging, share); niet in productie';

    public function handle(SyntheticPatientPortalDataset $dataset): int
    {
        if (app()->isProduction()) {
            $this->error('Geweigerd: synthetische testdata hoort niet in productie.');

            return self::FAILURE;
        }

        $set = $dataset->build([
            'a' => $this->option('patient-a-keycloak') ?: null,
            'b' => $this->option('patient-b-keycloak') ?: null,
        ]);

        $this->table(['Onderdeel', 'Id', 'Toelichting'], [
            ['Patiënt A', $set['patient_a']->id, 'keycloak_user_id '.$set['patient_a']->keycloak_user_id],
            ['Patiënt B', $set['patient_b']->id, 'keycloak_user_id '.$set['patient_b']->keycloak_user_id],
            ['Sale A (Privatescan)', $set['sale_a']->id, 'van patiënt A'],
            ['Sale B (Herniapoli)', $set['sale_b']->id, 'van patiënt B'],
            ['Afspraak', 'order-'.$set['appointment']->id, 'op sale A'],
            ['Verslag', $set['report']->id, 'gepubliceerd aan patiënt A'],
            ['Machtiging', $set['mandate']->id, 'A geeft B dossier + documenten op sale A'],
            ['Share', $set['share']->id, 'verslag van A, tot '.$set['share']->valid_until?->toDateString()],
        ]);

        if ($set['share_token'] !== null) {
            $this->line('Link-token van de share (alleen nu zichtbaar, fictieve data): '.$set['share_token']);
        } else {
            $this->line('De share bestond al; het link-token wordt alleen bij aanmaken getoond.');
        }

        return self::SUCCESS;
    }
}
