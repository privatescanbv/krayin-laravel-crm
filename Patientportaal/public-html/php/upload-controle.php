<?php
declare(strict_types=1);

function pp_upload_extensie(string $naam): string
{
    $punt = strrpos($naam, '.');
    return $punt === false ? '' : strtolower(substr($naam, $punt + 1));
}

function pp_begint_met(string $bytes, array $waarden): bool
{
    foreach ($waarden as $index => $waarde) {
        if (!isset($bytes[$index]) || ord($bytes[$index]) !== $waarde) {
            return false;
        }
    }
    return true;
}

function pp_document_inhoud_ok(string $naam, string $bytes): bool
{
    $ext = pp_upload_extensie($naam);
    $toegestaan = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'jpg', 'jpeg', 'png', 'tiff', 'heic', 'txt'];
    if (!in_array($ext, $toegestaan, true) || $bytes === '' || strlen($bytes) > 20 * 1024 * 1024) {
        return false;
    }
    if ($ext === 'pdf') {
        return str_starts_with($bytes, '%PDF');
    }
    if ($ext === 'jpg' || $ext === 'jpeg') {
        return pp_begint_met($bytes, [0xff, 0xd8, 0xff]);
    }
    if ($ext === 'png') {
        return pp_begint_met($bytes, [0x89, 0x50, 0x4e, 0x47]);
    }
    if ($ext === 'tiff') {
        return pp_begint_met($bytes, [0x49, 0x49, 0x2a, 0x00]) || pp_begint_met($bytes, [0x4d, 0x4d, 0x00, 0x2a]);
    }
    if ($ext === 'heic') {
        return substr($bytes, 4, 4) === 'ftyp';
    }
    if ($ext === 'docx' || $ext === 'xlsx') {
        return pp_begint_met($bytes, [0x50, 0x4b]);
    }
    if ($ext === 'doc' || $ext === 'xls') {
        return pp_begint_met($bytes, [0xd0, 0xcf, 0x11, 0xe0]);
    }
    if ($ext === 'txt' || $ext === 'csv') {
        return !str_contains(substr($bytes, 0, 512), "\0");
    }
    return false;
}

function pp_zip_media_ok(string $naam, string $bytes): bool
{
    if (strlen($bytes) < 30 || substr($bytes, 0, 4) !== "PK\x03\x04") {
        return false;
    }
    $method = unpack('v', substr($bytes, 8, 2))[1] ?? -1;
    $comp = unpack('V', substr($bytes, 18, 4))[1] ?? 0;
    $nameLen = unpack('v', substr($bytes, 26, 2))[1] ?? 0;
    $extra = unpack('v', substr($bytes, 28, 2))[1] ?? 0;
    $start = 30 + $nameLen + $extra;
    if ($method !== 0 || $comp <= 0 || $start + $comp > strlen($bytes)) {
        return false;
    }
    $binnen = strtolower(substr($bytes, 30, $nameLen));
    if (str_contains($binnen, '..') || str_contains($binnen, '/') || str_contains($binnen, '\\')) {
        return false;
    }
    $volgende = $start + $comp;
    if ($volgende + 4 <= strlen($bytes) && substr($bytes, $volgende, 4) === "PK\x03\x04") {
        return false;
    }
    $inhoud = substr($bytes, $start, $comp);
    if (strtolower($naam) === 'spraakmemo.zip') {
        if (!str_starts_with($binnen, 'spraakmemo.')) {
            return false;
        }
        return pp_audio_inhoud_ok($binnen, $inhoud);
    }
    return str_starts_with($binnen, 'video.') && (substr($inhoud, 4, 4) === 'ftyp' || pp_begint_met($inhoud, [0x1a, 0x45, 0xdf, 0xa3]));
}

function pp_audio_inhoud_ok(string $naam, string $bytes): bool
{
    if ($bytes === '' || strlen($bytes) > 20 * 1024 * 1024) {
        return false;
    }
    $ext = pp_upload_extensie($naam);
    if (strtolower($naam) === 'spraakmemo.zip' || strtolower($naam) === 'video.zip') {
        return pp_zip_media_ok($naam, $bytes);
    }
    if ($ext === 'webm') {
        return pp_begint_met($bytes, [0x1a, 0x45, 0xdf, 0xa3]);
    }
    if ($ext === 'ogg') {
        return str_starts_with($bytes, 'OggS');
    }
    if ($ext === 'wav') {
        return str_starts_with($bytes, 'RIFF');
    }
    if ($ext === 'mp3') {
        return str_starts_with($bytes, 'ID3') || (isset($bytes[0], $bytes[1]) && ord($bytes[0]) === 0xff && (ord($bytes[1]) & 0xe0) === 0xe0);
    }
    if ($ext === 'm4a' || $ext === 'mp4') {
        return substr($bytes, 4, 4) === 'ftyp';
    }
    return false;
}

/**
 * @return list<array{naam: string, bytes: string}>
 */
function pp_bestanden_uit_multipart(string $body, string $contentType): array
{
    if (preg_match('/boundary=([^;]+)/i', $contentType, $match) !== 1) {
        return [];
    }
    $boundary = trim($match[1], " \t\"'");
    if ($boundary === '' || strlen($boundary) > 200) {
        return [];
    }
    $bestanden = [];
    foreach (explode('--' . $boundary, $body) as $deel) {
        $scheiding = strpos($deel, "\r\n\r\n");
        if ($scheiding === false) {
            continue;
        }
        $kop = substr($deel, 0, $scheiding);
        if (preg_match('/filename="([^"]*)"/i', $kop, $naam) !== 1) {
            continue;
        }
        $inhoud = substr($deel, $scheiding + 4);
        if (str_ends_with($inhoud, "\r\n")) {
            $inhoud = substr($inhoud, 0, -2);
        }
        $bestanden[] = ['naam' => $naam[1], 'bytes' => $inhoud];
    }
    return $bestanden;
}

function pp_veld_uit_multipart(string $body, string $contentType, string $veld): string
{
    if (preg_match('/boundary=([^;]+)/i', $contentType, $match) !== 1) {
        return '';
    }
    $boundary = trim($match[1], " \t\"'");
    foreach (explode('--' . $boundary, $body) as $deel) {
        $scheiding = strpos($deel, "\r\n\r\n");
        if ($scheiding === false) {
            continue;
        }
        $kop = substr($deel, 0, $scheiding);
        if (stripos($kop, 'name="' . $veld . '"') === false || stripos($kop, 'filename=') !== false) {
            continue;
        }
        $inhoud = substr($deel, $scheiding + 4);
        if (str_ends_with($inhoud, "\r\n")) {
            $inhoud = substr($inhoud, 0, -2);
        }
        return trim($inhoud);
    }
    return '';
}

function pp_upload_geweigerd(string $pad, string $contentType, ?string $body): bool
{
    $multipart = str_contains(strtolower($contentType), 'multipart/form-data');
    if (!$multipart) {
        return false;
    }
    $document = str_ends_with($pad, '/documents');
    $audio = str_ends_with($pad, '/messages') || str_ends_with($pad, '/conversations');
    if (!$document && !$audio) {
        return true;
    }
    $bestanden = pp_bestanden_uit_multipart((string) $body, $contentType);
    if ($document) {
        return count($bestanden) !== 1 || !pp_document_inhoud_ok($bestanden[0]['naam'], $bestanden[0]['bytes']);
    }
    foreach ($bestanden as $bestand) {
        if (!pp_audio_inhoud_ok($bestand['naam'], $bestand['bytes'])) {
            return true;
        }
    }
    return false;
}
