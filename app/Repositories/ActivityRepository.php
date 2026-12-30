<?php

namespace App\Repositories;

use App\Enums\ActivityType;
use App\Models\DocumentType;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;
use Webkul\Core\Eloquent\Repository;

class ActivityRepository extends Repository
{
    public function model(): string
    {
        return Activity::class;
    }

    /**
     * Paginate document files (FILE activities) published to a person's portal.
     *
     * Visibility always goes through the central `visibleInPatientPortal` scope, so a document
     * type with show_in_patient_portal = false can never leak through, even via $documentTypeIds.
     *
     * @param  array<int>|null  $documentTypeIds
     * @param  bool  $withFinancial  False: never documents of type "Financieel", also not when asked for by type (a
     *                               delegate without the financial right, ticket PatientPortaal 23).
     */
    public function paginateDocumentFilesForPerson(
        Person $person,
        int $perPage,
        ?array $documentTypeIds = null,
        ?int $orderIdFilter = null,
        ?int $saleIdFilter = null,
        bool $ownUploadsOnly = false,
        bool $withFinancial = true,
    ): LengthAwarePaginator {
        return ActivityFile::query()
            ->with([
                'activity.documentType',
                'activity.salesLead.department',
                'activity.salesLead.lead.department',
                'activity.order.salesLead.department',
                'activity.order.salesLead.lead.department',
                'activity.portalPersons' => fn ($q) => $q->where('persons.id', $person->id),
            ])
            ->whereHas('activity', function (Builder $q) use ($person, $documentTypeIds, $orderIdFilter, $saleIdFilter, $ownUploadsOnly, $withFinancial) {
                $q->ofType(ActivityType::FILE);

                if (! $withFinancial) {
                    $q->withoutFinancialDocuments();
                }

                // Own uploads (ticket PatientPortaal 09): the patient's own files, also when not (or no longer) published.
                if ($ownUploadsOnly) {
                    $q->where('person_id', $person->id)
                        ->whereHas('documentType', fn (Builder $type) => $type->where('key', DocumentType::KEY_OWN_UPLOAD));
                } else {
                    $q->publishedToPortalForPerson($person)->visibleInPatientPortal();
                }

                if (! empty($documentTypeIds)) {
                    $q->whereIn('document_type_id', $documentTypeIds);
                }

                if ($orderIdFilter !== null) {
                    $q->where('order_id', $orderIdFilter);
                }

                if ($saleIdFilter !== null) {
                    $q->where(fn (Builder $sale) => $sale
                        ->where('sales_lead_id', $saleIdFilter)
                        ->orWhereIn('order_id', Order::query()->where('sales_lead_id', $saleIdFilter)->select('id')));
                }
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }
}
