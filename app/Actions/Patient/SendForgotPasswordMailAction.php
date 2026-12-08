<?php

namespace App\Actions\Patient;

use App\Enums\EmailTemplateCode;
use App\Services\Mail\CrmMailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Contact\Models\Person;

class SendForgotPasswordMailAction
{
    public function __construct(
        private readonly CrmMailService $crmMailService,
    ) {}

    /**
     * Send a password-reset mail to the patient with the given e-mail address.
     *
     * Silently no-ops when the address is unknown or not linked to a Keycloak
     * account — the caller should always return the same "check your inbox"
     * message to avoid email enumeration.
     */
    public function execute(string $email): void
    {
        $person = Person::where('emails', 'like', '%'.$email.'%')->first();

        if (! $person || empty($person->keycloak_user_id)) {
            Log::info('Patient forgot-password requested for unknown / unlinked email', [
                'email'             => $email,
                'person_found'      => (bool) $person,
                'has_keycloak_link' => $person ? ! empty($person->keycloak_user_id) : false,
            ]);

            return;
        }

        // A new link invalidates the previous one, so repeated requests send nothing for a while.
        $cooldownKey = "patient-reset-mail:{$person->id}";

        if (! Cache::add($cooldownKey, true, now()->addMinutes(5))) {
            Log::info('Patient forgot-password skipped: mail sent recently', ['person_id' => $person->id]);

            return;
        }

        $sent = false;

        try {
            $sent = $this->sendResetMail($person, $email);
        } finally {
            if (! $sent) {
                Cache::forget($cooldownKey);
            }
        }
    }

    private function sendResetMail(Person $person, string $email): bool
    {
        $resetLink = $this->fetchResetLinkFromPortal($email, $person->keycloak_user_id);

        if ($resetLink === null) {
            return false;
        }

        $sent = $this->crmMailService->sendToPersonTemplate(
            person: $person,
            templateIdentifier: EmailTemplateCode::PATIENT_FORGOT_PASSWORD,
            variables: [
                'person'           => $person,
                'reset_url'        => $resetLink['url'],
                'link_valid_hours' => $resetLink['valid_hours'],
            ],
            isNotify: false,
        );

        Log::info('Patient forgot-password mail dispatched', [
            'person_id' => $person->id,
            'sent'      => $sent,
        ]);

        return $sent;
    }

    /**
     * Ask the patient portal to generate a signed reset link hosted on the portal.
     *
     * Returns null on failure so the caller can silently skip sending the mail
     * (avoids leaking that the account exists when the portal is unreachable).
     *
     * @return array{url: string, valid_hours: int}|null
     */
    private function fetchResetLinkFromPortal(string $email, string $keycloakUserId): ?array
    {
        $apiUrl = rtrim((string) config('services.portal.patient.api_url'), '/');
        $apiToken = (string) config('services.portal.patient.api_token');

        $response = Http::withHeader('X-API-KEY', $apiToken)
            ->post("{$apiUrl}/api/patient/password-reset-link", [
                'email'             => $email,
                'keycloak_user_id'  => $keycloakUserId,
            ]);

        if (! $response->successful()) {
            Log::error('Patient forgot-password: portal failed to generate reset link', [
                'email'  => $email,
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            return null;
        }

        $resetUrl = $response->json('reset_url');

        if (empty($resetUrl)) {
            Log::error('Patient forgot-password: portal response missing reset_url', [
                'email' => $email,
                'body'  => $response->body(),
            ]);

            return null;
        }

        // 24 = the portals' default, for a portal that does not send valid_hours yet.
        return ['url' => $resetUrl, 'valid_hours' => (int) $response->json('valid_hours', 24)];
    }
}
