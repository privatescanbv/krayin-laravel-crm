<?php

namespace App\Console\Commands;

use App\Models\Anamnesis;
use App\Models\GvlFormAnswer;
use App\Services\Anamnesis\AnamnesisComparison;
use App\Support\Anamnesis\FormAnswerMap;
use Illuminate\Console\Command;

class AnamnesisCompareReport extends Command
{
    protected $signature = 'anamnesis:compare-report';

    protected $description = 'Tel per onderwerp hoe vaak anamnese en formulieren overeenkomen (alleen aantallen, wijzigt niets).';

    public function handle(AnamnesisComparison $comparison): int
    {
        $totals = [];
        $compared = 0;

        Anamnesis::query()
            ->whereHas('gvlForms', fn ($query) => $query->whereIn('gvl_form_id', GvlFormAnswer::query()->select('gvl_form_id')))
            ->with('gvlForms')
            ->chunkById(500, function ($anamneses) use ($comparison, &$totals, &$compared) {
                $answers = GvlFormAnswer::whereIn('gvl_form_id', $anamneses->flatMap->gvlForms->pluck('gvl_form_id')->filter()->all())
                    ->get()
                    ->keyBy('gvl_form_id');

                foreach ($anamneses as $anamnesis) {
                    // Per type het laatst gekoppelde formulier met antwoorden.
                    $byType = $anamnesis->gvlForms->sortBy('id')
                        ->map(fn ($form) => $answers->get($form->gvl_form_id))
                        ->filter()
                        ->mapWithKeys(fn (GvlFormAnswer $answer) => [$answer->form_type->value => $answer->answers])
                        ->all();

                    $compared++;

                    foreach ($comparison->compare($anamnesis, $byType) as $row) {
                        $hasPatientProof = collect($row['forms'])->contains('counts', true);
                        $outcome = match (true) {
                            $row['differs']  => 'differs',
                            $hasPatientProof => 'equal',
                            default          => 'none',
                        };
                        $totals[$row['field']][$outcome] = ($totals[$row['field']][$outcome] ?? 0) + 1;
                    }
                }
            });

        $this->line("Vergeleken anamneses: {$compared}");
        $this->table(
            ['Onderwerp', 'Gelijk', 'Verschil', 'Geen bron', '% verschil'],
            collect($totals)->map(function (array $count, string $field) {
                $equal = $count['equal'] ?? 0;
                $differs = $count['differs'] ?? 0;

                return [
                    FormAnswerMap::LABELS[$field],
                    $equal,
                    $differs,
                    $count['none'] ?? 0,
                    $equal + $differs === 0 ? '-' : round($differs / ($equal + $differs) * 100),
                ];
            })->sortByDesc(2)->values()->all(),
        );

        return self::SUCCESS;
    }
}
