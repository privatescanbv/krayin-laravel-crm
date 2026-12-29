<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\LogRedactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class KeycloakWebhookController extends Controller
{
    /**
     * Logs the event without secrets: the admin-event representation (a JSON string that may contain the
     * credentials of a created user) is left out and password/token keys are redacted.
     */
    public function __invoke(Request $request): JsonResponse
    {
        Log::info('Keycloak webhook received', [
            'event_type' => $request->input('type'),
            'payload'    => LogRedactor::input(Arr::except($request->all(), ['representation'])),
            'headers'    => [
                'signature' => $request->header('X-Keycloak-Signature'),
                'kid'       => $request->header('X-Keycloak-Kid'),
            ],
        ]);

        return response()->json(['status' => 'ok']);
    }
}
