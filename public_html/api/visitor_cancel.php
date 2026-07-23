<?php
// visitor_cancel.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident','manager','superadmin']);

verifyCsrf();

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$visitorId  = (int)($_POST['visitor_id'] ?? 0);

if (!$visitorId) { setFlash('error', 'Invalid request.'); header('Location: ' . APP_URL . '/resident/my_visitors.php'); exit; }

// Residents may only cancel their own pass; managers/superadmins may cancel any pass in their property.
if (isResident()) {
    $stmt = $db->prepare("SELECT * FROM visitors WHERE id = ? AND property_id = ? AND resident_user_id = ?");
    $stmt->execute([$visitorId, $propertyId, $userId]);
} else {
    $stmt = $db->prepare("SELECT * FROM visitors WHERE id = ? AND property_id = ?");
    $stmt->execute([$visitorId, $propertyId]);
}
$visitor = $stmt->fetch();

if (!$visitor) { setFlash('error', 'Pass not found.'); header('Location: ' . APP_URL . '/resident/my_visitors.php'); exit; }
if (!in_array($visitor['status'], ['approved','pending'])) { setFlash('error', 'This pass cannot be cancelled.'); header('Location: ' . APP_URL . '/resident/my_visitors.php'); exit; }

$db->prepare("UPDATE visitors SET status='cancelled', updated_at=NOW() WHERE id=?")->execute([$visitorId]);
setFlash('success', 'Visitor pass cancelled successfully.');
header('Location: ' . APP_URL . '/resident/my_visitors.php');
exit;
