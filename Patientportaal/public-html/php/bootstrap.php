<?php
declare(strict_types=1);

/**
 * Gedeelde helpers voor public_html PHP-proxies (S2S + auth-sessie).
 */

function pp_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $pad = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'server-config.php';
    if (!is_file($pad)) {
        pp_json(503, ['ok' => false, 'error' => 'server-config-ontbreekt']);
    }
    /** @var mixed $geladen */
    $geladen = require $pad;
    if (!is_array($geladen)) {
        pp_json(503, ['ok' => false, 'error' => 'server-config-ongeldig']);
    }
    $cfg = $geladen;
    return $cfg;
}

function pp_native_origin(): string
{
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') {
        return '';
    }
    $host = pp_host_uit_url($origin);
    return $host === 'localhost' ? $origin : '';
}

function pp_cors_native(): void
{
    $origin = pp_native_origin();
    if ($origin === '') {
        return;
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Vary: Origin');
}

function pp_json(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    pp_cors_native();
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function pp_no_content(): never
{
    http_response_code(204);
    header('Cache-Control: no-store');
    pp_cors_native();
    exit;
}

function pp_peer_lokaal(): bool
{
    $peer = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return in_array($peer, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
}

function pp_client_ip(): string
{
    if (pp_peer_lokaal()) {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if (is_string($forwarded) && trim($forwarded) !== '') {
            $delen = array_values(array_filter(array_map('trim', explode(',', $forwarded))));
            $laatste = $delen === [] ? '' : (string) $delen[count($delen) - 1];
            if ($laatste !== '') {
                return substr($laatste, 0, 128);
            }
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'onbekend');
}

function pp_host(): string
{
    return strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
}

function pp_host_uit_url(string $waarde): string
{
    $host = parse_url($waarde, PHP_URL_HOST);
    $poort = parse_url($waarde, PHP_URL_PORT);
    if (!is_string($host) || $host === '') {
        return '';
    }
    $host = strtolower($host);
    return is_int($poort) ? $host . ':' . $poort : $host;
}

/** Mutaties alleen vanaf dezelfde host (Origin, anders Referer). */
function pp_herkomst_ok(): bool
{
    $host = pp_host();
    if ($host === '') {
        return false;
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (is_string($origin) && trim($origin) !== '') {
        return pp_host_uit_url(trim($origin)) === $host;
    }
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if (is_string($referer) && trim($referer) !== '') {
        return pp_host_uit_url(trim($referer)) === $host;
    }
    return false;
}

function pp_eis_herkomst(): void
{
    if (!pp_herkomst_ok()) {
        pp_json(403, ['ok' => false]);
    }
}

function pp_https_basis(string $url): string
{
    $url = rtrim($url, '/');
    if ($url === '' || !str_starts_with($url, 'https://')) {
        pp_json(503, ['ok' => false]);
    }
    return $url;
}

function pp_veilige_naam(string $waarde, string $fallback): string
{
    $tekst = $waarde !== '' ? $waarde : $fallback;
    return preg_match('/^[A-Za-z0-9._-]{1,64}$/', $tekst) === 1 ? $tekst : '';
}

/** Eenvoudige file-based rate limit (testfase; Docker heeft in-memory). */
function pp_rate_beperkt(string $bucket, int $max = 30, int $windowSec = 60): bool
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pp-rate';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $sleutel = hash('sha256', $bucket . '|' . pp_client_ip());
    $pad = $dir . DIRECTORY_SEPARATOR . $sleutel;
    $nu = time();
    $data = ['start' => $nu, 'count' => 0];
    if (is_file($pad)) {
        $raw = @file_get_contents($pad);
        $parsed = $raw ? json_decode($raw, true) : null;
        if (is_array($parsed) && isset($parsed['start'], $parsed['count'])) {
            $data = $parsed;
        }
    }
    if ($nu - (int) $data['start'] > $windowSec) {
        $data = ['start' => $nu, 'count' => 1];
    } else {
        $data['count'] = (int) $data['count'] + 1;
    }
    @file_put_contents($pad, json_encode($data), LOCK_EX);
    return $data['count'] > $max;
}

function pp_is_https(): bool
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($host !== '' && !str_starts_with($host, 'localhost') && !str_starts_with($host, '127.0.0.1')) {
        return true;
    }
    $https = $_SERVER['HTTPS'] ?? '';
    if ($https === 'on' || $https === '1') {
        return true;
    }
    $cfg = pp_config();
    if (!empty($cfg['force_secure_cookie'])) {
        return true;
    }
    if (pp_peer_lokaal()) {
        $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $proto = trim(explode(',', $proto)[0]);
        if ($proto === 'https') {
            return true;
        }
    }
    return false;
}

function pp_idle_ms(): int
{
    return 15 * 60 * 1000;
}

function pp_activiteit_pad(string $sub): string
{
    $map = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($map)) {
        @mkdir($map, 0700, true);
    }
    return $map . DIRECTORY_SEPARATOR . 'act-' . hash('sha256', $sub) . '.json';
}

function pp_eis_activiteit(string $sub): bool
{
    if ($sub === '') {
        return false;
    }
    $pad = pp_activiteit_pad($sub);
    $nu = (int) round(microtime(true) * 1000);
    $vorig = 0;
    if (is_file($pad)) {
        $parsed = json_decode((string) file_get_contents($pad), true);
        if (is_array($parsed) && isset($parsed['t'])) {
            $vorig = (int) $parsed['t'];
        }
    }
    if ($vorig > 0 && $nu - $vorig > pp_idle_ms()) {
        @unlink($pad);
        return false;
    }
    @file_put_contents($pad, json_encode(['t' => $nu]), LOCK_EX);
    @chmod($pad, 0600);
    return true;
}

function pp_wis_activiteit(string $sub): void
{
    if ($sub === '') {
        return;
    }
    @unlink(pp_activiteit_pad($sub));
}

function pp_lees_json_body(int $maxBytes = 8192): array
{
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || $raw === '') {
        return [];
    }
    if (strlen($raw) > $maxBytes) {
        pp_json(400, ['ok' => false]);
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * @param array<string, string> $headers
 */
function pp_http(string $method, string $url, ?string $body, array $headers, int $timeoutSec = 15): array
{
    if (!function_exists('curl_init')) {
        pp_json(503, ['ok' => false, 'error' => 'curl-ontbreekt']);
    }
    $ch = curl_init($url);
    $hdr = [];
    foreach ($headers as $k => $v) {
        $hdr[] = $k . ': ' . $v;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_HTTPHEADER => $hdr,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        curl_close($ch);
        return ['status' => 502, 'headers' => '', 'body' => ''];
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'status' => $status,
        'headers' => substr($raw, 0, $headerSize),
        'body' => substr($raw, $headerSize),
    ];
}
