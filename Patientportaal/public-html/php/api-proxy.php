<?php
declare(strict_types=1);

/**
 * Same-origin CRM-proxy voor public_html.
 * Eist een bij Keycloak gecontroleerd Bearer-token + 2FA-cookie.
 * Alleen eigen patiëntroutes. De 2FA-cookie is verplicht.
 * Geen API-key, geen cookies naar het CRM.
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/twee-factor.php';
require __DIR__ . '/upload-controle.php';
require __DIR__ . '/resource-eigendom.php';

if (pp_rate_beperkt('api-proxy', 120, 60)) {
    pp_json(429, ['ok' => false]);
}

$methode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($methode === 'OPTIONS') {
    pp_no_content();
}

$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$pad = parse_url($uri, PHP_URL_PATH) ?: '/';
$query = parse_url($uri, PHP_URL_QUERY);

if (!str_starts_with($pad, '/api/')) {
    $pad = '/api/' . ltrim((string) ($_GET['pad'] ?? ''), '/');
}

if (!pp_toegestane_api_methode($methode) || !pp_veilig_api_pad($pad) || !pp_veilige_query(is_string($query) ? $query : null)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo 'Not found';
    exit;
}

$sub = pp_geverifieerd_sub();
if (pp_bearer() === '' || $sub === '') {
    pp_json(401, ['ok' => false]);
}
if (!pp_toegestaan_patient_pad($pad, $sub)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo 'Not found';
    exit;
}
if (!pp_2fa_past_bij_bearer() || !pp_eis_activiteit($sub)) {
    pp_json(401, ['ok' => false]);
}

$cfg = pp_config();
$upstream = pp_https_basis((string) ($cfg['crm_upstream'] ?? ''));

$doel = $upstream . $pad;
if (is_string($query) && $query !== '') {
    $doel .= '?' . $query;
}

$headers = [
    'Accept' => substr((string) ($_SERVER['HTTP_ACCEPT'] ?? 'application/json'), 0, 200),
    'Authorization' => 'Bearer ' . pp_bearer(),
];

$body = null;
if (!in_array($methode, ['GET', 'HEAD'], true)) {
    $type = pp_veilig_verzoek_type((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if ($type === '') {
        pp_json(415, ['ok' => false]);
    }
    $headers['Content-Type'] = $type;
    $body = file_get_contents('php://input');
    if ($body === false) {
        $body = '';
    }
    if (strlen($body) > 21 * 1024 * 1024) {
        pp_json(413, ['ok' => false]);
    }
}

if (pp_upload_geweigerd($pad, (string) ($_SERVER['CONTENT_TYPE'] ?? ''), $body)) {
    pp_json(415, ['ok' => false]);
}
if (
    pp_eigen_resource_ontbreekt($pad, $upstream, pp_bearer(), is_string($query) ? $query : '')
    || pp_vreemd_gesprek_of_traject($pad, $upstream, pp_bearer(), $body, (string) ($_SERVER['CONTENT_TYPE'] ?? ''))
) {
    pp_json(404, ['ok' => false]);
}
if (pp_mandaat_schrijven_geweigerd($pad, $methode, $upstream, pp_bearer())) {
    pp_json(403, ['ok' => false]);
}

$res = pp_http($methode, $doel, $body, $headers, 45);
if ($res['status'] >= 300 && $res['status'] < 400) {
    pp_json(502, ['ok' => false]);
}
if (strlen($res['body']) > 25 * 1024 * 1024) {
    pp_json(502, ['ok' => false]);
}

$rawType = '';
if (preg_match('/^Content-Type:\s*(.+)$/mi', $res['headers'], $m)) {
    $rawType = trim($m[1]);
}
$veiligType = pp_veilig_content_type($rawType);
if ($veiligType === '' && $res['status'] !== 204) {
    pp_json(502, ['ok' => false]);
}

http_response_code($res['status'] > 0 ? $res['status'] : 502);
header('Content-Type: ' . ($veiligType !== '' ? $veiligType : 'application/json'));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
echo $res['body'];
