<?php

namespace App\Actions\Persons;

use App\Enums\PortalRevocationReason;
use App\Services\PatientPortal\PatientMandateService;
use App\Services\PersonKeycloakService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

class DeletePortalAccountAction
{
    public function __construct(
        protected PersonKeycloakService $personKeycloakService,
        protected ActivityRepository $activityRepository,
        private readonly PatientMandateService $patientMandateService,
    ) {}

    /**
     * When the account no longer exists in Keycloak the link is removed as well, so a new account
     * can be created. The result then still reports the Keycloak error.
     *
     * The reason is required: its logbook line keeps a mandate invitation from giving this person an account again
     * (PatientMandateRecipientAccountService).
     *
     * @return array{success: bool, message?: string}
     */
    public function execute(
        Person $person,
        PortalRevocationReason $reason,
        ?string $comment = null,
        bool $deactivatePerson = true
    ): array {
        if (! $this->isKeycloakConfigured()) {
            return [
                'success' => false,
                'message' => 'Keycloak is niet geconfigureerd.',
            ];
        }

        $result = $this->personKeycloakService->delete($person);

        $userMissing = $result['user_missing'] ?? false;

        if (! $result['success'] && ! $userMissing) {
            return $result;
        }

        DB::transaction(function () use ($person, $deactivatePerson) {
            Person::withoutEvents(function () use ($person, $deactivatePerson) {
                $attributes = [
                    'keycloak_user_id' => null,
                    'password'         => null,
                ];

                if ($deactivatePerson) {
                    $attributes['is_active'] = false;
                }

                $person->forceFill($attributes)->save();
            });

            // Without model events, so explicitly: mandates the patient gave end for good (ticket PatientPortaal 23).
            $this->patientMandateService->endAllGivenBy($person);
        });

        // Create audit trail activity
        $this->activityRepository->createSystemActivityForPortalRevocation(
            $person,
            $reason,
            $comment
        );

        Log::info('Person portal account removed', [
            'person_id' => $person->id,
            'reason'    => $reason->value,
            'comment'   => $comment,
        ]);

        if ($userMissing) {
            return [
                'success' => false,
                'message' => $result['message'].' De koppeling in het CRM is wel verwijderd.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Patiëntportaal account verwijderd.',
        ];
    }

    protected function isKeycloakConfigured(): bool
    {
        return ! empty(Config::get('services.keycloak.client_id'));
    }
}
