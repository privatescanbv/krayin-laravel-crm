<?php
declare(strict_types=1);

function pp_resource_eis(string $pad): ?array
{
    if (preg_match('#^/api/patient/(?:me|[A-Za-z0-9._-]{1,128})(?:/mandates/([A-Za-z0-9._-]{1,128}))?/(documents|appointments|sales|forms|messages|notifications|address-book|mandates|shares|info-cards|email-change-requests)/([A-Za-z0-9._-]{1,128})(?:/|$)#', $pad, $match) !== 1) {
        return null;
    }
    if (in_array($match[3], ['mark_as_read', 'invitations', 'current', 'verify'], true)) {
        return null;
    }
    return ['soort' => $match[2], 'id' => $match[3]];
}

function pp_patient_basis(string $pad): string
{
    if (preg_match('#^(/api/patient/(?:me|[A-Za-z0-9._-]{1,128})(?:/mandates/[A-Za-z0-9._-]{1,128})?)(?:/|$)#', $pad, $match) !== 1) {
        return '';
    }
    return $match[1];
}

function pp_lijst_uit(mixed $json): array
{
    if (!is_array($json)) {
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
        if (is_array($item) && isset($item['card_id']) && $item['card_id'] !== '' && $item['card_id'] !== null) {
            $ids[(string) $item['card_id']] = true;
        }
    }
    return $ids;
}

function pp_crm_json(string $upstream, string $token, string $pad): mixed
{
    $res = pp_http('GET', $upstream . $pad, null, [
        'Authorization' => 'Bearer ' . $token,
        'Accept' => 'application/json',
    ], 20);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        return null;
    }
    return json_decode($res['body'], true);
}

function pp_ids_van_lijst(string $upstream, string $token, string $basis, string $soort, string $query = ''): ?array
{
    $ids = [];
    $saleId = '';
    if ($soort === 'info-cards') {
        parse_str($query, $params);
        $saleId = isset($params['sale_id']) ? (string) $params['sale_id'] : '';
        if (preg_match('/^\d+$/', $saleId) !== 1) {
            return null;
        }
    }
    if ($soort === 'email-change-requests') {
        $json = pp_crm_json($upstream, $token, $basis . '/email-change-requests/current');
        if (!is_array($json)) {
            return null;
        }
        $id = $json['data']['id'] ?? $json['id'] ?? null;
        if ($id !== null && $id !== '') {
            $ids[(string) $id] = true;
        }
        return $ids;
    }
    for ($page = 1; $page <= 20; $page++) {
        $extra = $saleId !== '' ? '&sale_id=' . $saleId : '';
        $json = pp_crm_json($upstream, $token, $basis . '/' . $soort . '?per_page=100&page=' . $page . $extra);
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

function pp_eigen_resource_ontbreekt(string $pad, string $upstream, string $token, string $query = ''): bool
{
    $basisVoorQuery = pp_patient_basis($pad);
    if ($basisVoorQuery !== '') {
        parse_str($query, $queryParams);
        $saleId = isset($queryParams['sale_id']) ? (string) $queryParams['sale_id'] : '';
        if ($saleId !== '') {
            if (preg_match('/^\d+$/', $saleId) !== 1) {
                return true;
            }
            $sales = pp_ids_van_lijst($upstream, $token, $basisVoorQuery, 'sales');
            if ($sales === null || !isset($sales[$saleId])) {
                return true;
            }
        }
        if (preg_match('#/conversations/([A-Za-z0-9._-]{1,128})(?:/|$)#', $pad, $gesprekMatch) === 1) {
            $conversations = pp_crm_json($upstream, $token, $basisVoorQuery . '/conversations');
            $messages = pp_crm_json($upstream, $token, $basisVoorQuery . '/messages?per_page=100');
            if ($conversations === null && $messages === null) {
                return true;
            }
            $gesprekIds = pp_ids_uit_lijst($conversations);
            foreach (pp_lijst_uit($messages) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = $item['conversation_id'] ?? $item['thread_id'] ?? null;
                if ($id !== null && $id !== '') {
                    $gesprekIds[(string) $id] = true;
                }
            }
            if (!isset($gesprekIds[$gesprekMatch[1]])) {
                return true;
            }
        }
    }
    if (preg_match('#^/api/patient/me/mandates/invitations/([A-Za-z0-9._-]{1,128})(?:/|$)#', $pad, $uitnodiging) === 1) {
        $json = pp_crm_json($upstream, $token, '/api/patient/me/mandates/invitations');
        if ($json === null) {
            return true;
        }
        $ids = pp_ids_uit_lijst($json);
        return !isset($ids[$uitnodiging[1]]);
    }
    $eis = pp_resource_eis($pad);
    if ($eis === null) {
        if (preg_match('#^/api/patient/me/mandates/([A-Za-z0-9._-]{1,128})(?:/|$)#', $pad, $match) !== 1 || $match[1] === 'invitations') {
            return false;
        }
        $ids = pp_ids_van_lijst($upstream, $token, '/api/patient/me', 'mandates');
        return $ids === null || !isset($ids[$match[1]]);
    }
    $basis = pp_patient_basis($pad);
    if ($basis === '') {
        return true;
    }
    $mandaat = str_contains($basis, '/mandates/');
    if ($mandaat && preg_match('#/mandates/([A-Za-z0-9._-]{1,128})$#', $basis, $match) === 1) {
        $mandaten = pp_ids_van_lijst($upstream, $token, '/api/patient/me', 'mandates');
        if ($mandaten === null || !isset($mandaten[$match[1]])) {
            return true;
        }
    }
    $ids = pp_ids_van_lijst($upstream, $token, $basis, $eis['soort'], $query);
    if ($ids === null) {
        return true;
    }
    return !isset($ids[$eis['id']]);
}

function pp_mandaat_schrijven_geweigerd(string $pad, string $methode, string $upstream, string $token): bool
{
    if (in_array(strtoupper($methode), ['GET', 'HEAD'], true)) {
        return false;
    }
    if (preg_match('#^/api/patient/me/mandates/([A-Za-z0-9._-]{1,128})/#', $pad, $match) !== 1 || $match[1] === 'invitations') {
        return false;
    }
    $json = pp_crm_json($upstream, $token, '/api/patient/me/mandates/' . rawurlencode($match[1]));
    if (!is_array($json)) {
        return true;
    }
    $rij = isset($json['data']) && is_array($json['data']) ? $json['data'] : $json;
    return ($rij['can_act'] ?? false) !== true;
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
        if (!is_array($json)) {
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
        $conversations = pp_crm_json($upstream, $token, $basis . '/conversations');
        $messages = pp_crm_json($upstream, $token, $basis . '/messages?per_page=100');
        $ids = pp_ids_uit_lijst($conversations);
        foreach (pp_lijst_uit($messages) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = $item['conversation_id'] ?? $item['thread_id'] ?? null;
            if ($id !== null && $id !== '') {
                $ids[(string) $id] = true;
            }
        }
        if (!isset($ids[$gesprek])) {
            return true;
        }
    }
    if ($traject !== '') {
        if (preg_match('/^\d+$/', $traject) !== 1) {
            return true;
        }
        $ids = pp_ids_van_lijst($upstream, $token, $basis, 'sales');
        if ($ids === null || !isset($ids[$traject])) {
            return true;
        }
    }
    if (str_ends_with($pad, '/shares') && str_contains(strtolower($contentType), 'application/json')) {
        $json = json_decode($body, true);
        $documentIds = is_array($json) && isset($json['document_ids']) && is_array($json['document_ids'])
            ? $json['document_ids']
            : [];
        if ($documentIds === []) {
            return true;
        }
        $eigen = pp_ids_van_lijst($upstream, $token, $basis, 'documents');
        if ($eigen === null) {
            return true;
        }
        foreach ($documentIds as $documentId) {
            if (!isset($eigen[(string) $documentId])) {
                return true;
            }
        }
    }
    return false;
}
