<?php
declare(strict_types=1);

/**
 * httpOnly refresh-cookie endpoints voor public_html (zelfde contract als Node/Docker).
 * POST/DELETE /auth/sessie — POST /auth/sessie/vernieuw
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/twee-factor.php';

const PP_COOKIE = 'pp_rt';
const PP_COOKIE_PAD = '/auth/sessie';
const PP_COOKIE_MAX = 8 * 60 * 60;

if (pp_rate_beperkt('auth-sessie', 30, 60)) {
    pp_json(429, ['ok' => false]);
}

$methode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$pad = parse_url($uri, PHP_URL_PATH) ?: '/';

if ($methode === 'OPTIONS') {
    pp_no_content();
}

if ($pad === '/auth/sessie/wachtwoord-policy' && $methode === 'GET') {
    if (pp_rate_beperkt('auth-policy', 10, 60)) {
        pp_json(429, ['ok' => false]);
    }
    require __DIR__ . '/wachtwoord-policy.php';
    pp_json(200, pp_wachtwoord_policy());
}

if (in_array($methode, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
    pp_eis_herkomst();
}

$secure = pp_is_https();

function pp_zet_cookie(string $refresh, bool $secure): void
{
    $opts = [
        'expires' => time() + PP_COOKIE_MAX,
        'path' => PP_COOKIE_PAD,
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => $secure,
    ];
    setcookie(PP_COOKIE, $refresh, $opts);
}

function pp_profiel_uit_verzoek(bool $secure): ?array
{
    $bearer = pp_bearer();
    if ($bearer !== '') {
        return pp_keycloak_profiel($bearer);
    }
    $refresh = isset($_COOKIE[PP_COOKIE]) ? (string) $_COOKIE[PP_COOKIE] : '';
    if ($refresh === '') {
        return null;
    }
    $cfg = pp_config();
    $kc = pp_https_basis((string) ($cfg['keycloak_url'] ?? ''));
    $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
    $client = pp_veilige_naam((string) ($cfg['keycloak_client_id'] ?? ''), 'patient-portal');
    if ($kc === '' || $realm === '' || $client === '') {
        return null;
    }
    $res = pp_http('POST', $kc . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/token', http_build_query([
        'grant_type' => 'refresh_token',
        'client_id' => $client,
        'refresh_token' => $refresh,
    ]), [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Accept' => 'application/json',
    ], 10);
    $data = json_decode($res['body'], true);
    if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($data) || empty($data['access_token'])) {
        return null;
    }
    if (!empty($data['refresh_token']) && is_string($data['refresh_token'])) {
        pp_zet_cookie($data['refresh_token'], $secure);
        $_COOKIE[PP_COOKIE] = $data['refresh_token'];
    }
    return pp_keycloak_profiel((string) $data['access_token']);
}

function pp_wis_cookie(bool $secure): void
{
    $opts = [
        'expires' => time() - 3600,
        'path' => PP_COOKIE_PAD,
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => $secure,
    ];
    setcookie(PP_COOKIE, '', $opts);
}

if ($pad === '/auth/sessie/login' && $methode === 'POST') {
    pp_json(410, ['ok' => false]);
}

if ($pad === '/auth/sessie/koppel' && $methode === 'POST') {
    $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_starts_with($type, 'application/json')) {
        pp_json(415, ['ok' => false]);
    }
    $body = pp_lees_json_body();
    $access = isset($body['access_token']) && is_string($body['access_token']) ? $body['access_token'] : '';
    $refresh = isset($body['refresh_token']) && is_string($body['refresh_token']) ? $body['refresh_token'] : '';
    $profiel = pp_keycloak_profiel($access);
    if ($profiel === null || $refresh === '' || strlen($refresh) > 4096 || strlen($access) > 8192) {
        pp_json(400, ['ok' => false]);
    }
    $cfg = pp_config();
    $kc = pp_https_basis((string) ($cfg['keycloak_url'] ?? ''));
    $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
    $client = pp_veilige_naam((string) ($cfg['keycloak_client_id'] ?? ''), 'patient-portal');
    if ($realm === '' || $client === '') {
        pp_json(503, ['ok' => false]);
    }
    $res = pp_http('POST', $kc . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/token', http_build_query([
        'grant_type' => 'refresh_token',
        'client_id' => $client,
        'refresh_token' => $refresh,
    ]), [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Accept' => 'application/json',
    ], 15);
    $data = json_decode($res['body'], true);
    if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($data) || empty($data['access_token']) || empty($data['refresh_token'])) {
        pp_json(401, ['ok' => false]);
    }
    $nieuw = pp_keycloak_profiel((string) $data['access_token']);
    if ($nieuw === null || !hash_equals($profiel['sub'], $nieuw['sub'])) {
        pp_json(401, ['ok' => false]);
    }
    pp_zet_cookie((string) $data['refresh_token'], $secure);
    pp_zet_sid_cookie(pp_nieuwe_sessie_id(), $secure);
    pp_wis_2fa_cookie($secure);
    pp_json(200, ['ok' => true, 'twee_factor_nodig' => true]);
}

if ($pad === '/auth/sessie' && $methode === 'POST') {
    pp_json(405, ['ok' => false]);
}

if ($pad === '/auth/sessie' && $methode === 'DELETE') {
    $refresh = isset($_COOKIE[PP_COOKIE]) ? (string) $_COOKIE[PP_COOKIE] : '';
    if ($refresh !== '') {
        $cfg = pp_config();
        $kc = rtrim((string) ($cfg['keycloak_url'] ?? ''), '/');
        $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
        $client = pp_veilige_naam((string) ($cfg['keycloak_client_id'] ?? ''), 'patient-portal');
        if ($kc !== '' && str_starts_with($kc, 'https://') && $realm !== '' && $client !== '') {
            pp_http(
                'POST',
                $kc . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/logout',
                http_build_query([
                    'client_id' => $client,
                    'refresh_token' => $refresh,
                ]),
                [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept' => 'application/json',
                ],
                8,
            );
        }
    }
    pp_wis_cookie($secure);
    pp_wis_2fa_cookie($secure);
    pp_zet_sid_cookie('', $secure, 0);
    pp_no_content();
}

if ($pad === '/auth/sessie/2fa' && $methode === 'GET') {
    $profiel = pp_profiel_uit_verzoek($secure);
    $cookieSub = pp_lees_2fa_sub();
    $geverifieerd = is_array($profiel) && $cookieSub !== '' && hash_equals($profiel['sub'], $cookieSub);
    $email = is_array($profiel) ? (string) ($profiel['email'] ?? '') : '';
    $at = strpos($email, '@');
    $adres = ($at !== false && $at > 0) ? $email[0] . '***' . substr($email, $at) : '';
    pp_json(200, [
        'ok' => true,
        'geverifieerd' => $geverifieerd,
        'sessie' => is_array($profiel),
        'adres' => $adres,
    ]);
}

if ($pad === '/auth/sessie/2fa/verzend' && $methode === 'POST') {
    $profiel = pp_profiel_uit_verzoek($secure);
    if ($profiel === null || $profiel['email'] === '') {
        pp_json(401, ['ok' => false]);
    }
    $body = pp_lees_json_body();
    $opnieuw = is_array($body) && (($body['opnieuw'] ?? false) === true);
    if (!$opnieuw && pp_heeft_geldige_otp($profiel['sub'])) {
        pp_json(200, ['ok' => true, 'hergebruikt' => true]);
    }
    if (pp_rate_beperkt('auth-2fa-verzend', 5, 900) || pp_rate_beperkt('auth-2fa-verzend-' . $profiel['sub'], 5, 900)) {
        pp_json(429, ['ok' => false]);
    }
    $code = (string) random_int(100000, 999999);
    if (!pp_verstuur_2fa_mail($profiel, $code)) {
        pp_json(502, ['ok' => false]);
    }
    pp_bewaar_otp($profiel['sub'], $code);
    pp_json(200, ['ok' => true]);
}

if ($pad === '/auth/sessie/2fa/verifieer' && $methode === 'POST') {
    $profiel = pp_profiel_uit_verzoek($secure);
    if ($profiel === null) {
        pp_json(401, ['ok' => false]);
    }
    $body = pp_lees_json_body();
    $code = isset($body['code']) && is_string($body['code']) ? trim($body['code']) : '';
    if (pp_rate_beperkt('auth-2fa-verifieer', 10, 60)) {
        pp_json(429, ['ok' => false]);
    }
    if (preg_match('/^[0-9]{6}$/', $code) !== 1 || !pp_verifieer_otp($profiel['sub'], $code)) {
        pp_json(401, ['ok' => false]);
    }
    if (pp_lees_sid() === '') {
        pp_json(401, ['ok' => false]);
    }
    pp_zet_2fa_cookie($profiel['sub'], $secure);
    pp_eis_activiteit($profiel['sub']);
    $refresh = isset($_COOKIE[PP_COOKIE]) ? (string) $_COOKIE[PP_COOKIE] : '';
    if ($refresh === '') {
        pp_json(200, ['ok' => true]);
    }
    $cfg = pp_config();
    $kc = pp_https_basis((string) ($cfg['keycloak_url'] ?? ''));
    $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
    $client = pp_veilige_naam((string) ($cfg['keycloak_client_id'] ?? ''), 'patient-portal');
    $res = pp_http('POST', $kc . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/token', http_build_query([
        'grant_type' => 'refresh_token',
        'client_id' => $client,
        'refresh_token' => $refresh,
    ]), [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Accept' => 'application/json',
    ], 10);
    $data = json_decode($res['body'], true);
    if ($res['status'] < 200 || !is_array($data) || empty($data['access_token'])) {
        pp_json(401, ['ok' => false]);
    }
    if (!empty($data['refresh_token']) && is_string($data['refresh_token'])) {
        pp_zet_cookie($data['refresh_token'], $secure);
    }
    pp_json(200, [
        'ok' => true,
        'access_token' => $data['access_token'],
        'id_token' => $data['id_token'] ?? null,
        'expires_in' => $data['expires_in'] ?? null,
    ]);
}

if ($pad === '/auth/sessie/voorwaarden' && ($methode === 'GET' || $methode === 'PUT')) {
    $auth =
        $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';
    $token = '';
    if (is_string($auth) && preg_match('/^Bearer\s+(\S+)/i', $auth, $match) === 1) {
        $token = $match[1];
    }
    $cfg = pp_config();
    $kc = pp_https_basis((string) ($cfg['keycloak_url'] ?? ''));
    $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
    if ($token === '' || $realm === '') {
        pp_json(401, ['ok' => false]);
    }
    $userinfo = pp_http(
        'GET',
        $kc . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/userinfo',
        null,
        [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ],
        10,
    );
    $profiel = json_decode($userinfo['body'], true);
    $userId = is_array($profiel) && isset($profiel['sub']) && is_string($profiel['sub'])
        ? $profiel['sub']
        : '';
    $cookieSub = pp_lees_2fa_sub();
    if ($userinfo['status'] < 200 || $userinfo['status'] >= 300 || $userId === '' || $cookieSub === '' || !hash_equals($cookieSub, $userId)) {
        pp_json(401, ['ok' => false]);
    }

    $map = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    $bestand = $map . DIRECTORY_SEPARATOR . 'voorwaarden.json';
    $users = [];
    if (is_file($bestand)) {
        $gelezen = json_decode((string) file_get_contents($bestand), true);
        if (is_array($gelezen) && isset($gelezen['users']) && is_array($gelezen['users'])) {
            $users = $gelezen['users'];
        }
    }

    if ($methode === 'GET') {
        $versie = isset($users[$userId]) && is_string($users[$userId]) ? $users[$userId] : null;
        if (!is_string($versie) || preg_match('/^[0-9]{4}\.[0-9]+$/', $versie) !== 1) {
            $versie = null;
        }
        pp_json(200, ['ok' => true, 'versie' => $versie]);
    }

    $body = pp_lees_json_body();
    $versie = isset($body['versie']) && is_string($body['versie']) ? trim($body['versie']) : '';
    if (preg_match('/^[0-9]{4}\.[0-9]+$/', $versie) !== 1) {
        pp_json(400, ['ok' => false]);
    }
    if (!is_dir($map) && !mkdir($map, 0700, true) && !is_dir($map)) {
        pp_json(500, ['ok' => false]);
    }
    $users[$userId] = $versie;
    $tijdelijk = $bestand . '.' . getmypid() . '.tmp';
    if (file_put_contents($tijdelijk, json_encode(['users' => $users]), LOCK_EX) === false) {
        pp_json(500, ['ok' => false]);
    }
    @chmod($tijdelijk, 0600);
    if (!rename($tijdelijk, $bestand)) {
        if (!copy($tijdelijk, $bestand)) {
            pp_json(500, ['ok' => false]);
        }
        @unlink($tijdelijk);
    }
    @chmod($bestand, 0600);
    pp_json(200, ['ok' => true, 'versie' => $versie]);
}

if ($pad === '/auth/sessie/vernieuw' && $methode === 'POST') {
    $refresh = isset($_COOKIE[PP_COOKIE]) ? (string) $_COOKIE[PP_COOKIE] : '';
    if ($refresh === '') {
        // Geen sessie is de normale uitgelogde stand, geen autorisatiefout.
        pp_no_content();
    }

    $cfg = pp_config();
    $kc = pp_https_basis((string) ($cfg['keycloak_url'] ?? ''));
    $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
    $client = pp_veilige_naam((string) ($cfg['keycloak_client_id'] ?? ''), 'patient-portal');
    if ($realm === '' || $client === '') {
        pp_json(503, ['ok' => false, 'error' => 'keycloak-url-ontbreekt']);
    }

    $tokenUrl = $kc . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/token';
    $form = http_build_query([
        'grant_type' => 'refresh_token',
        'client_id' => $client,
        'refresh_token' => $refresh,
    ]);
    $res = pp_http('POST', $tokenUrl, $form, [
        'Content-Type' => 'application/x-www-form-urlencoded',
        'Accept' => 'application/json',
    ], 10);

    $data = json_decode($res['body'], true);
    if (!is_array($data)) {
        $data = [];
    }

    if ($res['status'] < 200 || $res['status'] >= 300 || empty($data['access_token'])) {
        if (in_array($res['status'], [400, 401, 403], true)) {
            pp_wis_cookie($secure);
            pp_wis_2fa_cookie($secure);
            pp_zet_sid_cookie('', $secure, 0);
        }
        pp_json($res['status'] === 429 ? 429 : 401, ['ok' => false]);
    }

    $sub = pp_jwt_sub((string) $data['access_token']);
    if (!pp_eis_activiteit($sub)) {
        $cfgIdle = pp_config();
        $kcIdle = pp_https_basis((string) ($cfgIdle['keycloak_url'] ?? ''));
        $realmIdle = pp_veilige_naam((string) ($cfgIdle['keycloak_realm'] ?? ''), 'crm');
        $clientIdle = pp_veilige_naam((string) ($cfgIdle['keycloak_client_id'] ?? ''), 'patient-portal');
        if ($kcIdle !== '' && $realmIdle !== '' && $clientIdle !== '') {
            pp_http(
                'POST',
                $kcIdle . '/realms/' . rawurlencode($realmIdle) . '/protocol/openid-connect/logout',
                http_build_query([
                    'client_id' => $clientIdle,
                    'refresh_token' => $refresh,
                ]),
                [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept' => 'application/json',
                ],
                8,
            );
        }
        pp_wis_cookie($secure);
        pp_wis_2fa_cookie($secure);
        pp_zet_sid_cookie('', $secure, 0);
        pp_wis_activiteit($sub);
        pp_json(401, ['ok' => false]);
    }
    $cookieSub = pp_lees_2fa_sub();
    $nieuw = !empty($data['refresh_token']) && is_string($data['refresh_token'])
        ? $data['refresh_token']
        : $refresh;
    if ($cookieSub === '' || !hash_equals($cookieSub, $sub)) {
        pp_zet_cookie($nieuw, $secure);
        pp_json(403, ['ok' => false, 'twee_factor_nodig' => true]);
    }
    pp_zet_cookie($nieuw, $secure);

    // Geen refresh_token in JSON.
    pp_json(200, [
        'access_token' => $data['access_token'],
        'id_token' => $data['id_token'] ?? null,
        'expires_in' => $data['expires_in'] ?? null,
    ]);
}

pp_json(404, ['ok' => false]);
