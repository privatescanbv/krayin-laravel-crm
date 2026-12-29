<?php

namespace App\Services\Anamnesis;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Events\PatientFormCompletedEvent;
use App\Events\PatientFormStatusUpdatedEvent;
use App\Models\AnamnesisGvlForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Contact\Models\Person;

/**
 * One entry point for a status report of the Forms app: the webhook (PUT webhooks/event), the Forms callback
 * (PUT forms/{id}/status) and the hourly sync (forms:sync-anamnesis-status) all come here.
 *
 * The form rows are locked while the report is processed, so two reports of "completed" at the same moment
 * (webhook and callback, or a retry) create the review task and the logbook line only once.
 */
class FormStatusReceiver
{
    public function receive(string $formId, FormStatus $status, FormType $formType, ?Person $person): void
    {
        DB::transaction(function () use ($formId, $status, $formType, $person) {
            $alreadyCompleted = AnamnesisGvlForm::query()
                ->where('gvl_form_id', $formId)
                ->lockForUpdate()
                ->get()
                ->contains(fn (AnamnesisGvlForm $form) => $form->gvl_form_status === FormStatus::Completed);

            PatientFormStatusUpdatedEvent::dispatch($formId, $status, $formType);

            if ($status !== FormStatus::Completed || $alreadyCompleted) {
                return;
            }

            if ($person === null) {
                Log::warning('FormStatusReceiver: geen person voor voltooid formulier, controletaak overgeslagen', ['gvl_form_id' => $formId]);

                return;
            }

            PatientFormCompletedEvent::dispatch($person, $formId, $formType);
        });
    }
}
