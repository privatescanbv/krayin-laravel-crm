<?php

namespace Webkul\Admin\Http\Controllers\Concerns;

use App\Enums\ActivityType;
use App\Models\Order;
use App\Services\Anamnesis\GvlAuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Webkul\Activity\Models\Activity;
use Webkul\Admin\Http\Resources\ActivityResource;
use Webkul\Contact\Models\Person;
use Webkul\Email\Models\Attachment;
use Webkul\Email\Models\Email;
use Webkul\Email\Models\Folder;
use Webkul\Email\Repositories\AttachmentRepository;
use Webkul\User\Models\User;

trait ConcatsEmailActivities
{
    /**
     * Paginate system-type activities for a pre-scoped query.
     *
     * Reads ?page and ?per_page from the request, applies type=system filter and
     * ordering, then returns an ActivityResource collection wrapping a paginator.
     * Pass an optional $decorate callback to enrich the loaded items (e.g. set
     * entity_source on each activity) before serialisation.
     *
     * Pass the dossiers of the log in $deadlineSubjects (EntityType value => ids, the dossier itself first): the
     * "deadline gewijzigd" audit records (#732) of those dossiers carry no entity FK, so they are added here, and
     * shown minimized to everybody but global admins (GvlAuditLogger::minimizeForDossier()).
     *
     * @param  array<string, iterable<int|string>>  $deadlineSubjects
     */
    protected function paginateSystemActivities(Builder $query, ?callable $decorate = null, array $deadlineSubjects = []): AnonymousResourceCollection
    {
        $page = max(1, (int) request('page', 1));
        $perPage = min(100, (int) request('per_page', 20));

        $query
            ->where('type', ActivityType::SYSTEM)
            ->withoutRestrictedAuditsForCurrentUser();

        $auditLogger = app(GvlAuditLogger::class);
        $deadlineIds = $auditLogger->deadlineEntryIdsFor(array_map(fn (iterable $ids) => collect($ids)->all(), $deadlineSubjects));

        if ($deadlineIds !== []) {
            $scoped = $query->getQuery();
            $query = $query->getModel()->newQuery()
                ->where(fn (Builder $any) => $any->addNestedWhereQuery($scoped)->orWhereIn('activities.id', $deadlineIds));
        }

        $paginated = $query
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $dossierType = array_key_first($deadlineSubjects);
        $dossierId = $dossierType === null ? null : collect($deadlineSubjects[$dossierType])->first();

        $auditLogger->minimizeForDossier($paginated->getCollection(), $dossierId === null ? null : [$dossierType, $dossierId]);

        if ($decorate !== null) {
            $decorate($paginated->getCollection());
        }

        return ActivityResource::collection($paginated);
    }

    /**
     * Fetch latest-per-thread emails for a supported entity type.
     */
    protected function getEmailsForEntityThread(string $entityType, int $entityId): Collection
    {
        $query = match ($entityType) {
            'lead'   => Email::forLeadThread($entityId),
            'sales'  => Email::forSalesLeadThread($entityId),
            'order'  => Email::forOrderThread($entityId),
            'clinic' => Email::forClinicThread($entityId),
            'person' => $this->personThreadQuery($entityId),
            default  => null,
        };

        return $query?->get() ?? collect();
    }

    /**
     * Convenience: concatenate "email activities" for an entity type into an existing activities collection.
     */
    protected function concatEmailActivitiesFor(
        string $entityType,
        int $entityId,
        Collection $activities,
        AttachmentRepository $attachmentRepository,
        ?int $isDoneFilter = null
    ): Collection {
        if ($isDoneFilter === 0) {
            return $activities;
        }

        $emails = $this->getEmailsForEntityThread($entityType, $entityId);

        return $this->concatEmails($activities, $emails, $attachmentRepository);
    }

    /**
     * Map raw email rows into activity-like objects and concatenate with given activities.
     */
    protected function concatEmails(Collection $activities, Collection $emails, AttachmentRepository $attachmentRepository): Collection
    {
        // Get the first active user as fallback if auth is not available
        $user = auth()->guard('user')->user() ?? User::query()->where('status', 1)->first();

        if (! $user) {
            return $activities;
        }

        // Bulk-load activities linked to emails to avoid N+1
        $activityIds = $emails->pluck('activity_id')->filter()->unique()->values()->all();
        $linkedActivities = $activityIds
            ? Activity::whereIn('id', $activityIds)->get()->keyBy('id')
            : collect();

        // Bulk-load folders to avoid N+1 (one query instead of one per email)
        $folderIds = $emails->pluck('folder_id')->filter()->unique()->values()->all();
        $folders = $folderIds
            ? Folder::whereIn('id', $folderIds)->get()->keyBy('id')
            : collect();

        // Bulk-load attachments for entire threads to avoid N+1
        $threadEmailIds = $emails
            ->flatMap(fn (Email $email) => $email->getThreadEmailIds())
            ->unique()
            ->values()
            ->all();

        $attachmentsByEmail = $threadEmailIds
            ? Attachment::whereIn('email_id', $threadEmailIds)->get()->groupBy('email_id')
            : collect();

        $mapped = $emails->map(function (Email $email) use ($linkedActivities, $folders, $attachmentsByEmail) {
            $linkedActivity = $email->activity_id ? ($linkedActivities[$email->activity_id] ?? null) : null;
            $folder = $email->folder_id ? ($folders[$email->folder_id] ?? null) : null;

            $linkedEntityType = $linkedActivity
                ? 'activity'
                : ($email->order_id ? 'order' : ($email->person_id ? 'person' : ($email->lead_id ? 'lead' : ($email->sales_lead_id ? 'sales' : ($email->clinic_id ? 'clinic' : 'unknown')))));

            $emailAttachments = collect($email->getThreadEmailIds())
                ->flatMap(fn (int $threadEmailId) => $attachmentsByEmail[$threadEmailId] ?? collect())
                ->unique('id')
                ->map(function ($attachment) {
                    return (object) [
                        'id'                  => $attachment->id,
                        'name'                => $attachment->name,
                        'path'                => $attachment->path,
                        'url'                 => $attachment->url,
                        'is_email_attachment' => true,
                        'created_at'          => $attachment->created_at,
                        'updated_at'          => $attachment->updated_at,
                    ];
                })
                ->values()
                ->toArray();

            return (object) [
                'id'             => $email->id,
                'parent_id'      => $email->parent_id,
                'title'          => $email->subject,
                'type'           => 'email',
                'is_done'        => 1,
                'is_read'        => $email->is_read,
                'comment'        => $email->reply,
                'schedule_from'  => null,
                'schedule_to'    => null,
                'user'           => $this->emailSenderDisplay($email),
                'group'          => null,
                'location'       => null,
                'additional'     => [
                    'folders' => $folder ? [$folder->name] : [],
                    'from'    => $this->toArray($email->from),
                    'to'      => $this->toArray($email->reply_to),
                    'cc'      => $this->toArray($email->cc),
                    'bcc'     => $this->toArray($email->bcc),
                ],
                'files'                 => $emailAttachments,
                'emailLinkedEntityType' => $linkedEntityType,
                'activity_id'           => $email->activity_id,
                'activity_title'        => $linkedActivity?->title,
                'activity_type'         => $linkedActivity?->type?->value,
                'folder_name'           => $folder?->name,
                'created_at'            => $email->created_at,
                'updated_at'            => $email->updated_at,
            ];
        });

        return $this->sortActivitiesForOverview($activities->concat($mapped));
    }

    private function personThreadQuery(int $personId)
    {
        $person = Person::findOrFail($personId);
        $salesLeadIds = $person->salesLeads->pluck('id')->toArray();

        $orderIds = ! empty($salesLeadIds)
            ? Order::whereIn('sales_lead_id', $salesLeadIds)->pluck('id')->toArray()
            : [];

        return Email::forPersonThread(
            $personId,
            $person->leads->pluck('id')->toArray(),
            $salesLeadIds,
            $orderIds,
        );
    }

    /**
     * Build a display object for the email's sender so the activity list shows
     * who the email is actually from, instead of the logged-in user.
     */
    private function emailSenderDisplay(Email $email): object
    {
        $from = $this->toArray($email->from) ?? [];

        $address = trim((string) ($from['email'] ?? $email->sender_email ?? ''));

        $name = trim((string) ($from['name'] ?? ''));

        if ($name === '') {
            $name = $address;
        }

        // Shape must match every property UserResource reads; otherwise the
        // "Undefined property" warnings on a bare stdClass are promoted to an
        // ErrorException during an HTTP request and surface as a 500.
        return (object) [
            'id'         => null,
            'first_name' => null,
            'last_name'  => null,
            'name'       => $name,
            'email'      => $address ?: null,
            'image'      => null,
            'created_at' => null,
            'updated_at' => null,
        ];
    }

    private function toArray($value): ?array
    {
        return is_array($value)
            ? $value
            : json_decode($value, true);
    }

    private function sortActivitiesForOverview(Collection $activities): Collection
    {
        return $activities
            ->sort(function ($a, $b) {
                $aDone = (bool) data_get($a, 'is_done', false);
                $bDone = (bool) data_get($b, 'is_done', false);

                if ($aDone !== $bDone) {
                    return $aDone ? 1 : -1;
                }

                if (! $aDone) {
                    $aSchedule = $this->timestampFor(data_get($a, 'schedule_to'));
                    $bSchedule = $this->timestampFor(data_get($b, 'schedule_to'));

                    if ($aSchedule !== $bSchedule) {
                        return ($aSchedule ?? PHP_INT_MAX) <=> ($bSchedule ?? PHP_INT_MAX);
                    }
                }

                $aDate = $this->overviewSortTimestamp($a);
                $bDate = $this->overviewSortTimestamp($b);

                if ($aDate !== $bDate) {
                    return ($bDate ?? 0) <=> ($aDate ?? 0);
                }

                return ((int) data_get($b, 'id', 0)) <=> ((int) data_get($a, 'id', 0));
            })
            ->values();
    }

    private function overviewSortTimestamp(object $activity): ?int
    {
        return $this->timestampFor(data_get($activity, 'completed_at'))
            ?? $this->timestampFor(data_get($activity, 'updated_at'))
            ?? $this->timestampFor(data_get($activity, 'created_at'));
    }

    private function timestampFor($value): ?int
    {
        if (! $value) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }

        $timestamp = strtotime((string) $value);

        return $timestamp === false ? null : $timestamp;
    }
}
