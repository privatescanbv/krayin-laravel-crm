<?php
declare(strict_types=1);

require_once __DIR__ . '/proxy-regels.php';

const PP_2FA_COOKIE = 'pp_2fa';
const PP_SID_COOKIE = 'pp_sid';
const PP_2FA_TTL = 600;
const PP_2FA_POGINGEN = 5;
const PP_2FA_COOKIE_MAX = 28800;

function pp_b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function pp_b64url_decode(string $raw): string
{
    $pad = strlen($raw) % 4;
    if ($pad > 0) {
        $raw .= str_repeat('=', 4 - $pad);
    }
    $uit = base64_decode(strtr($raw, '-_', '+/'), true);
    return $uit === false ? '' : $uit;
}

function pp_data_map(): string
{
    $map = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($map) && !mkdir($map, 0700, true) && !is_dir($map)) {
        pp_json(500, ['ok' => false]);
    }
    return $map;
}

function pp_auth_geheim(): string
{
    $cfg = pp_config();
    $uitEnv = trim((string) ($cfg['auth_sessie_secret'] ?? ''));
    if (strlen($uitEnv) >= 32) {
        return $uitEnv;
    }
    $pad = pp_data_map() . DIRECTORY_SEPARATOR . 'auth-secret';
    if (is_file($pad)) {
        $bestaand = trim((string) file_get_contents($pad));
        if (strlen($bestaand) >= 32) {
            return $bestaand;
        }
    }
    $nieuw = bin2hex(random_bytes(32));
    file_put_contents($pad, $nieuw, LOCK_EX);
    @chmod($pad, 0600);
    return $nieuw;
}

function pp_hmac(string $waarde): string
{
    return pp_b64url(hash_hmac('sha256', $waarde, pp_auth_geheim(), true));
}

function pp_otp_pad(string $sub): string
{
    return pp_data_map() . DIRECTORY_SEPARATOR . '2fa-' . hash('sha256', $sub) . '.json';
}

function pp_schrijf_prive(string $pad, string $inhoud): void
{
    file_put_contents($pad, $inhoud, LOCK_EX);
    @chmod($pad, 0600);
}

function pp_bewaar_otp(string $sub, string $code): void
{
    $rij = [
        'hash' => pp_hmac('otp|' . $sub . '|' . $code),
        'exp' => time() + PP_2FA_TTL,
        'pogingen' => 0,
    ];
    pp_schrijf_prive(pp_otp_pad($sub), json_encode($rij) ?: '{}');
}

function pp_heeft_geldige_otp(string $sub): bool
{
    $pad = pp_otp_pad($sub);
    if (!is_file($pad)) {
        return false;
    }
    $rij = json_decode((string) file_get_contents($pad), true);
    if (!is_array($rij) || !isset($rij['hash'], $rij['exp'])) {
        return false;
    }
    return time() <= (int) $rij['exp'];
}

function pp_verifieer_otp(string $sub, string $code): bool
{
    $pad = pp_otp_pad($sub);
    $slot = @fopen($pad, 'c+');
    if ($slot === false) {
        return false;
    }
    if (!flock($slot, LOCK_EX)) {
        fclose($slot);
        return false;
    }
    $raw = stream_get_contents($slot);
    $rij = json_decode(is_string($raw) ? $raw : '', true);
    $goed = false;
    if (!is_array($rij) || !isset($rij['hash'], $rij['exp'], $rij['pogingen'])) {
        $rij = null;
    } elseif (time() > (int) $rij['exp'] || (int) $rij['pogingen'] >= PP_2FA_POGINGEN) {
        $rij = null;
    } else {
        $rij['pogingen'] = (int) $rij['pogingen'] + 1;
        $verwacht = pp_hmac('otp|' . $sub . '|' . trim($code));
        $goed = hash_equals((string) $rij['hash'], $verwacht);
        if ($goed || (int) $rij['pogingen'] >= PP_2FA_POGINGEN) {
            $rij = null;
        }
    }
    if ($rij === null) {
        ftruncate($slot, 0);
        flock($slot, LOCK_UN);
        fclose($slot);
        @unlink($pad);
        return $goed;
    }
    rewind($slot);
    ftruncate($slot, 0);
    fwrite($slot, json_encode($rij) ?: '{}');
    fflush($slot);
    flock($slot, LOCK_UN);
    fclose($slot);
    @chmod($pad, 0600);
    return false;
}

function pp_nieuwe_sessie_id(): string
{
    return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
}

function pp_zet_sid_cookie(string $waarde, bool $secure, int $max = PP_2FA_COOKIE_MAX): void
{
    setcookie(PP_SID_COOKIE, $waarde, [
        'expires' => $waarde === '' ? time() - 3600 : time() + $max,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => $secure,
    ]);
    if ($waarde === '') {
        unset($_COOKIE[PP_SID_COOKIE]);
    } else {
        $_COOKIE[PP_SID_COOKIE] = $waarde;
    }
}

function pp_lees_sid(): string
{
    $ruw = isset($_COOKIE[PP_SID_COOKIE]) ? (string) $_COOKIE[PP_SID_COOKIE] : '';
    return preg_match('/^[A-Za-z0-9_-]{16,64}$/', $ruw) === 1 ? $ruw : '';
}

function pp_zet_2fa_cookie(string $sub, bool $secure): void
{
    $sid = pp_lees_sid();
    if ($sid === '') {
        return;
    }
    $exp = time() + PP_2FA_COOKIE_MAX;
    $payload = $sub . '.' . $exp . '.' . $sid;
    $waarde = pp_b64url($payload) . '.' . pp_hmac($payload);
    setcookie(PP_2FA_COOKIE, $waarde, [
        'expires' => $exp,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => $secure,
    ]);
}

function pp_wis_2fa_cookie(bool $secure): void
{
    setcookie(PP_2FA_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => $secure,
    ]);
}

function pp_lees_2fa_sub(): string
{
    $ruw = isset($_COOKIE[PP_2FA_COOKIE]) ? (string) $_COOKIE[PP_2FA_COOKIE] : '';
    if ($ruw === '' || !str_contains($ruw, '.')) {
        return '';
    }
    $punt = strrpos($ruw, '.');
    if ($punt === false || $punt < 1) {
        return '';
    }
    $payload = pp_b64url_decode(substr($ruw, 0, $punt));
    $sig = substr($ruw, $punt + 1);
    $delen = explode('.', $payload);
    if ($payload === '' || count($delen) < 3) {
        return '';
    }
    $sid = array_pop($delen);
    $exp = (int) array_pop($delen);
    $sub = implode('.', $delen);
    $huidig = pp_lees_sid();
    if ($sub === '' || $exp < time() || $huidig === '' || !is_string($sid) || !hash_equals($huidig, $sid)) {
        return '';
    }
    if (!hash_equals(pp_hmac($payload), $sig)) {
        return '';
    }
    return $sub;
}

function pp_geverifieerd_sub(): string
{
    static $sub = null;
    if (is_string($sub)) {
        return $sub;
    }
    $profiel = pp_keycloak_profiel(pp_bearer());
    $sub = is_array($profiel) ? $profiel['sub'] : '';
    return $sub;
}

function pp_2fa_past_bij_bearer(): bool
{
    $cookieSub = pp_lees_2fa_sub();
    $tokenSub = pp_geverifieerd_sub();
    return $cookieSub !== '' && $tokenSub !== '' && hash_equals($cookieSub, $tokenSub);
}

/**
 * @return array{sub: string, email: string}|null
 */
function pp_keycloak_profiel(string $token): ?array
{
    $cfg = pp_config();
    $kc = rtrim((string) ($cfg['keycloak_url'] ?? ''), '/');
    $realm = pp_veilige_naam((string) ($cfg['keycloak_realm'] ?? ''), 'crm');
    if ($token === '' || $kc === '' || !str_starts_with($kc, 'https://') || $realm === '') {
        return null;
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
    if ($userinfo['status'] < 200 || $userinfo['status'] >= 300 || !is_array($profiel)) {
        return null;
    }
    $sub = isset($profiel['sub']) && is_string($profiel['sub']) ? $profiel['sub'] : '';
    $email = isset($profiel['email']) && is_string($profiel['email']) ? $profiel['email'] : '';
    if ($sub === '') {
        return null;
    }
    return ['sub' => $sub, 'email' => $email];
}

function pp_verstuur_2fa_mail(array $profiel, string $code): bool
{
    $cfg = pp_config();
    $upstream = rtrim((string) ($cfg['crm_upstream'] ?? ''), '/');
    $key = (string) ($cfg['crm_api_key'] ?? '');
    if ($upstream === '' || !str_starts_with($upstream, 'https://') || $key === '' || ($profiel['email'] ?? '') === '') {
        return false;
    }
    $body = json_encode([
        'email' => $profiel['email'],
        'code' => $code,
        'keycloak_user_id' => $profiel['sub'],
    ]);
    $res = pp_http('POST', $upstream . '/api/two-factor/code', $body === false ? '{}' : $body, [
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
        'X-API-KEY' => $key,
    ]);
    return $res['status'] >= 200 && $res['status'] < 300;
}
