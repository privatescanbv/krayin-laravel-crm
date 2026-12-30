<?php

namespace App\Enums;

/**
 * Kind of event in the access history of the patient portal (ticket PatientPortaal 25). Stored as `additional.event`
 * on new mandate log records and delegate access audits; older records are recognised by their title.
 */
enum PatientAccessEvent: string
{
    case Invitation = 'invitation';
    case MandateGranted = 'mandate_granted';
    case MandateRevoked = 'mandate_revoked';
    /** The patient changed the rights of a mandate (now only the financial right, ticket PatientPortaal 23). */
    case MandateChanged = 'mandate_changed';
    case Viewed = 'viewed';
    case Downloaded = 'downloaded';
    case Changed = 'changed';
    case Impersonation = 'impersonation';
    /** Shares (ticket PatientPortaal 26): created and revoked by the patient. */
    case ShareGranted = 'share_granted';
    case ShareRevoked = 'share_revoked';
    /** A one-time code mailed to the recipient of a share (outcome sent). */
    case ShareCode = 'share_code';
    /** The recipient entered the code: success, or denied for a wrong, used or lapsed code. */
    case ShareOpened = 'share_opened';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
