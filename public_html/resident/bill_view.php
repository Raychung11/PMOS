<?php
// ============================================================
// BuildingOps — Resident: Bill Detail
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['resident']);

$db         = getDB();
$propertyId = currentPropertyId();
$unitId     = currentUnitId();
$id         = cleanInt($_GET['id'] ?? '0');
$pageName   = 'Bill';
$pageTitle  = 'Bill';
$activeNav  = 'billing';

$stmt = $db->prepare("SELECT i.*, u.unit_no, u.block FROM invoices i LEFT JOIN units u ON i.unit_id = u.id WHERE i.id = ? AND i.property_id = ? AND i.unit_id = ?");
$stmt->execute([$id, $propertyId, $unitId]);
$inv = $stmt->fetch();
if (!$inv) { setFlash('error', 'Bill not found.'); header('Location: ' . APP_URL . '/resident/billing.php'); exit; }

$stmt = $db->prepare("SELECT * FROM invoice_lines WHERE invoice_id = ? ORDER BY id");
$stmt->execute([$id]);
$lines = $stmt->fetchAll();

$stmt = $db->prepare("SELECT ra.amount, r.receipt_no, r.receipt_date, r.method, r.reference FROM receipt_allocations ra JOIN receipts r ON ra.receipt_id = r.id WHERE ra.invoice_id = ? ORDER BY r.receipt_date DESC, r.id DESC");
$stmt->execute([$id]);
$receipts = $stmt->fetchAll();

$due       = round((float)$inv['balance'], 2);
$statusCol = match($inv['status']) { 'paid'=>'#059669','partial'=>'#d97706','void'=>'#6b7280','overdue'=>'#dc2626',default=>'#7c3aed' };

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header" style="display:flex;align-items:center;gap:10px;">
  <a href="<?= APP_URL ?>/resident/billing.php" style="color:var(--text-3);font-size:1.2rem;">←</a>
  <div><h2>🧾 <?= htmlspecialchars($inv['invoice_no']) ?></h2><p><?= $inv['billing_period']?htmlspecialchars($inv['billing_period']):date('d M Y',strtotime($inv['invoice_date'])) ?></p></div>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;">
    <div>
      <div style="font-weight:800;">Blk <?= htmlspecialchars($inv['block']??'') ?> · <?= htmlspecialchars($inv['unit_no']??'') ?></div>
      <div class="text-sm text-muted">Due <?= date('d M Y',strtotime($inv['due_date'])) ?></div>
    </div>
    <span style="font-size:0.78rem;font-weight:700;color:<?= $statusCol ?>;background:<?= $statusCol ?>18;padding:4px 12px;border-radius:10px;"><?= strtoupper($inv['status']) ?></span>
  </div>
  <table style="width:100%;border-collapse:collapse;font-size:0.88rem;">
    <tbody>
      <?php foreach ($lines as $l): ?>
      <tr style="border-bottom:1px solid var(--border);"><td style="padding:8px 0;"><?= htmlspecialchars($l['description']) ?></td><td style="padding:8px 0;text-align:right;font-weight:600;"><?= money((float)$l['amount']) ?></td></tr>
      <?php endforeach; ?>
      <tr><td style="padding:10px 0;font-weight:800;">Total</td><td style="padding:10px 0;text-align:right;font-weight:800;"><?= money((float)$inv['total']) ?></td></tr>
      <tr><td style="padding:2px 0;color:var(--success);">Paid</td><td style="padding:2px 0;text-align:right;color:var(--success);"><?= money((float)$inv['amount_paid']) ?></td></tr>
      <tr><td style="padding:2px 0;font-weight:700;">Balance Due</td><td style="padding:2px 0;text-align:right;font-weight:700;color:<?= $due>0?'var(--danger)':'var(--success)' ?>;"><?= money($due) ?></td></tr>
    </tbody>
  </table>
</div>

<?php if (!empty($receipts)): ?>
<div class="card">
  <div class="card-header"><span class="card-title">Payments</span></div>
  <?php foreach ($receipts as $r): ?>
  <div class="list-item">
    <div class="li-icon" style="background:#dcfce7;">✅</div>
    <div class="li-body">
      <div class="li-title"><?= money((float)$r['amount']) ?> · <?= htmlspecialchars($r['receipt_no']) ?></div>
      <div class="li-sub"><?= ucfirst(str_replace('_',' ',$r['method'])) ?> · <?= date('d M Y',strtotime($r['receipt_date'])) ?><?= $r['reference']?' · '.htmlspecialchars($r['reference']):'' ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($inv['status'] !== 'paid'): ?>
<div class="card" style="background:var(--surface2);text-align:center;">
  <div class="text-sm" style="margin-bottom:10px;">To pay, bank in to the management account and your manager will record it. Keep your transfer reference.</div>
  <button class="btn btn-primary btn-block" disabled style="opacity:0.6;cursor:not-allowed;">💳 Pay Online (coming soon)</button>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
