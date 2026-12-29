<?php

namespace App\Http\Middleware;

use App\Models\PatientMandate;
use App\Services\PatientPortal\PatientMandateService;
use Closure;
use Illuminate\Http\Request;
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
 */
class AuthorizePatientMandate
{
    private const ATTRIBUTE = 'patient_mandate';

    public function __construct(private readonly PatientMandateService $mandates) {}

    /**
     * The mandate of this request, or null when the patient calls for themselves.
     */
    public static function mandate(Request $request): ?PatientMandate
    {
        return $request->attributes->get(self::ATTRIBUTE);
    }

    public function handle(Request $request, Closure $next, ?string $scope = null, ?string $act = null): Response
    {
        $route = $request->route();
        $mandate = $this->mandates->activeFor(ResolvePatientPerson::person($request), (string) $route->parameter('mandateId'));
        abort_if($mandate === null, 404);

        $saleId = $route->parameter('saleId');
        abort_if($saleId !== null && $saleId !== (string) $mandate->sales_lead_id, 404);

        $access = $mandate->access();
        abort_if($scope !== null && ! $access->allows($scope), 403);
        abort_if($act !== null && ! $access->canAct, 403);

        $request->attributes->set(self::ATTRIBUTE, $mandate);
        $request->attributes->set(ResolvePatientPerson::ATTRIBUTE, $mandate->person);
        $request->merge(['sale_id' => $mandate->sales_lead_id]);
        $request->query->set('sale_id', (string) $mandate->sales_lead_id);
        $route->forgetParameter('mandateId');

        return $next($request);
    }
}
