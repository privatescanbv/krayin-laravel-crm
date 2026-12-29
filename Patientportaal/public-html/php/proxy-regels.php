<?php

declare(strict_types=1);

function pp_veilig_api_pad(string $pad): bool
{
    if (strlen($pad) > 512) {
        return false;
    }
    if (str_contains($pad, '..') || str_contains($pad, '\\') || str_contains($pad, '%') || str_contains($pad, '//')) {
        return false;
    }
    foreach (explode('/', $pad) as $deel) {
        if ($deel === '.' || $deel === '..') {
            return false;
        }
    }

    return preg_match('#^/api/[A-Za-z0-9/_-]+$#', $pad) === 1;
}

function pp_toegestaan_patient_pad(string $pad, string $subject): bool
{
    if (! pp_veilig_api_pad($pad) || preg_match('/^[A-Za-z0-9._-]{1,128}$/', $subject) !== 1) {
        return false;
    }
    if ($subject === '.' || $subject === '..') {
        return false;
    }
    if ($pad === '/api/keycloak/persons/'.$subject) {
        return true;
    }
    $delen = explode('/', $pad);
    if (($delen[1] ?? '') !== 'api' || ($delen[2] ?? '') !== 'patient') {
        return false;
    }
    $id = $delen[3] ?? '';
    if ($id !== 'me' && $id !== $subject) {
        return false;
    }
    if (
        $pad === '/api/patient/forgot-password'
        || str_ends_with($pad, '/forgot-password')
        || str_ends_with($pad, '/password/reset')
    ) {
        return false;
    }

    return true;
}

function pp_veilige_query(?string $query): bool
{
    if ($query === null || $query === '') {
        return true;
    }
    if (strlen($query) > 1024 || str_contains($query, '..') || str_contains($query, '\\') || str_contains($query, '%')) {
        return false;
    }

    return preg_match('/^[A-Za-z0-9_\-=&.]*$/', $query) === 1;
}

function pp_toegestane_api_methode(string $methode): bool
{
    return in_array($methode, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], true);
}

function pp_veilig_content_type(string $raw): string
{
    $waarde = strtolower(trim(explode(';', $raw)[0]));
    if ($waarde === '') {
        return 'application/octet-stream';
    }
    if (
        str_contains($waarde, 'html')
        || str_contains($waarde, 'svg')
        || str_contains($waarde, 'javascript')
        || str_contains($waarde, 'xml')
    ) {
        return '';
    }
    $ok = [
        'application/json',
        'application/pdf',
        'application/octet-stream',
        'application/zip',
        'text/plain',
        'text/csv',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/tiff',
    ];
    if (in_array($waarde, $ok, true) || str_starts_with($waarde, 'application/vnd.') || str_starts_with($waarde, 'audio/') || str_starts_with($waarde, 'video/')) {
        return $waarde;
    }

    return '';
}

function pp_veilig_verzoek_type(string $raw): string
{
    $waarde = strtolower(trim(explode(';', $raw)[0]));
    if ($waarde === '') {
        return 'application/json';
    }
    if (in_array($waarde, ['application/json', 'multipart/form-data', 'application/x-www-form-urlencoded'], true)) {
        return substr(trim(explode("\n", $raw)[0]), 0, 180);
    }

    return '';
}

function pp_bearer(): string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (! is_string($auth) || preg_match('/^Bearer\s+(\S+)/i', $auth, $match) !== 1) {
        return '';
    }

    return $match[1];
}

function pp_jwt_sub(string $token): string
{
    $delen = explode('.', $token);
    if (count($delen) < 2) {
        return '';
    }
    $json = base64_decode(strtr($delen[1], '-_', '+/'), true);
    if ($json === false) {
        return '';
    }
    $parsed = json_decode($json, true);

    return is_array($parsed) && isset($parsed['sub']) && is_string($parsed['sub']) ? $parsed['sub'] : '';
}
