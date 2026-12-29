<?php

declare(strict_types=1);

/**
 * S2S-proxy voor public_html: alleen allowlist + server-side X-API-KEY.
 * Browser → /crm-s2s/... → CRM /api/...
 */

require __DIR__.'/bootstrap.php';

if (pp_rate_beperkt('s2s', 40, 60)) {
    pp_json(429, ['ok' => false]);
}

$methode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
if (parse_url($uri, PHP_URL_QUERY)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    echo 'Not found';
    exit;
}
$pad = parse_url($uri, PHP_URL_PATH) ?: '/';
$pad = preg_replace('#^/crm-s2s#', '', $pad) ?: '/';
if (! str_starts_with($pad, '/')) {
    $pad = '/'.$pad;
}
if (str_starts_with($pad, '/api/')) {
    $pad = substr($pad, 4);
}
if (
    str_contains($pad, '%')
    || str_contains($pad, '\\')
    || str_contains($pad, '..')
    || str_contains($pad, '//')
    || in_array('.', explode('/', $pad), true)
) {
    http_response_code(404);
    header('Cache-Control: no-store');
    echo 'Not found';
    exit;
}

if ($methode !== 'POST') {
    http_response_code(404);
    header('Cache-Control: no-store');
    echo 'Not found';
    exit;
}
pp_eis_herkomst();
$type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (! str_starts_with($type, 'application/json')) {
    pp_json(415, ['ok' => false]);
}

$allowed = [
    ['POST', '#^/patient/forgot-password$#'],
    ['POST', '#^/patient/[A-Za-z0-9._-]+/password/reset$#'],
    ['POST', '#^/patient/password/reset$#'],
];

$ok = false;
foreach ($allowed as [$m, $re]) {
    if ($methode === $m && preg_match($re, $pad) === 1) {
        $ok = true;
        break;
    }
}
if (! $ok) {
    http_response_code(404);
    header('Cache-Control: no-store');
    echo 'Not found';
    exit;
}

$cfg = pp_config();
$upstream = pp_https_basis((string) ($cfg['crm_upstream'] ?? ''));
$key = (string) ($cfg['crm_api_key'] ?? '');
if ($key === '') {
    pp_json(503, ['ok' => false, 'error' => 's2s-niet-geconfigureerd']);
}

$body = file_get_contents('php://input');
if ($body === false) {
    $body = '';
}
if (strlen($body) > 8192) {
    pp_json(400, ['ok' => false]);
}
$payload = json_decode($body, true);
$email = is_array($payload) && isset($payload['email']) && is_string($payload['email']) ? trim($payload['email']) : '';
$resetNodig = $pad !== '/patient/forgot-password';
$token = is_array($payload) && isset($payload['reset_token']) && is_string($payload['reset_token']) ? trim($payload['reset_token']) : '';
$wachtwoord = is_array($payload) && isset($payload['password']) && is_string($payload['password']) ? $payload['password'] : '';
$bevestiging = is_array($payload) && isset($payload['password_confirmation']) && is_string($payload['password_confirmation']) ? $payload['password_confirmation'] : '';
if (
    ! is_array($payload)
    || $email === ''
    || strlen($email) > 254
    || ! str_contains($email, '@')
    || ($resetNodig && ($token === '' || strlen($token) > 512 || $wachtwoord === '' || strlen($wachtwoord) > 256 || $wachtwoord !== $bevestiging))
) {
    pp_json(400, ['ok' => false]);
}

$doel = $upstream.'/api'.$pad;
$res = pp_http('POST', $doel, $body, [
    'Content-Type' => 'application/json',
    'Accept'       => 'application/json',
    'X-API-KEY'    => $key,
]);

if ($res['status'] < 200 || $res['status'] >= 300 || strlen($res['body']) > 16384) {
    pp_json($res['status'] === 429 ? 429 : 400, ['ok' => false]);
}
$json = json_decode($res['body'], true);
if (! is_array($json)) {
    pp_json(502, ['ok' => false]);
}
pp_json($res['status'], $json);
