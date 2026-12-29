<?php

namespace App\Services\PatientPortal;

use App\Models\DocumentType;
use Illuminate\Support\Collection;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;

/**
 * "Door jou te doen" (ticket PatientPortaal 15): the open actions of a patient, for GET actions and the dashboard.
 *
 * Sources now: document requests. Forms (14), payments (17) and appointment confirmations follow in their own
 * tickets and are added here, so both endpoints keep one rule.
 */
class PatientActionService
{
    public function __construct(
        private readonly PatientDocumentRequestService $documentRequests,
        private readonly PatientSaleService $saleService,
    ) {}

    /**
     * Soonest due first, without deadline last; then by id for a stable order.
     *
     * @return Collection<int, array{id: string, type: string, label: string, sale: array{id: string, label: string}|null, due_at: string|null, target: array{id: string, label: string}}>
     */
    public function forPerson(Person $person, ?int $saleId = null): Collection
    {
        $requests = $this->documentRequests->openForPerson($person, $saleId);

        $typeIds = $requests->map(fn (Activity $request) => (int) $request->additional[PatientDocumentRequestService::ADDITIONAL_KEY])->unique()->values();
        $typeNames = $typeIds->isEmpty() ? collect() : DocumentType::query()->whereKey($typeIds)->pluck('name', 'id');

        return $requests
            ->map(fn (Activity $request) => [
                'item'   => $this->documentRequestItem($request, $typeNames->get((int) $request->additional[PatientDocumentRequestService::ADDITIONAL_KEY])),
                'due'    => PatientDocumentRequestService::dueAt($request),
                'sortId' => $request->id,
            ])
            ->sortBy([
                fn (array $a, array $b) => ($a['due'] === null) <=> ($b['due'] === null),
                fn (array $a, array $b) => $a['due'] <=> $b['due'],
                fn (array $a, array $b) => $a['sortId'] <=> $b['sortId'],
            ])
            ->pluck('item')
            ->values();
    }

    /**
     * The patient sees only the document type name, never the title or comment of the task (staff free text).
     *
     * @return array{id: string, type: string, label: string, sale: array{id: string, label: string}|null, due_at: string|null, target: array{id: string, label: string}}
     */
    private function documentRequestItem(Activity $request, ?string $typeName): array
    {
        return [
            'id'     => 'document_request-'.$request->id,
            'type'   => 'document_request',
            'label'  => $typeName !== null ? "Lever {$typeName} aan" : 'Lever een document aan',
            'sale'   => $request->salesLead ? $this->saleService->link($request->salesLead) : null,
            'due_at' => PatientDocumentRequestService::dueAt($request)?->toIso8601String(),
            'target' => ['id' => (string) $request->id, 'label' => $typeName ?? 'Document'],
        ];
    }
}
