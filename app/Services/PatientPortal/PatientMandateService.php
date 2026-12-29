<?php

namespace App\Services\PatientPortal;

use App\Enums\PatientMandateStatus;
use App\Models\PatientAddressBookContact;
use App\Models\PatientMandate;
use App\Models\SalesLead;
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
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

/**
 * Invitations and mandates of the patient portal (ticket PatientPortaal 23).
 *
 * - Only the patient of a sale gives access to it, for one sale per mandate and never more than read (and optionally
 *   act) within the chosen scopes. A delegate cannot pass access on: the mandate routes are not in the delegate group.
 * - No access before the invited person accepts: with the token from the mail and logged in with the invited address.
 * - No mandates by or for minors or guardians until there is a policy; an unknown date of birth counts as not allowed.
 * - Every change is a system activity on the patient, with the acting person, never the purpose or address.
 */
class PatientMandateService
{
    private const MINIMUM_AGE = 18;

    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly CrmMailService $mailService,
        private readonly PatientOwnUploadService $ownUploadService,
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
     * Creates the invitation and mails it. The same request again returns the open mandate without a second mail; other
     * rights for the same recipient and sale need a revoke or cancel first (409).
     *
     * @param  array{sale_id: int, name?: string, email?: string, purpose: string, permissions: list<string>, can_act?: bool, valid_until?: string|null, contact_id?: int|null}  $data
     * @return array{mandate: PatientMandate, created: bool}
     */
    public function invite(Person $holder, array $data): array
    {
        $this->assertAdult($holder);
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
        $validUntil = isset($data['valid_until'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $data['valid_until'], config('app.timezone'))->endOfDay()
            : CarbonImmutable::now()->addMonths((int) config('patient_portal.mandates.max_months'))->endOfDay();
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
                    && (! isset($data['valid_until']) || $open->valid_until->isSameDay($validUntil));
                abort_unless($same, 409, 'Deze persoon heeft al een machtiging of uitnodiging voor dit dossier. Trek die eerst in.');

                return ['mandate' => $open, 'created' => false];
            }

            $this->countInvitation($holder);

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
            $this->log($mandate, 'uitnodiging verstuurd', $holder);
            // ponytail: SMTP inside the transaction holds the lock; a failed mail then leaves no invitation without a link.
            $this->mail($mandate, $holder, $token);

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
            $lapsed = $mandate->status() === PatientMandateStatus::Expired && $mandate->accepted_at === null && $mandate->valid_until->isFuture();
            abort_unless($lapsed || $mandate->status() === PatientMandateStatus::Pending, 409, 'Deze uitnodiging staat niet meer open.');

            $other = PatientMandate::query()->open()->whereKeyNot($mandate->id)
                ->where($mandate->only(['person_id', 'sales_lead_id', 'recipient_email']));
            abort_if($other->exists(), 409, 'Deze persoon heeft al een machtiging of uitnodiging voor dit dossier.');

            $this->countInvitation($holder);
            $mandate->update($this->tokenColumns($token));
            $this->log($mandate, 'uitnodiging opnieuw verstuurd', $holder);
            $this->mail($mandate, $holder, $token);
        });
    }

    public function cancel(Person $holder, string $mandateId): PatientMandate
    {
        return $this->changeOwn($holder, $mandateId, function (PatientMandate $mandate) use ($holder) {
            if ($mandate->status() === PatientMandateStatus::Cancelled) {
                return;
            }

            abort_if($mandate->accepted_at !== null || $mandate->declined_at !== null, 409, 'Deze uitnodiging staat niet meer open.');
            $mandate->update(['cancelled_at' => now()]);
            $this->log($mandate, 'uitnodiging geannuleerd', $holder);
        });
    }

    /**
     * Ends an accepted mandate at once, by the patient or by the delegate. Every delegate call reads the mandate again.
     */
    public function revoke(Person $actor, string $mandateId): PatientMandate
    {
        $this->findForParty($actor, $mandateId);

        return $this->change(['id' => $this->id($mandateId)], function (PatientMandate $mandate) use ($actor) {
            if ($mandate->revoked_at !== null) {
                return;
            }

            abort_if($mandate->accepted_at === null, 409, 'Deze uitnodiging is nog niet geaccepteerd. Annuleer de uitnodiging.');
            $mandate->update(['revoked_at' => now()]);
            $this->log($mandate, 'ingetrokken', $actor);
        });
    }

    /**
     * The open invitation of a token, for the invited account only. Also returns the mandate to the person who already
     * accepted it with this token, so a repeated accept gives the same answer.
     */
    public function invitationFor(Person $recipient, string $accountEmail, #[SensitiveParameter] string $token): PatientMandate
    {
        $mandate = PatientMandate::query()->with('person')->where('token_hash', hash('sha256', $token))->first();

        $this->assertInvited($mandate, $recipient, $accountEmail);

        return $mandate;
    }

    public function accept(Person $recipient, string $accountEmail, #[SensitiveParameter] string $token): PatientMandate
    {
        return $this->change(['token_hash' => hash('sha256', $token)], function (PatientMandate $mandate) use ($recipient, $accountEmail) {
            $this->assertInvited($mandate, $recipient, $accountEmail);

            if ($mandate->accepted_at !== null) {
                return;
            }

            $this->assertAdult($recipient);
            $mandate->update(['accepted_at' => now(), 'recipient_person_id' => $recipient->id]);
            $this->log($mandate, 'geaccepteerd', $recipient);
        });
    }

    public function decline(Person $recipient, string $accountEmail, #[SensitiveParameter] string $token): void
    {
        $this->change(['token_hash' => hash('sha256', $token)], function (PatientMandate $mandate) use ($recipient, $accountEmail) {
            $this->assertInvited($mandate, $recipient, $accountEmail);
            abort_if($mandate->accepted_at !== null, 409, 'Deze uitnodiging is al geaccepteerd.');
            $mandate->update(['declined_at' => now()]);
            $this->log($mandate, 'uitnodiging afgewezen', $recipient);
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
     */
    public function logDelegateAction(PatientMandate $mandate, string $what): void
    {
        $this->log($mandate, $what, $mandate->recipient);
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
     * Unknown, lapsed, used or cancelled tokens give one and the same 404.
     */
    private function assertInvited(?PatientMandate $mandate, Person $recipient, string $accountEmail): void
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
    }

    private function assertAdult(Person $person): void
    {
        if ($person->date_of_birth === null || $person->date_of_birth->age < self::MINIMUM_AGE) {
            throw ValidationException::withMessages([
                'person' => 'Een machtiging kan alleen tussen personen van 18 jaar en ouder met een bekende geboortedatum. Neem contact met ons op.',
            ]);
        }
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

    private function mail(PatientMandate $mandate, Person $holder, #[SensitiveParameter] string $token): void
    {
        $this->mailService->sendMandateInvitation($mandate, (string) $holder->name, rtrim((string) config('services.portal.patient.web_url'), '/')
            .config('patient_portal.mandates.accept_path').'?token='.$token);
    }

    private function log(PatientMandate $mandate, string $what, Person $actor): void
    {
        $this->activityRepository->createSystem([
            'title'      => "Machtiging {$mandate->recipient_name}: {$what}",
            'person_id'  => $mandate->person_id,
            'additional' => [
                'mandate_id'    => $mandate->id,
                'sales_lead_id' => $mandate->sales_lead_id,
                'permissions'   => $mandate->permissions,
                'can_act'       => $mandate->can_act,
                'valid_until'   => $mandate->valid_until->toIso8601String(),
                'actor'         => ['type' => 'patient_portal', 'person_id' => $actor->id, 'name' => $actor->name],
            ],
        ]);
    }

    private function id(string $mandateId): int
    {
        abort_unless(ctype_digit($mandateId), 404);

        return (int) $mandateId;
    }
}
