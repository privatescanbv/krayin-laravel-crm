<?php

namespace App\Enums;

use App\Models\PatientEmailChangeRequest;

/**
 * Status of a request to change the login address of the patient portal (ticket PatientPortaal 30).
 *
 * A pending request past its expires_at counts as expired before it is stored as such
 * ({@see PatientEmailChangeRequest::status()}).
 */
enum PatientEmailChangeStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    /** A newer request replaced this one before it was confirmed. */
    case Superseded = 'superseded';
    /** Keycloak has the new address, saving in the CRM and putting Keycloak back both failed: retry with verify or the command. */
    case SyncFailed = 'sync_failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending    => 'Wacht op bevestiging',
            self::Completed  => 'Gewijzigd',
            self::Cancelled  => 'Ingetrokken',
            self::Expired    => 'Verlopen',
            self::Superseded => 'Vervangen door een nieuw verzoek',
            self::SyncFailed => 'Bezig met verwerken',
        };
    }
}
