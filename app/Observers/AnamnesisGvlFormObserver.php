<?php

namespace App\Observers;

use App\Enums\FormStatus;
use App\Models\AnamnesisGvlForm;
use App\Services\Anamnesis\FormDeadline;
use App\Services\Anamnesis\GvlAuditLogger;
use App\Services\Anamnesis\GvlFormAnswerService;
use Carbon\CarbonImmutable;

class AnamnesisGvlFormObserver
{
    public function __construct(private readonly GvlAuditLogger $logger) {}

    public function created(AnamnesisGvlForm $form): void
    {
        $this->logger->log($form, $form->auditVerb ?? 'aangemaakt');
    }

    public function updated(AnamnesisGvlForm $form): void
    {
        if ($form->wasChanged('anamnesis_id')) {
            $this->logger->log($form, 'verplaatst', $this->change($form, 'anamnesis_id'));
        }

        if ($form->wasChanged('gvl_form_id')) {
            $this->logger->log($form, 'gewijzigd', $this->change($form, 'gvl_form_id'));
        }

        if ($form->wasChanged('deadline_at')) {
            $this->logDeadlineChange($form);
        }

        if ($form->wasChanged('withdrawn_at') && $form->isWithdrawn()) {
            $this->logger->log($form, 'ingetrokken');
        }

        // Voltooien logt LogGvlFormCompleted als "afgerond".
        if ($form->wasChanged('gvl_form_status') && $form->gvl_form_status !== FormStatus::Completed) {
            $this->logger->log($form, 'status gewijzigd', $this->change($form, 'gvl_form_status'));
        }
    }

    public function deleted(AnamnesisGvlForm $form): void
    {
        $this->logger->log($form, 'verwijderd');

        if ($form->gvl_form_id && app(GvlFormAnswerService::class)->prune($form->gvl_form_id) > 0) {
            $this->logger->log($form, 'antwoorden verwijderd');
        }
    }

    /**
     * Oude en nieuwe datum, in UTC (ISO 8601) en als leesbaar lokaal label; "geen deadline" bij gewist.
     */
    private function logDeadlineChange(AnamnesisGvlForm $form): void
    {
        $old = $form->getRawOriginal('deadline_at');
        $new = $form->getAttributes()['deadline_at'] ?? null;

        $toUtc = fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC');
        $oldLabel = FormDeadline::label($toUtc($old));
        $newLabel = FormDeadline::label($toUtc($new));

        $this->logger->log(
            $form,
            'deadline gewijzigd',
            ['deadline_at' => ['old' => $toUtc($old)?->toIso8601String(), 'new' => $toUtc($new)?->toIso8601String()]],
            "Invullen vóór: {$oldLabel} → {$newLabel}",
            [
                'attribute' => 'Invullen vóór',
                'old'       => ['value' => $toUtc($old)?->toIso8601String(), 'label' => $oldLabel],
                'new'       => ['value' => $toUtc($new)?->toIso8601String(), 'label' => $newLabel],
            ],
        );
    }

    /**
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function change(AnamnesisGvlForm $form, string $attribute): array
    {
        return [$attribute => [
            'old' => $form->getRawOriginal($attribute),
            'new' => $form->getAttributes()[$attribute] ?? null,
        ]];
    }
}
