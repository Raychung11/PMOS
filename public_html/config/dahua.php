<?php
// ============================================================
// BuildingOps — Dahua DEPP Integration Adapter
// ------------------------------------------------------------
// This is the ONLY file that needs Dahua's protocol specifics.
// Everything marked TODO(DEPP spec) must be filled in from the
// protocol document you download after DEPP approval:
//   - base URL / endpoint paths
//   - request signing / authentication scheme
//   - webhook signature verification
//   - the exact field names in device event payloads
// Until configured, every call is a safe no-op so the rest of
// the app keeps working.
// ============================================================

// TODO(DEPP spec): replace with the real endpoint paths from the protocol doc.
const DAHUA_EP_OPEN_DOOR = '/api/access/openDoor';   // placeholder
const DAHUA_EP_EVENTS    = '/api/events/query';       // placeholder

/** Load a property's Dahua config row (or null). */
function dahuaConfig(PDO $db, int $propertyId): ?array {
    $stmt = $db->prepare("SELECT * FROM dahua_config WHERE property_id = ?");
    $stmt->execute([$propertyId]);
    return $stmt->fetch() ?: null;
}

function dahuaEnabled(PDO $db, int $propertyId): bool {
    $cfg = dahuaConfig($db, $propertyId);
    return $cfg && (int)$cfg['enabled'] === 1 && !empty($cfg['base_url']);
}

/** Normalise a plate for comparison: uppercase, alphanumerics only. */
function dahuaNormalizePlate(?string $plate): string {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate ?? ''));
}

/**
 * Signed HTTP request to a Dahua device/cloud endpoint.
 * TODO(DEPP spec): implement the real authentication (appId + signature,
 * bearer token, or Digest) exactly as the protocol document specifies.
 * Returns ['ok'=>bool, 'status'=>int, 'data'=>mixed, 'error'=>?string].
 */
function dahuaRequest(array $cfg, string $method, string $path, array $body = []): array {
    if (empty($cfg['base_url'])) return ['ok'=>false, 'status'=>0, 'data'=>null, 'error'=>'not_configured'];
    $url = rtrim($cfg['base_url'], '/') . $path;

    $headers = ['Content-Type: application/json'];
    // TODO(DEPP spec): add authentication headers / query signature here.
    // e.g. $headers[] = 'Authorization: Bearer ' . dahuaToken($cfg);
    //      or append &sign=HMAC(app_secret, canonicalString) to $url.

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
    ]);
    if (strtoupper($method) !== 'GET') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($resp === false) return ['ok'=>false, 'status'=>$status, 'data'=>null, 'error'=>$err ?: 'request_failed'];
    $data = json_decode($resp, true);
    return ['ok'=>$status >= 200 && $status < 300, 'status'=>$status, 'data'=>$data ?? $resp, 'error'=>null];
}

/**
 * Open a barrier / door. Safe no-op until configured.
 * @return array ['ok'=>bool, 'error'=>?string]
 */
function dahuaOpenBarrier(PDO $db, int $propertyId, ?string $deviceSn = null): array {
    $cfg = dahuaConfig($db, $propertyId);
    if (!$cfg || (int)$cfg['enabled'] !== 1) return ['ok'=>false, 'error'=>'disabled'];

    // Pick the barrier device if none specified.
    if (!$deviceSn) {
        $stmt = $db->prepare("SELECT device_sn FROM dahua_devices WHERE property_id = ? AND type = 'access' AND active = 1 ORDER BY id LIMIT 1");
        $stmt->execute([$propertyId]);
        $deviceSn = $stmt->fetchColumn() ?: null;
    }
    if (!$deviceSn) return ['ok'=>false, 'error'=>'no_access_device'];

    // TODO(DEPP spec): shape the body per the openDoor protocol.
    $res = dahuaRequest($cfg, 'POST', DAHUA_EP_OPEN_DOOR, ['deviceSn'=>$deviceSn, 'channel'=>0]);
    return ['ok'=>$res['ok'], 'error'=>$res['error']];
}

/**
 * Verify an inbound webhook is genuinely from the configured Dahua system.
 * TODO(DEPP spec): implement the real signature scheme (HMAC over the raw
 * body with webhook_secret, or whatever the push protocol defines).
 * Until then, if a webhook_secret is set we require a matching ?token=.
 */
function dahuaVerifyWebhook(array $cfg, string $rawBody, array $query): bool {
    $secret = $cfg['webhook_secret'] ?? '';
    if ($secret === '') return true; // no secret configured → accept (tighten before production)
    return hash_equals($secret, (string)($query['token'] ?? ''));
}

/**
 * Normalise a raw Dahua event payload into our columns.
 * TODO(DEPP spec): map the real field names from the event push protocol.
 * Returns keys: event_type, plate_no, card_no, person_name, direction,
 * event_time, device_sn.
 */
function dahuaNormalizeEvent(array $p): array {
    // Best-effort guesses across common Dahua field names — REVISE per spec.
    $plate = $p['plateNumber'] ?? $p['PlateNumber'] ?? $p['plate'] ?? ($p['ANPR']['PlateNumber'] ?? null);
    $sn    = $p['deviceSn'] ?? $p['sn'] ?? $p['DeviceID'] ?? $p['sourceDevice'] ?? null;
    $card  = $p['cardNo'] ?? $p['CardNo'] ?? null;
    $name  = $p['personName'] ?? $p['PersonName'] ?? $p['name'] ?? null;
    $ts    = $p['time'] ?? $p['eventTime'] ?? $p['createTime'] ?? null;

    // Combine all type-ish fields so a code in one doesn't get masked by another.
    $rawType = strtolower(trim(implode(' ', array_filter([
        $p['eventType'] ?? null, $p['type'] ?? null, $p['code'] ?? null, $p['Action'] ?? null,
    ], fn($v) => is_scalar($v)))));
    if ($plate || str_contains($rawType, 'anpr') || str_contains($rawType, 'traffic') || str_contains($rawType, 'plate')) {
        $type = 'anpr';
    } elseif (str_contains($rawType, 'deny') || str_contains($rawType, 'fail')) {
        $type = 'access_deny';
    } elseif (str_contains($rawType, 'open') || str_contains($rawType, 'grant') || str_contains($rawType, 'pass')) {
        $type = 'access_grant';
    } elseif (str_contains($rawType, 'alarm')) {
        $type = 'alarm';
    } else {
        $type = 'other';
    }

    $dir = 'unknown';
    $rawDir = strtolower((string)($p['direction'] ?? $p['Direction'] ?? ''));
    if (str_contains($rawDir, 'in') || str_contains($rawDir, 'enter')) $dir = 'in';
    elseif (str_contains($rawDir, 'out') || str_contains($rawDir, 'exit')) $dir = 'out';

    $eventTime = null;
    if ($ts) {
        $eventTime = is_numeric($ts) ? date('Y-m-d H:i:s', (int)$ts > 1e11 ? (int)($ts/1000) : (int)$ts) : date('Y-m-d H:i:s', strtotime($ts) ?: time());
    }

    return [
        'event_type'  => $type,
        'plate_no'    => $plate ? substr(dahuaNormalizePlate($plate), 0, 20) : null,
        'card_no'     => $card,
        'person_name' => $name,
        'direction'   => $dir,
        'event_time'  => $eventTime ?: date('Y-m-d H:i:s'),
        'device_sn'   => $sn,
    ];
}

/**
 * Given a normalised ANPR event, try to match a visitor by plate for today
 * and (optionally) auto check them in. Returns ['matched_visitor_id'=>?int, 'action'=>string].
 * This logic is spec-independent — it uses our own visitor tables.
 */
function dahuaHandleAnpr(PDO $db, int $propertyId, array $ev, bool $autoCheckin, ?int $deviceId): array {
    $plate = $ev['plate_no'] ?? '';
    if ($plate === '') return ['matched_visitor_id'=>null, 'action'=>'no_plate'];

    // Blacklist check by plate (normalised compare).
    $bl = $db->prepare("SELECT id FROM visitor_blacklist WHERE property_id = ? AND UPPER(REPLACE(vehicle_no,' ','')) = ? LIMIT 1");
    $bl->execute([$propertyId, $plate]);
    if ($bl->fetch()) return ['matched_visitor_id'=>null, 'action'=>'blacklisted'];

    // Find today's approved visitor with this plate.
    $stmt = $db->prepare("SELECT id, status FROM visitors WHERE property_id = ? AND UPPER(REPLACE(vehicle_no,' ','')) = ? AND visit_date = CURDATE() AND status IN ('approved','checked_in') ORDER BY FIELD(status,'approved','checked_in'), id LIMIT 1");
    $stmt->execute([$propertyId, $plate]);
    $v = $stmt->fetch();
    if (!$v) return ['matched_visitor_id'=>null, 'action'=>'no_match'];

    if ($v['status'] === 'checked_in') return ['matched_visitor_id'=>(int)$v['id'], 'action'=>'already_checked_in'];
    if (!$autoCheckin) return ['matched_visitor_id'=>(int)$v['id'], 'action'=>'matched_no_action'];

    // Auto check-in (mirrors api/visitor_checkin.php).
    $db->prepare("INSERT INTO visitor_checkins (visitor_id, checked_in_at, checked_in_by) VALUES (?, NOW(), NULL)")->execute([$v['id']]);
    $db->prepare("UPDATE visitors SET status = 'checked_in', updated_at = NOW() WHERE id = ?")->execute([$v['id']]);
    return ['matched_visitor_id'=>(int)$v['id'], 'action'=>'auto_checked_in'];
}
