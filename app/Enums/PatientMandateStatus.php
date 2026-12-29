<?php

namespace App\Enums;

/**
 * Status of a mandate of the patient portal (ticket PatientPortaal 23). Derived from the timestamps of the mandate,
 * never stored, so an expired mandate stops at once without a scheduled job.
 */
enum PatientMandateStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Revoked = 'revoked';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending   => 'In afwachting',
            self::Active    => 'Actief',
            self::Declined  => 'Afgewezen',
            self::Cancelled => 'Geannuleerd',
            self::Revoked   => 'Ingetrokken',
            self::Expired   => 'Verlopen',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Active;
    }
}
