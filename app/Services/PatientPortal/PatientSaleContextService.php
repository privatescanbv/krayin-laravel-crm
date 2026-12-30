<?php

namespace App\Services\PatientPortal;

use App\Models\PatientMandate;
use App\Models\SalesLead;
use Webkul\Contact\Models\Person;

/**
 * Context of one sale (dossier) for the patient portal (ticket PatientPortaal 22): what it is, how the actor may
 * reach it and which modules and actions the portal may show, with the CRM call behind each. A dossier is a sale;
 * there is no second dossier administration.
 *
 * The one place for effective access of an actor to a sale: {@see self::accessFor()} decides relation and scopes,
 * {@see self::modules()} and {@see self::actions()} derive what the portal may show from those scopes and the
 * features of the sale. A switched-on feature grants nothing by itself.
 */
class PatientSaleContextService
{
    /** Every module, in the fixed order the context lists them. */
    public const MODULES = ['timeline', 'appointments', 'documents', 'messages', 'forms', 'payments', 'results', 'insurance', 'aftercare'];

    /** Every action, in the fixed order the context lists them. */
    public const ACTIONS = ['upload_document', 'start_conversation'];

    /** Modules every sale has, also without department; the others only when switched on as feature (ticket 18). */
    private const BASE_MODULES = ['timeline', 'appointments', 'documents', 'messages'];

    /** Scope a module needs. */
    private const MODULE_SCOPES = [
        'timeline'     => PatientSaleAccess::SCOPE_DOSSIER,
        'appointments' => PatientSaleAccess::SCOPE_DOSSIER,
        'documents'    => PatientSaleAccess::SCOPE_DOCUMENTS,
        'messages'     => PatientSaleAccess::SCOPE_MESSAGES,
        'forms'        => PatientSaleAccess::SCOPE_DOSSIER,
        'payments'     => PatientSaleAccess::SCOPE_FINANCIAL,
        'results'      => PatientSaleAccess::SCOPE_DOSSIER,
        'insurance'    => PatientSaleAccess::SCOPE_DOSSIER,
        'aftercare'    => PatientSaleAccess::SCOPE_DOSSIER,
    ];

    public function __construct(
        private readonly PatientSaleService $patientSaleService,
    ) {}

    /**
     * The sale with the access of $actor, or null when the actor may not reach it: unknown id, not a number, or a sale
     * of someone else all give null, so the caller answers one and the same 404. For a delegate $actor is the patient
     * who gave the mandate and $mandate the active mandate of the request (AuthorizePatientMandate).
     *
     * @return array{sale: SalesLead, access: PatientSaleAccess}|null
     */
    public function accessFor(Person $actor, string $saleId, ?PatientMandate $mandate = null): ?array
    {
        $sale = $this->patientSaleService->findForPerson($actor, $saleId);

        return $sale ? ['sale' => $sale, 'access' => $mandate?->access() ?? PatientSaleAccess::self()] : null;
    }

    /**
     * The context of $sale for $actor. Links point into the route group of the request ($routePrefix, e.g.
     * `api.patient.me.` or `api.patient.` with `['id' => …]` as $routeParameters). Reads only, never writes.
     *
     * @param  array<string, string>  $routeParameters
     * @return array<string, mixed>
     */
    public function context(Person $actor, SalesLead $sale, PatientSaleAccess $access, string $routePrefix, array $routeParameters): array
    {
        $nextAppointment = $this->patientSaleService->nextAppointmentForSale($actor, $sale);
        $link = fn (string $name, array $query = []): string => route($routePrefix.$name, $routeParameters + $query, false);

        return ['sale' => $this->patientSaleService->link($sale)]
            + $this->patientSaleService->classification($sale, $nextAppointment)
            + [
                'access'  => $access->toArray(),
                'modules' => $this->modules($sale, $access, $link),
                'actions' => $this->actions($sale, $access, $link),
                'source'  => ['system' => 'crm', 'type' => 'sale', 'id' => (string) $sale->id],
            ];
    }

    /**
     * Modules the actor may open, in {@see self::MODULES} order: base modules plus the switched-on features, each only
     * within the scopes of the access. Endpoint null: no own call, the data is in another module or the sale detail.
     *
     * @param  callable(string, array<string, int|string>=): string  $link
     * @return list<array{id: string, endpoint: string|null}>
     */
    public function modules(SalesLead $sale, PatientSaleAccess $access, callable $link): array
    {
        $available = array_merge(self::BASE_MODULES, $this->patientSaleService->featuresFor($sale));
        $endpoints = [
            'timeline'     => $link('sales.timeline', ['saleId' => $sale->id]),
            'appointments' => $link('appointments.index', ['sale_id' => $sale->id]),
            'documents'    => $link('documents.index', ['sale_id' => $sale->id]),
            'messages'     => $link('conversations.index'),
            'forms'        => $link('forms.index', ['sale_id' => $sale->id]),
            'payments'     => $link('sales.show', ['saleId' => $sale->id]),
        ];

        return collect(self::MODULES)
            ->filter(fn (string $module) => in_array($module, $available, true) && $access->allows(self::MODULE_SCOPES[$module]))
            ->map(fn (string $module) => ['id' => $module, 'endpoint' => $endpoints[$module] ?? null])
            ->values()
            ->all();
    }

    /**
     * Actions the actor may take on the sale, exactly as the endpoint accepts them. Follows what the endpoints allow,
     * also on a closed sale.
     *
     * @param  callable(string, array<string, int|string>=): string  $link
     * @return list<array{id: string, method: string, endpoint: string, params: array{sale_id: int}}>
     */
    public function actions(SalesLead $sale, PatientSaleAccess $access, callable $link): array
    {
        $actions = [];

        if (! $access->canAct) {
            return $actions;
        }

        if ($access->allows(PatientSaleAccess::SCOPE_DOCUMENTS)) {
            $actions[] = ['id' => 'upload_document', 'method' => 'POST', 'endpoint' => $link('documents.store'), 'params' => ['sale_id' => $sale->id]];
        }

        if ($access->allows(PatientSaleAccess::SCOPE_MESSAGES)) {
            $actions[] = ['id' => 'start_conversation', 'method' => 'POST', 'endpoint' => $link('conversations.store'), 'params' => ['sale_id' => $sale->id]];
        }

        return $actions;
    }
}
