<?php
// ============================================================
// BuildingOps — Manager: Invoices List
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Invoices';
$pageTitle  = 'Invoices';
$activeNav  = 'accounting';

$filter = $_GET['filter'] ?? 'all';
$period = trim($_GET['period'] ?? '');
$search = trim($_GET['q'] ?? '');

$where = "bi.property_id = ?";
$params = [$propertyId];
if ($filter === 'unpaid')   { $where .= " AND bi.status IN ('unpaid','partial')"; }
elseif ($filter === 'paid') { $where .= " AND bi.status = 'paid'"; }
elseif ($filter === 'void') { $where .= " AND bi.status = 'void'"; }
if ($period !== '') { $where .= " AND bi.period = ?"; $params[] = $period; }
if ($search !== '') { $where .= " AND (bi.invoice_no LIKE ? OR u.unit_no LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

$stmt = $db->prepare("SELECT bi.*, u.unit_no, u.block, us.full_name AS resident_name FROM billing_invoices bi LEFT JOIN units u ON bi.unit_id = u.id LEFT JOIN users us ON bi.resident_user_id = us.id WHERE $where ORDER BY bi.issue_date DESC, bi.id DESC LIMIT 200");
$stmt->execute($params);
$invoices = $stmt->fetchAll();

$totalBilled = 0.0; $totalDue = 0.0;
foreach ($invoices as $inv) {
    if ($inv['status'] !== 'void') { $totalBilled += (float)$inv['total']; $totalDue += (float)$inv['total'] - (float)$inv['amount_paid']; }
}

$badge = fn($s) => match($s) { 'paid'=>'badge-green','partial'=>'badge-amber','void'=>'badge-gray',default=>'badge-red' };

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
  <div><h2>📋 Invoices</h2><p>Billed <?= money($totalBilled) ?> · Outstanding <?= money($totalDue) ?></p></div>
  <a href="<?= APP_URL ?>/manager/billing_generate.php" class="btn btn-primary btn-sm">+ Generate</a>
</div>

<div class="card" style="padding:14px;">
  <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Invoice no or unit…" value="<?= htmlspecialchars($search) ?>" style="flex:1;min-width:140px;">
    <input type="month" name="period" class="form-control" value="<?= htmlspecialchars($period) ?>" style="width:auto;">
    <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
    <button type="submit" class="btn btn-primary btn-sm">🔍</button>
    <?php if ($search || $period): ?><a href="?filter=<?= htmlspecialchars($filter) ?>" class="btn btn-secondary btn-sm">✕</a><?php endif; ?>
  </form>
</div>

<div class="tab-bar">
  <?php foreach (['all'=>'All','unpaid'=>'🔴 Unpaid','paid'=>'✅ Paid','void'=>'Void'] as $k=>$l): ?>
  <a href="?filter=<?= $k ?><?= $period?'&period='.urlencode($period):'' ?>" class="tab-btn <?= $filter===$k?'active':'' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<?php if (empty($invoices)): ?>
<div class="empty-state"><div class="empty-icon">🧾</div><h3>No invoices found</h3></div>
<?php else: foreach ($invoices as $inv):
  $due = (float)$inv['total'] - (float)$inv['amount_paid'];
?>
<a href="<?= APP_URL ?>/manager/invoice_view.php?id=<?= $inv['id'] ?>" class="list-item">
  <div class="li-icon" style="background:var(--purple-50);">🧾</div>
  <div class="li-body">
    <div class="li-title"><?= htmlspecialchars($inv['invoice_no']) ?></div>
    <div class="li-sub">Blk <?= htmlspecialchars($inv['block']??'') ?> · <?= htmlspecialchars($inv['unit_no']??'') ?><?= $inv['resident_name']?' · '.htmlspecialchars($inv['resident_name']):'' ?> · due <?= $inv['due_date']?date('d M',strtotime($inv['due_date'])):'—' ?></div>
  </div>
  <div class="li-right" style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
    <span class="badge <?= ($badge)($inv['status']) ?>"><?= ucfirst($inv['status']) ?></span>
    <div class="text-xs" style="font-weight:700;"><?= money((float)$inv['total']) ?></div>
    <?php if ($due > 0 && $inv['status']!=='void'): ?><div class="text-xs text-muted">due <?= money($due) ?></div><?php endif; ?>
  </div>
</a>
<?php endforeach; endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
