<?php

namespace App\Listeners;

use App\Events\PatientFormStatusUpdatedEvent;
use App\Services\Anamnesis\GvlFormService;
use Illuminate\Support\Facades\Log;

class UpdateAnamnesisFormStatus
{
    public function __construct(private readonly GvlFormService $gvlForms) {}

    public function handle(PatientFormStatusUpdatedEvent $event): void
    {
        if ($this->gvlForms->updateStatus($event->formId, $event->status) === 0) {
            Log::error('UpdateAnamnesisFormStatus: geen anamnese gvl-formulier gevonden', [
                'form_id' => $event->formId,
                'status'  => $event->status->value,
            ]);
        }
    }
}
