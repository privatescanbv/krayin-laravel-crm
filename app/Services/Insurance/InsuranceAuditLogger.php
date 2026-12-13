<?php

namespace App\Services\Insurance;

use App\Models\InsuranceAuditLog;

/**
 * Writes the insurance audit log (level 3). The actor, time and channel always come from the
 * current context; callers cannot pass them.
 */
class InsuranceAuditLogger
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_VIEWED = 'viewed';

    public const ACTION_HISTORY_VIEWED = 'history_viewed';

    public const ACTION_AUDIT_VIEWED = 'audit_viewed';

    public const ACTION_ROLE_GRANTED = 'permission_granted';

    public const ACTION_ROLE_REVOKED = 'permission_revoked';

    public const SUBJECT_PERSON = 'person';

    public const SUBJECT_ORDER = 'order';

    public const SUBJECT_INSURER = 'health_insurer';

    public const SUBJECT_ROLE = 'role';

    public const SUBJECT_AUDIT_LOG = 'audit_log';

    /**
     * @param  list<string>  $fields  names of changed fields only
     * @param  array<string, mixed>  $details  never values of patient data
     */
    public function record(string $action, string $subjectType, ?int $subjectId, array $fields = [], array $details = []): InsuranceAuditLog
    {
        // Actor, channel, time and ip are filled in by the record itself (AppendOnlyChain::contextAttributes()).
        return InsuranceAuditLog::appendRecord([
            'action'       => $action,
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'fields'       => $fields === [] ? null : json_encode($fields),
            'details'      => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function viewed(string $subjectType, int $subjectId, bool $history = false): void
    {
        $this->record($history ? self::ACTION_HISTORY_VIEWED : self::ACTION_VIEWED, $subjectType, $subjectId);
    }
}
