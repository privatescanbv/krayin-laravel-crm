<?php

namespace App\Services\Anamnesis;

use App\Models\AnamnesisGvlForm;
use Illuminate\Support\Collection;

class GvlFormSharedOnPersonService
{
    public function __construct(
        private readonly GvlFormService $gvlForms,
    ) {}

    /**
     * Other dossiers where the same portal form (gvl_form_id) is linked for this person.
     *
     * @return list<array{label: string, url: ?string}>
     */
    public function otherPlacementsFor(int $personId, ?string $gvlFormId, string $excludeAnamnesisId): array
    {
        if ($personId === 0 || $gvlFormId === null || $gvlFormId === '') {
            return [];
        }

        return AnamnesisGvlForm::query()
            ->where('gvl_form_id', $gvlFormId)
            ->where('anamnesis_id', '!=', $excludeAnamnesisId)
            ->whereHas('anamnesis', fn ($query) => $query->where('person_id', $personId))
            ->with(['anamnesis.order', 'anamnesis.sales', 'anamnesis.lead'])
            ->get()
            ->map(fn (AnamnesisGvlForm $form) => [
                'label' => $this->gvlForms->entityLabel($form->anamnesis),
                'url'   => $this->gvlForms->entityUrl($form->anamnesis),
            ])
            ->unique('label')
            ->values()
            ->all();
    }

    /**
     * Portal forms of this person that are linked on more than one anamnesis record.
     *
     * @return list<array{
     *     gvl_form_id: string,
     *     type_label: string,
     *     placements: list<array{label: string, url: ?string}>
     * }>
     */
    public function crossDossierLinksForPerson(int $personId): array
    {
        if ($personId === 0) {
            return [];
        }

        return AnamnesisGvlForm::query()
            ->whereHas('anamnesis', fn ($query) => $query->where('person_id', $personId))
            ->whereNotNull('gvl_form_id')
            ->where('gvl_form_id', '!=', '')
            ->with(['anamnesis.order', 'anamnesis.sales', 'anamnesis.lead'])
            ->get()
            ->groupBy('gvl_form_id')
            ->filter(fn (Collection $group) => $group->pluck('anamnesis_id')->unique()->count() > 1)
            ->map(function (Collection $group) {
                /** @var AnamnesisGvlForm $first */
                $first = $group->first();

                return [
                    'gvl_form_id' => (string) $first->gvl_form_id,
                    'type_label'  => $first->gvl_form_type?->label() ?? 'Formulier',
                    'placements'  => $group
                        ->map(fn (AnamnesisGvlForm $form) => [
                            'label' => $this->gvlForms->entityLabel($form->anamnesis),
                            'url'   => $this->gvlForms->entityUrl($form->anamnesis),
                        ])
                        ->unique('label')
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $formEntries
     * @return list<array<string, mixed>>
     */
    public function enrichFormEntries(int $personId, array $formEntries): array
    {
        if ($personId === 0 || $formEntries === []) {
            return $formEntries;
        }

        return array_map(function (array $form) use ($personId) {
            $gvlFormId = isset($form['gvl_form_id']) ? (string) $form['gvl_form_id'] : '';
            $anamnesisId = (string) ($form['anamnesis_id'] ?? '');
            $form['shared_with'] = $this->otherPlacementsFor($personId, $gvlFormId !== '' ? $gvlFormId : null, $anamnesisId);

            return $form;
        }, $formEntries);
    }
}
