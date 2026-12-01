<?php

namespace App\Services\Anamnesis;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\GvlFormAnswer;
use App\Support\Anamnesis\FormAnswerMap;

/**
 * Zet de anamnese van de medewerker naast de antwoorden van de patient.
 */
class AnamnesisComparison
{
    /**
     * Vergelijking voor een persoonsblok: de actuele, voltooide GVL en narcose uit het formulierenoverzicht.
     *
     * @param  list<array{id: int, type_value: string, type_label: string, status: ?string, completed_at: ?string}>  $activeForms
     * @return array{columns: array<string, array{label: string, date: string}>, rows: list<array<string, mixed>>, awaiting: bool}
     */
    public function forForms(?Anamnesis $anamnesis, array $activeForms): array
    {
        $completed = collect($activeForms)->filter(
            fn (array $form) => $form['status'] === FormStatus::Completed->value
                && in_array($form['type_value'], FormType::gvlValues(), true)
        );

        if ($anamnesis === null || $completed->isEmpty()) {
            return ['columns' => [], 'rows' => [], 'awaiting' => false];
        }

        $formIds = AnamnesisGvlForm::whereIn('id', $completed->pluck('id'))->pluck('gvl_form_id', 'id');
        $answers = GvlFormAnswer::whereIn('gvl_form_id', $formIds->filter()->values())->get()->keyBy('gvl_form_id');
        $columns = [];
        $answersByType = [];

        foreach ($completed as $form) {
            $answer = $answers->get($formIds->get($form['id']));

            if ($answer === null) {
                continue;
            }

            $columns[$form['type_value']] = [
                'label' => $form['type_label'],
                'date'  => substr((string) $form['completed_at'], 0, 10),
            ];
            $answersByType[$form['type_value']] = $answer->answers;
        }

        return [
            'columns'  => $columns,
            'rows'     => $columns === [] ? [] : $this->compare($anamnesis, $answersByType),
            'awaiting' => count($columns) < $completed->count(),
        ];
    }

    /**
     * Een verschil is: er is tegelijk bewijs voor ja en voor nee. Alle bronnen tellen mee,
     * dus ook GVL en narcose onderling.
     *
     * @param  array<string, array<string, string>>  $answersByType  formuliertype => antwoordsleutel => waarde
     * @return list<array{
     *     field: string,
     *     label: string,
     *     employee: bool|int|null,
     *     employee_note: string,
     *     forms: array<string, array{value: bool|int|null, counts: bool, note: string}>,
     *     differs: bool,
     *     notable: bool
     * }>
     */
    public function compare(Anamnesis $anamnesis, array $answersByType): array
    {
        $rows = [];

        foreach (FormAnswerMap::questions() as $field => $questionsByType) {
            $rows[] = $this->yesNoRow($anamnesis, $field, $questionsByType, $answersByType);
        }

        foreach (FormAnswerMap::NUMBERS as $field => $key) {
            $rows[] = $this->numberRow($anamnesis, $field, $key, $answersByType);
        }

        return $rows;
    }

    private function yesNoRow(Anamnesis $anamnesis, string $field, array $questionsByType, array $answersByType): array
    {
        $employee = $anamnesis->{$field};
        $evidence = $employee === null ? [] : [(bool) $employee];
        $forms = [];

        foreach ($answersByType as $type => $answers) {
            $values = [];
            $counted = [];
            $notes = [];

            foreach ($questionsByType[$type] ?? [] as $key => [$kind, $noteKey]) {
                $value = match ($answers[$key] ?? null) {
                    'ja'    => true,
                    'nee'   => false,
                    default => null,
                };

                if ($value === null) {
                    continue;
                }

                $values[] = $value;

                if ($kind === FormAnswerMap::SAME || $kind === ($value ? FormAnswerMap::NARROW : FormAnswerMap::BROAD)) {
                    $evidence[] = $value;
                    $counted[] = $value;
                }

                // Een toelichting hoort bij het antwoord dat aandacht vraagt.
                if ($noteKey !== null && $value === ($field !== 'back_problems')) {
                    $notes[] = $this->readableNote($answers[$noteKey] ?? '');
                }
            }

            // Een enkele ja bepaalt de kolom.
            $shown = $values === [] ? null : in_array(true, $values, true);

            $forms[$type] = [
                'value'  => $shown,
                'counts' => in_array($shown, $counted, true),
                'note'   => implode('; ', array_unique(array_filter($notes))),
            ];
        }

        $notableValue = $field !== 'back_problems';
        $shownValues = [$employee === null ? null : (bool) $employee, ...array_column($forms, 'value')];

        return [
            'field'         => $field,
            'label'         => FormAnswerMap::LABELS[$field],
            'employee'      => $employee === null ? null : (bool) $employee,
            'employee_note' => trim((string) $anamnesis->{$field.'_notes'}),
            'forms'         => $forms,
            'differs'       => in_array(true, $evidence, true) && in_array(false, $evidence, true),
            'notable'       => $field !== 'active' && in_array($notableValue, $shownValues, true),
        ];
    }

    private function numberRow(Anamnesis $anamnesis, string $field, string $key, array $answersByType): array
    {
        $employee = $anamnesis->{$field} ?: null;
        $forms = [];

        foreach ($answersByType as $type => $answers) {
            $number = $this->number($field, $answers[$key] ?? null);
            $forms[$type] = ['value' => $number, 'counts' => $number !== null, 'note' => ''];
        }

        $distinct = array_unique(array_filter([$employee, ...array_column($forms, 'value')]));

        return [
            'field'         => $field,
            'label'         => FormAnswerMap::LABELS[$field],
            'employee'      => $employee,
            'employee_note' => '',
            'forms'         => $forms,
            'differs'       => count($distinct) > 1,
            'notable'       => false,
        ];
    }

    private function number(string $field, ?string $raw): ?int
    {
        $number = (float) str_replace(',', '.', (string) $raw);

        // Lengte wordt soms in meters ingevuld.
        if ($field === 'height' && $number > 0 && $number < 3) {
            $number *= 100;
        }

        return $number > 0 ? (int) round($number) : null;
    }

    /**
     * Toelichtingen zijn vrije tekst of een JSON-tabel (medicatie, metaal).
     */
    private function readableNote(string $raw): string
    {
        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return trim($raw);
        }

        $parts = [];

        foreach ($decoded as $name => $row) {
            if (! is_array($row)) {
                $parts[] = trim((string) $row) === '' ? '' : ucfirst((string) $name).': '.trim((string) $row);

                continue;
            }

            if (($row['aanwezig'] ?? 'ja') !== 'ja') {
                continue;
            }

            $details = implode(', ', array_filter(array_map(
                fn (mixed $value) => trim((string) $value),
                array_diff_key($row, ['aanwezig' => null]),
            )));

            if (is_int($name)) {
                $parts[] = $details;
            } elseif ($details !== '' || isset($row['aanwezig'])) {
                $label = ucfirst(str_replace('_', ' ', $name));
                $parts[] = $details === '' ? $label : $label.' ('.$details.')';
            }
        }

        return implode('; ', array_filter($parts));
    }
}
