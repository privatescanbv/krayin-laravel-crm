<?php

namespace App\Enums;

/**
 * Status of a share of the patient portal (ticket PatientPortaal 26). Derived from the timestamps, never stored, so a
 * share stops at its end without a scheduled job.
 */
enum PatientShareStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Active  => 'Actief',
            self::Revoked => 'Ingetrokken',
            self::Expired => 'Verlopen',
        };
    }
}
