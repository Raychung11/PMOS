<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$userId     = currentUserId();
$pageName   = 'Blacklist';
$pageTitle  = 'Visitor Blacklist';
$activeNav  = 'blacklist';
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!empty($_POST['remove_id'])) {
        $db->prepare("DELETE FROM visitor_blacklist WHERE id = ? AND property_id = ?")->execute([(int)$_POST['remove_id'], $propertyId]);
        setFlash('success', 'Removed from blacklist.');
        header('Location: visitor_blacklist.php'); exit;
    }
    $fullName  = trim($_POST['full_name'] ?? '');
    $mobile    = trim($_POST['mobile'] ?? '');
    $idNo      = trim($_POST['id_no'] ?? '');
    $vehicleNo = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $reason    = trim($_POST['reason'] ?? '');
    if (empty($reason)) $errors[] = 'Reason is required.';
    if (empty($fullName) && empty($mobile) && empty($idNo) && empty($vehicleNo)) $errors[] = 'Provide at least one identifier.';
    if (empty($errors)) {
        $db->prepare("INSERT INTO visitor_blacklist (property_id, full_name, mobile, id_no, vehicle_no, reason, created_by) VALUES (?,?,?,?,?,?,?)")->execute([$propertyId, $fullName, $mobile, $idNo, $vehicleNo, $reason, $userId]);
        setFlash('success', 'Added to blacklist.');
        header('Location: visitor_blacklist.php'); exit;
    }
}

$stmt = $db->prepare("SELECT vb.*, u.full_name AS added_by_name FROM visitor_blacklist vb LEFT JOIN users u ON vb.created_by = u.id WHERE vb.property_id = ? ORDER BY vb.created_at DESC");
$stmt->execute([$propertyId]);
$blacklist = $stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>🚫 Visitor Blacklist</h2><p><?= count($blacklist) ?> banned visitor(s)</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<!-- ADD FORM -->
<div class="card">
  <div class="card-header"><span class="card-title">Add to Blacklist</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group"><label class="form-label">Full Name</label><input type="text" name="full_name" class="form-control" placeholder="Visitor full name"></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Mobile</label><input type="tel" name="mobile" class="form-control" placeholder="012…"></div>
      <div class="form-group"><label class="form-label">IC / Passport</label><input type="text" name="id_no" class="form-control" placeholder="IC/Passport"></div>
    </div>
    <div class="form-group"><label class="form-label">Vehicle Plate</label><input type="text" name="vehicle_no" class="form-control" placeholder="WKL1234" style="text-transform:uppercase;"></div>
    <div class="form-group"><label class="form-label">Reason <span class="required">*</span></label><textarea name="reason" class="form-control" rows="2" placeholder="Reason for blacklisting…"></textarea></div>
    <button type="submit" class="btn btn-danger btn-block">🚫 Add to Blacklist</button>
  </form>
</div>

<!-- LIST -->
<?php if (empty($blacklist)): ?>
<div class="empty-state"><div class="empty-icon">✅</div><h3>No blacklisted visitors</h3></div>
<?php else: ?>
  <?php foreach ($blacklist as $b): ?>
  <div class="card" style="border-left:3px solid var(--danger);">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;">
      <div>
        <div style="font-weight:700;font-size:0.95rem;"><?= htmlspecialchars($b['full_name'] ?: 'Unknown') ?></div>
        <?php if ($b['mobile']): ?><div class="text-sm text-muted">📞 <?= htmlspecialchars($b['mobile']) ?></div><?php endif; ?>
        <?php if ($b['id_no']): ?><div class="text-sm text-muted">🪪 <?= htmlspecialchars($b['id_no']) ?></div><?php endif; ?>
        <?php if ($b['vehicle_no']): ?><div class="text-sm text-muted">🚗 <?= htmlspecialchars($b['vehicle_no']) ?></div><?php endif; ?>
        <div style="margin-top:6px;padding:6px 10px;background:#fee2e2;border-radius:6px;font-size:0.8rem;color:#b91c1c;"><?= htmlspecialchars($b['reason']) ?></div>
        <div class="text-xs text-muted" style="margin-top:4px;">Added by <?= htmlspecialchars($b['added_by_name']??'Manager') ?> · <?= date('d M Y',strtotime($b['created_at'])) ?></div>
      </div>
      <form method="POST" onsubmit="return confirm('Remove from blacklist?')" style="flex-shrink:0;">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="remove_id" value="<?= $b['id'] ?>">
        <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:var(--danger);border:1px solid #fecaca;">Remove</button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
