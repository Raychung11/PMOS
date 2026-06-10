<?php
// ============================================================
// BuildingOps — Resident: My Bills
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['resident']);

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$unitId     = currentUnitId();
$pageName   = 'My Bills';
$pageTitle  = 'My Bills';
$activeNav  = 'billing';

$filter = $_GET['filter'] ?? 'all';

// A resident sees every invoice raised against their unit.
$where  = "bi.property_id = ? AND bi.unit_id = ?";
$params = [$propertyId, $unitId];
if ($filter === 'unpaid')   { $where .= " AND bi.status IN ('unpaid','partial')"; }
elseif ($filter === 'paid') { $where .= " AND bi.status = 'paid'"; }

$stmt = $db->prepare("SELECT * FROM billing_invoices bi WHERE $where AND bi.status != 'void' ORDER BY bi.issue_date DESC, bi.id DESC");
$stmt->execute($params);
$invoices = $stmt->fetchAll();

$outstanding = 0.0;
foreach ($invoices as $inv) { $outstanding += (float)$inv['total'] - (float)$inv['amount_paid']; }

$badge = fn($s) => match($s) { 'paid'=>'badge-green','partial'=>'badge-amber',default=>'badge-red' };

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>💳 My Bills</h2><p>Maintenance &amp; sinking fund charges</p></div>

<!-- BALANCE -->
<div class="card" style="text-align:center;padding:22px;background:linear-gradient(135deg,var(--purple-500),var(--purple-700));color:#fff;">
  <div style="font-size:0.78rem;opacity:0.85;text-transform:uppercase;letter-spacing:0.08em;">Total Outstanding</div>
  <div style="font-size:2rem;font-weight:800;font-family:'Plus Jakarta Sans',sans-serif;margin-top:4px;"><?= money($outstanding) ?></div>
  <?php if ($outstanding <= 0): ?><div style="font-size:0.85rem;margin-top:4px;">🎉 You're all paid up!</div><?php endif; ?>
</div>

<div class="tab-bar">
  <?php foreach (['all'=>'All','unpaid'=>'🔴 Unpaid','paid'=>'✅ Paid'] as $k=>$l): ?>
  <a href="?filter=<?= $k ?>" class="tab-btn <?= $filter===$k?'active':'' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<?php if (empty($invoices)): ?>
<div class="empty-state"><div class="empty-icon">🧾</div><h3>No bills yet</h3><p>Your maintenance invoices will appear here.</p></div>
<?php else: foreach ($invoices as $inv):
  $due = (float)$inv['total'] - (float)$inv['amount_paid'];
?>
<a href="<?= APP_URL ?>/resident/bill_view.php?id=<?= $inv['id'] ?>" class="list-item">
  <div class="li-icon" style="background:var(--purple-50);">🧾</div>
  <div class="li-body">
    <div class="li-title"><?= htmlspecialchars($inv['invoice_no']) ?></div>
    <div class="li-sub"><?= $inv['period']?htmlspecialchars($inv['period']):date('d M Y',strtotime($inv['issue_date'])) ?> · due <?= $inv['due_date']?date('d M',strtotime($inv['due_date'])):'—' ?></div>
  </div>
  <div class="li-right" style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
    <span class="badge <?= ($badge)($inv['status']) ?>"><?= ucfirst($inv['status']) ?></span>
    <div class="text-xs" style="font-weight:700;"><?= money((float)$inv['total']) ?></div>
    <?php if ($due > 0): ?><div class="text-xs text-muted">due <?= money($due) ?></div><?php endif; ?>
  </div>
</a>
<?php endforeach; endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
