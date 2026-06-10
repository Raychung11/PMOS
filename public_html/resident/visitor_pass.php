<?php
// ============================================================
// BuildingOps — Resident: Visitor Pass (QR + Code Display)
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/qr_generator.php';
requireLogin(['resident']);

$db     = getDB();
$userId = currentUserId();
$id     = cleanInt($_GET['id'] ?? '0');
$isNew  = !empty($_GET['new']);

$stmt = $db->prepare("SELECT v.*, u.unit_no, u.block FROM visitors v LEFT JOIN units u ON v.unit_id = u.id WHERE v.id = ? AND v.resident_user_id = ?");
$stmt->execute([$id, $userId]);
$visitor = $stmt->fetch();

if (!$visitor) {
    setFlash('error', 'Visitor pass not found.');
    header('Location: ' . APP_URL . '/resident/my_visitors.php');
    exit;
}

$pageName  = 'Visitor Pass';
$pageTitle = 'Visitor Pass';
$activeNav = 'visitors';

$typeLabel = ['normal' => 'Guest', 'contractor' => 'Contractor', 'delivery' => 'Delivery'][$visitor['visitor_type']] ?? 'Guest';
$typeIcon  = ['normal' => '👤', 'contractor' => '🔧', 'delivery' => '📦'][$visitor['visitor_type']] ?? '👤';
$typeClass = ['normal' => 'vtype-normal', 'contractor' => 'vtype-contractor', 'delivery' => 'vtype-delivery'][$visitor['visitor_type']] ?? '';

$statusColor = match($visitor['status']) {
    'approved'    => '#7c3aed',
    'checked_in'  => '#059669',
    'checked_out' => '#64748b',
    'cancelled'   => '#dc2626',
    'expired'     => '#64748b',
    default       => '#64748b',
};

$isActive = in_array($visitor['status'], ['approved', 'checked_in']);

require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($isNew): ?>
<div class="alert alert-purple">✅ Visitor pass created! Share the code below with your visitor.</div>
<?php endif; ?>

<div class="page-header">
  <h2>🎫 Visitor Pass</h2>
  <p>Show this to the guardhouse</p>
</div>

<div class="pass-card" style="margin-bottom:16px; border-color:<?= $statusColor ?>;">
  <div class="pass-header"><?= APP_NAME ?> · Visitor Pass</div>
  <div class="pass-qr"><?= renderQRCode($visitor['qr_token'], 200) ?></div>
  <div style="margin-top:4px; font-size:0.72rem; color:var(--text-3); font-weight:600; letter-spacing:0.08em; text-transform:uppercase;">Entry Code</div>
  <div class="pass-code"><?= htmlspecialchars($visitor['approval_code']) ?></div>
  <div style="margin-bottom:12px;">
    <span class="badge" style="background:<?= $statusColor ?>22; color:<?= $statusColor ?>; border:1px solid <?= $statusColor ?>44; font-size:0.75rem;"><?= strtoupper($visitor['status']) ?></span>
    <span class="badge <?= $typeClass ?>" style="margin-left:6px;"><?= $typeIcon ?> <?= $typeLabel ?></span>
  </div>
  <div class="pass-info">
    <div class="pass-info-row"><span class="pir-label">Visitor</span><span class="pir-value"><?= htmlspecialchars($visitor['full_name']) ?></span></div>
    <?php if (!empty($visitor['mobile'])): ?><div class="pass-info-row"><span class="pir-label">Mobile</span><span class="pir-value"><?= htmlspecialchars($visitor['mobile']) ?></span></div><?php endif; ?>
    <?php if (!empty($visitor['vehicle_no'])): ?><div class="pass-info-row"><span class="pir-label">Vehicle</span><span class="pir-value"><?= htmlspecialchars($visitor['vehicle_no']) ?></span></div><?php endif; ?>
    <div class="pass-info-row"><span class="pir-label">Visit Date</span><span class="pir-value"><?= date('D, d M Y', strtotime($visitor['visit_date'])) ?></span></div>
    <?php if (!empty($visitor['expected_arrival'])): ?><div class="pass-info-row"><span class="pir-label">Arrival</span><span class="pir-value"><?= date('h:i A', strtotime($visitor['expected_arrival'])) ?></span></div><?php endif; ?>
    <?php if (!empty($visitor['expected_exit'])): ?><div class="pass-info-row"><span class="pir-label">Exit By</span><span class="pir-value"><?= date('h:i A', strtotime($visitor['expected_exit'])) ?></span></div><?php endif; ?>
    <div class="pass-info-row"><span class="pir-label">Unit</span><span class="pir-value">Block <?= htmlspecialchars($visitor['block']) ?> — <?= htmlspecialchars($visitor['unit_no']) ?></span></div>
    <?php if (!empty($visitor['purpose'])): ?><div class="pass-info-row"><span class="pir-label">Purpose</span><span class="pir-value"><?= htmlspecialchars($visitor['purpose']) ?></span></div><?php endif; ?>
    <?php if (!empty($visitor['company_name'])): ?><div class="pass-info-row"><span class="pir-label">Company</span><span class="pir-value"><?= htmlspecialchars($visitor['company_name']) ?></span></div><?php endif; ?>
    <?php if (!empty($visitor['num_visitors']) && $visitor['num_visitors'] > 1): ?><div class="pass-info-row"><span class="pir-label">Visitors</span><span class="pir-value"><?= (int)$visitor['num_visitors'] ?> persons</span></div><?php endif; ?>
  </div>
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px;">
  <button onclick="sharePass()" class="btn btn-primary">📤 Share Pass</button>
  <button onclick="window.print()" class="btn btn-secondary">🖨️ Print</button>
</div>

<?php if ($isActive): ?>
<form method="POST" action="<?= APP_URL ?>/api/visitor_cancel.php" onsubmit="return confirm('Cancel this visitor pass?')">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
  <input type="hidden" name="visitor_id" value="<?= $visitor['id'] ?>">
  <button type="submit" class="btn btn-danger btn-block btn-sm">🚫 Cancel Pass</button>
</form>
<?php endif; ?>

<?php
$stmt = $db->prepare("SELECT vc.*, u.full_name AS guard_name FROM visitor_checkins vc LEFT JOIN users u ON vc.checked_in_by = u.id WHERE vc.visitor_id = ? ORDER BY vc.id DESC LIMIT 1");
$stmt->execute([$visitor['id']]);
$checkin = $stmt->fetch();
?>
<?php if ($checkin): ?>
<div class="card" style="margin-top:14px;">
  <div class="card-title" style="margin-bottom:12px;">📍 Check-in Record</div>
  <?php if (!empty($checkin['checked_in_at'])): ?><div class="pass-info-row"><span class="pir-label">Checked In</span><span class="pir-value" style="color:var(--success);">✅ <?= date('d M, h:i A', strtotime($checkin['checked_in_at'])) ?></span></div><?php endif; ?>
  <?php if (!empty($checkin['checked_out_at'])): ?><div class="pass-info-row"><span class="pir-label">Checked Out</span><span class="pir-value" style="color:var(--text-3);">🚪 <?= date('d M, h:i A', strtotime($checkin['checked_out_at'])) ?></span></div><?php endif; ?>
  <?php if (!empty($checkin['guard_remark'])): ?><div class="pass-info-row"><span class="pir-label">Guard Note</span><span class="pir-value"><?= htmlspecialchars($checkin['guard_remark']) ?></span></div><?php endif; ?>
</div>
<?php endif; ?>

<script>
async function sharePass() {
  const text = `🏢 BuildingOps Visitor Pass\n\nVisitor: <?= addslashes($visitor['full_name']) ?>\nDate: <?= date('d M Y', strtotime($visitor['visit_date'])) ?>\nEntry Code: <?= $visitor['approval_code'] ?>\n\nShow this code to the guard at the entrance.`;
  if (navigator.share) {
    try { await navigator.share({ title: 'Visitor Pass', text }); } catch(e) {}
  } else {
    await navigator.clipboard.writeText(text);
    alert('Pass details copied to clipboard!');
  }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
