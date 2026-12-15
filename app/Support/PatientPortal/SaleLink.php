<?php

namespace App\Support\PatientPortal;

use App\Models\SalesLead;

/**
 * The `sale` reference `{id, label}` in every patient API response. One place, so all endpoints show the same label.
 *
 * The label is never SalesLead::name: that is the patient name, on a shared sale also the partner's name.
 * TODO (ticket PatientPortaal 01): replace the department name with the patient-facing sale title once it is decided.
 */
final class SaleLink
{
    /**
     * @return array{id: string, label: string}|null
     */
    public static function of(?SalesLead $salesLead): ?array
    {
        if ($salesLead === null) {
            return null;
        }

        return [
            'id'    => (string) $salesLead->id,
            'label' => (string) ($salesLead->getDepartment()?->name ?? 'Traject'),
        ];
    }
}
