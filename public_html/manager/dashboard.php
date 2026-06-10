<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = APP_NAME;
$pageTitle  = 'Manager Dashboard';
$activeNav  = 'dashboard';

// KPIs
$stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE property_id = ? AND visit_date = CURDATE()");
$stmt->execute([$propertyId]); $todayVisitors = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE property_id = ? AND status = 'checked_in'");
$stmt->execute([$propertyId]); $insideNow = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM complaints WHERE property_id = ? AND status = 'open'");
$stmt->execute([$propertyId]); $openComplaints = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE property_id = ? AND role = 'resident' AND status = 'active'");
$stmt->execute([$propertyId]); $totalResidents = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE property_id = ? AND role = 'resident' AND status = 'pending'");
$stmt->execute([$propertyId]); $pendingResidents = (int)$stmt->fetchColumn();

// Recent visitors
$stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, vc.checked_in_at FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN visitor_checkins vc ON v.id = vc.visitor_id WHERE v.property_id = ? ORDER BY v.created_at DESC LIMIT 6");
$stmt->execute([$propertyId]); $recentVisitors = $stmt->fetchAll();

// Recent complaints
$stmt = $db->prepare("SELECT c.*, un.unit_no, un.block FROM complaints c LEFT JOIN units un ON c.unit_id = un.id WHERE c.property_id = ? ORDER BY c.created_at DESC LIMIT 5");
$stmt->execute([$propertyId]); $recentComplaints = $stmt->fetchAll();

// Visitor trend (last 7 days)
$stmt = $db->prepare("SELECT visit_date, COUNT(*) AS cnt FROM visitors WHERE property_id = ? AND visit_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY visit_date ORDER BY visit_date");
$stmt->execute([$propertyId]); $trend = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:20px;">
  <h2>📊 Manager Dashboard</h2>
  <p class="text-muted text-sm"><?= date('l, d F Y') ?></p>
</div>

<!-- KPI STAT GRID -->
<div class="stat-grid">
  <div class="stat-card purple">
    <div class="stat-icon">🚶</div>
    <div class="stat-value"><?= $todayVisitors ?></div>
    <div class="stat-label">Visitors Today</div>
  </div>
  <div class="stat-card green">
    <div class="stat-icon">🏠</div>
    <div class="stat-value"><?= $insideNow ?></div>
    <div class="stat-label">Inside Now</div>
  </div>
  <div class="stat-card amber">
    <div class="stat-icon">🔔</div>
    <div class="stat-value"><?= $openComplaints ?></div>
    <div class="stat-label">Open Complaints</div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon">👥</div>
    <div class="stat-value"><?= $totalResidents ?></div>
    <div class="stat-label">Residents</div>
  </div>
</div>

<!-- PENDING APPROVALS ALERT -->
<?php if ($pendingResidents > 0): ?>
<div class="alert alert-warning" style="display:flex;align-items:center;justify-content:space-between;">
  <span>⏳ <?= $pendingResidents ?> pending resident registration(s)</span>
  <a href="<?= APP_URL ?>/manager/residents.php?filter=pending" class="btn btn-sm" style="background:#b45309;color:#fff;padding:5px 12px;">Review</a>
</div>
<?php endif; ?>

<!-- QUICK ACTIONS -->
<div class="card">
  <div class="card-header"><span class="card-title">Quick Actions</span></div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
    <a href="<?= APP_URL ?>/manager/visitors.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);">
      <span style="font-size:1.4rem;">🚶</span>Visitor Log
    </a>
    <a href="<?= APP_URL ?>/manager/complaints.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);">
      <span style="font-size:1.4rem;">🔔</span>Complaints
    </a>
    <a href="<?= APP_URL ?>/manager/announcement_new.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);">
      <span style="font-size:1.4rem;">📢</span>Post Notice
    </a>
    <a href="<?= APP_URL ?>/manager/visitor_reports.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);">
      <span style="font-size:1.4rem;">📊</span>Reports
    </a>
  </div>
</div>

<!-- RECENT VISITORS -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Recent Visitors</span>
    <a href="<?= APP_URL ?>/manager/visitors.php" class="text-sm text-primary">All →</a>
  </div>
  <?php if (empty($recentVisitors)): ?>
  <div class="empty-state" style="padding:16px;"><p>No visitor records yet.</p></div>
  <?php else: foreach ($recentVisitors as $v):
    $typeIcon = $v['visitor_type']==='contractor'?'🔧':($v['visitor_type']==='delivery'?'📦':'👤');
    $statusColors = ['approved'=>'badge-purple','checked_in'=>'badge-green','checked_out'=>'badge-gray','cancelled'=>'badge-red','expired'=>'badge-gray'];
    $bc = $statusColors[$v['status']] ?? 'badge-gray';
  ?>
  <div class="list-item" style="margin-bottom:8px;">
    <div class="li-icon"><?= $typeIcon ?></div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($v['full_name']) ?></div>
      <div class="li-sub">Block <?= htmlspecialchars($v['block']??'') ?> · <?= htmlspecialchars($v['unit_no']??'') ?> · <?= date('d M',strtotime($v['visit_date'])) ?></div>
    </div>
    <div class="li-right"><span class="badge <?= $bc ?>"><?= ucfirst(str_replace('_',' ',$v['status'])) ?></span></div>
  </div>
  <?php endforeach; endif; ?>
</div>

<!-- RECENT COMPLAINTS -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Recent Complaints</span>
    <a href="<?= APP_URL ?>/manager/complaints.php" class="text-sm text-primary">All →</a>
  </div>
  <?php if (empty($recentComplaints)): ?>
  <div class="empty-state" style="padding:16px;"><p>No complaints yet.</p></div>
  <?php else: foreach ($recentComplaints as $c):
    $sc = match($c['status']) { 'open'=>'badge-red','in_progress'=>'badge-amber','resolved'=>'badge-green','closed'=>'badge-gray',default=>'badge-gray' };
  ?>
  <a href="<?= APP_URL ?>/manager/complaint_view.php?id=<?= $c['id'] ?>" class="list-item" style="margin-bottom:8px;">
    <div class="li-icon" style="background:#fee2e2;">🔔</div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($c['title']) ?></div>
      <div class="li-sub"><?= htmlspecialchars($c['category']) ?> · Unit <?= htmlspecialchars($c['unit_no']??'?') ?></div>
    </div>
    <div class="li-right"><span class="badge <?= $sc ?>"><?= ucfirst(str_replace('_',' ',$c['status'])) ?></span></div>
  </a>
  <?php endforeach; endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
