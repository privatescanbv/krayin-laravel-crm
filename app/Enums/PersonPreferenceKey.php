<?php

namespace App\Enums;

enum PersonPreferenceKey: string
{
    case EMAIL_NOTIFICATIONS_ENABLED = 'email_notifications_enabled';
    case SMS_NOTIFICATIONS_ENABLED = 'sms_notifications_enabled';
    case PUSH_NOTIFICATIONS_ENABLED = 'push_notifications_enabled';

    /**
     * Get the default value for this preference key.
     */
    public function defaultValue(): mixed
    {
        return match ($this) {
            self::EMAIL_NOTIFICATIONS_ENABLED => true,
            // TODO (ticket PatientPortaal 21): defaults for sms and push are not decided yet.
            self::SMS_NOTIFICATIONS_ENABLED, self::PUSH_NOTIFICATIONS_ENABLED => false,
        };
    }

    /**
     * Get the value type for this preference key.
     */
    public function valueType(): string
    {
        return match ($this) {
            self::EMAIL_NOTIFICATIONS_ENABLED, self::SMS_NOTIFICATIONS_ENABLED, self::PUSH_NOTIFICATIONS_ENABLED => 'bool',
        };
    }

    /**
     * Check if this preference is system managed (not editable by patient).
     */
    public function isSystemManaged(): bool
    {
        return match ($this) {
            self::EMAIL_NOTIFICATIONS_ENABLED, self::SMS_NOTIFICATIONS_ENABLED, self::PUSH_NOTIFICATIONS_ENABLED => false,
        };
    }
}
