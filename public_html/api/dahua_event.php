<?php
// ============================================================
// BuildingOps — Dahua Event Webhook (device push receiver)
// Dahua devices/cloud POST access & ANPR events here.
// Configure the push URL in the device/DEPP as:
//   {APP_URL}/api/dahua_event.php?pid={propertyId}&token={webhook_secret}
// Public endpoint — authenticated by the per-property webhook token.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/dahua.php';

header('Content-Type: application/json');

$propertyId = (int)($_GET['pid'] ?? 0);
if (!$propertyId) { http_response_code(400); echo json_encode(['error'=>'missing pid']); exit; }

$db  = getDB();
$cfg = dahuaConfig($db, $propertyId);
if (!$cfg || (int)$cfg['enabled'] !== 1) { http_response_code(403); echo json_encode(['error'=>'integration disabled']); exit; }

$rawBody = file_get_contents('php://input') ?: '';
if (!dahuaVerifyWebhook($cfg, $rawBody, $_GET)) { http_response_code(401); echo json_encode(['error'=>'unauthorized']); exit; }

$payload = json_decode($rawBody, true);
if (!is_array($payload)) { http_response_code(400); echo json_encode(['error'=>'invalid json']); exit; }

// Some Dahua pushes wrap one-or-more events in an array/envelope.
$events = isset($payload['events']) && is_array($payload['events']) ? $payload['events']
        : (array_is_list($payload) ? $payload : [$payload]);

$results = [];
foreach ($events as $raw) {
    if (!is_array($raw)) continue;
    $ev = dahuaNormalizeEvent($raw);

    // Resolve the registered device (for FK + property sanity).
    $deviceId = null;
    if (!empty($ev['device_sn'])) {
        $d = $db->prepare("SELECT id FROM dahua_devices WHERE property_id = ? AND device_sn = ? LIMIT 1");
        $d->execute([$propertyId, $ev['device_sn']]);
        $deviceId = $d->fetchColumn() ?: null;
    }

    $matchedVisitorId = null; $action = null;
    if ($ev['event_type'] === 'anpr') {
        try {
            $res = dahuaHandleAnpr($db, $propertyId, $ev, (int)$cfg['auto_checkin_anpr'] === 1, $deviceId ? (int)$deviceId : null);
            $matchedVisitorId = $res['matched_visitor_id'];
            $action = $res['action'];
        } catch (Throwable $e) {
            error_log('Dahua ANPR handling failed: ' . $e->getMessage());
            $action = 'error';
        }
    }

    $db->prepare("INSERT INTO dahua_events (property_id, device_id, device_sn, event_type, plate_no, card_no, person_name, direction, event_time, matched_visitor_id, action_taken, raw_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
       ->execute([$propertyId, $deviceId, $ev['device_sn'], $ev['event_type'], $ev['plate_no'], $ev['card_no'], $ev['person_name'], $ev['direction'], $ev['event_time'], $matchedVisitorId, $action, substr($rawBody, 0, 60000)]);

    $results[] = ['type'=>$ev['event_type'], 'plate'=>$ev['plate_no'], 'action'=>$action, 'matched'=>$matchedVisitorId];
}

echo json_encode(['ok'=>true, 'processed'=>count($results), 'results'=>$results]);
