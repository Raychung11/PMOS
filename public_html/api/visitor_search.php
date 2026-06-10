<?php
// ============================================================
// BuildingOps — API: Visitor Search / Lookup
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard','manager','superadmin']);

header('Content-Type: application/json');

$db         = getDB();
$propertyId = currentPropertyId();
$type       = $_GET['type'] ?? '';
$value      = trim($_GET['value'] ?? '');

if (empty($value) || empty($type)) {
    echo json_encode(['error' => 'Missing search parameters.']);
    exit;
}

// ── Multi-result for search tab
if ($type === 'search') {
    $stmt = $db->prepare("SELECT v.id, v.full_name, v.approval_code, v.visitor_type, v.visit_date, v.status, u.unit_no
        FROM visitors v LEFT JOIN units u ON v.unit_id = u.id
        WHERE v.property_id = ? AND v.visit_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
        AND (v.full_name LIKE ? OR v.mobile LIKE ? OR v.vehicle_no LIKE ? OR v.approval_code LIKE ?)
        ORDER BY v.visit_date DESC LIMIT 10");
    $q = '%' . $value . '%';
    $stmt->execute([$propertyId, $q, $q, $q, $q]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// ── Single visitor lookup
$visitor = null;
if ($type === 'code') {
    $stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, us.full_name AS resident_name FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN users us ON v.resident_user_id = us.id WHERE v.property_id = ? AND v.approval_code = ? LIMIT 1");
    $stmt->execute([$propertyId, strtoupper($value)]);
    $visitor = $stmt->fetch();
} elseif ($type === 'token') {
    $stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, us.full_name AS resident_name FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN users us ON v.resident_user_id = us.id WHERE v.property_id = ? AND v.qr_token = ? LIMIT 1");
    $stmt->execute([$propertyId, $value]);
    $visitor = $stmt->fetch();
} elseif ($type === 'id') {
    $stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, us.full_name AS resident_name FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN users us ON v.resident_user_id = us.id WHERE v.property_id = ? AND v.id = ? LIMIT 1");
    $stmt->execute([$propertyId, (int)$value]);
    $visitor = $stmt->fetch();
}

if (!$visitor) {
    echo json_encode(['error' => 'Visitor pass not found. Check the code and try again.']);
    exit;
}

// Auto-expire old passes
if ($visitor['visit_date'] < date('Y-m-d') && $visitor['status'] === 'approved') {
    $db->prepare("UPDATE visitors SET status='expired' WHERE id=?")->execute([$visitor['id']]);
    $visitor['status'] = 'expired';
}

// Format dates
$visitor['visit_date_fmt']       = date('d M Y (D)', strtotime($visitor['visit_date']));
$visitor['expected_arrival_fmt'] = $visitor['expected_arrival'] ? date('h:i A', strtotime($visitor['expected_arrival'])) : null;

// Fetch check-in record
$stmt = $db->prepare("SELECT vc.*, g.full_name AS guard_name FROM visitor_checkins vc LEFT JOIN users g ON vc.checked_in_by = g.id WHERE vc.visitor_id = ? ORDER BY vc.id DESC LIMIT 1");
$stmt->execute([$visitor['id']]);
$checkin = $stmt->fetch() ?: null;

if ($checkin) {
    $checkin['checked_in_at_fmt']  = $checkin['checked_in_at']  ? date('d M Y h:i A', strtotime($checkin['checked_in_at']))  : null;
    $checkin['checked_out_at_fmt'] = $checkin['checked_out_at'] ? date('d M Y h:i A', strtotime($checkin['checked_out_at'])) : null;
}

// Blacklist check: match by mobile, IC, or vehicle plate
$blacklisted = false;
$blChecks    = array_filter([$visitor['mobile'], $visitor['id_no'], $visitor['vehicle_no']]);
if (!empty($blChecks)) {
    $placeholders = implode(',', array_fill(0, count($blChecks), '?'));
    $params = array_merge([$propertyId], array_values($blChecks));
    $stmt = $db->prepare("SELECT * FROM visitor_blacklist WHERE property_id = ? AND (mobile IN ($placeholders) OR id_no IN ($placeholders) OR vehicle_no IN ($placeholders)) LIMIT 1");
    // Expand params for 3 IN clauses
    $allParams = array_merge([$propertyId], array_values($blChecks), array_values($blChecks), array_values($blChecks));
    $stmt2 = $db->prepare("SELECT * FROM visitor_blacklist WHERE property_id = ? AND (mobile = ? OR id_no = ? OR vehicle_no = ?) LIMIT 1");
    $stmt2->execute([$propertyId, $visitor['mobile'] ?? '', $visitor['id_no'] ?? '', $visitor['vehicle_no'] ?? '']);
    $blacklisted = $stmt2->fetch() ?: false;
}

echo json_encode([
    'visitor'     => $visitor,
    'checkin'     => $checkin,
    'blacklisted' => $blacklisted,
]);
