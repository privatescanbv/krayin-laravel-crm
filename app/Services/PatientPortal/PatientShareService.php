<?php

namespace App\Services\PatientPortal;

use App\Enums\ActivityType;
use App\Enums\PatientAccessEvent;
use App\Enums\PatientAccessOutcome;
use App\Enums\PatientShareStatus;
use App\Models\PatientAddressBookContact;
use App\Models\PatientShare;
use App\Services\Insurance\InsuranceAuditLogger;
use App\Services\Mail\CrmMailService;
use App\Support\EmailNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;

/**
 * Shares of the patient portal (ticket PatientPortaal 26): a patient shares single published documents with a
 * self-chosen recipient (GP, specialist, partner, family member or anyone else), who opens them without an account.
 *
 * - What can be shared is one rule ({@see self::shareableFiles()}): a file activity published to this patient, visible
 *   in the portal, of a type in `patient_portal.shares.document_types` (default deny). Every view and download by the
 *   recipient checks that rule, the share, the access and the actions again, so a withdrawn publication or type also
 *   ends access through a share. The shared version is the file (activity_files row); a new file is not shared.
 * - The recipient opens the link (token from the mail), asks for a one-time code that is mailed to the stored address,
 *   and with that code gets a short-lived access token. Link token, code and access token are stored only as hash.
 * - A share only gives view and/or download of its documents, never the dossier, other documents or any change. It
 *   works only while the patient has a portal account (the same rule as for mandates).
 * - Created and revoked: a system activity on the patient. Code mails, access, views, downloads and refusals by the
 *   recipient: restricted audit `share_access` without entity foreign key (level 3, NEN 7513: a third party sees medical
 *   documents), always recorded. Never the purpose, address, token, code or a document title.
 */
class PatientShareService
{
    public const OBJECT_SHARE = 'share';

    public const ACTOR_PATIENT = 'patient';

    public const ACTOR_RECIPIENT = 'share_recipient';

    public const INVALID_CODE = 'De code is onjuist, al gebruikt of verlopen. Vraag een nieuwe code aan.';

    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly CrmMailService $mailService,
    ) {}

    /**
     * The files this patient can share now: the one rule for creating, `is_shareable`, availability and every view or
     * download by a recipient.
     *
     * @return Builder<ActivityFile>
     */
    public function shareableFiles(Person $person): Builder
    {
        $types = array_values(array_filter((array) config('patient_portal.shares.document_types', []), 'is_string'));

        return ActivityFile::query()->whereHas('activity', fn (Builder $activity) => $activity
            ->ofType(ActivityType::FILE)
            ->publishedToPortalForPerson($person)
            ->visibleInPatientPortal()
            ->whereHas('documentType', fn (Builder $type) => $type->whereIn('key', $types)));
    }

    /**
     * @param  list<int>  $fileIds
     * @return list<int>
     */
    public function shareableIds(Person $person, array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }

        return $this->shareableFiles($person)->whereIn('activity_files.id', $fileIds)->pluck('activity_files.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Shares of the patient, newest first.
     *
     * @param  array{status?: string, sale_id?: int|string, document_id?: int|string, per_page?: int|string}  $filters
     */
    public function listFor(Person $person, array $filters): LengthAwarePaginator
    {
        $shares = PatientShare::query()
            ->where('person_id', $person->id)
            ->when(isset($filters['status']), fn (Builder $query) => $query->withStatus(PatientShareStatus::from($filters['status'])))
            ->when(isset($filters['sale_id']), fn (Builder $query) => $query->whereHas('documents', fn (Builder $documents) => $documents->where('sales_lead_id', (int) $filters['sale_id'])))
            ->when(isset($filters['document_id']), fn (Builder $query) => $query->whereHas('documents', fn (Builder $documents) => $documents->where('activity_file_id', (int) $filters['document_id'])))
            ->with('documents.file.activity')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15));

        $this->withAvailability($person, $shares->getCollection());

        return $shares;
    }

    public function findOwn(Person $person, string $shareId): PatientShare
    {
        $share = PatientShare::query()->where('person_id', $person->id)->with('documents.file.activity')->findOrFail($this->id($shareId));
        $this->withAvailability($person, collect([$share]));

        return $share;
    }

    /**
     * Creates the share and mails the recipient a neutral invitation. The same request (recipient, documents, actions and
     * a given end) for an active share returns that share without a second mail.
     *
     * @param  array{document_ids: list<int>, name?: string, email?: string, contact_id?: int|null, purpose?: string|null, actions: list<string>, valid_until?: string|null}  $data
     * @return array{share: PatientShare, created: bool}
     */
    public function create(Person $holder, array $data): array
    {
        if (isset($data['contact_id'])) {
            // A copy of the contact, so changing the address book later never changes who has access.
            $data = PatientAddressBookContact::query()->where('person_id', $holder->id)->findOrFail($data['contact_id'])->only(['name', 'email']) + $data;
        }

        $email = (string) EmailNormalizer::normalize($data['email']);
        $actions = array_values(array_intersect(PatientShare::ACTIONS, $data['actions']));
        $explicitEnd = isset($data['valid_until']);
        $validUntil = $this->validUntil($data['valid_until'] ?? null);
        $fileIds = array_map('intval', $data['document_ids']);
        $token = Str::random(64);

        $result = DB::transaction(function () use ($holder, $data, $email, $actions, $explicitEnd, $validUntil, $fileIds, $token) {
            // One at a time per patient, so a double request cannot create two shares.
            Person::query()->whereKey($holder->id)->lockForUpdate()->first();

            $files = $this->shareableFiles($holder)->whereIn('activity_files.id', $fileIds)->with('activity')->get()->keyBy('id');
            $refused = collect($fileIds)->reject(fn (int $id) => $files->has($id))
                ->mapWithKeys(fn (int $id, int $index) => ["document_ids.{$index}" => 'Dit document kan niet worden gedeeld.']);

            if ($refused->isNotEmpty()) {
                throw ValidationException::withMessages($refused->all());
            }

            $same = PatientShare::query()->active()->where('person_id', $holder->id)->where('recipient_email', $email)
                ->with('documents')->orderByDesc('id')->get()
                ->first(fn (PatientShare $share) => $share->actions === $actions
                    && $share->documents->pluck('activity_file_id')->sort()->values()->all() === collect($fileIds)->sort()->values()->all()
                    && (! $explicitEnd || $share->valid_until->getTimestamp() === $validUntil->getTimestamp()));

            if ($same !== null) {
                return ['share' => $same, 'created' => false];
            }

            $this->countShare($holder);

            $share = PatientShare::query()->create([
                'person_id'               => $holder->id,
                'address_book_contact_id' => $data['contact_id'] ?? null,
                'recipient_name'          => $data['name'],
                'recipient_email'         => $email,
                'purpose'                 => $data['purpose'] ?? null,
                'actions'                 => $actions,
                'token_hash'              => hash('sha256', $token),
                'valid_until'             => $validUntil,
                'confirmed_at'            => CarbonImmutable::now('UTC'),
            ]);

            foreach ($fileIds as $fileId) {
                $activity = $files[$fileId]->activity;
                $share->documents()->create([
                    'activity_file_id' => $fileId,
                    'activity_id'      => $activity->id,
                    'sales_lead_id'    => $activity->sales_lead_id ?? $activity->order?->sales_lead_id,
                ]);
            }

            $share->load('documents');
            $this->log($share, 'gedeeld', $this->patientActor($holder), PatientAccessEvent::ShareGranted);

            // ponytail: SMTP inside the transaction: a failed mail leaves no share without a link.
            $this->mailService->sendShareInvitation($share, (string) $holder->name, rtrim((string) config('services.portal.patient.web_url'), '/')
                .config('patient_portal.shares.open_path').'?token='.$token);

            return ['share' => $share, 'created' => true];
        });

        $result['share'] = $this->findOwn($holder, (string) $result['share']->id);

        return $result;
    }

    /**
     * Ends a share at once; the link, the code and any access token stop working. Repeating changes and logs nothing.
     */
    public function revoke(Person $holder, string $shareId): PatientShare
    {
        return $this->revokeAs($holder, $shareId, $this->patientActor($holder));
    }

    /**
     * Ends a share of the patient on behalf of the patient, by a staff member in the CRM (ticket #795). The same rules
     * and lock as {@see self::revoke()}; the staff member is the actor on the logbook.
     */
    public function revokeByStaff(Person $holder, string $shareId, User $staff): PatientShare
    {
        return $this->revokeAs($holder, $shareId, [
            'type'    => PatientMandateService::ACTOR_STAFF,
            'user_id' => (int) $staff->getKey(),
            'name'    => (string) $staff->name,
        ]);
    }

    /**
     * Active shares of the person with their files, for the CRM (ticket #795). Fixed number of queries.
     *
     * @return Collection<int, PatientShare>
     */
    public function activeFor(Person $person): Collection
    {
        return PatientShare::query()->active()->where('person_id', $person->id)->with('documents.file')->orderByDesc('id')->get();
    }

    /**
     * Mails a new one-time code to the stored address of the recipient when the link works; the address in a request is
     * never used. The caller always gets the same answer, so it never tells whether a link exists. A previous code
     * stops working. Limited per link (also an unknown one) per hour.
     */
    public function requestCode(#[SensitiveParameter] string $token): void
    {
        $hash = hash('sha256', $token);

        abort_unless(
            RateLimiter::attempt("patient-share-code:{$hash}", (int) config('patient_portal.shares.max_code_requests_per_hour'), fn () => true, 3600),
            429,
            'U hebt te vaak een code aangevraagd. Probeer het over een uur opnieuw.',
        );

        DB::transaction(function () use ($hash) {
            $share = PatientShare::query()->with('person')->where('token_hash', $hash)->lockForUpdate()->first();

            if (! $this->usable($share)) {
                return;
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $share->update([
                'code_hash'            => Hash::make($code),
                'code_expires_at'      => CarbonImmutable::now('UTC')->addMinutes((int) config('patient_portal.shares.code_valid_minutes')),
                'code_failed_attempts' => 0,
            ]);
            $this->recordAccess($share, PatientAccessEvent::ShareCode, PatientAccessOutcome::Sent, ['category' => self::OBJECT_SHARE, 'id' => $share->id]);
            $this->mailService->sendTwoFactorCode($share->recipient_email, $code);
        });
    }

    /**
     * Checks the code and gives a short-lived access token. A wrong, used or lapsed code gives one and the same 422; after
     * the maximum of wrong attempts the code stops working. The code is single use: two requests at the same moment
     * give one access token (row lock).
     *
     * @return array{access_token: string, access_expires_at: CarbonImmutable, share: PatientShare}
     */
    public function verify(#[SensitiveParameter] string $token, #[SensitiveParameter] string $code): array
    {
        $hash = hash('sha256', $token);

        $result = DB::transaction(function () use ($hash, $code) {
            $share = PatientShare::query()->with('person')->where('token_hash', $hash)->lockForUpdate()->first();
            abort_unless($this->usable($share), 404);

            $valid = $share->code_hash !== null && $share->code_expires_at?->isFuture() === true && Hash::check($code, $share->code_hash);

            if (! $valid) {
                if ($share->code_hash !== null) {
                    $attempts = $share->code_failed_attempts + 1;
                    $share->update($attempts >= (int) config('patient_portal.shares.max_code_attempts')
                        ? ['code_failed_attempts' => $attempts, 'code_hash' => null, 'code_expires_at' => null]
                        : ['code_failed_attempts' => $attempts]);
                }

                $this->recordAccess($share, PatientAccessEvent::ShareOpened, PatientAccessOutcome::Denied, ['category' => self::OBJECT_SHARE, 'id' => $share->id]);

                return null;
            }

            $accessToken = Str::random(64);
            $expires = CarbonImmutable::now('UTC')->addMinutes((int) config('patient_portal.shares.access_valid_minutes'));
            $expires = $expires->greaterThan($share->valid_until) ? $share->valid_until : $expires;

            $share->update([
                'code_hash'            => null,
                'code_expires_at'      => null,
                'code_failed_attempts' => 0,
                'access_token_hash'    => hash('sha256', $accessToken),
                'access_expires_at'    => $expires,
            ]);
            $this->recordAccess($share, PatientAccessEvent::ShareOpened, PatientAccessOutcome::Success, ['category' => self::OBJECT_SHARE, 'id' => $share->id]);

            return ['access_token' => $accessToken, 'access_expires_at' => $expires, 'share' => $share];
        });

        if ($result === null) {
            throw ValidationException::withMessages(['code' => self::INVALID_CODE]);
        }

        return $result;
    }

    /**
     * The share of an access token, checked again on every call: the access, the share and the portal account of the
     * patient. Anything else is the same 404 as an unknown link.
     */
    public function shareForAccess(#[SensitiveParameter] string $accessToken): PatientShare
    {
        $share = PatientShare::query()->with(['person', 'documents'])->where('access_token_hash', hash('sha256', $accessToken))->first();

        abort_unless($this->usable($share) && $share->access_expires_at?->isFuture() === true, 404);

        return $share;
    }

    /**
     * The documents of the share the recipient can open now: shared and still shareable by the patient.
     *
     * @return Collection<int, ActivityFile>
     */
    public function availableFiles(PatientShare $share): Collection
    {
        return $this->shareableFiles($share->person)
            ->whereIn('activity_files.id', $share->documents->pluck('activity_file_id'))
            ->with('activity')
            ->orderBy('activity_files.id')
            ->get();
    }

    /**
     * One document of the share for the recipient; not shared or no longer available is a 404, recorded as refused.
     */
    public function availableFile(PatientShare $share, int $fileId, PatientAccessEvent $event): ActivityFile
    {
        $file = $share->documents->contains('activity_file_id', $fileId)
            ? $this->shareableFiles($share->person)->with('activity')->find($fileId)
            : null;

        if ($file === null) {
            $this->recordAccess($share, $event, PatientAccessOutcome::Denied, ['category' => PatientMandateService::OBJECT_DOCUMENT, 'id' => $fileId]);
            abort(404);
        }

        return $file;
    }

    /**
     * Records a code mail, access, a view, a download or a refused call of the recipient as restricted audit (level 3,
     * NEN 7513), always. The one place that writes `share_access`. No foreign key to the person (it would flood the
     * logbook); the subject is the patient in `additional.subject_type` / `subject_id`. Ids only: never a document
     * title, the purpose, the address, a token or the code.
     *
     * @param  array{category: string, id: int|null}  $object
     */
    public function recordAccess(PatientShare $share, PatientAccessEvent $event, PatientAccessOutcome $outcome, array $object): Activity
    {
        $what = match (true) {
            $event === PatientAccessEvent::ShareCode                                                 => 'code verstuurd',
            $event === PatientAccessEvent::ShareOpened && $outcome === PatientAccessOutcome::Success => 'toegang met code',
            $event === PatientAccessEvent::ShareOpened                                               => 'code geweigerd',
            $outcome === PatientAccessOutcome::Denied                                                => "{$object['category']} {$object['id']} geweigerd",
            $event === PatientAccessEvent::Downloaded                                                => "document {$object['id']} gedownload",
            $object['category'] === PatientMandateService::OBJECT_DOCUMENT                           => "document {$object['id']} ingezien",
            default                                                                                  => 'lijst ingezien',
        };

        return Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'      => "Gedeeld met {$share->recipient_name}: {$what}",
            'additional' => [
                'audit'          => Activity::AUDIT_SHARE_ACCESS,
                'category'       => 'Delen',
                'subject_type'   => InsuranceAuditLogger::SUBJECT_PERSON,
                'subject_id'     => $share->person_id,
                'event'          => $event->value,
                'outcome'        => $outcome->value,
                'object'         => $object,
                'share_id'       => $share->id,
                ...$this->snapshot($share),
                'actor'          => ['type' => self::ACTOR_RECIPIENT, 'share_id' => $share->id],
                'channel'        => 'api',
                'ip'             => request()->ip(),
                'occurred_at'    => now('UTC')->toIso8601String(),
            ],
        ]));
    }

    /**
     * The chosen last day ends at 23:59:59 in the app timezone (Europe/Amsterdam), stored in UTC; without a day the share
     * runs the maximum number of days. Never in the past and never beyond that maximum.
     */
    public function validUntil(?string $day): CarbonImmutable
    {
        $max = CarbonImmutable::now('UTC')->addDays((int) config('patient_portal.shares.valid_days'));

        if ($day === null) {
            return $max;
        }

        $end = CarbonImmutable::createFromFormat('!Y-m-d', $day, config('app.timezone'))->endOfDay()->utc();

        if ($end->isPast() || $end->greaterThan($max)) {
            throw ValidationException::withMessages([
                'valid_until' => 'Kies een einddatum van vandaag tot uiterlijk '.(int) config('patient_portal.shares.valid_days').' dagen vanaf nu.',
            ]);
        }

        return $end;
    }

    /**
     * @param  array{type: string, person_id?: int, user_id?: int, name: string}  $actor
     */
    private function revokeAs(Person $holder, string $shareId, array $actor): PatientShare
    {
        DB::transaction(function () use ($holder, $shareId, $actor) {
            $share = PatientShare::query()->where('person_id', $holder->id)->whereKey($this->id($shareId))->lockForUpdate()->firstOrFail();

            if ($share->revoked_at !== null) {
                return;
            }

            // Only these columns: an unreadable purpose is never overwritten.
            $share->update(['revoked_at' => CarbonImmutable::now('UTC'), 'code_hash' => null, 'code_expires_at' => null, 'access_token_hash' => null, 'access_expires_at' => null]);
            $share->load('documents');
            $this->log($share, 'ingetrokken', $actor, PatientAccessEvent::ShareRevoked);
        });

        return $this->findOwn($holder, $shareId);
    }

    /**
     * Sets the labels and availability on the documents of the shares, with one query for availability.
     *
     * @param  Collection<int, PatientShare>  $shares
     */
    private function withAvailability(Person $person, Collection $shares): void
    {
        $available = $this->shareableIds($person, $shares->flatMap(fn (PatientShare $share) => $share->documents->pluck('activity_file_id'))->unique()->values()->all());

        foreach ($shares as $share) {
            foreach ($share->documents as $document) {
                $document->setAttribute('available', in_array($document->activity_file_id, $available, true));
            }
        }
    }

    private function usable(?PatientShare $share): bool
    {
        return $share !== null && $share->status() === PatientShareStatus::Active && filled($share->person?->keycloak_user_id);
    }

    private function countShare(Person $holder): void
    {
        abort_unless(
            RateLimiter::attempt("patient-share:{$holder->id}", (int) config('patient_portal.shares.max_shares_per_day'), fn () => true, 86400),
            429,
            'U hebt vandaag het maximale aantal keren gedeeld.',
        );
    }

    /**
     * What the share was at the moment of a record, so the record stays readable when the share or a file is gone.
     *
     * @return array{recipient_name: string, document_ids: list<int>, sales_lead_ids: list<int>, actions: list<string>, valid_until: string}
     */
    private function snapshot(PatientShare $share): array
    {
        return [
            'recipient_name' => $share->recipient_name,
            'document_ids'   => $share->documents->pluck('activity_file_id')->map(fn ($id) => (int) $id)->values()->all(),
            'sales_lead_ids' => $share->documents->pluck('sales_lead_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all(),
            'actions'        => $share->actions,
            'valid_until'    => $share->valid_until->toIso8601String(),
        ];
    }

    /**
     * @return array{type: string, person_id: int, name: string}
     */
    private function patientActor(Person $holder): array
    {
        return ['type' => self::ACTOR_PATIENT, 'person_id' => $holder->id, 'name' => (string) $holder->name];
    }

    /**
     * A record on the logbook of the patient. Never the purpose, address, token or a document title.
     *
     * @param  array{type: string, person_id?: int, user_id?: int, name: string}  $actor
     */
    private function log(PatientShare $share, string $what, array $actor, PatientAccessEvent $event): void
    {
        $this->activityRepository->createSystem([
            'title'      => "Gedeeld met {$share->recipient_name}: {$what}",
            'person_id'  => $share->person_id,
            // The logbook shows the staff member by this column; the patient as actor has none.
            'user_id'    => $actor['user_id'] ?? null,
            'additional' => [
                'category'     => 'Delen',
                'event'        => $event->value,
                'outcome'      => PatientAccessOutcome::Success->value,
                'object'       => ['category' => self::OBJECT_SHARE, 'id' => $share->id],
                'share_id'     => $share->id,
                ...$this->snapshot($share),
                'confirmed_at' => $share->confirmed_at->toIso8601String(),
                'actor'        => $actor,
            ],
        ]);
    }

    private function id(string $shareId): int
    {
        abort_unless(ctype_digit($shareId), 404);

        return (int) $shareId;
    }
}
