<?php
// ============================================================
// BuildingOps — API: Visitor Check-In
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard','manager','superadmin']);

header('Content-Type: application/json');

$raw  = json_decode(file_get_contents('php://input'), true) ?? [];
$POST = array_merge($_POST, $raw);
verifyCsrf($POST['csrf_token'] ?? null);

$db         = getDB();
$guardId    = currentUserId();
$propertyId = currentPropertyId();
$visitorId  = (int)($POST['visitor_id'] ?? 0);

if (!$visitorId) { echo json_encode(['error' => 'Invalid visitor ID.']); exit; }

// Verify visitor belongs to this property
$stmt = $db->prepare("SELECT * FROM visitors WHERE id = ? AND property_id = ?");
$stmt->execute([$visitorId, $propertyId]);
$visitor = $stmt->fetch();

if (!$visitor) { echo json_encode(['error' => 'Visitor not found.']); exit; }
if ($visitor['status'] !== 'approved') { echo json_encode(['error' => 'Visitor pass is not in approved status. Current: ' . $visitor['status']]); exit; }

// Check if already checked in
$stmt = $db->prepare("SELECT id FROM visitor_checkins WHERE visitor_id = ? AND checked_out_at IS NULL");
$stmt->execute([$visitorId]);
if ($stmt->fetch()) { echo json_encode(['error' => 'Visitor is already checked in.']); exit; }

// Insert check-in record
$db->prepare("INSERT INTO visitor_checkins (visitor_id, checked_in_at, checked_in_by) VALUES (?, NOW(), ?)")
   ->execute([$visitorId, $guardId]);

// Update visitor status
$db->prepare("UPDATE visitors SET status = 'checked_in', updated_at = NOW() WHERE id = ?")
   ->execute([$visitorId]);

// Optional: open the gate/barrier via Dahua (no-op unless configured & enabled).
$barrier = null;
try {
    require_once __DIR__ . '/../config/dahua.php';
    $cfg = dahuaConfig($db, $propertyId);
    if ($cfg && (int)$cfg['enabled'] === 1 && (int)$cfg['auto_open_barrier'] === 1) {
        $barrier = dahuaOpenBarrier($db, $propertyId);
    }
} catch (Throwable $e) {
    error_log('Dahua barrier open failed: ' . $e->getMessage());
}

echo json_encode(['success' => true, 'message' => 'Check-in recorded.', 'barrier' => $barrier]);
