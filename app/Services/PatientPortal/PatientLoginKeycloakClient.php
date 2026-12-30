<?php

namespace App\Services\PatientPortal;

use App\Exceptions\PatientPortal\PatientEmailChangeUnavailableException;
use App\Services\Keycloak\KeycloakService;
use App\Support\EmailNormalizer;
use App\Support\KeycloakConfig;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Contact\Models\Person;

/**
 * Keycloak admin calls for the login address of a portal account (ticket PatientPortaal 30), and the account lookup
 * for a mandate invitation (ticket PatientPortaal 23).
 *
 * Unlike {@see KeycloakService::getUserByEmail()} every outage or error answer is an exception, never "not found":
 * an address only counts as free when Keycloak answered. Nothing here logs an address or URL with an address; log
 * lines carry only the person id and a reason.
 *
 * The realm must allow a username change by the admin API (`editUsernameAllowed` or `registrationEmailAsUsername`);
 * with neither Keycloak 26 answers 400 and nothing changes.
 */
class PatientLoginKeycloakClient
{
    /** The change was sent but no answer came: Keycloak may have changed. */
    public const REASON_NO_CONNECTION = 'change failed: no connection';

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const TIMEOUT_SECONDS = 10;

    public function __construct(private readonly KeycloakService $keycloakService) {}

    /**
     * Username and address of the account as Keycloak has them now, normalized.
     *
     * @return array{username: string, email: string|null}
     *
     * @throws PatientEmailChangeUnavailableException
     */
    public function account(Person $person): array
    {
        $response = $this->send($person, 'user lookup', fn (PendingRequest $http) => $http->get($this->userUrl($person)));
        $username = EmailNormalizer::normalize((string) $response->json('username'));

        if (! $response->successful() || $username === null) {
            $this->unavailable($person, 'user lookup failed with HTTP '.$response->status());
        }

        return ['username' => $username, 'email' => EmailNormalizer::normalize((string) $response->json('email'))];
    }

    /**
     * True when another Keycloak account has this address as e-mail or username.
     *
     * @throws PatientEmailChangeUnavailableException when Keycloak did not answer both searches
     */
    public function takenByOtherAccount(Person $person, string $email): bool
    {
        foreach (['email', 'username'] as $field) {
            $response = $this->send($person, "{$field} search", fn (PendingRequest $http) => $http->get($this->usersUrl(), [
                $field                => $email,
                'exact'               => 'true',
                'briefRepresentation' => 'true',
            ]));

            if (! $response->successful() || ! is_array($response->json())) {
                $this->unavailable($person, "{$field} search failed with HTTP ".$response->status());
            }

            foreach ($response->json() as $user) {
                if (($user['id'] ?? null) !== $person->keycloak_user_id) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The id of the Keycloak account with this address as e-mail or username, or null when Keycloak answered that there
     * is none. An outage or error answer is an exception, never "no account".
     *
     * @throws PatientEmailChangeUnavailableException
     */
    public function accountIdByEmail(string $email): ?string
    {
        foreach (['email', 'username'] as $field) {
            $response = $this->send(null, "{$field} search", fn (PendingRequest $http) => $http->get($this->usersUrl(), [
                $field                => $email,
                'exact'               => 'true',
                'briefRepresentation' => 'true',
            ]));

            if (! $response->successful() || ! is_array($response->json())) {
                $this->unavailable(null, "{$field} search failed with HTTP ".$response->status());
            }

            $id = $response->json('0.id');

            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return null;
    }

    /**
     * Sets username and e-mail to the address. False when another account has it (409).
     *
     * @throws PatientEmailChangeUnavailableException refused or unreachable; Keycloak did not change
     */
    public function changeLogin(Person $person, string $email): bool
    {
        $response = $this->put($person, $email, $email);

        if ($response === null) {
            // Unknown whether the change arrived: put the old values back when the caller knows them.
            $this->unavailable($person, self::REASON_NO_CONNECTION);
        }

        if ($response->status() === 409) {
            return false;
        }

        if (! $response->successful()) {
            $this->unavailable($person, 'change refused with HTTP '.$response->status());
        }

        return true;
    }

    /**
     * Puts back the username and address from before the change. False when that did not work either.
     */
    public function restoreLogin(Person $person, string $username, ?string $email): bool
    {
        $response = $this->put($person, $username, $email);

        return $response?->successful() ?? false;
    }

    /**
     * Checks that Keycloak now has the address as username and e-mail; some realm settings ignore a username silently.
     *
     * @throws PatientEmailChangeUnavailableException
     */
    public function assertLogin(Person $person, string $email): void
    {
        $account = $this->account($person);

        if ($account['username'] !== $email || $account['email'] !== $email) {
            $this->unavailable($person, 'username or e-mail not changed by Keycloak');
        }
    }

    /**
     * Ends every session of the account, so tokens from before the change stop working.
     *
     * @throws PatientEmailChangeUnavailableException
     */
    public function logoutAllSessions(Person $person): void
    {
        $response = $this->send($person, 'logout', fn (PendingRequest $http) => $http->post($this->userUrl($person).'/logout'));

        if (! $response->successful()) {
            $this->unavailable($person, 'logout failed with HTTP '.$response->status());
        }
    }

    private function put(Person $person, string $username, ?string $email): ?Response
    {
        try {
            return $this->http($person)->asJson()->put($this->userUrl($person), array_filter([
                'username'      => $username,
                'email'         => $email,
                'emailVerified' => $email !== null ? true : null,
            ], fn ($value) => $value !== null));
        } catch (ConnectionException) {
            return null;
        }
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     *
     * @throws PatientEmailChangeUnavailableException
     */
    private function send(?Person $person, string $what, Closure $request): Response
    {
        try {
            return $request($this->http($person));
        } catch (ConnectionException) {
            $this->unavailable($person, "{$what} failed: no connection");
        }
    }

    private function http(?Person $person): PendingRequest
    {
        $token = $this->keycloakService->getAdminToken() ?? $this->unavailable($person, 'admin token unavailable');

        return Http::withToken($token)->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)->timeout(self::TIMEOUT_SECONDS);
    }

    private function usersUrl(): string
    {
        return KeycloakConfig::internalUrl('/admin/realms/'.KeycloakConfig::realm().'/users');
    }

    private function userUrl(Person $person): string
    {
        return $this->usersUrl().'/'.rawurlencode((string) $person->keycloak_user_id);
    }

    private function unavailable(?Person $person, string $reason): never
    {
        Log::warning('Patient login address: Keycloak unavailable', ['person_id' => $person?->id, 'reason' => $reason]);

        throw new PatientEmailChangeUnavailableException($reason);
    }
}
