<?php

namespace App\Services\PatientPortal;

use App\Enums\KeyCloakClient;
use App\Exceptions\PatientPortal\PatientPortalPasswordUnavailableException;
use App\Services\Keycloak\KeycloakService;
use App\Support\KeycloakConfig;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

/**
 * The patient portal password lives only in Keycloak (ticket PatientPortaal 06): the CRM checks the current
 * password with a password grant on the patient-app client and sets a new one through the admin API. It never
 * stores or logs the value; the log book only records that it changed.
 */
class PatientPortalPasswordService
{
    public const LOG_ATTRIBUTE = 'Portaalwachtwoord';

    public const CURRENT_PASSWORD_INCORRECT = 'Het huidige wachtwoord is onjuist.';

    public const PASSWORD_POLICY_REJECTED = 'Het nieuwe wachtwoord voldoet niet aan de wachtwoordeisen. Kies een ander wachtwoord.';

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly KeycloakService $keycloakService,
        private readonly ActivityRepository $activityRepository,
    ) {}

    /**
     * Change the password after checking the current one in Keycloak.
     *
     * @throws ValidationException current password incorrect, or new password refused by the Keycloak policy
     * @throws PatientPortalPasswordUnavailableException Keycloak unreachable or misconfigured; nothing changed
     */
    public function change(
        Person $person,
        #[SensitiveParameter] string $currentPassword,
        #[SensitiveParameter] string $newPassword,
    ): void {
        $adminToken = $this->adminToken();
        $this->assertCurrentPasswordWith($person, $currentPassword, $adminToken);
        $this->setPassword($person, $newPassword, $adminToken);
    }

    /**
     * Re-authentication with the current password, e.g. before changing the login address (ticket PatientPortaal 30).
     * The session the check opens in Keycloak is closed again.
     *
     * @throws ValidationException current password incorrect (`current_password`)
     * @throws PatientPortalPasswordUnavailableException Keycloak unreachable or misconfigured
     */
    public function assertCurrentPassword(Person $person, #[SensitiveParameter] string $currentPassword): void
    {
        $this->assertCurrentPasswordWith($person, $currentPassword, $this->adminToken());
    }

    /**
     * Set a new password without the current one (reset flow; the caller verified the reset token).
     *
     * @throws ValidationException new password refused by the Keycloak policy
     * @throws PatientPortalPasswordUnavailableException Keycloak unreachable or misconfigured; nothing changed
     */
    public function reset(Person $person, #[SensitiveParameter] string $newPassword): void
    {
        $this->setPassword($person, $newPassword, $this->adminToken());
    }

    private function assertCurrentPasswordWith(Person $person, #[SensitiveParameter] string $currentPassword, string $adminToken): void
    {
        if (! $this->currentPasswordMatches($person, $currentPassword, $adminToken)) {
            throw ValidationException::withMessages(['current_password' => self::CURRENT_PASSWORD_INCORRECT]);
        }
    }

    private function adminToken(): string
    {
        return $this->keycloakService->getAdminToken() ?? $this->unavailable('admin token unavailable');
    }

    private function currentPasswordMatches(Person $person, #[SensitiveParameter] string $currentPassword, string $adminToken): bool
    {
        $clientSecret = (string) config('services.portal.patient.secret');

        if ($clientSecret === '') {
            $this->unavailable('patient-app client secret not configured', $person);
        }

        $username = $this->keycloakUsername($person, $adminToken);

        if ($username === null) {
            return false;
        }

        $response = $this->send(fn (): Response => $this->http()->asForm()->post($this->realmUrl('/protocol/openid-connect/token'), [
            'grant_type'    => 'password',
            'client_id'     => KeyCloakClient::PATIENT->clientId(),
            'client_secret' => $clientSecret,
            'username'      => $username,
            'password'      => $currentPassword,
        ]), $person);

        if ($response->successful()) {
            $this->endVerificationSession($response, $clientSecret);

            return true;
        }

        // invalid_client: wrong or missing client secret, a configuration error and not the patient's mistake.
        if ($response->serverError() || in_array($response->json('error'), ['invalid_client', 'unauthorized_client'], true)) {
            $this->unavailable('password grant failed with HTTP '.$response->status(), $person);
        }

        // invalid_grant (wrong password, disabled or not fully set up account) and other client errors.
        return false;
    }

    /**
     * Keycloak username of the account: e-mail changes in the CRM do not reach Keycloak, so the CRM e-mail
     * address may differ from the login name. Null when Keycloak no longer knows the account.
     */
    private function keycloakUsername(Person $person, string $adminToken): ?string
    {
        $response = $this->send(
            fn (): Response => $this->http()->withToken($adminToken)->get($this->adminUserUrl($person)),
            $person,
        );

        if ($response->status() === 404) {
            return null;
        }

        $username = $response->successful() ? $response->json('username') : null;

        if (! is_string($username) || $username === '') {
            $this->unavailable('user lookup failed with HTTP '.$response->status(), $person);
        }

        return $username;
    }

    /**
     * The password grant opened a Keycloak session that nobody uses; close it so it does not count as an
     * active portal session. Best effort: a failure here does not affect the password change.
     */
    private function endVerificationSession(Response $tokenResponse, string $clientSecret): void
    {
        $refreshToken = $tokenResponse->json('refresh_token');

        if (! is_string($refreshToken) || $refreshToken === '') {
            return;
        }

        try {
            $this->http()->asForm()->post($this->realmUrl('/protocol/openid-connect/logout'), [
                'client_id'     => KeyCloakClient::PATIENT->clientId(),
                'client_secret' => $clientSecret,
                'refresh_token' => $refreshToken,
            ]);
        } catch (ConnectionException) {
            // Session expires by itself.
        }
    }

    private function setPassword(Person $person, #[SensitiveParameter] string $newPassword, string $adminToken): void
    {
        $response = $this->send(fn (): Response => $this->http()->withToken($adminToken)->asJson()->put(
            $this->adminUserUrl($person).'/reset-password',
            ['type' => 'password', 'value' => $newPassword, 'temporary' => false],
        ), $person);

        if ($response->status() === 400) {
            Log::info('Keycloak refused the new patient portal password (password policy)', ['person_id' => $person->id]);

            throw ValidationException::withMessages(['password' => self::PASSWORD_POLICY_REJECTED]);
        }

        if (! $response->successful()) {
            $this->unavailable('reset-password failed with HTTP '.$response->status(), $person);
        }

        $this->activityRepository->createSystem([
            'title'      => trans('admin::app.activities.updated', ['attribute' => self::LOG_ATTRIBUTE]),
            'person_id'  => $person->id,
            'user_id'    => auth()->id(),
            'additional' => [
                'attribute' => self::LOG_ATTRIBUTE,
                'old'       => ['value' => null, 'label' => 'verborgen'],
                'new'       => ['value' => null, 'label' => 'verborgen'],
            ],
        ]);

        Log::info('Patient portal password changed in Keycloak', ['person_id' => $person->id]);
    }

    /**
     * @param  Closure(): Response  $request
     */
    private function send(Closure $request, Person $person): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            $this->unavailable('connection failed', $person);
        }
    }

    private function http(): PendingRequest
    {
        return Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)->timeout(self::TIMEOUT_SECONDS);
    }

    private function realmUrl(string $path): string
    {
        return KeycloakConfig::internalUrl('/realms/'.KeycloakConfig::realm().$path);
    }

    private function adminUserUrl(Person $person): string
    {
        return KeycloakConfig::internalUrl('/admin/realms/'.KeycloakConfig::realm().'/users/'.rawurlencode((string) $person->keycloak_user_id));
    }

    private function unavailable(string $reason, ?Person $person = null): never
    {
        Log::warning('Patient portal password: Keycloak unavailable', [
            'person_id' => $person?->id,
            'reason'    => $reason,
        ]);

        throw new PatientPortalPasswordUnavailableException;
    }
}
