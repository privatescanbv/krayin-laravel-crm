<?php

namespace App\Http\Middleware;

use App\Enums\PatientAccessEvent;
use App\Enums\PatientAccessOutcome;
use App\Models\PatientMandate;
use App\Services\PatientPortal\PatientMandateService;
use App\Services\PatientPortal\PatientSaleAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Access of a delegate to one sale of a patient (ticket PatientPortaal 23), on patient/me/mandates/{mandateId}/*.
 *
 * After `patient.person` has put the caller on the request: checks that the caller holds an active mandate, then puts
 * the patient on the request instead, so the patient controllers work unchanged. The sale of the mandate is forced on
 * `sale_id`, whatever the client sends, and must equal {saleId}. Controllers that look something up by another id use
 * {@see self::mandate()} to stay within the sale.
 *
 * No active mandate, or another sale: the same 404 as an unknown sale. Outside the scopes of the mandate: 403.
 * Usage: `patient.mandate`, `patient.mandate:documents`, `patient.mandate:documents,act`.
 *
 * Access history (ticket PatientPortaal 25): every successful GET is a `viewed` record (a document download or info card
 * pdf a `downloaded` record) and every 403 a `denied` record: on the scopes or the act right here, or from the controller
 * (a document of type "Financieel" without the financial right, ticket PatientPortaal 29), through
 * {@see PatientMandateService::recordDelegateAccess()}. A 404, also of a missing file, records nothing. Changes are
 * logged by the controllers ({@see PatientMandateService::logDelegateAction()}).
 */
class AuthorizePatientMandate
{
    private const ATTRIBUTE = 'patient_mandate';

    /**
     * Route name (after `api.patient.me.mandate-access.`) => object category and the route parameter with its id.
     */
    private const OBJECTS = [
        'sales.context'       => [PatientMandateService::OBJECT_DOSSIER, 'saleId'],
        'sales.show'          => [PatientMandateService::OBJECT_DOSSIER, 'saleId'],
        'sales.timeline'      => [PatientMandateService::OBJECT_DOSSIER, 'saleId'],
        'appointments.index'  => [PatientMandateService::OBJECT_APPOINTMENT, null],
        'appointments.show'   => [PatientMandateService::OBJECT_APPOINTMENT, 'appointmentId'],
        'forms.index'         => [PatientMandateService::OBJECT_FORM, null],
        'actions.index'       => [PatientMandateService::OBJECT_ACTION, null],
        'documents.index'     => [PatientMandateService::OBJECT_DOCUMENT, null],
        'documents.download'  => [PatientMandateService::OBJECT_DOCUMENT, 'documentId'],
        'documents.store'     => [PatientMandateService::OBJECT_DOCUMENT, null],
        'conversations.index' => [PatientMandateService::OBJECT_CONVERSATION, null],
        'conversations.store' => [PatientMandateService::OBJECT_CONVERSATION, null],
        'messages.index'      => [PatientMandateService::OBJECT_MESSAGE, null],
        'messages.store'      => [PatientMandateService::OBJECT_MESSAGE, null],
        'info-cards.index'    => [PatientMandateService::OBJECT_INFO_CARD, null],
        'info-cards.show'     => [PatientMandateService::OBJECT_INFO_CARD, 'cardId'],
        'info-cards.pdf'      => [PatientMandateService::OBJECT_INFO_CARD, 'cardId'],
        'info-cards.read'     => [PatientMandateService::OBJECT_INFO_CARD, 'cardId'],
    ];

    /** Route names (after `api.patient.me.mandate-access.`) that are a download, recorded as `downloaded`. */
    private const DOWNLOADS = ['documents.download', 'info-cards.pdf'];

    public function __construct(private readonly PatientMandateService $mandates) {}

    /**
     * The mandate of this request, or null when the patient calls for themselves.
     */
    public static function mandate(Request $request): ?PatientMandate
    {
        return $request->attributes->get(self::ATTRIBUTE);
    }

    /**
     * The effective access of this request: that of the mandate, or full access when the patient calls for themselves.
     */
    public static function access(Request $request): PatientSaleAccess
    {
        return self::mandate($request)?->access() ?? PatientSaleAccess::self();
    }

    public function handle(Request $request, Closure $next, ?string $scope = null, ?string $act = null): Response
    {
        $route = $request->route();
        $mandate = $this->mandates->activeFor(ResolvePatientPerson::person($request), (string) $route->parameter('mandateId'));
        abort_if($mandate === null, 404);

        $saleId = $route->parameter('saleId');
        abort_if($saleId !== null && $saleId !== (string) $mandate->sales_lead_id, 404);

        $access = $mandate->access();
        $object = $this->object($route);
        $download = in_array(str_replace('api.patient.me.mandate-access.', '', (string) $route->getName()), self::DOWNLOADS, true);
        $event = match (true) {
            ! $request->isMethodSafe() => PatientAccessEvent::Changed,
            $download                  => PatientAccessEvent::Downloaded,
            default                    => PatientAccessEvent::Viewed,
        };

        if (($scope !== null && ! $access->allows($scope)) || ($act !== null && ! $access->canAct)) {
            $this->mandates->recordDelegateAccess($mandate, $event, PatientAccessOutcome::Denied, $object);
            abort(403);
        }

        $request->attributes->set(self::ATTRIBUTE, $mandate);
        $request->attributes->set(ResolvePatientPerson::ATTRIBUTE, $mandate->person);
        $request->merge(['sale_id' => $mandate->sales_lead_id]);
        $request->query->set('sale_id', (string) $mandate->sales_lead_id);
        $route->forgetParameter('mandateId');

        $response = $next($request);

        if ($response->getStatusCode() === Response::HTTP_FORBIDDEN) {
            $this->mandates->recordDelegateAccess($mandate, $event, PatientAccessOutcome::Denied, $object);
        } elseif ($event !== PatientAccessEvent::Changed && $response->isSuccessful()) {
            $this->mandates->recordDelegateAccess($mandate, $event, PatientAccessOutcome::Success, $object);
        }

        return $response;
    }

    /**
     * @return array{category: string, id: int|null}
     */
    private function object(Route $route): array
    {
        $name = str_replace('api.patient.me.mandate-access.', '', (string) $route->getName());
        [$category, $parameter] = self::OBJECTS[$name] ?? [PatientMandateService::OBJECT_DOSSIER, null];
        $id = $parameter !== null ? $route->parameter($parameter) : null;

        return ['category' => $category, 'id' => is_numeric($id) ? (int) $id : null];
    }
}
