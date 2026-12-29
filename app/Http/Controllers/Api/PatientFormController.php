<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientFormsIndexRequest;
use App\Services\PatientPortal\PatientFormListService;
use Illuminate\Http\JsonResponse;

/**
 * Forms of a patient per sale (ticket PatientPortaal 14), from the CRM (PatientFormListService).
 */
class PatientFormController extends Controller
{
    public function __construct(
        private readonly PatientFormListService $formList,
    ) {}

    /**
     * Forms the patient has to fill in or has submitted, per sale. Forms still to fill in first, then newest first.
     * Withdrawn forms are never listed. The status follows Forms within the hour.
     *
     * @group Patient forms
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].id string Form id in Forms.
     * @responseField data[].type object Form type `{id, label}`. Ids: gvl, narcose, diagnosis.
     * @responseField data[].title string Patient-facing title.
     * @responseField data[].status object `{id, label}`. Ids: open, in_progress, submitted.
     * @responseField data[].sale object|null Sale `{id, label}`. A form on the lead without a sale filter: only when the lead has exactly one sale.
     * @responseField data[].deadline_at string|null ISO 8601 deadline to fill in the form.
     * @responseField data[].estimated_minutes integer|null Estimated time to fill in. Null: no source yet.
     * @responseField data[].open_url string|null URL to open the form in Forms; null once submitted.
     * @responseField data[].submitted_at string|null ISO 8601 moment of submission.
     *
     * @response 200 scenario="Success" {"data":[{"id":"5501","type":{"id":"gvl","label":"Gezondheidsvragenlijst"},"title":"Gezondheidsvragenlijst","status":{"id":"open","label":"Nog invullen"},"sale":{"id":"101","label":"Total Bodyscan Royal+"},"deadline_at":"2027-01-05T23:59:00+01:00","estimated_minutes":null,"open_url":"https://forms.example.com/patient/forms/5501/step/1","submitted_at":null}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(PatientFormsIndexRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);
        $page = (int) ($validated['page'] ?? 1);

        $forms = $this->formList->forPerson(
            $person,
            isset($validated['sale_id']) ? (int) $validated['sale_id'] : null,
            $validated['status'] ?? null,
        );

        // Filling in a form is personal: a delegate sees the form and its status, not the link to it.
        if (AuthorizePatientMandate::mandate($request) !== null) {
            $forms = $forms->map(fn (array $form) => ['open_url' => null] + $form);
        }

        return response()->json([
            'data' => $forms->forPage($page, $perPage)->values(),
            'meta' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $forms->count()],
        ]);
    }
}
