<?php

namespace App\Console\Commands;

use App\Enums\FormStatus;
use App\Models\AnamnesisGvlForm;
use App\Services\Anamnesis\GvlFormService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

class GvlCleanupDuplicates extends Command
{
    protected $signature = 'gvl:cleanup-duplicates
                            {--execute : Verwijder echt; zonder deze optie wordt alleen getoond wat zou gebeuren}
                            {--skip=* : Formulier-id(s) die handmatig beoordeeld worden}';

    protected $description = 'Verwijder lege GVL-formulieren die dubbel staan (zelfde anamnese, of twee open per patient en type).';

    public function handle(GvlFormService $gvlForms): int
    {
        $forms = AnamnesisGvlForm::with('anamnesis')->orderBy('id')->get();

        $candidates = $this->newDuplicates($forms->groupBy(
            fn (AnamnesisGvlForm $form) => $form->anamnesis_id.'|'.$form->gvl_form_type->value
        ))->concat($this->newDuplicates(
            $forms->filter(fn (AnamnesisGvlForm $form) => $form->gvl_form_status !== FormStatus::Completed && $form->anamnesis?->person_id)
                ->groupBy(fn (AnamnesisGvlForm $form) => $form->anamnesis->person_id.'|'.$form->gvl_form_type->value)
        ))->unique('id')->sortBy('id');

        if ($candidates->isEmpty()) {
            $this->components->info('Geen lege dubbele formulieren gevonden.');

            return self::SUCCESS;
        }

        $skip = array_map('strval', $this->option('skip'));
        $rows = [];
        $failed = false;

        foreach ($candidates as $form) {
            $result = 'zou verwijderen';

            if (in_array((string) $form->gvl_form_id, $skip, true)) {
                $result = 'overgeslagen';
            } elseif ($this->option('execute')) {
                try {
                    $gvlForms->detach($form, 'opschonen dubbele formulieren');
                    $result = 'verwijderd';
                } catch (Throwable $exception) {
                    $result = 'MISLUKT: '.$exception->getMessage();
                    $failed = true;
                }
            }

            $rows[] = [$form->gvl_form_id, $form->gvl_form_type->value, $form->anamnesis?->person_id, $form->created_at?->format('d-m-Y H:i'), $result];
        }

        $this->table(['Formulier', 'Type', 'Persoon', 'Aangemaakt', 'Resultaat'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Per groep met meer dan een formulier: de lege die weg kunnen. Zijn ze allemaal leeg, dan blijft de nieuwste.
     *
     * @param  Collection<string, Collection<int, AnamnesisGvlForm>>  $groups
     * @return Collection<int, AnamnesisGvlForm>
     */
    private function newDuplicates(Collection $groups): Collection
    {
        return $groups
            ->filter(fn (Collection $forms) => $forms->count() > 1)
            ->flatMap(function (Collection $forms) {
                [$new, $used] = $forms->partition(
                    fn (AnamnesisGvlForm $form) => $form->gvl_form_status === null || $form->gvl_form_status === FormStatus::New
                );

                return $used->isNotEmpty() ? $new : $new->sortByDesc('id')->skip(1);
            })
            ->values();
    }
}
