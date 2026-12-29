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
        if (! isset($bytes[$index]) || ord($bytes[$index]) !== $waarde) {
            return false;
        }
    }

    return true;
}

function pp_document_inhoud_ok(string $naam, string $bytes): bool
{
    $ext = pp_upload_extensie($naam);
    $toegestaan = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'jpg', 'jpeg', 'png', 'tiff', 'heic', 'txt'];
    if (! in_array($ext, $toegestaan, true) || $bytes === '' || strlen($bytes) > 20 * 1024 * 1024) {
        return false;
    }
    if ($ext === 'pdf') {
        return str_starts_with($bytes, '%PDF');
    }
    if ($ext === 'jpg' || $ext === 'jpeg') {
        return pp_begint_met($bytes, [0xFF, 0xD8, 0xFF]);
    }
    if ($ext === 'png') {
        return pp_begint_met($bytes, [0x89, 0x50, 0x4E, 0x47]);
    }
    if ($ext === 'tiff') {
        return pp_begint_met($bytes, [0x49, 0x49, 0x2A, 0x00]) || pp_begint_met($bytes, [0x4D, 0x4D, 0x00, 0x2A]);
    }
    if ($ext === 'heic') {
        return substr($bytes, 4, 4) === 'ftyp';
    }
    if ($ext === 'docx' || $ext === 'xlsx') {
        return pp_begint_met($bytes, [0x50, 0x4B]);
    }
    if ($ext === 'doc' || $ext === 'xls') {
        return pp_begint_met($bytes, [0xD0, 0xCF, 0x11, 0xE0]);
    }
    if ($ext === 'txt' || $ext === 'csv') {
        return ! str_contains(substr($bytes, 0, 512), "\0");
    }

    return false;
}

function pp_audio_inhoud_ok(string $naam, string $bytes): bool
{
    if ($bytes === '' || strlen($bytes) > 20 * 1024 * 1024) {
        return false;
    }
    $ext = pp_upload_extensie($naam);
    if (strtolower($naam) === 'spraakmemo.zip') {
        return pp_begint_met($bytes, [0x50, 0x4B]);
    }
    if ($ext === 'webm') {
        return pp_begint_met($bytes, [0x1A, 0x45, 0xDF, 0xA3]);
    }
    if ($ext === 'ogg') {
        return str_starts_with($bytes, 'OggS');
    }
    if ($ext === 'wav') {
        return str_starts_with($bytes, 'RIFF');
    }
    if ($ext === 'mp3') {
        return str_starts_with($bytes, 'ID3') || (isset($bytes[0], $bytes[1]) && ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0);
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
    foreach (explode('--'.$boundary, $body) as $deel) {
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
    foreach (explode('--'.$boundary, $body) as $deel) {
        $scheiding = strpos($deel, "\r\n\r\n");
        if ($scheiding === false) {
            continue;
        }
        $kop = substr($deel, 0, $scheiding);
        if (stripos($kop, 'name="'.$veld.'"') === false || stripos($kop, 'filename=') !== false) {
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
    if (! $multipart) {
        return false;
    }
    $document = str_ends_with($pad, '/documents');
    $audio = str_ends_with($pad, '/messages') || str_ends_with($pad, '/conversations');
    if (! $document && ! $audio) {
        return true;
    }
    $bestanden = pp_bestanden_uit_multipart((string) $body, $contentType);
    if ($document) {
        return count($bestanden) !== 1 || ! pp_document_inhoud_ok($bestanden[0]['naam'], $bestanden[0]['bytes']);
    }
    foreach ($bestanden as $bestand) {
        if (! pp_audio_inhoud_ok($bestand['naam'], $bestand['bytes'])) {
            return true;
        }
    }

    return false;
}
