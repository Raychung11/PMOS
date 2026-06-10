<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Complaints';
$pageTitle  = 'Complaints';
$activeNav  = 'complaints';
$filter     = $_GET['filter'] ?? 'open';

$where  = "c.property_id = ?";
$params = [$propertyId];
if ($filter === 'open')        { $where .= " AND c.status = 'open'"; }
elseif ($filter === 'progress'){ $where .= " AND c.status = 'in_progress'"; }
elseif ($filter === 'resolved'){ $where .= " AND c.status IN ('resolved','closed')"; }

$stmt = $db->prepare("SELECT c.*, un.unit_no, un.block, u.full_name AS resident_name FROM complaints c LEFT JOIN units un ON c.unit_id = un.id LEFT JOIN users u ON c.resident_user_id = u.id WHERE $where ORDER BY FIELD(c.priority,'urgent','high','medium','low'), c.created_at DESC");
$stmt->execute($params);
$complaints = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
$prioIcon = fn($p) => match($p) { 'urgent'=>'🔴','high'=>'🟠','medium'=>'🟡',default=>'🟢' };
$sc       = fn($s) => match($s) { 'open'=>'badge-red','in_progress'=>'badge-amber','resolved'=>'badge-green','closed'=>'badge-gray',default=>'badge-gray' };
?>
<div class="page-header"><h2>🔔 Complaints</h2><p>Resident issue reports</p></div>
<div class="tab-bar">
  <a href="?filter=open"     class="tab-btn <?= $filter==='open'?'active':'' ?>">🔴 Open</a>
  <a href="?filter=progress" class="tab-btn <?= $filter==='progress'?'active':'' ?>">🟡 In Progress</a>
  <a href="?filter=resolved" class="tab-btn <?= $filter==='resolved'?'active':'' ?>">✅ Resolved</a>
  <a href="?filter=all"      class="tab-btn <?= $filter==='all'?'active':'' ?>">All</a>
</div>
<?php if (empty($complaints)): ?>
<div class="empty-state"><div class="empty-icon">✅</div><h3>No complaints in this category</h3></div>
<?php else: foreach ($complaints as $c): ?>
<a href="<?= APP_URL ?>/manager/complaint_view.php?id=<?= $c['id'] ?>" class="list-item">
  <div class="li-icon" style="background:#fee2e2;"><?= ($prioIcon)($c['priority']) ?></div>
  <div class="li-body">
    <div class="li-title"><?= htmlspecialchars($c['title']) ?></div>
    <div class="li-sub"><?= htmlspecialchars($c['category']) ?> · Blk <?= htmlspecialchars($c['block']??'') ?> · <?= htmlspecialchars($c['unit_no']??'') ?> · <?= date('d M',strtotime($c['created_at'])) ?></div>
  </div>
  <div class="li-right"><span class="badge <?= ($sc)($c['status']) ?>"><?= ucfirst(str_replace('_',' ',$c['status'])) ?></span></div>
</a>
<?php endforeach; endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
