<?php

namespace App\Enums;

/**
 * Processing status of a document the patient uploaded (ticket PatientPortaal 09).
 * Stored in activities.additional.processing_status.
 */
enum DocumentProcessingStatus: string
{
    case RECEIVED = 'received';
    case IN_REVIEW = 'in_review';
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::RECEIVED  => 'Ontvangen',
            self::IN_REVIEW => 'In behandeling',
            self::ACCEPTED  => 'Geaccepteerd',
            self::REJECTED  => 'Afgewezen',
        };
    }

    /**
     * @return array{id: string, label: string}
     */
    public function toLink(): array
    {
        return ['id' => $this->value, 'label' => $this->label()];
    }
}
