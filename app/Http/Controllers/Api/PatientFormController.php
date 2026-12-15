<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Keycloak\KeycloakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Forms of a patient per sale (ticket PatientPortaal 14).
 *
 * ponytail: STUB — fixed data in the final format so the portal can be built against it.
 * Replace with Anamnesis/GVL + FormService data when ticket 14 is built.
 */
class PatientFormController extends Controller
{
    public function __construct(private readonly KeycloakService $keycloakService) {}

    /**
     * Forms the patient has to fill in or has submitted, per sale.
     *
     * Stub: returns fixed example data; the format is final.
     *
     * @group Patient forms
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @queryParam status string Filter. Allowed values: open, submitted. Example: open
     * @queryParam sale_id integer Optional: only forms of this sale. Example: 101
     *
     * @responseField data[].id string Form id in Forms.
     * @responseField data[].type object Form type `{id, label}`. Ids: gvl, narcose, diagnosis.
     * @responseField data[].title string Patient-facing title.
     * @responseField data[].status object `{id, label}`. Ids: open, in_progress, submitted.
     * @responseField data[].sale object|null Sale `{id, label}`.
     * @responseField data[].deadline_at string|null ISO 8601 deadline to fill in the form.
     * @responseField data[].estimated_minutes integer|null Estimated time to fill in.
     * @responseField data[].open_url string|null URL to open the form in Forms; null once submitted.
     * @responseField data[].submitted_at string|null ISO 8601 moment of submission.
     *
     * @response 200 scenario="Success" {"data":[{"id":"5501","type":{"id":"gvl","label":"Gezondheidsvragenlijst"},"title":"Gezondheidsvragenlijst","status":{"id":"open","label":"Nog invullen"},"sale":{"id":"101","label":"Total Bodyscan Royal+"},"deadline_at":"2027-01-05T23:59:00+01:00","estimated_minutes":15,"open_url":"https://forms.example.com/patient/forms/5501/step/1","submitted_at":null}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function index(Request $request, string $keycloakUserId): JsonResponse
    {
        $this->keycloakService->resolvePatientOrFail($keycloakUserId);

        $validated = $request->validate([
            'status'  => ['sometimes', 'string', 'in:open,submitted'],
            'sale_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $forms = collect($this->staticForms())
            ->when(isset($validated['status']), fn ($forms) => $forms->filter(
                fn (array $form) => ($form['status']['id'] === 'submitted') === ($validated['status'] === 'submitted')
            ))
            ->when(isset($validated['sale_id']), fn ($forms) => $forms->where('sale.id', (string) $validated['sale_id']))
            ->values();

        return response()->json([
            'data' => $forms,
            'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => $forms->count()],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function staticForms(): array
    {
        $sale = ['id' => '101', 'label' => 'Total Bodyscan Royal+'];
        $formsUrl = rtrim((string) config('services.portal.patient.web_url'), '/');

        return [
            [
                'id'                => '5501',
                'type'              => ['id' => 'gvl', 'label' => 'Gezondheidsvragenlijst'],
                'title'             => 'Gezondheidsvragenlijst',
                'status'            => ['id' => 'open', 'label' => 'Nog invullen'],
                'sale'              => $sale,
                'deadline_at'       => '2027-01-05T23:59:00+01:00',
                'estimated_minutes' => 15,
                'open_url'          => $formsUrl.'/patient/forms/5501/step/1',
                'submitted_at'      => null,
            ],
            [
                'id'                => '5502',
                'type'              => ['id' => 'narcose', 'label' => 'Narcosevragenlijst'],
                'title'             => 'Narcosevragenlijst',
                'status'            => ['id' => 'submitted', 'label' => 'Verzonden'],
                'sale'              => $sale,
                'deadline_at'       => '2027-01-05T23:59:00+01:00',
                'estimated_minutes' => 10,
                'open_url'          => null,
                'submitted_at'      => '2026-12-10T14:12:00+01:00',
            ],
        ];
    }
}
