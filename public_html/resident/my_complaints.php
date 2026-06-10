<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident']);

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$pageName   = 'My Reports';
$pageTitle  = 'My Complaints';
$activeNav  = 'complaint';
$filter     = $_GET['filter'] ?? 'active';

$where  = "c.resident_user_id = ? AND c.property_id = ?";
$params = [$userId, $propertyId];
if ($filter === 'active')   { $where .= " AND c.status NOT IN ('closed')"; }
elseif ($filter === 'closed') { $where .= " AND c.status = 'closed'"; }

$stmt = $db->prepare("SELECT c.* FROM complaints c WHERE $where ORDER BY c.created_at DESC");
$stmt->execute($params);
$complaints = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';

function statusBadge(string $s): string {
    return match($s) {
        'open'        => '<span class="badge badge-red">Open</span>',
        'in_progress' => '<span class="badge badge-amber">In Progress</span>',
        'resolved'    => '<span class="badge badge-green">Resolved</span>',
        'closed'      => '<span class="badge badge-gray">Closed</span>',
        default       => '<span class="badge badge-gray">' . ucfirst($s) . '</span>',
    };
}
function prioIcon(string $p): string {
    return match($p) { 'urgent'=>'🔴', 'high'=>'🟠', 'medium'=>'🟡', default=>'🟢' };
}
?>

<div class="page-header" style="display:flex; align-items:center; justify-content:space-between;">
  <div><h2>🔔 My Reports</h2><p>Track your submitted complaints</p></div>
  <a href="<?= APP_URL ?>/resident/complaint_new.php" class="btn btn-primary btn-sm">+ New</a>
</div>

<div class="tab-bar">
  <a href="?filter=active" class="tab-btn <?= $filter==='active'?'active':'' ?>">Active</a>
  <a href="?filter=all"    class="tab-btn <?= $filter==='all'?'active':'' ?>">All</a>
  <a href="?filter=closed" class="tab-btn <?= $filter==='closed'?'active':'' ?>">Closed</a>
</div>

<?php if (empty($complaints)): ?>
<div class="empty-state">
  <div class="empty-icon">🔔</div>
  <h3>No complaints found</h3>
  <p>Submit a report if you have an issue to raise.</p>
  <a href="<?= APP_URL ?>/resident/complaint_new.php" class="btn btn-primary">Report Issue</a>
</div>
<?php else: ?>
  <?php foreach ($complaints as $c): ?>
  <div class="card" style="margin-bottom:12px;">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">
      <div>
        <span class="badge badge-gray" style="margin-bottom:6px;"><?= htmlspecialchars($c['category']) ?></span>
        <div style="font-weight:700; font-size:0.95rem; line-height:1.3;"><?= htmlspecialchars($c['title']) ?></div>
      </div>
      <?= statusBadge($c['status']) ?>
    </div>
    <div class="text-sm text-muted" style="margin-bottom:8px;"><?= htmlspecialchars(substr($c['description'], 0, 100)) ?><?= strlen($c['description']) > 100 ? '...' : '' ?></div>
    <div style="display:flex; align-items:center; justify-content:space-between; font-size:0.75rem; color:var(--text-3);">
      <span><?= prioIcon($c['priority']) ?> <?= ucfirst($c['priority']) ?> priority</span>
      <span><?= date('d M Y', strtotime($c['created_at'])) ?></span>
    </div>
    <?php if ($c['manager_remark']): ?>
    <div style="margin-top:10px; padding:10px; background:var(--purple-50); border-radius:var(--radius-sm); border-left:3px solid var(--primary);">
      <div style="font-size:0.72rem; font-weight:700; color:var(--primary); margin-bottom:4px;">MANAGEMENT RESPONSE</div>
      <div class="text-sm"><?= htmlspecialchars($c['manager_remark']) ?></div>
    </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
