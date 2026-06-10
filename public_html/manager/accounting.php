<?php
// ============================================================
// BuildingOps — Manager: Accounts & Billing Dashboard
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Accounts';
$pageTitle  = 'Accounts & Billing';
$activeNav  = 'accounting';

acctEnsureSetup($db, $propertyId);

$operatingBank = coaBalanceByCode($db, $propertyId, '1000');
$sinkingBank   = coaBalanceByCode($db, $propertyId, '1010');
$outstanding   = arOutstanding($db, $propertyId);

$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$ie = incomeExpenditure($db, $propertyId, $monthStart, $monthEnd);

$stmt = $db->prepare("SELECT i.*, u.unit_no, u.block FROM invoices i LEFT JOIN units u ON i.unit_id = u.id WHERE i.property_id = ? ORDER BY i.created_at DESC LIMIT 6");
$stmt->execute([$propertyId]);
$recentInvoices = $stmt->fetchAll();

$stmt = $db->prepare("SELECT r.*, u.unit_no FROM receipts r LEFT JOIN units u ON r.unit_id = u.id WHERE r.property_id = ? ORDER BY r.created_at DESC LIMIT 6");
$stmt->execute([$propertyId]);
$recentReceipts = $stmt->fetchAll();

$invBadge = fn($s) => match($s) {
    'paid'=>'badge-green','partial'=>'badge-amber','overdue'=>'badge-red','void'=>'badge-gray','draft'=>'badge-gray',default=>'badge-purple'
};

require_once __DIR__ . '/../includes/header.php';
?>
<div style="margin-bottom:20px;">
  <h2>💰 Accounts &amp; Billing</h2>
  <p class="text-muted text-sm"><?= date('F Y') ?> · double-entry GL · operating &amp; sinking funds</p>
</div>

<div class="stat-grid">
  <div class="stat-card green">
    <div class="stat-icon">🏦</div>
    <div class="stat-value" style="font-size:1.1rem;"><?= money($operatingBank) ?></div>
    <div class="stat-label">Operating Bank</div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon">🏛️</div>
    <div class="stat-value" style="font-size:1.1rem;"><?= money($sinkingBank) ?></div>
    <div class="stat-label">Sinking Fund Bank</div>
  </div>
  <div class="stat-card amber">
    <div class="stat-icon">📨</div>
    <div class="stat-value" style="font-size:1.1rem;"><?= money($outstanding) ?></div>
    <div class="stat-label">Outstanding</div>
  </div>
  <div class="stat-card purple">
    <div class="stat-icon">📈</div>
    <div class="stat-value" style="font-size:1.1rem;"><?= money($ie['surplus']) ?></div>
    <div class="stat-label">Surplus (MTD)</div>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title"><?= date('F Y') ?> Summary</span>
    <a href="<?= APP_URL ?>/manager/financial_reports.php" class="text-sm text-primary">Reports →</a>
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;text-align:center;">
    <div><div class="text-xs text-muted">Income</div><div style="font-weight:800;color:var(--success);"><?= money($ie['income']) ?></div></div>
    <div><div class="text-xs text-muted">Expense</div><div style="font-weight:800;color:var(--danger);"><?= money($ie['expense']) ?></div></div>
    <div><div class="text-xs text-muted">Surplus</div><div style="font-weight:800;color:<?= $ie['surplus']>=0?'var(--primary)':'var(--danger)' ?>;"><?= money($ie['surplus']) ?></div></div>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Quick Actions</span></div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
    <a href="<?= APP_URL ?>/manager/billing_generate.php" class="btn btn-primary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);"><span style="font-size:1.4rem;">🧾</span>Generate Bills</a>
    <a href="<?= APP_URL ?>/manager/billing_invoices.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);"><span style="font-size:1.4rem;">📋</span>Invoices</a>
    <a href="<?= APP_URL ?>/manager/gl_journal.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);"><span style="font-size:1.4rem;">📒</span>Journal / Expense</a>
    <a href="<?= APP_URL ?>/manager/billing_rates.php" class="btn btn-secondary" style="flex-direction:column;gap:4px;padding:14px;font-size:0.8rem;border-radius:var(--radius);"><span style="font-size:1.4rem;">⚙️</span>Unit Billing</a>
  </div>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Recent Invoices</span>
    <a href="<?= APP_URL ?>/manager/billing_invoices.php" class="text-sm text-primary">All →</a>
  </div>
  <?php if (empty($recentInvoices)): ?>
  <div class="empty-state" style="padding:16px;"><p>No invoices yet. Generate this month's bills to start.</p></div>
  <?php else: foreach ($recentInvoices as $inv): ?>
  <a href="<?= APP_URL ?>/manager/invoice_view.php?id=<?= $inv['id'] ?>" class="list-item" style="margin-bottom:8px;">
    <div class="li-icon" style="background:var(--purple-50);">🧾</div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($inv['invoice_no']) ?></div>
      <div class="li-sub">Blk <?= htmlspecialchars($inv['block']??'') ?> · <?= htmlspecialchars($inv['unit_no']??'') ?> · <?= money((float)$inv['total']) ?></div>
    </div>
    <div class="li-right"><span class="badge <?= ($invBadge)($inv['status']) ?>"><?= ucfirst($inv['status']) ?></span></div>
  </a>
  <?php endforeach; endif; ?>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Recent Receipts</span></div>
  <?php if (empty($recentReceipts)): ?>
  <div class="empty-state" style="padding:16px;"><p>No receipts recorded yet.</p></div>
  <?php else: foreach ($recentReceipts as $r): ?>
  <div class="list-item" style="margin-bottom:8px;">
    <div class="li-icon" style="background:#dcfce7;">✅</div>
    <div class="li-body">
      <div class="li-title"><?= money((float)$r['amount']) ?> · <?= htmlspecialchars($r['receipt_no']) ?></div>
      <div class="li-sub"><?= ucfirst(str_replace('_',' ',$r['method'])) ?> · <?= date('d M Y',strtotime($r['receipt_date'])) ?><?= $r['reference']?' · '.htmlspecialchars($r['reference']):'' ?></div>
    </div>
  </div>
  <?php endforeach; endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
