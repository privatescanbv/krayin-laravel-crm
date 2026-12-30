<?php

namespace App\Services\PatientPortal;

use App\Actions\Persons\CreatePortalAccountAction;
use App\Enums\ActivityType;
use App\Enums\ContactLabel;
use App\Exceptions\PatientPortal\PatientEmailChangeUnavailableException;
use App\Exceptions\PatientPortal\PatientMandateUnavailableException;
use App\Exceptions\PatientPortal\PatientPortalPasswordSetupLinkException;
use App\Models\User;
use App\Support\EmailNormalizer;
use Illuminate\Support\Facades\Log;
use Webkul\Contact\Models\Person;

/**
 * The portal account of the person invited for a mandate (ticket PatientPortaal 23, decision 1 of 29-12).
 *
 * Keycloak decides whether the address has an account. An existing account is used as it is. Without one the CRM
 * creates it through the existing activation flow ({@see CreatePortalAccountAction} without its own mails, plus the
 * one-time activation link of the portal), for the one person with that address and without an account, or else for
 * a new person without sales. The account is of the delegate, never a dossier of its own; access only follows from
 * accepting the mandate.
 *
 * A Keycloak account no CRM person or user is linked to (left behind by an attempt that failed after it was created)
 * counts as no account and is reused, so a retry never creates a second account or person.
 *
 * Log lines carry ids and a reason only, never an address, name or link.
 */
class PatientMandateRecipientAccountService
{
    public function __construct(
        private readonly PatientLoginKeycloakClient $keycloak,
        private readonly CreatePortalAccountAction $createPortalAccount,
        private readonly PatientPortalPasswordSetupLinkService $passwordSetupLinks,
    ) {}

    /**
     * @return array{exists: bool, keycloak_user_id: string|null}
     *
     * @throws PatientMandateUnavailableException
     */
    public function lookup(string $email): array
    {
        try {
            $keycloakUserId = $this->keycloak->accountIdByEmail($email);
        } catch (PatientEmailChangeUnavailableException $exception) {
            throw new PatientMandateUnavailableException('account lookup: '.$exception->reason);
        }

        $linked = $keycloakUserId !== null && (
            Person::query()->where('keycloak_user_id', $keycloakUserId)->exists()
            || User::query()->where('keycloak_user_id', $keycloakUserId)->exists()
        );

        return ['exists' => $linked, 'keycloak_user_id' => $keycloakUserId];
    }

    /**
     * Creates the account and returns the person and the activation link. Throws when Keycloak or the portal fails; the
     * caller's transaction then rolls back the person, and a retry reuses the Keycloak account.
     *
     * @return array{person: Person, activation_url: string}
     *
     * @throws PatientMandateUnavailableException
     */
    public function create(string $email, string $name, ?string $orphanKeycloakUserId): array
    {
        $person = $this->personFor($email, $name);
        $keycloakUserId = $orphanKeycloakUserId;

        if ($keycloakUserId === null) {
            $result = $this->createPortalAccount->execute($person, sendAccountEmails: false);
            // Created between the lookup and now: the same account, so it is reused.
            $keycloakUserId = $result['success'] ? null : ($result['keycloak_user_id'] ?? null);

            if (! $result['success'] && $keycloakUserId === null) {
                $this->unavailable($person, 'account not created');
            }
        }

        if ($keycloakUserId !== null) {
            Person::withoutEvents(fn () => $person->forceFill(['keycloak_user_id' => $keycloakUserId, 'is_active' => true])->save());
        }

        try {
            $activationUrl = $this->passwordSetupLinks->fetchForPerson($person->refresh(), $email);
        } catch (PatientPortalPasswordSetupLinkException) {
            $this->unavailable($person, 'activation link not received');
        }

        return ['person' => $person, 'activation_url' => $activationUrl];
    }

    /**
     * The one person with this address as primary address and without an account (the account gets the primary
     * address); with none or more than one a new person, so the account never lands on the wrong one of two.
     *
     * A person staff deactivated, or whose portal account staff revoked, never counts: an invitation by a patient
     * must not undo that decision (reactivate the person, or give an account that shows the person's own dossier).
     */
    private function personFor(string $email, string $name): Person
    {
        $matches = Person::query()
            ->whereNull('keycloak_user_id')
            ->where('is_active', true)
            ->whereNotExists(fn ($revocations) => $revocations->from('activities')
                ->whereColumn('activities.person_id', 'persons.id')
                ->where('activities.type', ActivityType::SYSTEM->value)
                ->whereNotNull('activities.additional->revocation_reason'))
            ->where('emails', 'like', '%'.addcslashes($email, '%_\\').'%')
            ->get()
            ->filter(fn (Person $person) => EmailNormalizer::normalize((string) $person->findDefaultEmail()) === $email);

        if ($matches->count() === 1) {
            return $matches->first();
        }

        return Person::query()->create([
            'last_name' => $name,
            'emails'    => [['value' => $email, 'label' => ContactLabel::Eigen->value, 'is_default' => true]],
            'is_active' => true,
        ]);
    }

    private function unavailable(Person $person, string $reason): never
    {
        Log::warning('Patient mandate invitation: account of the recipient not ready', ['person_id' => $person->id, 'reason' => $reason]);

        throw new PatientMandateUnavailableException($reason);
    }
}
