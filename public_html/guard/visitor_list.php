<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard']);
$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = "Today's Visitors";
$pageTitle  = "Visitor List";
$activeNav  = 'list';
$filter     = $_GET['filter'] ?? 'all';
$date       = $_GET['date'] ?? date('Y-m-d');

$where  = "v.property_id = ? AND v.visit_date = ?";
$params = [$propertyId, $date];
if ($filter === 'inside')    { $where .= " AND v.status = 'checked_in'"; }
elseif ($filter === 'done')  { $where .= " AND v.status = 'checked_out'"; }
elseif ($filter === 'waiting') { $where .= " AND v.status = 'approved'"; }

$stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, vc.checked_in_at, vc.checked_out_at FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN visitor_checkins vc ON v.id = vc.visitor_id WHERE $where ORDER BY vc.checked_in_at DESC, v.expected_arrival ASC");
$stmt->execute($params);
$visitors = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
  <div><h2>📋 Visitor List</h2><p><?= date('D, d M Y', strtotime($date)) ?></p></div>
  <input type="date" value="<?= $date ?>" onchange="window.location='?date='+this.value+'&filter=<?= $filter ?>'" class="form-control" style="width:auto;padding:8px 12px;font-size:0.85rem;">
</div>

<div class="tab-bar">
  <?php foreach (['all'=>'All','waiting'=>'⏳ Expected','inside'=>'🟢 Inside','done'=>'✅ Done'] as $k=>$l): ?>
  <a href="?filter=<?= $k ?>&date=<?= $date ?>" class="tab-btn <?= $filter===$k?'active':'' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<?php if (empty($visitors)): ?>
<div class="empty-state"><div class="empty-icon">🚪</div><h3>No visitors found</h3></div>
<?php else: ?>
  <?php foreach ($visitors as $v):
    $typeIcon = $v['visitor_type']==='contractor'?'🔧':($v['visitor_type']==='delivery'?'📦':'👤');
    $statusColor = match($v['status']) { 'checked_in'=>'var(--success)', 'checked_out'=>'var(--text-3)', 'approved'=>'var(--primary)', default=>'var(--text-3)' };
  ?>
  <a href="<?= APP_URL ?>/guard/visitor_checkin.php?id=<?= $v['id'] ?>" class="list-item">
    <div class="li-icon"><?= $typeIcon ?></div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($v['full_name']) ?></div>
      <div class="li-sub">
        Block <?= htmlspecialchars($v['block']??'') ?> · <?= htmlspecialchars($v['unit_no']??'') ?>
        <?= $v['checked_in_at'] ? ' · In: '.date('h:iA',strtotime($v['checked_in_at'])) : '' ?>
        <?= $v['checked_out_at'] ? ' · Out: '.date('h:iA',strtotime($v['checked_out_at'])) : '' ?>
      </div>
    </div>
    <div class="li-right" style="color:<?= $statusColor ?>;font-size:0.8rem;font-weight:700;"><?= ucfirst(str_replace('_',' ',$v['status'])) ?></div>
  </a>
  <?php endforeach; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
