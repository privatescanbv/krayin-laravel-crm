<?php

namespace App\Actions\Patient;

use App\Enums\ActivityType;
use App\Enums\PatientMessageSenderType;
use App\Models\PatientMandate;
use App\Models\PatientMessage;
use App\Services\PatientPortal\PatientMandateService;
use App\Services\PatientPortal\PatientOwnUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

/**
 * Starts a patient portal conversation: one PATIENT_MESSAGE activity with subject (title), category and
 * optional sale, plus its first message. The only way to create a conversation, for the portal API and the CRM.
 */
class StartPatientConversationAction
{
    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly PatientOwnUploadService $ownUploadService,
        private readonly PatientMandateService $mandateService,
    ) {}

    /**
     * @param  int|null  $staffUserId  Set when an employee starts the conversation in the CRM; null for the patient.
     * @param  list<UploadedFile>  $attachments  Only from the patient (stored as an own upload).
     */
    public function handle(
        Person $person,
        string $subject,
        int $categoryId,
        ?int $saleId,
        ?string $body,
        ?int $staffUserId = null,
        array $attachments = [],
        ?PatientMandate $mandate = null,
    ): Activity {
        $this->ownUploadService->assertSaleOfPatient($saleId, $person);

        return DB::transaction(function () use ($person, $subject, $categoryId, $saleId, $body, $staffUserId, $attachments, $mandate) {
            $conversation = $this->activityRepository->create([
                'type'                        => ActivityType::PATIENT_MESSAGE->value,
                'title'                       => $subject,
                'person_id'                   => $person->id,
                'sales_lead_id'               => $saleId,
                'patient_message_category_id' => $categoryId,
                'user_id'                     => $staffUserId,
                'is_done'                     => 0,
                'schedule_from'               => now(),
                'schedule_to'                 => now(),
                // The first message is created below; CreatePatientMessageFromActivityAction must not add one.
                'additional'                  => ['skip_patient_message_creation' => true],
            ]);

            if ($body === null || trim($body) === '') {
                return $conversation;
            }

            $attachmentActivity = $attachments !== []
                ? $this->ownUploadService->store(
                    $person,
                    'Bijlage bij bericht',
                    null,
                    array_map(fn (UploadedFile $file) => ['name' => $file->getClientOriginalName(), 'file' => $file], $attachments),
                    $saleId,
                )
                : null;

            if ($mandate !== null) {
                $this->mandateService->logDelegateAction($mandate, "gesprek {$conversation->id} gestart namens de patiënt", PatientMandateService::OBJECT_CONVERSATION, $conversation->id);
            }

            PatientMessage::create([
                'person_id'              => $person->id,
                'delegate_person_id'     => $mandate?->recipient_person_id,
                'sender_type'            => $staffUserId ? PatientMessageSenderType::STAFF->value : PatientMessageSenderType::PATIENT->value,
                'sender_id'              => $staffUserId,
                'body'                   => $body,
                'activity_id'            => $conversation->id,
                'sales_lead_id'          => $saleId,
                'attachment_activity_id' => $attachmentActivity?->id,
            ]);

            return $conversation;
        });
    }
}
