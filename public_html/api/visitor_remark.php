<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard','manager','superadmin']);
header('Content-Type: application/json');
$raw     = json_decode(file_get_contents('php://input'), true) ?? [];
$POST    = array_merge($_POST, $raw);
verifyCsrf($POST['csrf_token'] ?? null);
$db      = getDB();
$visId   = (int)($POST['visitor_id'] ?? 0);
$remark  = trim($POST['remark'] ?? '');
$propId  = currentPropertyId();
if (!$visId || empty($remark)) { echo json_encode(['error' => 'Missing data.']); exit; }
// Confirm the visitor belongs to the caller's property before touching any record.
$stmt = $db->prepare("SELECT id FROM visitors WHERE id = ? AND property_id = ?");
$stmt->execute([$visId, $propId]);
if (!$stmt->fetch()) { echo json_encode(['error' => 'Visitor not found.']); exit; }
// Update most recent checkin record or visitor remarks
$stmt = $db->prepare("SELECT id FROM visitor_checkins WHERE visitor_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$visId]);
$cin = $stmt->fetch();
if ($cin) {
    $db->prepare("UPDATE visitor_checkins SET guard_remark = ? WHERE id = ?")->execute([$remark, $cin['id']]);
} else {
    $db->prepare("UPDATE visitors SET remarks = ? WHERE id = ? AND property_id = ?")->execute([$remark, $visId, $propId]);
}
echo json_encode(['success' => true]);
