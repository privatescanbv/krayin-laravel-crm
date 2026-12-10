<?php

namespace App\Services\Anamnesis;

use App\Enums\FormStatus;
use App\Models\Anamnesis;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Wanneer is een anamnese of ingevulde vragenlijst oud (config anamnesis.max_age_months).
 */
class AnamnesisAge
{
    public static function months(): int
    {
        return (int) config('anamnesis.max_age_months');
    }

    public static function isOutdated(?CarbonInterface $date): bool
    {
        return $date !== null && $date->lt(now()->subMonthsNoOverflow(self::months()));
    }

    /**
     * Wat er oud is van de anamnese en de actieve, voltooide vragenlijsten.
     *
     * @param  list<array{type_label: string, status: ?string, completed_at: ?string}>  $activeForms
     * @return list<string>
     */
    public static function outdatedItems(?Anamnesis $anamnesis, array $activeForms): array
    {
        $items = [];

        if (self::isOutdated($anamnesis?->updated_at)) {
            $items[] = 'anamnese (gewijzigd '.$anamnesis->updated_at->format('d-m-Y').')';
        }

        foreach ($activeForms as $form) {
            if ($form['status'] !== FormStatus::Completed->value || ! $form['completed_at']) {
                continue;
            }

            $completedAt = Carbon::createFromFormat('d-m-Y H:i', $form['completed_at']);

            if (self::isOutdated($completedAt)) {
                $items[] = $form['type_label'].' (ingevuld '.$completedAt->format('d-m-Y').')';
            }
        }

        return $items;
    }
}
