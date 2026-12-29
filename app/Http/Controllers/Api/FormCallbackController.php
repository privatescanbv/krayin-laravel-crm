<?php

namespace App\Http\Controllers\Api;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FormAlertStoreRequest;
use App\Http\Requests\Api\FormStatusUpdateRequest;
use App\Models\AnamnesisGvlForm;
use App\Services\Anamnesis\FormAlertTaskService;
use App\Services\Anamnesis\FormStatusReceiver;
use Illuminate\Http\JsonResponse;

/**
 * Calls from Forms to the CRM about a form (ticket PatientPortaal 14). API-key only: a Keycloak token is refused
 * (ApiKeyAuth only accepts one on patient and clinic routes).
 */
class FormCallbackController extends Controller
{
    public function __construct(
        private readonly FormStatusReceiver $statusReceiver,
        private readonly FormAlertTaskService $alertTasks,
    ) {}

    /**
     * Forms reports that a form was submitted. After this the form is read-only in the CRM: a later step
     * (callback, webhook or sync) does not change it back.
     *
     * Same processing as the status webhook (PUT webhooks/event): status completed, completed_at, one review task
     * and one logbook line, also when both arrive. The version is checked, not stored.
     *
     * @group Forms callbacks
     *
     * @urlParam formId string required The form id in Forms. Example: 5501
     *
     * @response 200 scenario="Success" {"data":{"id":"5501","status":"submitted","version":1,"read_only":true}}
     * @response 401 scenario="No valid X-API-KEY" {"error":"Unauthorized","message":"This endpoint requires a valid X-API-KEY"}
     * @response 404 scenario="Form unknown in the CRM" {"message":"Not Found"}
     * @response 422 scenario="Validation error" {"message":"The status field is required."}
     */
    public function updateStatus(FormStatusUpdateRequest $request, string $formId): JsonResponse
    {
        $validated = $request->validated();

        $forms = AnamnesisGvlForm::query()->where('gvl_form_id', $formId)->with('anamnesis.person')->get();
        abort_if($forms->isEmpty(), 404);

        $form = $forms->first(fn (AnamnesisGvlForm $form) => ! $form->isWithdrawn()) ?? $forms->first();

        $this->statusReceiver->receive(
            $formId,
            FormStatus::Completed,
            $form->gvl_form_type ?? FormType::PrivateScan,
            $form->anamnesis?->person,
        );

        return response()->json(['data' => [
            'id'        => $formId,
            'status'    => 'submitted',
            'version'   => (int) $validated['version'],
            'read_only' => true,
        ]]);
    }

    /**
     * Forms raises an alert on a form (an answer that needs attention). Creates a task for the department on the
     * sale of the form (otherwise its lead), to be picked up now. Idempotent on form and alert_key: the same key
     * returns the existing task. Title and message are not stored; the task links to the form.
     *
     * @group Forms callbacks
     *
     * @urlParam formId string required The form id in Forms. Example: 5501
     *
     * @response 201 scenario="Task created" {"data":{"task_id":"321","alert_key":"5501-allergy-contrast","created":true}}
     * @response 200 scenario="Same alert_key again" {"data":{"task_id":"321","alert_key":"5501-allergy-contrast","created":false}}
     * @response 401 scenario="No valid X-API-KEY" {"error":"Unauthorized","message":"This endpoint requires a valid X-API-KEY"}
     * @response 404 scenario="Form unknown in the CRM" {"message":"Not Found"}
     * @response 422 scenario="Validation error" {"message":"The alert key field is required."}
     */
    public function storeAlert(FormAlertStoreRequest $request, string $formId): JsonResponse
    {
        $alertKey = (string) $request->validated('alert_key');

        $result = $this->alertTasks->raise($formId, $alertKey) ?? abort(404);

        return response()->json(['data' => [
            'task_id'   => (string) $result['task']->id,
            'alert_key' => $alertKey,
            'created'   => $result['created'],
        ]], $result['created'] ? 201 : 200);
    }
}
