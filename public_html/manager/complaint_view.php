<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$managerId  = currentUserId();
$id         = cleanInt($_GET['id'] ?? '0');
$pageName   = 'Complaint Detail';
$pageTitle  = 'Complaint Detail';
$activeNav  = 'complaints';
$errors     = [];

if (!$id) { header('Location: ' . APP_URL . '/manager/complaints.php'); exit; }

$stmt = $db->prepare("SELECT c.*, un.unit_no, un.block, u.full_name AS resident_name, u.phone AS resident_phone FROM complaints c LEFT JOIN units un ON c.unit_id = un.id LEFT JOIN users u ON c.resident_user_id = u.id WHERE c.id = ? AND c.property_id = ?");
$stmt->execute([$id, $propertyId]);
$c = $stmt->fetch();
if (!$c) { setFlash('error','Complaint not found.'); header('Location: ' . APP_URL . '/manager/complaints.php'); exit; }

// Fetch photos
$stmt = $db->prepare("SELECT * FROM complaint_attachments WHERE complaint_id = ?");
$stmt->execute([$id]);
$photos = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $status = $_POST['status'] ?? $c['status'];
    $remark = trim($_POST['manager_remark'] ?? '');
    if (empty($remark)) $errors[] = 'Please add a remark before updating.';
    if (empty($errors)) {
        // Stamp resolved_at the first time the complaint reaches resolved/closed; keep it once set.
        $isResolved = in_array($status, ['resolved','closed'], true);
        if ($isResolved && empty($c['resolved_at'])) {
            $db->prepare("UPDATE complaints SET status=?, manager_remark=?, handled_by=?, resolved_at=NOW(), updated_at=NOW() WHERE id=?")
               ->execute([$status, $remark, $managerId, $id]);
        } else {
            $db->prepare("UPDATE complaints SET status=?, manager_remark=?, handled_by=?, updated_at=NOW() WHERE id=?")
               ->execute([$status, $remark, $managerId, $id]);
        }
        setFlash('success', 'Complaint updated.');
        header('Location: complaint_view.php?id='.$id); exit;
    }
}

require_once __DIR__ . '/../includes/header.php';
$prioColors = ['urgent'=>'#ef4444','high'=>'#f97316','medium'=>'#f59e0b','low'=>'#10b981'];
$pCol = $prioColors[$c['priority']] ?? '#6b7280';
?>
<div class="page-header" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
  <a href="<?= APP_URL ?>/manager/complaints.php" style="color:var(--text-3);font-size:1.2rem;">←</a>
  <div><h2>🔔 Complaint #<?= $id ?></h2><p><?= date('d M Y',strtotime($c['created_at'])) ?></p></div>
</div>

<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
    <span class="badge badge-gray"><?= htmlspecialchars($c['category']) ?></span>
    <span style="font-size:0.8rem;font-weight:700;color:<?= $pCol ?>;background:<?= $pCol ?>18;padding:3px 10px;border-radius:10px;"><?= ucfirst($c['priority']) ?> priority</span>
  </div>
  <h3 style="margin-bottom:10px;"><?= htmlspecialchars($c['title']) ?></h3>
  <div style="font-size:0.9rem;color:var(--text-2);line-height:1.6;margin-bottom:14px;white-space:pre-line;"><?= htmlspecialchars($c['description']) ?></div>
  <div class="pass-info">
    <div class="pass-info-row"><span class="pir-label">👤 Resident</span><span class="pir-value"><?= htmlspecialchars($c['resident_name']) ?></span></div>
    <div class="pass-info-row"><span class="pir-label">🏠 Unit</span><span class="pir-value">Block <?= htmlspecialchars($c['block']??'') ?> · <?= htmlspecialchars($c['unit_no']??'') ?></span></div>
    <div class="pass-info-row"><span class="pir-label">📞 Phone</span><span class="pir-value"><a href="tel:<?= htmlspecialchars($c['resident_phone']??'') ?>"><?= htmlspecialchars($c['resident_phone']??'N/A') ?></a></span></div>
    <div class="pass-info-row"><span class="pir-label">📅 Submitted</span><span class="pir-value"><?= date('d M Y h:i A',strtotime($c['created_at'])) ?></span></div>
  </div>
  <?php if ($photos): ?>
  <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;">
    <?php foreach ($photos as $p): ?>
    <a href="<?= APP_URL ?>/uploads/<?= htmlspecialchars($p['file_path']) ?>" target="_blank">
      <img src="<?= APP_URL ?>/uploads/<?= htmlspecialchars($p['file_path']) ?>" style="width:80px;height:80px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($c['manager_remark']): ?>
<div class="card" style="border-left:3px solid var(--primary);">
  <div style="font-size:0.72rem;font-weight:700;color:var(--primary);margin-bottom:6px;">PREVIOUS MANAGEMENT RESPONSE</div>
  <div style="font-size:0.875rem;"><?= htmlspecialchars($c['manager_remark']) ?></div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><span class="card-title">Update Status</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group">
      <label class="form-label">Status</label>
      <select name="status" class="form-control">
        <?php foreach (['open'=>'Open','in_progress'=>'In Progress','resolved'=>'Resolved','closed'=>'Closed'] as $v=>$l): ?>
        <option value="<?= $v ?>" <?= $c['status']===$v?'selected':'' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group mb-0">
      <label class="form-label">Response / Remark <span class="required">*</span></label>
      <textarea name="manager_remark" class="form-control" rows="3" placeholder="Update the resident about action taken…"><?= htmlspecialchars($c['manager_remark']??'') ?></textarea>
    </div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:14px;">💾 Update Complaint</button>
  </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
