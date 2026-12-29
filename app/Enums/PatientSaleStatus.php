<?php

namespace App\Enums;

use App\Models\Department;

/**
 * Coarse, patient-facing status of a sale (ticket PatientPortaal 01). The patient never sees the internal stage.
 */
enum PatientSaleStatus: string
{
    case Received = 'received';
    case InReview = 'in_review';
    case Decision = 'decision';
    case Scheduled = 'scheduled';
    case Aftercare = 'aftercare';
    case Completed = 'completed';
    case Closed = 'closed';

    /**
     * Unknown or missing stage → received. A sale in review with a planned appointment in the future is scheduled.
     */
    public static function forSale(?int $stageId, bool $hasFutureAppointment): self
    {
        $status = self::Received;

        foreach (self::cases() as $case) {
            foreach ($case->stages() as $stage) {
                if ($stage->id() === $stageId) {
                    $status = $case;
                }
            }
        }

        return $status === self::InReview && $hasFutureAppointment ? self::Scheduled : $status;
    }

    /**
     * The patient status of a known sales stage, without the fallback of {@see self::forSale()}: null for an id that
     * belongs to no sales stage (ticket 20: an unknown stage in the history gives no timeline item).
     */
    public static function forKnownStage(int $stageId): ?self
    {
        foreach (self::cases() as $case) {
            foreach ($case->stages() as $stage) {
                if ($stage->id() === $stageId) {
                    return $case;
                }
            }
        }

        return null;
    }

    /**
     * Grouped by the stage labels the CRM shows; the Hernia case names do not match those labels
     * (e.g. SALES_AFTERCARE1_HERNIA is "1e Nazorg"). Received has no stage of its own: it is the fallback.
     *
     * @return list<PipelineStage>
     */
    public function stages(): array
    {
        return match ($this) {
            self::Received  => [],
            self::InReview  => [PipelineStage::SALES_IN_BEHANDELING, PipelineStage::SALES_ORDER_PREVENTIE_HERNIA, PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA],
            self::Decision  => [
                PipelineStage::SALES_ASSESSMENT_DONE_HERNIA,
                PipelineStage::SALES_PATIENT_REFLECTION_TIME_HERNIA,
                PipelineStage::SALES_PLANNED_FOR_ADDITIONAL_RESEARCH_HERNIA,
                PipelineStage::SALES_WAIT_HEALTH_INSURER_HERNIA,
                PipelineStage::SALES_CONFIRM_TREATMENT_HERNIA,
            ],
            self::Scheduled => [PipelineStage::SALES_TREATMENT_PLANNED_HERNIA],
            self::Aftercare => [PipelineStage::SALES_AFTERCARE1_HERNIA, PipelineStage::SALES_AFTERCARE2_HERNIA, PipelineStage::SALES_PHYSICAL_CONSULTATION_HERNIA],
            self::Completed => [PipelineStage::SALES_MET_SUCCES_AFGEROND, PipelineStage::SALES_COMPLETE_HERNIA],
            self::Closed    => [PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND, PipelineStage::SALES_COMPLETE_NOT_SUCCESSFULLY_HERNIA],
        };
    }

    public function isClosed(): bool
    {
        return $this === self::Completed || $this === self::Closed;
    }

    public function label(?Department $department): string
    {
        return match ($this) {
            self::Received  => 'Aanvraag ontvangen',
            self::InReview  => $department ? "In behandeling bij {$department->name}" : 'In behandeling',
            self::Decision  => 'Besluit over behandeling',
            self::Scheduled => 'Ingepland',
            self::Aftercare => 'Nazorg',
            self::Completed => 'Afgerond',
            self::Closed    => 'Gestopt',
        };
    }
}
