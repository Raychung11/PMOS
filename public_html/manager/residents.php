<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db=getDB(); $propertyId=currentPropertyId();
$pageName='Residents'; $pageTitle='Residents'; $activeNav='residents';
$filter=$_GET['filter']??'active';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $action=$_POST['action']??'';
    $uid=(int)($_POST['user_id']??0);
    if ($action==='approve') { $db->prepare("UPDATE users SET status='active' WHERE id=? AND property_id=?")->execute([$uid,$propertyId]); setFlash('success','Resident approved.'); }
    elseif ($action==='deactivate') { $db->prepare("UPDATE users SET status='inactive' WHERE id=? AND property_id=?")->execute([$uid,$propertyId]); setFlash('success','Resident deactivated.'); }
    header('Location: residents.php?filter='.$filter); exit;
}

$where="u.property_id=? AND u.role='resident'";
$params=[$propertyId];
if ($filter==='active')  { $where.=" AND u.status='active'"; }
elseif ($filter==='pending') { $where.=" AND u.status='pending'"; }
elseif ($filter==='inactive') { $where.=" AND u.status='inactive'"; }

$stmt=$db->prepare("SELECT u.*,un.unit_no,un.block FROM users u LEFT JOIN units un ON u.unit_id=un.id WHERE $where ORDER BY u.created_at DESC");
$stmt->execute($params); $residents=$stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>👥 Residents</h2><p>Manage resident accounts</p></div>
<div class="tab-bar">
  <a href="?filter=active"   class="tab-btn <?= $filter==='active'?'active':'' ?>">Active</a>
  <a href="?filter=pending"  class="tab-btn <?= $filter==='pending'?'active':'' ?>">⏳ Pending</a>
  <a href="?filter=inactive" class="tab-btn <?= $filter==='inactive'?'active':'' ?>">Inactive</a>
  <a href="?filter=all"      class="tab-btn <?= $filter==='all'?'active':'' ?>">All</a>
</div>
<?php if (empty($residents)): ?>
<div class="empty-state"><div class="empty-icon">👥</div><h3>No residents found</h3></div>
<?php else: foreach ($residents as $r): ?>
<div class="card" style="margin-bottom:10px;">
  <div style="display:flex;align-items:center;gap:12px;">
    <div style="width:42px;height:42px;border-radius:50%;background:linear-gradient(135deg,var(--purple-400),var(--purple-600));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:1rem;flex-shrink:0;">
      <?= strtoupper(substr($r['full_name'],0,1)) ?>
    </div>
    <div style="flex:1;min-width:0;">
      <div style="font-weight:700;"><?= htmlspecialchars($r['full_name']) ?></div>
      <div class="text-sm text-muted">Block <?= htmlspecialchars($r['block']??'?') ?> · <?= htmlspecialchars($r['unit_no']??'No unit') ?></div>
      <div class="text-xs text-muted"><?= htmlspecialchars($r['email']??'') ?> · <?= htmlspecialchars($r['phone']??'') ?></div>
    </div>
    <div style="flex-shrink:0;">
      <?php if ($r['status']==='pending'): ?>
      <form method="POST" style="display:inline;">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="user_id" value="<?= $r['id'] ?>">
        <input type="hidden" name="action" value="approve">
        <button type="submit" class="btn btn-success btn-sm">✅ Approve</button>
      </form>
      <?php elseif ($r['status']==='active'): ?>
      <form method="POST" style="display:inline;" onsubmit="return confirm('Deactivate this resident?')">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="user_id" value="<?= $r['id'] ?>">
        <input type="hidden" name="action" value="deactivate">
        <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:var(--danger);">Deactivate</button>
      </form>
      <?php else: ?>
      <span class="badge badge-gray"><?= ucfirst($r['status']) ?></span>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endforeach; endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
