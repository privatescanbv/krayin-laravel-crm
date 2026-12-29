<?php

namespace App\Enums;

/**
 * Outcome of an event in the access history of the patient portal (ticket PatientPortaal 25). Stored as
 * `additional.outcome` on new mandate log records and delegate access audits.
 *
 * - success: granted, revoked, viewed, downloaded or changed;
 * - denied: a delegate call refused on the scopes or the act right of the mandate;
 * - sent, resent, cancelled, declined: what happened to an invitation;
 * - started, stopped: a staff session as the patient (impersonation).
 */
enum PatientAccessOutcome: string
{
    case Success = 'success';
    case Denied = 'denied';
    case Sent = 'sent';
    case Resent = 'resent';
    case Cancelled = 'cancelled';
    case Declined = 'declined';
    case Started = 'started';
    case Stopped = 'stopped';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
