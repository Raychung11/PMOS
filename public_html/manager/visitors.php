<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Visitor Log';
$pageTitle  = 'Visitor Log';
$activeNav  = 'visitors';

$filter    = $_GET['filter'] ?? 'today';
$search    = trim($_GET['q'] ?? '');
$dateFrom  = $_GET['from'] ?? date('Y-m-d');
$dateTo    = $_GET['to']   ?? date('Y-m-d');

$where  = "v.property_id = ?";
$params = [$propertyId];

if ($filter === 'today')  { $where .= " AND v.visit_date = CURDATE()"; }
elseif ($filter === 'week')  { $where .= " AND v.visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)"; }
elseif ($filter === 'range') { $where .= " AND v.visit_date BETWEEN ? AND ?"; $params[] = $dateFrom; $params[] = $dateTo; }

if ($search) { $where .= " AND (v.full_name LIKE ? OR v.approval_code LIKE ? OR v.mobile LIKE ? OR v.vehicle_no LIKE ?)"; $sq = "%$search%"; $params = array_merge($params, [$sq,$sq,$sq,$sq]); }

$stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, vc.checked_in_at, vc.checked_out_at FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN visitor_checkins vc ON v.id = vc.visitor_id WHERE $where ORDER BY v.visit_date DESC, v.created_at DESC LIMIT 100");
$stmt->execute($params);
$visitors = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <h2>🚶 Visitor Log</h2>
  <p>All visitor records for your building</p>
</div>

<!-- SEARCH -->
<div class="card" style="padding:14px;">
  <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Search name, code, plate…" value="<?= htmlspecialchars($search) ?>" style="flex:1;min-width:160px;">
    <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
    <button type="submit" class="btn btn-primary btn-sm">🔍</button>
    <?php if ($search): ?><a href="?" class="btn btn-secondary btn-sm">✕</a><?php endif; ?>
  </form>
</div>

<div class="tab-bar">
  <a href="?filter=today" class="tab-btn <?= $filter==='today'?'active':'' ?>">Today</a>
  <a href="?filter=week"  class="tab-btn <?= $filter==='week'?'active':'' ?>">7 Days</a>
  <a href="?filter=range" class="tab-btn <?= $filter==='range'?'active':'' ?>">Custom</a>
</div>

<?php if ($filter === 'range'): ?>
<div class="card" style="padding:14px;">
  <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
    <input type="hidden" name="filter" value="range">
    <div style="flex:1;"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?= $dateFrom ?>"></div>
    <div style="flex:1;"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?= $dateTo ?>"></div>
    <button type="submit" class="btn btn-primary">Filter</button>
  </form>
</div>
<?php endif; ?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
  <span class="text-sm text-muted"><?= count($visitors) ?> record(s)</span>
  <a href="<?= APP_URL ?>/manager/visitor_reports.php?filter=<?= $filter ?>&from=<?= $dateFrom ?>&to=<?= $dateTo ?>&q=<?= urlencode($search) ?>" class="btn btn-sm btn-secondary">📊 Export CSV</a>
</div>

<?php if (empty($visitors)): ?>
<div class="empty-state"><div class="empty-icon">🚶</div><h3>No visitors found</h3></div>
<?php else: ?>
  <?php foreach ($visitors as $v):
    $typeIcon = $v['visitor_type']==='contractor'?'🔧':($v['visitor_type']==='delivery'?'📦':'👤');
    $sc = match($v['status']) { 'approved'=>'badge-purple','checked_in'=>'badge-green','checked_out'=>'badge-gray','cancelled'=>'badge-red','expired'=>'badge-gray',default=>'badge-gray' };
  ?>
  <div class="list-item">
    <div class="li-icon"><?= $typeIcon ?></div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($v['full_name']) ?></div>
      <div class="li-sub">
        Block <?= htmlspecialchars($v['block']??'') ?> · <?= htmlspecialchars($v['unit_no']??'') ?> · <?= date('d M Y',strtotime($v['visit_date'])) ?>
        <?= $v['checked_in_at'] ? ' · In:'.date('h:iA',strtotime($v['checked_in_at'])) : '' ?>
        <?= $v['checked_out_at'] ? ' · Out:'.date('h:iA',strtotime($v['checked_out_at'])) : '' ?>
      </div>
    </div>
    <div class="li-right">
      <span class="badge <?= $sc ?>"><?= ucfirst(str_replace('_',' ',$v['status'])) ?></span>
      <div class="text-xs text-muted mt-8"><?= htmlspecialchars($v['approval_code']) ?></div>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
