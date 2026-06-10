<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard','manager','superadmin']);
$db=getDB(); $propertyId=currentPropertyId();
$pageName='Blacklist'; $pageTitle='Blacklist Reference'; $activeNav='home';
$stmt=$db->prepare("SELECT * FROM visitor_blacklist WHERE property_id=? ORDER BY created_at DESC");
$stmt->execute([$propertyId]); $list=$stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>🚫 Blacklist Reference</h2><p><?= count($list) ?> banned visitor(s)</p></div>
<?php if (empty($list)): ?>
<div class="empty-state"><div class="empty-icon">✅</div><h3>No blacklisted visitors</h3></div>
<?php else: foreach ($list as $b): ?>
<div class="card" style="border-left:3px solid var(--danger);margin-bottom:10px;">
  <div style="font-weight:700;"><?= htmlspecialchars($b['full_name']?:'Unknown') ?></div>
  <?php if ($b['mobile']): ?><div class="text-sm text-muted">📞 <?= htmlspecialchars($b['mobile']) ?></div><?php endif; ?>
  <?php if ($b['vehicle_no']): ?><div class="text-sm text-muted">🚗 <?= htmlspecialchars($b['vehicle_no']) ?></div><?php endif; ?>
  <div style="margin-top:6px;padding:6px 10px;background:#fee2e2;border-radius:6px;font-size:0.8rem;color:#b91c1c;"><?= htmlspecialchars($b['reason']) ?></div>
</div>
<?php endforeach; endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
