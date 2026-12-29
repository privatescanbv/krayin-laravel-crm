<?php

namespace App\Console\Commands;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\AnamnesisGvlForm;
use App\Services\Anamnesis\FormStatusReceiver;
use App\Services\Anamnesis\GvlFormService;
use App\Services\FormService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vangnet voor de forms-webhook (PUT /api/webhooks/event → EventWebhookController):
 * als die push door technische redenen niet aankomt, loopt de anamnese-status in de
 * CRM achter op de forms-app. Deze command pullt de status elk uur op uit
 * GET /api/forms/{id}/status en draait exact dezelfde business-logica als de webhook
 * via dezelfde ingang (FormStatusReceiver).
 *
 * Daarnaast trekt hij formulieren die in de CRM zijn ingetrokken ook in de Forms-app in, zodat de patient ze niet
 * meer ziet. Nodig voor formulieren die werden ingetrokken voordat de CRM dat zelf doorgaf (vanaf 17-12-2026).
 */
class SyncAnamnesisFormStatus extends Command
{
    private const CHUNK_SIZE = 50;

    protected $signature = 'forms:sync-anamnesis-status';

    protected $description = 'Haal de anamnese/GVL-formulierstatus op uit de forms-app en werk hem bij (vangnet voor de webhook)';

    public function handle(FormService $formService, FormStatusReceiver $receiver, GvlFormService $gvlForms): int
    {
        if (! $formService->isConfigured()) {
            // Without this guard, every pending form in the chunk below hits getApiToken()
            // and logs its own error, turning one missing env var into dozens of Bugsink events.
            Log::error('forms:sync-anamnesis-status: FORMS_API_TOKEN not configured, skipping run');
            $this->error('FORMS_API_TOKEN is not configured, skipping run.');

            return self::FAILURE;
        }

        $checked = 0;
        $changed = 0;
        $completed = 0;
        $errors = 0;

        AnamnesisGvlForm::query()
            ->whereNotNull('gvl_form_id')
            ->whereNull('withdrawn_at')
            ->where(function ($query) {
                $query->whereNull('gvl_form_status')
                    ->orWhere('gvl_form_status', '!=', FormStatus::Completed->value);
            })
            ->with('anamnesis.person')
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($forms) use ($formService, $receiver, &$checked, &$changed, &$completed, &$errors) {
                foreach ($forms as $form) {
                    $checked++;

                    try {
                        $status = $formService->getFormStatusAsString((int) $form->gvl_form_id);
                    } catch (Throwable $e) {
                        $errors++;
                        Log::warning('forms:sync-anamnesis-status: kon status niet ophalen', [
                            'anamnesis_gvl_form_id' => $form->id,
                            'gvl_form_id'           => $form->gvl_form_id,
                            'error'                 => $e->getMessage(),
                        ]);

                        continue;
                    }

                    if ($status === $form->gvl_form_status) {
                        continue;
                    }

                    $changed++;
                    $formType = $form->gvl_form_type ?? FormType::PrivateScan;

                    // Zelfde ingang als de webhook en de Forms-callback: de listeners doen het werk.
                    $receiver->receive((string) $form->gvl_form_id, $status, $formType, $form->anamnesis?->person);

                    if ($status === FormStatus::Completed) {
                        $completed++;
                    }
                }
            });

        $withdrawn = $this->withdrawInPortal($gvlForms);

        $this->info("Anamnese form-status sync klaar: {$checked} gecontroleerd, {$changed} bijgewerkt, {$completed} afgerond, {$withdrawn} ingetrokken in het portaal, {$errors} fout(en).");

        return self::SUCCESS;
    }

    /**
     * Nogmaals intrekken verandert in de Forms-app niets.
     *
     * ponytail: stuurt elk uur alle ingetrokken formulieren opnieuw; intrekken is zeldzaam. Groeit dat, sla dan op
     * wanneer de Forms-app het intrekken bevestigde en sla die over.
     */
    private function withdrawInPortal(GvlFormService $gvlForms): int
    {
        $withdrawn = 0;

        AnamnesisGvlForm::query()
            ->whereNotNull('withdrawn_at')
            ->whereNotNull('gvl_form_id')
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($forms) use ($gvlForms, &$withdrawn) {
                foreach ($forms as $form) {
                    try {
                        $withdrawn += (int) $gvlForms->withdrawInPortal($form);
                    } catch (Throwable $e) {
                        Log::warning('forms:sync-anamnesis-status: intrekken in de Forms-app mislukt', [
                            'anamnesis_gvl_form_id' => $form->id,
                            'gvl_form_id'           => $form->gvl_form_id,
                            'error'                 => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $withdrawn;
    }
}
