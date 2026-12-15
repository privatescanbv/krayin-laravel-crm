<?php

namespace App\Services\Insurance;

use App\Support\Insurance\InsuranceActor;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;

/**
 * Writes the insurance audit log (level 3) as restricted system activities (`additional.audit = insurance`):
 * only global admins see them, in the general logboek. The actor, time and channel always come from the
 * current context; callers cannot pass them.
 *
 * Reads (`viewed`, `history_viewed`) are only recorded during an impersonation session (`session('impersonating')`):
 * logging every normal view gives far too much data. Changes are always recorded.
 *
 * The records carry no entity foreign key: views would otherwise flood the change log of the person or order.
 * The subject is kept in `additional.subject_type` / `additional.subject_id`.
 * Retention: `crm:purge-insurance-history` (config insurance.retention_years.audit_log).
 */
class InsuranceAuditLogger
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_VIEWED = 'viewed';

    public const ACTION_HISTORY_VIEWED = 'history_viewed';

    public const ACTION_ROLE_GRANTED = 'permission_granted';

    public const ACTION_ROLE_REVOKED = 'permission_revoked';

    public const SUBJECT_PERSON = 'person';

    public const SUBJECT_ORDER = 'order';

    public const SUBJECT_INSURER = 'health_insurer';

    public const SUBJECT_ROLE = 'role';

    public const SUBJECT_AUDIT_LOG = 'audit_log';

    public const SUBJECT_LABELS = [
        self::SUBJECT_PERSON    => 'Persoon',
        self::SUBJECT_ORDER     => 'Order',
        self::SUBJECT_INSURER   => 'Zorgverzekeraar',
        self::SUBJECT_ROLE      => 'Rol',
        self::SUBJECT_AUDIT_LOG => 'Logboek',
    ];

    private const READ_ACTIONS = [self::ACTION_VIEWED, self::ACTION_HISTORY_VIEWED];

    private const ACTION_LABELS = [
        self::ACTION_CREATED        => 'vastgelegd',
        self::ACTION_UPDATED        => 'gewijzigd',
        self::ACTION_VIEWED         => 'ingezien',
        self::ACTION_HISTORY_VIEWED => 'historie ingezien',
        self::ACTION_ROLE_GRANTED   => 'recht zorgverzekeraars toegekend',
        self::ACTION_ROLE_REVOKED   => 'recht zorgverzekeraars ingetrokken',
        'retention_purged'          => 'bewaartermijn opgeschoond',
        'integrity_checked'         => 'integriteit gecontroleerd',
    ];

    public function __construct(protected ActivityRepository $activityRepository) {}

    /**
     * @param  list<string>  $fields  names of changed fields only
     * @param  array<string, mixed>  $details  never values of patient data
     */
    public function record(string $action, string $subjectType, ?int $subjectId, array $fields = [], array $details = []): ?Activity
    {
        $impersonating = request()->hasSession() ? request()->session()->get('impersonating') : null;

        if (in_array($action, self::READ_ACTIONS, true) && ! $impersonating) {
            return null;
        }

        $actor = InsuranceActor::current();

        return Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => $this->title($action, $subjectType, $subjectId, $fields),
            'user_id'    => $actor['id'],
            'additional' => [
                'audit'        => Activity::AUDIT_INSURANCE,
                'category'     => 'Verzekering',
                'action'       => $action,
                'subject_type' => $subjectType,
                'subject_id'   => $subjectId,
                'fields'       => $fields,
                'details'      => $details,
                'actor'        => $actor['label'],
                'channel'      => $actor['channel'],
                'ip'           => in_array($actor['channel'], ['web', 'api'], true) ? request()->ip() : null,
                'occurred_at'  => now('UTC')->toIso8601String(),
                // Ids only: the impersonated patient or clinic user, never their name.
                'impersonating' => $impersonating ? array_filter([
                    'type'      => $impersonating['type'] ?? 'patient',
                    'person_id' => $impersonating['person_id'] ?? null,
                    'user_id'   => $impersonating['user_id'] ?? null,
                ]) : null,
            ],
        ]));
    }

    public function viewed(string $subjectType, int $subjectId, bool $history = false): void
    {
        $this->record($history ? self::ACTION_HISTORY_VIEWED : self::ACTION_VIEWED, $subjectType, $subjectId);
    }

    /**
     * @param  list<string>  $fields
     */
    private function title(string $action, string $subjectType, ?int $subjectId, array $fields): string
    {
        $subject = (self::SUBJECT_LABELS[$subjectType] ?? $subjectType).($subjectId ? ' #'.$subjectId : '');
        $fieldList = $fields === [] ? '' : ' ('.implode(', ', $fields).')';

        return 'Verzekering: '.$subject.' '.(self::ACTION_LABELS[$action] ?? $action).$fieldList;
    }
}
