<?php

declare(strict_types=1);

function pp_resource_eis(string $pad): ?array
{
    if (preg_match('#^/api/patient/(?:me|[A-Za-z0-9._-]{1,128})/(documents|appointments|sales|forms|messages|notifications|address-book)/([A-Za-z0-9._-]{1,128})(?:/|$)#', $pad, $match) !== 1) {
        return null;
    }
    if ($match[2] === 'mark_as_read') {
        return null;
    }

    return ['soort' => $match[1], 'id' => $match[2]];
}

function pp_patient_basis(string $pad): string
{
    if (preg_match('#^(/api/patient/(?:me|[A-Za-z0-9._-]{1,128}))(?:/|$)#', $pad, $match) !== 1) {
        return '';
    }

    return $match[1];
}

function pp_lijst_uit(mixed $json): array
{
    if (! is_array($json)) {
        return [];
    }
    if ($json === [] || array_keys($json) === range(0, count($json) - 1)) {
        return $json;
    }
    if (isset($json['data']) && is_array($json['data'])) {
        return $json['data'];
    }
    if (isset($json['notifications']) && is_array($json['notifications'])) {
        return $json['notifications'];
    }

    return [];
}

function pp_ids_uit_lijst(mixed $json): array
{
    $ids = [];
    foreach (pp_lijst_uit($json) as $item) {
        if (is_array($item) && isset($item['id']) && $item['id'] !== '' && $item['id'] !== null) {
            $ids[(string) $item['id']] = true;
        }
    }

    return $ids;
}

function pp_crm_json(string $upstream, string $token, string $pad): mixed
{
    $res = pp_http('GET', $upstream.$pad, null, [
        'Authorization' => 'Bearer '.$token,
        'Accept'        => 'application/json',
    ], 20);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        return null;
    }

    return json_decode($res['body'], true);
}

function pp_ids_van_lijst(string $upstream, string $token, string $basis, string $soort): ?array
{
    $ids = [];
    for ($page = 1; $page <= 20; $page++) {
        $json = pp_crm_json($upstream, $token, $basis.'/'.$soort.'?per_page=100&page='.$page);
        if ($json === null) {
            return null;
        }
        $batch = pp_ids_uit_lijst($json);
        foreach ($batch as $id => $_) {
            $ids[$id] = true;
        }
        $laatste = 1;
        if (is_array($json) && isset($json['meta']['last_page'])) {
            $laatste = (int) $json['meta']['last_page'];
        } elseif (is_array($json) && isset($json['last_page'])) {
            $laatste = (int) $json['last_page'];
        }
        if ($page >= $laatste || $batch === []) {
            break;
        }
    }

    return $ids;
}

function pp_eigen_resource_ontbreekt(string $pad, string $upstream, string $token): bool
{
    $eis = pp_resource_eis($pad);
    if ($eis === null) {
        return false;
    }
    $basis = pp_patient_basis($pad);
    if ($basis === '') {
        return true;
    }
    $ids = pp_ids_van_lijst($upstream, $token, $basis, $eis['soort']);

    return $ids === null || ! isset($ids[$eis['id']]);
}

function pp_vreemd_gesprek_of_traject(string $pad, string $upstream, string $token, ?string $body, string $contentType): bool
{
    $basis = pp_patient_basis($pad);
    if ($basis === '' || $body === null || $body === '') {
        return false;
    }
    $gesprek = '';
    $traject = '';
    $type = strtolower($contentType);
    if (str_contains($type, 'application/json')) {
        $json = json_decode($body, true);
        if (! is_array($json)) {
            return true;
        }
        $gesprek = isset($json['conversation_id']) ? (string) $json['conversation_id'] : '';
        if (isset($json['sale_id'])) {
            $traject = (string) $json['sale_id'];
        } elseif (isset($json['order_id'])) {
            $traject = (string) $json['order_id'];
        }
    } elseif (str_contains($type, 'multipart/form-data')) {
        $gesprek = pp_veld_uit_multipart($body, $contentType, 'conversation_id');
        $traject = pp_veld_uit_multipart($body, $contentType, 'sale_id');
        if ($traject === '') {
            $traject = pp_veld_uit_multipart($body, $contentType, 'order_id');
        }
    }
    if ($gesprek !== '') {
        if (preg_match('/^\d+$/', $gesprek) !== 1) {
            return true;
        }
        $conversations = pp_crm_json($upstream, $token, $basis.'/conversations');
        $messages = pp_crm_json($upstream, $token, $basis.'/messages?per_page=100');
        $ids = pp_ids_uit_lijst($conversations);
        foreach (pp_lijst_uit($messages) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = $item['conversation_id'] ?? $item['thread_id'] ?? null;
            if ($id !== null && $id !== '') {
                $ids[(string) $id] = true;
            }
        }
        if (! isset($ids[$gesprek])) {
            return true;
        }
    }
    if ($traject !== '') {
        if (preg_match('/^\d+$/', $traject) !== 1) {
            return true;
        }
        $ids = pp_ids_van_lijst($upstream, $token, $basis, 'sales');
        if ($ids === null || ! isset($ids[$traject])) {
            return true;
        }
    }

    return false;
}
