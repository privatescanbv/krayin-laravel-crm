<?php

namespace App\Services\PatientPortal;

use App\Enums\PatientEmailChangeStatus;
use App\Exceptions\PatientPortal\PatientEmailChangeUnavailableException;
use App\Exceptions\PatientPortal\PatientPortalPasswordUnavailableException;
use App\Models\PatientEmailChangeRequest;
use App\Services\Mail\CrmMailService;
use App\Services\PersonKeycloakService;
use App\Support\EmailNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

/**
 * Changing the login address of a patient portal account (ticket PatientPortaal 30).
 *
 * - Start only with the current password; the old address stays the login until the new one is confirmed with the
 *   one-time token from the mail to the new address. No approval by staff.
 * - Whether a new address already has another account is never told: the answer is the same, only no mail is sent
 *   and the request lapses. Only another Keycloak account blocks an address, not a CRM person without account.
 * - Confirming changes username and e-mail in Keycloak, ends all its sessions and replaces the old login address in
 *   Person.emails, under a row lock on the request: two confirmations at once give one change. When the CRM cannot
 *   be updated, Keycloak gets the old address back; when that fails too, the request is `sync_failed` and is finished
 *   by verify with the same token or by `patient-portal:email-change-requests`.
 * - Logbook: system activities on the person (started, confirmed, cancelled, expired, failed) with an explicit actor;
 *   the address change itself through LogsActivity on Person. Never a token, hash or password; no address in the log.
 */
class PatientEmailChangeService
{
    public const ADDRESS_NOT_USABLE = 'Dit e-mailadres kan niet worden gebruikt. Kies een ander e-mailadres.';

    public const SAME_ADDRESS = 'U logt al in met dit e-mailadres.';

    public const NOT_OPEN = 'Dit verzoek staat niet meer open.';

    public const TOO_MANY_REQUESTS = 'U hebt vandaag het maximale aantal wijzigingsverzoeken gedaan. Probeer het morgen opnieuw.';

    public const TOO_MANY_VERIFICATIONS = 'Te veel ongeldige bevestigingen. Probeer het over een uur opnieuw.';

    public const LOG_TITLE = 'Loginadres patiëntportaal';

    public const ACTOR_PATIENT_PORTAL = 'patient_portal';

    public const ACTOR_CONSOLE = 'console:patient-portal:email-change-requests';

    public const PREVIOUS_CHANGE_IN_PROGRESS = 'Uw vorige wijziging van het e-mailadres wordt nog verwerkt. Probeer het later opnieuw.';

    private const REASON_SYNC_FAILED = 'sync_failed';

    private const REASON_CRM_UPDATE_FAILED = 'crm_update_failed';

    public function __construct(
        private readonly PatientLoginKeycloakClient $keycloak,
        private readonly PatientPortalPasswordService $passwords,
        private readonly PersonKeycloakService $personKeycloak,
        private readonly ActivityRepository $activityRepository,
        private readonly CrmMailService $mailService,
    ) {}

    /**
     * @throws ValidationException wrong password (`current_password`) or the own login address (`new_email`)
     * @throws PatientEmailChangeUnavailableException Keycloak unreachable or the mail could not be sent; nothing stored
     */
    public function start(Person $person, string $newEmail, #[SensitiveParameter] string $currentPassword): PatientEmailChangeRequest
    {
        $this->countRequest($person);
        $newEmail = (string) EmailNormalizer::normalize($newEmail);

        try {
            $this->passwords->assertCurrentPassword($person, $currentPassword);
        } catch (PatientPortalPasswordUnavailableException) {
            throw new PatientEmailChangeUnavailableException('password check unavailable');
        }

        $account = $this->keycloak->account($person);

        if (in_array($newEmail, [$account['username'], $account['email']], true)) {
            throw ValidationException::withMessages(['new_email' => self::SAME_ADDRESS]);
        }

        $sendMail = ! $this->keycloak->takenByOtherAccount($person, $newEmail);
        $token = Str::random(64);

        return DB::transaction(function () use ($person, $newEmail, $sendMail, $token) {
            // One at a time per patient, so two requests at once leave one open request.
            Person::query()->whereKey($person->id)->lockForUpdate()->first();
            abort_if(
                PatientEmailChangeRequest::query()->where('person_id', $person->id)->where('status', PatientEmailChangeStatus::SyncFailed->value)->exists(),
                409,
                self::PREVIOUS_CHANGE_IN_PROGRESS,
            );
            $this->closeOpenRequests($person);

            $request = PatientEmailChangeRequest::query()->create([
                'person_id'  => $person->id,
                'new_email'  => $newEmail,
                'token_hash' => hash('sha256', $token),
                'status'     => PatientEmailChangeStatus::Pending,
                'expires_at' => now('UTC')->addHours((int) config('patient_portal.email_change.token_valid_hours')),
            ]);
            $this->log($request, 'wijziging gestart', $this->patientActor($person), ['confirmation_mail' => $sendMail]);

            if ($sendMail) {
                $this->mailConfirmation($request, $person, $token);
            }

            return $request;
        });
    }

    /**
     * The newest request of the patient, whatever its status.
     */
    public function current(Person $person): PatientEmailChangeRequest
    {
        $request = PatientEmailChangeRequest::query()->where('person_id', $person->id)->latest('id')->firstOrFail();
        $this->expireIfLapsed($request, $this->patientActor($person));

        return $request;
    }

    public function cancel(Person $person, string $requestId): PatientEmailChangeRequest
    {
        abort_unless(ctype_digit($requestId), 404);

        return DB::transaction(function () use ($person, $requestId) {
            $request = PatientEmailChangeRequest::query()->where('person_id', $person->id)->lockForUpdate()->findOrFail((int) $requestId);

            if ($request->status === PatientEmailChangeStatus::Cancelled) {
                return $request;
            }

            abort_unless($request->status() === PatientEmailChangeStatus::Pending, 409, self::NOT_OPEN);

            $request->update(['status' => PatientEmailChangeStatus::Cancelled, 'cancelled_at' => now('UTC')]);
            $this->log($request, 'wijziging ingetrokken', $this->patientActor($person));

            return $request;
        });
    }

    /**
     * Confirms the new address with the token from the mail. Unknown, used, cancelled, superseded, lapsed tokens and
     * tokens of another patient all give the same 404 and count as a failed attempt.
     *
     * @throws ValidationException the address got another account in the meantime (`new_email`)
     * @throws PatientEmailChangeUnavailableException Keycloak unreachable or the change could not be finished
     */
    public function verify(Person $person, #[SensitiveParameter] string $token): PatientEmailChangeRequest
    {
        $limiterKey = "patient-email-change-verify:{$person->id}";
        abort_if(
            RateLimiter::tooManyAttempts($limiterKey, (int) config('patient_portal.email_change.max_failed_verifications_per_hour')),
            429,
            self::TOO_MANY_VERIFICATIONS,
        );

        $request = PatientEmailChangeRequest::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('person_id', $person->id)
            ->first();

        $completed = $request !== null && $this->isConfirmable($request)
            ? $this->complete($request, $this->patientActor($person))
            : null;

        if ($completed === null) {
            if ($request !== null) {
                $this->expireIfLapsed($request, $this->patientActor($person));
            }

            RateLimiter::hit($limiterKey, 3600);
            abort(404);
        }

        return $completed;
    }

    /**
     * Finishes a confirmed change: Keycloak, its sessions and Person.emails together. Null when the request is no longer
     * confirmable (e.g. a second confirmation at the same moment).
     *
     * @param  array<string, int|string>  $actor
     *
     * @throws ValidationException
     * @throws PatientEmailChangeUnavailableException
     */
    public function complete(PatientEmailChangeRequest $request, array $actor): ?PatientEmailChangeRequest
    {
        $oldEmail = null;

        try {
            $completed = DB::transaction(function () use ($request, $actor, &$oldEmail) {
                $locked = PatientEmailChangeRequest::query()->lockForUpdate()->find($request->id);

                if ($locked === null || ! $this->isConfirmable($locked)) {
                    return null;
                }

                $person = Person::query()->lockForUpdate()->findOrFail($locked->person_id);
                $this->apply($locked, $person, $actor, $oldEmail);

                return $locked;
            });
        } catch (ValidationException $e) {
            $this->logFailure($request, $actor, 'address_in_use');

            throw $e;
        } catch (PatientEmailChangeUnavailableException $e) {
            if ($e->reason === self::REASON_SYNC_FAILED) {
                PatientEmailChangeRequest::query()->whereKey($request->id)
                    ->update(['status' => PatientEmailChangeStatus::SyncFailed->value, 'old_email' => $oldEmail]);
                Log::error('Patient login address: changed in Keycloak, CRM update and restore failed; retry with verify or patient-portal:email-change-requests', [
                    'person_id'               => $request->person_id,
                    'email_change_request_id' => $request->id,
                ]);
            }

            $this->logFailure($request, $actor, match ($e->reason) {
                self::REASON_SYNC_FAILED, self::REASON_CRM_UPDATE_FAILED => $e->reason,
                default                                                  => 'keycloak_unavailable',
            });

            throw $e;
        }

        if ($completed !== null) {
            $this->afterCompletion($completed, $oldEmail);
        }

        return $completed;
    }

    /**
     * Marks lapsed pending requests as expired (with a logbook line) and retries the requests in sync_failed.
     *
     * @return array{expired: int, completed: int, failed: int}
     */
    public function processOpenRequests(): array
    {
        $result = ['expired' => 0, 'completed' => 0, 'failed' => 0];
        $actor = ['type' => self::ACTOR_CONSOLE];

        PatientEmailChangeRequest::query()
            ->where('status', PatientEmailChangeStatus::Pending->value)
            ->where('expires_at', '<', now('UTC'))
            ->chunkById(100, function ($requests) use (&$result, $actor) {
                foreach ($requests as $request) {
                    $result['expired'] += (int) $this->expireIfLapsed($request, $actor);
                }
            });

        PatientEmailChangeRequest::query()
            ->where('status', PatientEmailChangeStatus::SyncFailed->value)
            ->chunkById(100, function ($requests) use (&$result, $actor) {
                foreach ($requests as $request) {
                    try {
                        $result[$this->complete($request, $actor) !== null ? 'completed' : 'failed']++;
                    } catch (ValidationException|PatientEmailChangeUnavailableException) {
                        $result['failed']++;
                    }
                }
            });

        return $result;
    }

    /**
     * @param  array<string, int|string>  $actor
     */
    private function apply(PatientEmailChangeRequest $request, Person $person, array $actor, ?string &$oldEmail): void
    {
        $newEmail = $request->new_email;
        $account = $this->keycloak->account($person);
        $oldEmail = $request->old_email ?? $account['email'] ?? $account['username'];
        $alreadyChanged = $account['username'] === $newEmail && $account['email'] === $newEmail;

        if (! $alreadyChanged) {
            // A null from an outage never counts as free: takenByOtherAccount throws then.
            if ($this->keycloak->takenByOtherAccount($person, $newEmail)) {
                throw ValidationException::withMessages(['new_email' => self::ADDRESS_NOT_USABLE]);
            }

            try {
                $changed = $this->keycloak->changeLogin($person, $newEmail);
            } catch (PatientEmailChangeUnavailableException $e) {
                if ($e->reason === PatientLoginKeycloakClient::REASON_NO_CONNECTION) {
                    // Unknown whether the change arrived; best effort back to the old values.
                    $this->keycloak->restoreLogin($person, $account['username'], $account['email']);
                }

                throw $e;
            }

            if (! $changed) {
                throw ValidationException::withMessages(['new_email' => self::ADDRESS_NOT_USABLE]);
            }
        }

        try {
            $this->keycloak->assertLogin($person, $newEmail);
            $this->keycloak->logoutAllSessions($person);

            $person->emails = $this->replaceLoginEmail($person->emails ?? [], $oldEmail, $newEmail);
            $person->save();

            $request->update([
                'status'       => PatientEmailChangeStatus::Completed,
                'old_email'    => $oldEmail,
                'completed_at' => now('UTC'),
            ]);
            $this->log($request, 'wijziging bevestigd', $actor);
        } catch (Throwable $e) {
            if (! $this->keycloak->restoreLogin($person, $account['username'], $account['email'])) {
                throw new PatientEmailChangeUnavailableException(self::REASON_SYNC_FAILED);
            }

            Log::warning('Patient login address: CRM update failed, Keycloak restored', [
                'person_id'               => $person->id,
                'email_change_request_id' => $request->id,
                'error_class'             => $e::class,
            ]);

            throw $e instanceof PatientEmailChangeUnavailableException ? $e : new PatientEmailChangeUnavailableException(self::REASON_CRM_UPDATE_FAILED);
        }
    }

    /**
     * The new address replaces the old login address as default; other addresses stay. A copy of the new address
     * elsewhere in the list is dropped, so it is in there once.
     *
     * @param  array<int, array<string, mixed>>  $emails
     * @return array<int, array<string, mixed>>
     */
    private function replaceLoginEmail(array $emails, ?string $oldEmail, string $newEmail): array
    {
        $result = [];
        $replaced = false;

        foreach ($emails as $entry) {
            $value = EmailNormalizer::normalize((string) ($entry['value'] ?? ''));

            if ($value === $newEmail) {
                continue;
            }

            if (! $replaced && $oldEmail !== null && $value === $oldEmail) {
                $result[] = ['value' => $newEmail, 'label' => $entry['label'] ?? 'eigen', 'is_default' => true];
                $replaced = true;

                continue;
            }

            $result[] = array_merge($entry, ['is_default' => false]);
        }

        if (! $replaced) {
            array_unshift($result, ['value' => $newEmail, 'label' => 'eigen', 'is_default' => true]);
        }

        return $result;
    }

    private function afterCompletion(PatientEmailChangeRequest $request, ?string $oldEmail): void
    {
        $person = Person::query()->find($request->person_id);

        if ($person === null) {
            return;
        }

        $this->personKeycloak->forgetAccountEmail($person);

        if ($oldEmail === null || $oldEmail === $request->new_email) {
            return;
        }

        try {
            $this->mailService->sendEmailChangedNotice($oldEmail, (string) $person->name);
        } catch (Throwable $e) {
            Log::warning('Patient login address: notice to the old address failed', [
                'person_id'               => $person->id,
                'email_change_request_id' => $request->id,
                'error_class'             => $e::class,
            ]);
        }
    }

    private function isConfirmable(PatientEmailChangeRequest $request): bool
    {
        // sync_failed: Keycloak may already have the new address, so it is finished also after the token lapsed.
        return $request->status() === PatientEmailChangeStatus::Pending
            || $request->status === PatientEmailChangeStatus::SyncFailed;
    }

    /**
     * Stores a lapsed pending request as expired, once, with a logbook line. True when this call did that.
     *
     * @param  array<string, int|string>  $actor
     */
    private function expireIfLapsed(PatientEmailChangeRequest $request, array $actor): bool
    {
        if ($request->status !== PatientEmailChangeStatus::Pending || $request->expires_at->isFuture()) {
            return false;
        }

        $updated = PatientEmailChangeRequest::query()->whereKey($request->id)
            ->where('status', PatientEmailChangeStatus::Pending->value)
            ->update(['status' => PatientEmailChangeStatus::Expired->value]);

        if ($updated === 0) {
            return false;
        }

        $request->status = PatientEmailChangeStatus::Expired;
        $request->syncOriginalAttribute('status');
        $this->log($request, 'wijziging verlopen', $actor);

        return true;
    }

    /**
     * A new request replaces the open one: its link stops working.
     */
    private function closeOpenRequests(Person $person): void
    {
        $open = PatientEmailChangeRequest::query()
            ->where('person_id', $person->id)
            ->where('status', PatientEmailChangeStatus::Pending->value)
            ->get();

        foreach ($open as $request) {
            if (! $this->expireIfLapsed($request, $this->patientActor($person))) {
                $request->update(['status' => PatientEmailChangeStatus::Superseded]);
            }
        }
    }

    private function countRequest(Person $person): void
    {
        abort_unless(
            RateLimiter::attempt(
                "patient-email-change-request:{$person->id}",
                (int) config('patient_portal.email_change.max_requests_per_day'),
                fn () => true,
                86400,
            ),
            429,
            self::TOO_MANY_REQUESTS,
        );
    }

    private function mailConfirmation(PatientEmailChangeRequest $request, Person $person, #[SensitiveParameter] string $token): void
    {
        $verifyUrl = rtrim((string) config('services.portal.patient.web_url'), '/')
            .config('patient_portal.email_change.verify_path').'?token='.$token;

        try {
            $this->mailService->sendEmailChangeConfirmation($request->new_email, (string) $person->name, $verifyUrl);
        } catch (Throwable $e) {
            // The mail error may hold the address: only ids and the class in the log.
            Log::error('Patient login address: confirmation mail failed', [
                'person_id'               => $person->id,
                'email_change_request_id' => $request->id,
                'error_class'             => $e::class,
            ]);

            throw new PatientEmailChangeUnavailableException('confirmation mail failed');
        }
    }

    /**
     * At most one failure line per request per hour, so retries during an outage do not flood the logbook.
     *
     * @param  array<string, int|string>  $actor
     */
    private function logFailure(PatientEmailChangeRequest $request, array $actor, string $reason): void
    {
        if (Cache::add("patient-email-change-failure-logged:{$request->id}:{$reason}", true, 3600)) {
            $this->log($request, 'wijziging mislukt', $actor, ['reason' => $reason]);
        }
    }

    /**
     * @return array{type: string, person_id: int}
     */
    private function patientActor(Person $person): array
    {
        return ['type' => self::ACTOR_PATIENT_PORTAL, 'person_id' => $person->id];
    }

    /**
     * @param  array<string, int|string>  $actor
     * @param  array<string, mixed>  $extra
     */
    private function log(PatientEmailChangeRequest $request, string $what, array $actor, array $extra = []): void
    {
        $this->activityRepository->createSystem([
            'title'      => self::LOG_TITLE.": {$what}",
            'person_id'  => $request->person_id,
            'additional' => [
                'email_change_request_id' => $request->id,
                'actor'                   => $actor,
                'channel'                 => ($actor['type'] ?? null) === self::ACTOR_PATIENT_PORTAL ? 'api' : 'console',
            ] + $extra,
        ]);
    }
}
