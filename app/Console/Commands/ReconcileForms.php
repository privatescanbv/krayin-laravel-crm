<?php

namespace App\Console\Commands;

use App\Enums\FormStatus;
use App\Models\AnamnesisGvlForm;
use App\Services\FormService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileForms extends Command
{
    protected $signature = 'forms:reconcile';

    protected $description = 'Vergelijk de GVL-koppelingen met de Forms-app en meld verschillen (wijzigt niets).';

    public function handle(FormService $formService): int
    {
        if (! $formService->isConfigured()) {
            $this->error('FORMS_API_TOKEN is not configured, skipping run.');

            return self::FAILURE;
        }

        // Eerst het CRM lezen: een koppeling die tijdens de run ontstaat geeft dan geen valse melding.
        $links = AnamnesisGvlForm::with('anamnesis')->get()->groupBy('gvl_form_id');
        $portal = collect($formService->listPatientForms())->keyBy('id');

        $findings = [
            'koppeling zonder formulier' => $links->keys()->reject(fn ($id) => $portal->has((int) $id))->values()->all(),
            'formulier zonder koppeling' => $portal->keys()->reject(fn ($id) => $links->has($id))->values()->all(),
            'andere persoon'             => $portal->filter(fn (array $form, int $id) => $links->has($id)
                && $links[$id]->every(fn (AnamnesisGvlForm $link) => (string) $link->anamnesis?->person_id !== (string) $form['user_crm_id']))
                ->keys()->all(),
            'status verschilt'           => $portal->filter(fn (array $form, int $id) => $links->has($id)
                && $links[$id]->contains(fn (AnamnesisGvlForm $link) => ($link->gvl_form_status ?? FormStatus::New) !== FormStatus::mapFrom($form['status'])))
                ->keys()->all(),
            'ingetrokken, patient ziet het nog' => $portal->filter(fn (array $form, int $id) => $links->has($id)
                && $links[$id]->every(fn (AnamnesisGvlForm $link) => $link->isWithdrawn())
                && ! ($form['withdrawn'] ?? false))
                ->keys()->all(),
            'twee open per patient'      => $portal->where('status', '!=', FormStatus::Completed->value)
                ->reject(fn (array $form) => $form['withdrawn'] ?? false)
                ->groupBy(fn (array $form) => $form['user_crm_id'].':'.$form['form_type'])
                ->filter(fn ($forms) => $forms->count() > 1)
                ->flatMap(fn ($forms) => $forms->pluck('id'))
                ->values()->all(),
        ];

        $findings = array_filter($findings);

        if ($findings === []) {
            $this->components->info('CRM en Forms-app komen overeen.');

            return self::SUCCESS;
        }

        foreach ($findings as $label => $ids) {
            $this->line(sprintf('%s (%d): %s', $label, count($ids), implode(', ', $ids)));
        }

        Log::error('forms:reconcile: CRM en Forms-app verschillen', ['form_ids' => $findings]);

        return self::SUCCESS;
    }
}
