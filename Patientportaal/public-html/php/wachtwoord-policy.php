<?php

declare(strict_types=1);

/**
 * Keycloak-wachtwoordpolicy, alleen de regels.
 * Admin-gegevens blijven in server-config.php.
 */
function pp_wachtwoord_policy(): array
{
    $leeg = ['beschikbaar' => false, 'regels' => []];
    $cachePad = __DIR__.DIRECTORY_SEPARATOR.'data'.DIRECTORY_SEPARATOR.'wachtwoord-policy.json';
    if (is_file($cachePad) && time() - (int) filemtime($cachePad) < 300) {
        $cached = json_decode((string) file_get_contents($cachePad), true);
        if (is_array($cached) && isset($cached['regels']) && is_array($cached['regels'])) {
            return $cached;
        }
    }

    $cfg = pp_config();
    $basis = pp_https_basis((string) ($cfg['keycloak_url'] ?? ''));
    $realm = preg_match('/^[A-Za-z0-9._-]{1,64}$/', (string) ($cfg['keycloak_realm'] ?? '')) === 1
        ? (string) $cfg['keycloak_realm']
        : '';
    $admin = trim((string) ($cfg['keycloak_admin'] ?? ''));
    $wachtwoord = (string) ($cfg['keycloak_admin_password'] ?? '');
    if ($basis === '' || $realm === '' || $admin === '' || $wachtwoord === '') {
        return $leeg;
    }

    $token = pp_keycloak_admin_token($basis, $admin, $wachtwoord);
    if ($token === '') {
        return $leeg;
    }

    $realmRes = pp_http('GET', $basis.'/admin/realms/'.rawurlencode($realm), null, [
        'Authorization' => 'Bearer '.$token,
        'Accept'        => 'application/json',
    ], 8);
    $realmJson = json_decode($realmRes['body'], true);
    if ($realmRes['status'] < 200 || $realmRes['status'] >= 300 || ! is_array($realmJson)) {
        return $leeg;
    }

    $uit = pp_parse_password_policy((string) ($realmJson['passwordPolicy'] ?? ''));
    $map = dirname($cachePad);
    if (! is_dir($map)) {
        @mkdir($map, 0700, true);
    }
    if (is_dir($map)) {
        file_put_contents($cachePad, json_encode($uit), LOCK_EX);
        @chmod($cachePad, 0600);
    }

    return $uit;
}

function pp_keycloak_admin_token(string $basis, string $admin, string $wachtwoord): string
{
    $body = http_build_query([
        'grant_type' => 'password',
        'client_id'  => 'admin-cli',
        'username'   => $admin,
        'password'   => $wachtwoord,
    ]);
    $res = pp_http('POST', $basis.'/realms/master/protocol/openid-connect/token', $body, [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Accept'       => 'application/json',
    ], 8);
    $json = json_decode($res['body'], true);

    return is_array($json) && isset($json['access_token']) && is_string($json['access_token'])
        ? $json['access_token']
        : '';
}

function pp_parse_password_policy(string $policy): array
{
    $regels = [];
    $uit = [
        'beschikbaar'        => true,
        'minLengte'          => null,
        'minHoofdletters'    => null,
        'minKleineLetters'   => null,
        'minCijfers'         => null,
        'minSpecialeTekens'  => null,
        'nietGebruikersnaam' => false,
        'nietEmail'          => false,
        'regels'             => &$regels,
    ];
    if (preg_match('/length\((\d+)\)/', $policy, $m) === 1) {
        $uit['minLengte'] = (int) $m[1];
        $regels[] = 'Minimaal '.$uit['minLengte'].' tekens';
    }
    if (preg_match('/upperCase\((\d+)\)/', $policy, $m) === 1) {
        $uit['minHoofdletters'] = (int) $m[1];
        $regels[] = 'Minimaal '.$uit['minHoofdletters'].' hoofdletter'.($uit['minHoofdletters'] === 1 ? '' : 's');
    }
    if (preg_match('/lowerCase\((\d+)\)/', $policy, $m) === 1) {
        $uit['minKleineLetters'] = (int) $m[1];
        $regels[] = 'Minimaal '.$uit['minKleineLetters'].' kleine letter'.($uit['minKleineLetters'] === 1 ? '' : 's');
    }
    if (preg_match('/digits\((\d+)\)/', $policy, $m) === 1) {
        $uit['minCijfers'] = (int) $m[1];
        $regels[] = 'Minimaal '.$uit['minCijfers'].' cijfer'.($uit['minCijfers'] === 1 ? '' : 's');
    }
    if (preg_match('/specialChars\((\d+)\)/', $policy, $m) === 1) {
        $uit['minSpecialeTekens'] = (int) $m[1];
        $regels[] = 'Minimaal '.$uit['minSpecialeTekens'].' specia'.($uit['minSpecialeTekens'] === 1 ? 'al teken' : 'le tekens');
    }
    if (preg_match('/\bnotUsername\b/', $policy) === 1) {
        $uit['nietGebruikersnaam'] = true;
        $regels[] = 'Niet gelijk aan de gebruikersnaam';
    }
    if (preg_match('/\bnotEmail\b/', $policy) === 1) {
        $uit['nietEmail'] = true;
        $regels[] = 'Niet gelijk aan het e-mailadres';
    }
    if ($regels === []) {
        $regels[] = 'Keycloak heeft geen extra wachtwoordeisen ingesteld';
    }

    return $uit;
}
