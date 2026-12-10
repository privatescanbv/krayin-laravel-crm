<?php

namespace App\Services\Anamnesis;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Support\GvlFormLink;
use App\Support\LeadReference;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Webkul\Contact\Models\Person;

/**
 * Patient-level history for the person Anamnese tab: every anamnesis and every
 * portal-visible form, chronological — not the lead/sales/order dossier overview.
 */
class PersonAnamnesisHistoryBuilder
{
    /**
     * @return array{
     *     forms: list<array<string, mixed>>,
     *     open_forms: list<array<string, mixed>>,
     *     anamneses: list<array<string, mixed>>,
     *     counts: array{open: int, forms: int, anamneses: int}
     * }
     */
    public function forPerson(Person $person): array
    {
        $anamnesisModels = Anamnesis::query()
            ->where('person_id', $person->id)
            ->with(['gvlForms', 'lead', 'sales', 'order'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $hasPortal = ! empty($person->keycloak_user_id);
        $forms = $this->buildForms($anamnesisModels, $person, $hasPortal);
        $anamneses = $this->buildAnamneses($anamnesisModels);
        $openForms = array_values(array_filter(
            $forms,
            fn (array $form) => $form['status'] !== FormStatus::Completed->value
        ));

        return [
            'forms'      => $forms,
            'open_forms' => $openForms,
            'anamneses'  => $anamneses,
            'counts'     => [
                'open'       => count($openForms),
                'forms'      => count($forms),
                'anamneses'  => count($anamneses),
            ],
        ];
    }

    /**
     * @param  Collection<int, Anamnesis>  $anamneses
     * @return list<array<string, mixed>>
     */
    private function buildForms(Collection $anamneses, Person $person, bool $hasPortal): array
    {
        $portalTypes = FormType::patientPortalValues();

        $entries = $anamneses
            ->flatMap(function (Anamnesis $anamnesis) use ($person, $hasPortal, $portalTypes) {
                $dossier = $this->dossierFor($anamnesis);

                return $anamnesis->gvlForms
                    ->filter(function (AnamnesisGvlForm $form) use ($portalTypes) {
                        $type = $form->gvl_form_type ?? FormType::PrivateScan;

                        return in_array($type->value, $portalTypes, true);
                    })
                    ->map(fn (AnamnesisGvlForm $form) => $this->toFormEntry($form, $anamnesis, $dossier, $person, $hasPortal));
            })
            ->sortByDesc(fn (array $form) => $form['sort_at'])
            ->values();

        $seenTypes = [];

        return $entries
            ->map(function (array $form) use (&$seenTypes) {
                $type = $form['type_value'];
                $form['is_latest_of_type'] = ! isset($seenTypes[$type]);
                $seenTypes[$type] = true;

                return $form;
            })
            ->all();
    }

    /**
     * @param  Collection<int, Anamnesis>  $anamneses
     * @return list<array<string, mixed>>
     */
    private function buildAnamneses(Collection $anamneses): array
    {
        return $anamneses
            ->map(function (Anamnesis $anamnesis) {
                $dossier = $this->dossierFor($anamnesis);
                $isConfirmed = $anamnesis->isFilledIn() && $anamnesis->isConfirmedByGvl();
                $findings = $anamnesis->findings();
                $vitals = collect([
                    $anamnesis->height ? $anamnesis->height.' cm' : null,
                    $anamnesis->weight ? $anamnesis->weight.' kg' : null,
                ])->filter()->values()->all();

                return [
                    'id'           => $anamnesis->id,
                    'source_level' => $anamnesis->source_level,
                    'level_label'  => match ($anamnesis->source_level) {
                        'order' => 'Order',
                        'sales' => 'Sales',
                        default => 'Lead',
                    },
                    'dossier_label' => $dossier['label'],
                    'dossier_url'   => $dossier['url'],
                    'updated_at'    => $anamnesis->updated_at?->format('d-m-Y H:i'),
                    'updated_date'  => $anamnesis->updated_at?->format('d-m-Y'),
                    'vitals'        => $vitals,
                    'vitals_label'  => implode(' · ', $vitals),
                    'findings'      => $findings,
                    'finding_labels'=> array_column($findings, 'label'),
                    'comment'       => trim((string) $anamnesis->comment_clinic),
                    'is_filled_in'  => $anamnesis->isFilledIn(),
                    'is_confirmed'  => $isConfirmed,
                    'empty_label'   => match (true) {
                        ! $anamnesis->isFilledIn() => 'Anamnese niet ingevuld',
                        $isConfirmed               => 'Geen aandachtspunten',
                        default                    => 'Niet bevestigd',
                    },
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array{level: string, label: string, url: ?string}  $dossier
     * @return array<string, mixed>
     */
    private function toFormEntry(
        AnamnesisGvlForm $form,
        Anamnesis $anamnesis,
        array $dossier,
        Person $person,
        bool $hasPortal,
    ): array {
        $type = $form->gvl_form_type ?? FormType::PrivateScan;
        $status = $form->gvl_form_status;
        $statusValue = $status?->value ?? FormStatus::New->value;
        $sortAt = $this->formSortAt($form);

        return [
            'id'                => $form->id,
            'gvl_form_id'       => $form->gvl_form_id,
            'anamnesis_id'      => $anamnesis->id,
            'type_value'        => $type->value,
            'type_label'        => $type->label(),
            'status'            => $statusValue,
            'status_label'      => $this->statusLabel($statusValue),
            'status_color'      => $this->statusColor($statusValue),
            'is_completed'      => $status === FormStatus::Completed,
            'is_latest_of_type' => false,
            'completed_at'      => $form->completed_at?->format('d-m-Y H:i'),
            'completed_date'    => $form->completed_at?->format('d-m-Y'),
            'created_at'        => $form->created_at?->format('d-m-Y H:i'),
            'updated_at'        => $form->updated_at?->format('d-m-Y H:i'),
            'sort_date'         => $sortAt?->format('d-m-Y'),
            'sort_at'           => $sortAt?->timestamp ?? 0,
            'dossier_level'     => $dossier['level'],
            'dossier_label'     => $dossier['label'],
            'dossier_url'       => $dossier['url'],
            'open_url'          => GvlFormLink::adminOpenUrl($form->gvl_form_link, (int) $person->id, $hasPortal),
        ];
    }

    /**
     * @return array{level: string, label: string, url: ?string}
     */
    private function dossierFor(Anamnesis $anamnesis): array
    {
        return match ($anamnesis->source_level) {
            'order' => [
                'level' => 'order',
                'label' => 'Order: '.($anamnesis->order?->title ?: $anamnesis->order?->name ?: '#'.$anamnesis->order_id),
                'url'   => $anamnesis->order_id
                    ? route('admin.orders.view', $anamnesis->order_id).'#anamnese'
                    : null,
            ],
            'sales' => [
                'level' => 'sales',
                'label' => 'Sales: '.($anamnesis->sales?->name ?: '#'.$anamnesis->sales_id),
                'url'   => $anamnesis->sales_id
                    ? route('admin.sales-leads.view', $anamnesis->sales_id).'#anamnese'
                    : null,
            ],
            default => $this->leadDossier($anamnesis),
        };
    }

    /**
     * @return array{level: string, label: string, url: ?string}
     */
    private function leadDossier(Anamnesis $anamnesis): array
    {
        if (! $anamnesis->lead_id) {
            return [
                'level' => 'lead',
                'label' => 'Lead: onbekend',
                'url'   => null,
            ];
        }

        $presentation = LeadReference::presentation((int) $anamnesis->lead_id, '#anamnese');

        return [
            'level' => 'lead',
            'label' => 'Lead: '.$presentation['name'],
            'url'   => $presentation['url'],
        ];
    }

    private function formSortAt(AnamnesisGvlForm $form): ?CarbonInterface
    {
        return $form->completed_at ?? $form->updated_at ?? $form->created_at;
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'new'       => 'Nieuw',
            'step1'     => 'Stap 1',
            'step2'     => 'Stap 2',
            'step3'     => 'Stap 3',
            'completed' => 'Voltooid',
            default     => 'Onbekend',
        };
    }

    private function statusColor(string $status): string
    {
        return match ($status) {
            'completed'               => 'text-green-700 dark:text-green-400',
            'new'                     => 'text-amber-700 dark:text-amber-400',
            'step1', 'step2', 'step3' => 'text-amber-700 dark:text-amber-400',
            default                   => 'text-gray-500 dark:text-gray-400',
        };
    }
}
