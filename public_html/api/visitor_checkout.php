<?php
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

$stmt = $db->prepare("SELECT * FROM visitors WHERE id = ? AND property_id = ?");
$stmt->execute([$visitorId, $propertyId]);
$visitor = $stmt->fetch();

if (!$visitor) { echo json_encode(['error' => 'Visitor not found.']); exit; }
if ($visitor['status'] !== 'checked_in') { echo json_encode(['error' => 'Visitor is not currently checked in.']); exit; }

$db->prepare("UPDATE visitor_checkins SET checked_out_at = NOW(), checked_out_by = ? WHERE visitor_id = ? AND checked_out_at IS NULL")
   ->execute([$guardId, $visitorId]);
$db->prepare("UPDATE visitors SET status = 'checked_out', updated_at = NOW() WHERE id = ?")
   ->execute([$visitorId]);

echo json_encode(['success' => true, 'message' => 'Check-out recorded.']);
