<?php

namespace App\Services\PatientPortal;

use App\Enums\ActivityType;
use App\Models\DocumentType;
use App\Models\SalesLead;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/**
 * A document request (ticket PatientPortaal 15): a task on a sale, published to one person, with the requested
 * document type in `additional.requested_document_type`. No own table.
 *
 * Open while the task is not done and the person has not uploaded a file with `additional.request_id` = task id.
 * That done state is derived on read; the upload never changes the task, so staff still handle it.
 */
class PatientDocumentRequestService
{
    public const ADDITIONAL_KEY = 'requested_document_type';

    /**
     * Deadline as the patient sees it: `schedule_to` is stored in UTC and shown in the app timezone.
     */
    public static function dueAt(Activity $request): ?CarbonImmutable
    {
        $raw = $request->getRawOriginal('schedule_to');

        return $raw === null ? null : CarbonImmutable::parse($raw, 'UTC')->setTimezone(config('app.timezone'));
    }

    /**
     * 23:59 on the given local calendar date (Y-m-d), as a UTC timestamp string.
     */
    public static function endOfLocalDayInUtc(string $date): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' 23:59:00', config('app.timezone'))
            ->utc()
            ->format('Y-m-d H:i:s');
    }

    /**
     * Creates the task and publishes it to the person in one transaction: no task without its publication.
     *
     * The deadline is the end of the local calendar day (app timezone), stored in UTC.
     */
    public function request(SalesLead $sale, Person $person, DocumentType $documentType, string $dueDate, ?int $userId): Activity
    {
        return DB::transaction(function () use ($sale, $person, $documentType, $dueDate, $userId) {
            $task = Activity::query()->create([
                'type'          => ActivityType::TASK->value,
                'title'         => 'Document opvragen: '.$documentType->name,
                'is_done'       => false,
                'user_id'       => $userId,
                'sales_lead_id' => $sale->id,
                'person_id'     => $person->id,
                'schedule_to'   => self::endOfLocalDayInUtc($dueDate),
                'additional'    => [self::ADDITIONAL_KEY => $documentType->id],
            ]);

            $this->publish($task, $person);

            return $task;
        });
    }

    /**
     * Open document requests of the person, with sale (for the sale label) loaded. Same rule for the actions list,
     * the dashboard and the upload check.
     *
     * @return Collection<int, Activity>
     */
    public function openForPerson(Person $person, ?int $saleId = null): Collection
    {
        $requests = $this->requestsQuery($person)
            ->when($saleId !== null, fn (Builder $query) => $query->where('sales_lead_id', $saleId))
            ->with(['salesLead' => fn ($query) => $query->with(PatientSaleService::RELATIONS)])
            ->get();

        $answered = $this->answeredRequestIds($person, $requests->modelKeys());

        return $requests->reject(fn (Activity $request) => in_array($request->id, $answered, true))->values();
    }

    public function isOpenForPerson(int $requestId, Person $person, ?int $saleId = null): bool
    {
        return $this->requestsQuery($person)
            ->whereKey($requestId)
            ->when($saleId !== null, fn (Builder $query) => $query->where('sales_lead_id', $saleId))
            ->exists()
            && $this->answeredRequestIds($person, [$requestId]) === [];
    }

    /**
     * Separate step so a failing publication is testable; it runs inside the transaction of {@see request()}.
     */
    protected function publish(Activity $task, Person $person): void
    {
        $task->syncPortalPersons([$person->id]);
    }

    /**
     * Not-done document request tasks published to this person, on a sale of this person.
     *
     * @return Builder<Activity>
     */
    private function requestsQuery(Person $person): Builder
    {
        return Activity::query()
            ->without('user')
            ->ofType(ActivityType::TASK)
            ->where('is_done', false)
            ->whereNotNull('additional->'.self::ADDITIONAL_KEY)
            ->whereIn('sales_lead_id', SalesLead::query()->forPerson($person)->select('id'))
            ->publishedToPortalForPerson($person);
    }

    /**
     * Request ids the person has answered with an own upload.
     *
     * @param  list<int>  $requestIds
     * @return list<int>
     */
    private function answeredRequestIds(Person $person, array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        return Activity::query()
            ->without('user')
            ->ofType(ActivityType::FILE)
            ->where('person_id', $person->id)
            ->whereNotNull('additional->request_id')
            ->pluck('additional')
            ->map(fn (?array $additional) => (int) ($additional['request_id'] ?? 0))
            ->intersect($requestIds)
            ->unique()
            ->values()
            ->all();
    }
}
