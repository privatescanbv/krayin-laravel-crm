<?php

namespace App\Services\PatientPortal;

use App\Enums\PatientAccessEvent;
use App\Enums\PatientAccessOutcome;
use App\Enums\PatientMandateStatus;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Models\PatientAddressBookContact;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\Insurance\InsuranceAuditLogger;
use App\Services\Mail\CrmMailService;
use App\Support\EmailNormalizer;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;

/**
 * Invitations and mandates of the patient portal (ticket PatientPortaal 23).
 *
 * - Only the patient of a sale gives access to it, for one sale per mandate and never more than read (and optionally
 *   act) within the chosen scopes. A delegate cannot pass access on: the mandate routes are not in the delegate group.
 * - No access before the invited person accepts: with the token from the mail and logged in with the invited, verified
 *   address. Someone without an account gets one through the existing activation flow
 *   ({@see PatientMandateRecipientAccountService}); that account gives nothing until the invitation is accepted.
 * - No age check (decision of 29-12): the patient decides who gets a mandate. A mandate never arises by itself from
 *   age, custody or family.
 * - A mandate runs until it is revoked, unless the patient gave an end; the patient is reminded of it every
 *   `patient_portal.mandates.reminder_interval_months`. The invitation link stays temporary and single use.
 * - Financial data (payment status, outstanding amount, documents of type "Financieel") is a right of its own, off by
 *   default; the patient switches it on and off with {@see self::updateFinancial()}.
 * - When the portal account of the patient is revoked, every mandate the patient gave ends for good
 *   ({@see self::endAllGivenBy()}); a new account does not bring them back.
 * - Every change is a system activity on the patient, with the actor (patient, delegate, staff or system), never the
 *   purpose, address, token or link.
 */
class PatientMandateService
{
    public const OBJECT_MANDATE = 'mandate';

    public const OBJECT_DOSSIER = 'dossier';

    public const OBJECT_APPOINTMENT = 'appointment';

    public const OBJECT_FORM = 'form';

    public const OBJECT_ACTION = 'action';

    public const OBJECT_DOCUMENT = 'document';

    public const OBJECT_CONVERSATION = 'conversation';

    public const OBJECT_MESSAGE = 'message';

    public const OBJECT_PORTAL_SESSION = 'portal_session';

    public const OBJECT_INFO_CARD = 'info_card';

    /**
     * What an event in the access history is about (`object.category`); with an id only, never a name.
     */
    public const OBJECT_LABELS = [
        self::OBJECT_MANDATE        => 'machtiging',
        self::OBJECT_DOSSIER        => 'dossier',
        self::OBJECT_APPOINTMENT    => 'afspraken',
        self::OBJECT_FORM           => 'formulieren',
        self::OBJECT_ACTION         => 'open acties',
        self::OBJECT_DOCUMENT       => 'documenten',
        self::OBJECT_CONVERSATION   => 'gesprekken',
        self::OBJECT_MESSAGE        => 'berichten',
        self::OBJECT_PORTAL_SESSION => 'portaalsessie',
        self::OBJECT_INFO_CARD      => 'infokaarten',
    ];

    public const OBJECT_CATEGORIES = [
        self::OBJECT_MANDATE, self::OBJECT_DOSSIER, self::OBJECT_APPOINTMENT, self::OBJECT_FORM, self::OBJECT_ACTION,
        self::OBJECT_DOCUMENT, self::OBJECT_CONVERSATION, self::OBJECT_MESSAGE, self::OBJECT_PORTAL_SESSION,
        self::OBJECT_INFO_CARD,
    ];

    public const ACTOR_PATIENT = 'patient';

    public const ACTOR_DELEGATE = 'delegate';

    public const ACTOR_STAFF = 'staff';

    public const ACTOR_SYSTEM = 'system';

    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly CrmMailService $mailService,
        private readonly PatientOwnUploadService $ownUploadService,
        private readonly PatientMandateRecipientAccountService $recipientAccounts,
    ) {}

    /**
     * Mandates given by (outgoing) or to (incoming) the person, newest first. Incoming only after acceptance.
     *
     * @return Collection<int, PatientMandate>
     */
    public function listFor(Person $person, string $direction): Collection
    {
        return PatientMandate::query()
            ->where($direction === 'incoming' ? 'recipient_person_id' : 'person_id', $person->id)
            ->with(['person', 'salesLead.department', 'salesLead.lead.department'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * A mandate the person gave or accepted; anything else is a 404.
     */
    public function findForParty(Person $person, string $mandateId): PatientMandate
    {
        return PatientMandate::query()
            ->where(fn ($query) => $query->where('person_id', $person->id)->orWhere('recipient_person_id', $person->id))
            ->findOrFail($this->id($mandateId));
    }

    /**
     * Creates the invitation and mails it. The same request again returns the open mandate without a second mail or
     * account; other rights for the same recipient and sale need a revoke or cancel first (409).
     *
     * Keycloak decides whether the address has an account: with one the normal invitation mail, without one an account
     * through the activation flow and one mail with the activation link and the invitation link. The answer is the same
     * for both, so it never tells whether someone is a patient. Keycloak or the portal unreachable: 503, nothing stored.
     *
     * @param  array{sale_id: int, name?: string, email?: string, purpose: string, permissions: list<string>, can_act?: bool, valid_until?: string|null, contact_id?: int|null}  $data
     * @return array{mandate: PatientMandate, created: bool}
     */
    public function invite(Person $holder, array $data): array
    {
        $this->ownUploadService->assertSaleOfPatient((int) $data['sale_id'], $holder);

        // A copy of the contact, so changing the address book later never changes who has access.
        if (isset($data['contact_id'])) {
            $data = PatientAddressBookContact::query()->where('person_id', $holder->id)->findOrFail($data['contact_id'])->only(['name', 'email']) + $data;
        }

        $email = (string) EmailNormalizer::normalize($data['email']);
        $ownEmails = array_map(fn (array $own) => EmailNormalizer::normalize((string) ($own['value'] ?? '')), $holder->emails ?? []);

        if (in_array($email, $ownEmails, true)) {
            throw ValidationException::withMessages(['email' => 'U kunt uzelf niet uitnodigen.']);
        }

        $permissions = array_values(array_intersect(PatientSaleAccess::SCOPES, $data['permissions']));
        $canAct = (bool) ($data['can_act'] ?? false);
        // The end of the chosen day in the app timezone; stored in UTC. No end: until revoked.
        $validUntil = isset($data['valid_until'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $data['valid_until'], config('app.timezone'))->endOfDay()
            : null;
        $token = Str::random(64);

        return DB::transaction(function () use ($holder, $data, $email, $permissions, $canAct, $validUntil, $token) {
            // One at a time per patient, so a double request cannot create two invitations.
            Person::query()->whereKey($holder->id)->lockForUpdate()->first();

            $open = PatientMandate::query()->open()
                ->where('person_id', $holder->id)
                ->where('sales_lead_id', $data['sale_id'])
                ->where('recipient_email', $email)
                ->first();

            if ($open !== null) {
                $same = $open->permissions === $permissions && $open->can_act === $canAct
                    && $open->valid_until?->getTimestamp() === $validUntil?->getTimestamp();
                abort_unless($same, 409, 'Deze persoon heeft al een machtiging of uitnodiging voor dit dossier. Trek die eerst in.');

                return ['mandate' => $open, 'created' => false];
            }

            // Before counting, so an outage does not use up the invitations of the day; after it, so the limit also
            // holds for new accounts.
            $account = $this->recipientAccounts->lookup($email);
            $this->countInvitation($holder);
            $newAccount = $account['exists'] ? null : $this->recipientAccounts->create($email, $data['name'], $account['keycloak_user_id']);

            $mandate = PatientMandate::query()->create([
                'person_id'               => $holder->id,
                'sales_lead_id'           => $data['sale_id'],
                'address_book_contact_id' => $data['contact_id'] ?? null,
                'recipient_name'          => $data['name'],
                'recipient_email'         => $email,
                'purpose'                 => $data['purpose'],
                'permissions'             => $permissions,
                'can_act'                 => $canAct,
                'valid_until'             => $validUntil,
                ...$this->tokenColumns($token),
            ]);
            $this->log($mandate, 'uitnodiging verstuurd', $this->portalActor($mandate, $holder), PatientAccessEvent::Invitation, PatientAccessOutcome::Sent);

            if ($newAccount !== null) {
                $this->logAccountCreated($newAccount['person'], $mandate);
            }

            // ponytail: Keycloak and SMTP inside the transaction hold the lock; a failure then leaves no invitation
            // without a link, and the Keycloak account of a failed attempt is reused by the next one.
            $this->mail($mandate, $holder, $token, $newAccount['activation_url'] ?? null);

            return ['mandate' => $mandate, 'created' => true];
        });
    }

    /**
     * New token and mail for a pending or lapsed invitation; the previous link stops working.
     */
    public function resend(Person $holder, string $mandateId): PatientMandate
    {
        $token = Str::random(64);

        return $this->changeOwn($holder, $mandateId, function (PatientMandate $mandate) use ($holder, $token) {
            $lapsed = $mandate->status() === PatientMandateStatus::Expired && $mandate->accepted_at === null
                && ($mandate->valid_until === null || $mandate->valid_until->isFuture());
            abort_unless($lapsed || $mandate->status() === PatientMandateStatus::Pending, 409, 'Deze uitnodiging staat niet meer open.');

            $other = PatientMandate::query()->open()->whereKeyNot($mandate->id)
                ->where($mandate->only(['person_id', 'sales_lead_id', 'recipient_email']));
            abort_if($other->exists(), 409, 'Deze persoon heeft al een machtiging of uitnodiging voor dit dossier.');

            $this->countInvitation($holder);
            $mandate->update($this->tokenColumns($token));
            $this->log($mandate, 'uitnodiging opnieuw verstuurd', $this->portalActor($mandate, $holder), PatientAccessEvent::Invitation, PatientAccessOutcome::Resent);
            $this->mail($mandate, $holder, $token);
        });
    }

    public function cancel(Person $holder, string $mandateId): PatientMandate
    {
        return $this->changeOwn($holder, $mandateId, fn (PatientMandate $mandate) => $this->cancelInvitation($mandate, $this->portalActor($mandate, $holder)));
    }

    /**
     * Cancels an invitation of the patient on behalf of the patient, by a staff member in the CRM (ticket #795). The same
     * rules and lock as {@see self::cancel()}; the staff member is the actor on the logbook.
     */
    public function cancelByStaff(Person $holder, string $mandateId, User $staff): PatientMandate
    {
        return $this->changeOwn($holder, $mandateId, fn (PatientMandate $mandate) => $this->cancelInvitation($mandate, $this->staffActor($staff)));
    }

    /**
     * Switches the financial right of a pending or active mandate on or off; only the patient who gave it. The same value
     * again changes and logs nothing. Read only: the right never allows paying or changing anything.
     */
    public function updateFinancial(Person $holder, string $mandateId, bool $financial): PatientMandate
    {
        return $this->changeOwn($holder, $mandateId, function (PatientMandate $mandate) use ($holder, $financial) {
            abort_unless($mandate->status()->isOpen(), 409, 'Deze machtiging is niet meer actief.');

            $old = $mandate->permissions;
            $new = array_values(array_intersect(PatientSaleAccess::SCOPES, $financial
                ? [...$old, PatientSaleAccess::SCOPE_FINANCIAL]
                : array_diff($old, [PatientSaleAccess::SCOPE_FINANCIAL])));

            if ($new === $old) {
                return;
            }

            if (! in_array(PatientSaleAccess::SCOPE_DOSSIER, $new, true)) {
                throw ValidationException::withMessages(['financial' => 'Financiële gegevens kunnen alleen samen met het dossier worden gedeeld.']);
            }

            $mandate->update(['permissions' => $new]);
            $this->log($mandate, $financial ? 'financiële gegevens gedeeld' : 'financiële gegevens niet meer gedeeld', $this->portalActor($mandate, $holder),
                PatientAccessEvent::MandateChanged, PatientAccessOutcome::Success, previousPermissions: $old);
        });
    }

    /**
     * Ends an accepted mandate at once, by the patient or by the delegate. Every delegate call reads the mandate again.
     */
    public function revoke(Person $actor, string $mandateId): PatientMandate
    {
        $this->findForParty($actor, $mandateId);

        return $this->change(['id' => $this->id($mandateId)], fn (PatientMandate $mandate) => $this->revokeMandate($mandate, $this->portalActor($mandate, $actor)));
    }

    /**
     * Ends a mandate the patient gave, on behalf of the patient, by a staff member in the CRM (ticket #795). Only mandates
     * given by `$holder`; a received mandate or one of someone else is a 404. The same rules and lock as
     * {@see self::revoke()}; the staff member is the actor on the logbook.
     */
    public function revokeByStaff(Person $holder, string $mandateId, User $staff): PatientMandate
    {
        return $this->changeOwn($holder, $mandateId, fn (PatientMandate $mandate) => $this->revokeMandate($mandate, $this->staffActor($staff)));
    }

    /**
     * Pending invitations and active mandates the person gave, and active mandates the person received, for the CRM
     * (ticket #795). Fixed number of queries, whatever the number of rows.
     *
     * @return array{given: Collection<int, PatientMandate>, received: Collection<int, PatientMandate>}
     */
    public function openFor(Person $person): array
    {
        return [
            'given'    => PatientMandate::query()->open()->where('person_id', $person->id)->with('salesLead')->orderByDesc('id')->get(),
            'received' => PatientMandate::query()->active()->where('recipient_person_id', $person->id)->with(['person', 'salesLead'])->orderByDesc('id')->get(),
        ];
    }

    /**
     * Ends every mandate the patient gave, because the portal account of the patient is revoked: active mandates are
     * revoked and open (also lapsed) invitations cancelled, for good. Called by both paths that revoke an account
     * without model events (DeletePortalAccountAction and PersonObserver); a new account does not bring them back.
     */
    public function endAllGivenBy(Person $holder): void
    {
        $actor = $this->staffOrSystemActor();

        PatientMandate::query()->where('person_id', $holder->id)->whereNull(['cancelled_at', 'declined_at', 'revoked_at'])
            ->orderBy('id')->pluck('id')
            ->each(fn (int $id) => $this->change(['id' => $id], function (PatientMandate $mandate) use ($actor) {
                if ($mandate->cancelled_at !== null || $mandate->declined_at !== null || $mandate->revoked_at !== null) {
                    return;
                }

                if ($mandate->accepted_at === null) {
                    $mandate->update(['cancelled_at' => now()]);
                    $this->log($mandate, 'uitnodiging geannuleerd (portaalaccount ingetrokken)', $actor, PatientAccessEvent::Invitation, PatientAccessOutcome::Cancelled);
                } elseif ($mandate->status() === PatientMandateStatus::Active) {
                    $mandate->update(['revoked_at' => now()]);
                    $this->log($mandate, 'ingetrokken (portaalaccount ingetrokken)', $actor, PatientAccessEvent::MandateRevoked, PatientAccessOutcome::Success);
                }
            }));
    }

    /**
     * Mails the patient once per term of `reminder_interval_months` after acceptance (calendar days in the app
     * timezone) about each active mandate. A missed term gives one mail, not one per term. Called daily by
     * `patient-portal:mandate-reminders`.
     *
     * @return int The number of reminders handled (also those not mailed for lack of an address).
     */
    public function sendDueReminders(): int
    {
        $handled = 0;

        PatientMandate::query()->active()->select('id')->chunkById(200, function (Collection $mandates) use (&$handled) {
            foreach ($mandates as $row) {
                $handled += (int) $this->remind($row->id);
            }
        });

        return $handled;
    }

    /**
     * The start (local, start of day) of the last reminder term that has begun, or null within the first term.
     */
    public function reminderDueSince(PatientMandate $mandate, CarbonImmutable $today): ?CarbonImmutable
    {
        $timezone = config('app.timezone');
        $start = $mandate->accepted_at->setTimezone($timezone)->startOfDay();
        $today = $today->setTimezone($timezone)->startOfDay();
        $interval = max(1, (int) config('patient_portal.mandates.reminder_interval_months'));
        $due = null;

        for ($term = 1; ($next = $start->addMonthsNoOverflow($term * $interval))->lessThanOrEqualTo($today); $term++) {
            $due = $next;
        }

        return $due;
    }

    /**
     * The open invitation of a token, for the invited account only. Also returns the mandate to the person who already
     * accepted it with this token, so a repeated accept gives the same answer.
     */
    public function invitationFor(Person $recipient, string $accountEmail, #[SensitiveParameter] string $token, bool $emailVerified = true): PatientMandate
    {
        $mandate = PatientMandate::query()->with('person')->where('token_hash', hash('sha256', $token))->first();

        $this->assertInvited($mandate, $recipient, $accountEmail, $emailVerified);

        return $mandate;
    }

    public function accept(Person $recipient, string $accountEmail, #[SensitiveParameter] string $token, bool $emailVerified = true): PatientMandate
    {
        return $this->change(['token_hash' => hash('sha256', $token)], function (PatientMandate $mandate) use ($recipient, $accountEmail, $emailVerified) {
            $this->assertInvited($mandate, $recipient, $accountEmail, $emailVerified);

            if ($mandate->accepted_at !== null) {
                return;
            }

            $mandate->update(['accepted_at' => now(), 'recipient_person_id' => $recipient->id]);
            $this->log($mandate, 'geaccepteerd', $this->portalActor($mandate, $recipient), PatientAccessEvent::MandateGranted, PatientAccessOutcome::Success);
        });
    }

    public function decline(Person $recipient, string $accountEmail, #[SensitiveParameter] string $token, bool $emailVerified = true): void
    {
        $this->change(['token_hash' => hash('sha256', $token)], function (PatientMandate $mandate) use ($recipient, $accountEmail, $emailVerified) {
            $this->assertInvited($mandate, $recipient, $accountEmail, $emailVerified);
            abort_if($mandate->accepted_at !== null, 409, 'Deze uitnodiging is al geaccepteerd.');
            $mandate->update(['declined_at' => now()]);
            $this->log($mandate, 'uitnodiging afgewezen', $this->portalActor($mandate, $recipient), PatientAccessEvent::Invitation, PatientAccessOutcome::Declined);
        });
    }

    /**
     * The mandate for a call of the delegate, or null when it gives no access now: not accepted, ended, of someone else,
     * or the patient is no longer on the sale or no longer has a portal account.
     */
    public function activeFor(Person $delegate, string $mandateId): ?PatientMandate
    {
        $mandate = ctype_digit($mandateId)
            ? PatientMandate::query()->active()->with('person')->where('recipient_person_id', $delegate->id)->find((int) $mandateId)
            : null;

        return $mandate !== null
            && filled($mandate->person?->keycloak_user_id)
            && SalesLead::query()->forPerson($mandate->person)->whereKey($mandate->sales_lead_id)->exists()
                ? $mandate
                : null;
    }

    /**
     * Who did something on behalf of the patient; without it the CRM would show the patient as the actor.
     *
     * @param  string  $objectCategory  one of {@see self::OBJECT_CATEGORIES}
     */
    public function logDelegateAction(PatientMandate $mandate, string $what, string $objectCategory, int $objectId): void
    {
        $this->log($mandate, $what, $this->portalActor($mandate, $mandate->recipient), PatientAccessEvent::Changed, PatientAccessOutcome::Success, [
            'category' => $objectCategory,
            'id'       => $objectId,
        ]);
    }

    /**
     * Records a view or download by a delegate, or a delegate call refused on the rights of the mandate, as a restricted
     * audit (level 3, NEN 7513: a third party sees the dossier). The one place that decides this; called by
     * {@see AuthorizePatientMandate} for every delegate call. Views by the patient and normal views by staff are
     * not recorded (CLAUDE.md, Audit en logboek).
     *
     * No foreign key to the person: the views would flood the logbook of the patient. The subject is the patient in
     * `additional.subject_type` / `subject_id`. Ids only, never a document name, message text, purpose or IP in the
     * patient-facing history.
     *
     * @param  array{category: string, id: int|null}  $object
     */
    public function recordDelegateAccess(PatientMandate $mandate, PatientAccessEvent $event, PatientAccessOutcome $outcome, array $object): Activity
    {
        $what = match (true) {
            $outcome === PatientAccessOutcome::Denied => 'geweigerd',
            $event === PatientAccessEvent::Downloaded => 'gedownload',
            default                                   => 'ingezien',
        };
        $subject = self::OBJECT_LABELS[$object['category']] ?? $object['category'];

        return Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => "Machtiging {$mandate->recipient_name}: {$subject}".($object['id'] !== null ? " {$object['id']}" : '')." {$what}",
            'additional' => [
                'audit'          => Activity::AUDIT_MANDATE_ACCESS,
                'category'       => 'Machtiging',
                'subject_type'   => InsuranceAuditLogger::SUBJECT_PERSON,
                'subject_id'     => $mandate->person_id,
                'event'          => $event->value,
                'outcome'        => $outcome->value,
                'object'         => $object,
                'mandate_id'     => $mandate->id,
                'sales_lead_id'  => $mandate->sales_lead_id,
                'recipient_name' => $mandate->recipient_name,
                'permissions'    => $mandate->permissions,
                'can_act'        => $mandate->can_act,
                'valid_until'    => $mandate->valid_until?->toIso8601String(),
                'actor'          => ['type' => 'patient_portal', 'person_id' => $mandate->recipient_person_id],
                'channel'        => 'api',
                'ip'             => request()->ip(),
                'occurred_at'    => now('UTC')->toIso8601String(),
            ],
        ]));
    }

    /**
     * @param  array{type: string, person_id?: int, user_id?: int, name: string}  $actor
     */
    private function cancelInvitation(PatientMandate $mandate, array $actor): void
    {
        if ($mandate->status() === PatientMandateStatus::Cancelled) {
            return;
        }

        abort_if($mandate->accepted_at !== null || $mandate->declined_at !== null, 409, 'Deze uitnodiging staat niet meer open.');
        $mandate->update(['cancelled_at' => now()]);
        $this->log($mandate, 'uitnodiging geannuleerd', $actor, PatientAccessEvent::Invitation, PatientAccessOutcome::Cancelled);
    }

    /**
     * @param  array{type: string, person_id?: int, user_id?: int, name: string}  $actor
     */
    private function revokeMandate(PatientMandate $mandate, array $actor): void
    {
        if ($mandate->revoked_at !== null) {
            return;
        }

        abort_if($mandate->accepted_at === null, 409, 'Deze uitnodiging is nog niet geaccepteerd. Annuleer de uitnodiging.');
        $mandate->update(['revoked_at' => now()]);
        $this->log($mandate, 'ingetrokken', $actor, PatientAccessEvent::MandateRevoked, PatientAccessOutcome::Success);
    }

    /**
     * @param  Closure(PatientMandate): void  $change
     */
    private function changeOwn(Person $holder, string $mandateId, Closure $change): PatientMandate
    {
        return $this->change(['id' => $this->id($mandateId), 'person_id' => $holder->id], $change);
    }

    /**
     * Locks the mandate, so accept, decline, cancel and revoke at the same moment cannot overwrite each other.
     *
     * @param  array<string, int|string>  $where
     * @param  Closure(PatientMandate): void  $change
     */
    private function change(array $where, Closure $change): PatientMandate
    {
        return DB::transaction(function () use ($where, $change) {
            $mandate = PatientMandate::query()->where($where)->lockForUpdate()->firstOrFail();
            $change($mandate);

            return $mandate;
        });
    }

    /**
     * Unknown, lapsed, used or cancelled tokens give one and the same 404. Another or an unverified address: 403.
     */
    private function assertInvited(?PatientMandate $mandate, Person $recipient, string $accountEmail, bool $emailVerified = true): void
    {
        $status = $mandate?->status();
        $usable = $status === PatientMandateStatus::Pending
            || ($status === PatientMandateStatus::Active && $mandate->recipient_person_id === $recipient->id);
        abort_unless($usable, 404);

        abort_unless(
            $mandate->recipient_email === EmailNormalizer::normalize($accountEmail) && $mandate->person_id !== $recipient->id,
            403,
            'Deze uitnodiging hoort bij een ander account.',
        );
        abort_unless($emailVerified, 403, 'Bevestig eerst het e-mailadres van uw account.');
    }

    private function remind(int $mandateId): bool
    {
        return DB::transaction(function () use ($mandateId) {
            $mandate = PatientMandate::query()->active()->with('person')->lockForUpdate()->find($mandateId);
            $due = $mandate !== null ? $this->reminderDueSince($mandate, CarbonImmutable::now()) : null;

            if ($due === null || ($mandate->last_reminded_at !== null && $mandate->last_reminded_at->greaterThanOrEqualTo($due))) {
                return false;
            }

            $mandate->update(['last_reminded_at' => now()]);
            $this->mailService->sendMandateReminder($mandate);

            return true;
        });
    }

    private function countInvitation(Person $holder): void
    {
        $key = "patient-mandate-invitation:{$holder->id}";

        abort_unless(
            RateLimiter::attempt($key, (int) config('patient_portal.mandates.max_invitations_per_day'), fn () => true, 86400),
            429,
            'U hebt vandaag het maximale aantal uitnodigingen verstuurd.',
        );
    }

    /**
     * @return array{token_hash: string, invitation_expires_at: CarbonImmutable}
     */
    private function tokenColumns(#[SensitiveParameter] string $token): array
    {
        return [
            'token_hash'            => hash('sha256', $token),
            'invitation_expires_at' => CarbonImmutable::now()->addDays((int) config('patient_portal.mandates.invitation_valid_days')),
        ];
    }

    private function mail(PatientMandate $mandate, Person $holder, #[SensitiveParameter] string $token, #[SensitiveParameter] ?string $activationUrl = null): void
    {
        $this->mailService->sendMandateInvitation($mandate, (string) $holder->name, rtrim((string) config('services.portal.patient.web_url'), '/')
            .config('patient_portal.mandates.accept_path').'?token='.$token, $activationUrl);
    }

    /**
     * The account the CRM made for the invited person, on the logbook of that person. Ids only.
     */
    private function logAccountCreated(Person $recipient, PatientMandate $mandate): void
    {
        $this->activityRepository->createSystem([
            'title'      => 'Portaalaccount aangemaakt voor een uitnodiging als gemachtigde',
            'person_id'  => $recipient->id,
            'additional' => [
                'category'              => 'Machtiging',
                'invited_for_mandate'   => $mandate->id,
                'invited_by_person_id'  => $mandate->person_id,
                'actor'                 => ['type' => self::ACTOR_SYSTEM, 'name' => 'Systeem'],
            ],
        ]);
    }

    /**
     * The patient or the delegate of the mandate, as actor of a record.
     *
     * @return array{type: string, person_id: int, name: string}
     */
    private function portalActor(PatientMandate $mandate, Person $person): array
    {
        return [
            'type'      => $person->id === $mandate->person_id ? self::ACTOR_PATIENT : self::ACTOR_DELEGATE,
            'person_id' => $person->id,
            'name'      => (string) $person->name,
        ];
    }

    /**
     * The logged-in staff member, or the system (console, job) when nobody is logged in.
     *
     * @return array{type: string, user_id?: int, name: string}
     */
    private function staffOrSystemActor(): array
    {
        $user = auth()->guard('user')->user();

        return $user instanceof User ? $this->staffActor($user) : ['type' => self::ACTOR_SYSTEM, 'name' => 'Systeem'];
    }

    /**
     * A staff member as actor: the name is for the CRM logbook only; the patient sees "Medewerker Privatescan" or
     * "Medewerker Herniapoli" ({@see PatientAccessHistoryService}).
     *
     * @return array{type: string, user_id: int, name: string}
     */
    private function staffActor(User $user): array
    {
        return ['type' => self::ACTOR_STAFF, 'user_id' => (int) $user->getKey(), 'name' => (string) $user->name];
    }

    /**
     * A record on the logbook of the patient. The name and rights of that moment are in it, so it stays readable after
     * the mandate is gone. Never the purpose, address, token or link.
     *
     * @param  array{type: string, person_id?: int, user_id?: int, name: string}  $actor
     * @param  array{category: string, id: int}|null  $object
     * @param  list<string>|null  $previousPermissions  Set when the rights changed.
     */
    private function log(PatientMandate $mandate, string $what, array $actor, PatientAccessEvent $event, PatientAccessOutcome $outcome, ?array $object = null, ?array $previousPermissions = null): void
    {
        $this->activityRepository->createSystem([
            'title'      => "Machtiging {$mandate->recipient_name}: {$what}",
            'person_id'  => $mandate->person_id,
            // The logbook shows the staff member by this column; a portal or system actor has none.
            'user_id'    => $actor['user_id'] ?? null,
            'additional' => array_filter([
                'event'                => $event->value,
                'outcome'              => $outcome->value,
                'object'               => $object ?? ['category' => self::OBJECT_MANDATE, 'id' => $mandate->id],
                'recipient_name'       => $mandate->recipient_name,
                'mandate_id'           => $mandate->id,
                'sales_lead_id'        => $mandate->sales_lead_id,
                'permissions'          => $mandate->permissions,
                'previous_permissions' => $previousPermissions,
                'can_act'              => $mandate->can_act,
                'valid_until'          => $mandate->valid_until?->toIso8601String(),
                'actor'                => $actor,
            ], fn (mixed $value) => $value !== null),
        ]);
    }

    private function id(string $mandateId): int
    {
        abort_unless(ctype_digit($mandateId), 404);

        return (int) $mandateId;
    }
}
