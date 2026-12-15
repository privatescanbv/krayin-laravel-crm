<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Calls from Forms to the CRM about a form (ticket PatientPortaal 14). API-key only.
 *
 * ponytail: STUB — validates the request and answers in the final format, but stores nothing.
 * Build the status update (read-only after submit) and the alert task (idempotent on alert_key) in ticket 14.
 */
class FormCallbackController extends Controller
{
    /**
     * Forms reports that a form was submitted. After this the form is read-only in the CRM.
     *
     * Stub: validates and answers, stores nothing yet.
     *
     * @group Forms callbacks
     *
     * @urlParam formId string required The form id in Forms. Example: 5501
     *
     * @bodyParam status string required Allowed values: submitted. Example: submitted
     * @bodyParam version integer required Version of the submitted answers. Example: 1
     *
     * @response 200 scenario="Success" {"data":{"id":"5501","status":"submitted","version":1,"read_only":true}}
     * @response 401 scenario="No valid X-API-KEY" {"error":"Unauthorized","message":"This endpoint requires a valid X-API-KEY"}
     * @response 422 scenario="Validation error" {"message":"The status field is required."}
     */
    public function updateStatus(Request $request, string $formId): JsonResponse
    {
        $validated = $request->validate([
            'status'  => ['required', 'string', 'in:submitted'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => [
            'id'        => $formId,
            'status'    => $validated['status'],
            'version'   => (int) $validated['version'],
            'read_only' => true,
        ]]);
    }

    /**
     * Forms raises an alert on a form (e.g. an answer that needs attention). Creates a high-priority task on the sale.
     * Idempotent on alert_key: the same key returns the existing task.
     *
     * Stub: validates and answers, creates no task yet.
     *
     * @group Forms callbacks
     *
     * @urlParam formId string required The form id in Forms. Example: 5501
     *
     * @bodyParam alert_key string required Unique key of this alert, for idempotency. Example: 5501-allergy-contrast
     * @bodyParam title string required Short title for the task. Example: Allergie voor contrastvloeistof
     * @bodyParam message string Optional explanation. Example: Patiënt meldt allergie in vraag 12.
     *
     * @response 201 scenario="Task created" {"data":{"task_id":"321","alert_key":"5501-allergy-contrast","created":true}}
     * @response 200 scenario="Same alert_key again" {"data":{"task_id":"321","alert_key":"5501-allergy-contrast","created":false}}
     * @response 401 scenario="No valid X-API-KEY" {"error":"Unauthorized","message":"This endpoint requires a valid X-API-KEY"}
     * @response 422 scenario="Validation error" {"message":"The alert key field is required."}
     */
    public function storeAlert(Request $request, string $formId): JsonResponse
    {
        $validated = $request->validate([
            'alert_key' => ['required', 'string', 'max:255'],
            'title'     => ['required', 'string', 'max:255'],
            'message'   => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json(['data' => [
            'task_id'   => '321',
            'alert_key' => $validated['alert_key'],
            'created'   => true,
        ]], 201);
    }
}
