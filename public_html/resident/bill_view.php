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

// Scope to the resident's own unit.
$stmt = $db->prepare("SELECT bi.*, u.unit_no, u.block FROM billing_invoices bi LEFT JOIN units u ON bi.unit_id = u.id WHERE bi.id = ? AND bi.property_id = ? AND bi.unit_id = ?");
$stmt->execute([$id, $propertyId, $unitId]);
$inv = $stmt->fetch();
if (!$inv) { setFlash('error', 'Bill not found.'); header('Location: ' . APP_URL . '/resident/billing.php'); exit; }

$stmt = $db->prepare("SELECT * FROM billing_invoice_lines WHERE invoice_id = ? ORDER BY id");
$stmt->execute([$id]);
$lines = $stmt->fetchAll();

$stmt = $db->prepare("SELECT amount, method, reference, paid_at FROM billing_payments WHERE invoice_id = ? ORDER BY created_at DESC");
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

$due       = round((float)$inv['total'] - (float)$inv['amount_paid'], 2);
$statusCol = match($inv['status']) { 'paid'=>'#059669','partial'=>'#d97706','void'=>'#6b7280',default=>'#dc2626' };

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header" style="display:flex;align-items:center;gap:10px;">
  <a href="<?= APP_URL ?>/resident/billing.php" style="color:var(--text-3);font-size:1.2rem;">←</a>
  <div><h2>🧾 <?= htmlspecialchars($inv['invoice_no']) ?></h2><p><?= $inv['period']?htmlspecialchars($inv['period']):date('d M Y',strtotime($inv['issue_date'])) ?></p></div>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;">
    <div>
      <div style="font-weight:800;">Blk <?= htmlspecialchars($inv['block']??'') ?> · <?= htmlspecialchars($inv['unit_no']??'') ?></div>
      <div class="text-sm text-muted">Due <?= $inv['due_date']?date('d M Y',strtotime($inv['due_date'])):'—' ?></div>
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

<?php if (!empty($payments)): ?>
<div class="card">
  <div class="card-header"><span class="card-title">Payments</span></div>
  <?php foreach ($payments as $p): ?>
  <div class="list-item">
    <div class="li-icon" style="background:#dcfce7;">✅</div>
    <div class="li-body">
      <div class="li-title"><?= money((float)$p['amount']) ?></div>
      <div class="li-sub"><?= ucfirst(str_replace('_',' ',$p['method'])) ?> · <?= date('d M Y',strtotime($p['paid_at'])) ?><?= $p['reference']?' · '.htmlspecialchars($p['reference']):'' ?></div>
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
