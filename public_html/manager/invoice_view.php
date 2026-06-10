<?php
// ============================================================
// BuildingOps — Manager: Invoice Detail + Record Payment
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$userId     = currentUserId();
$id         = cleanInt($_GET['id'] ?? '0');
$pageName   = 'Invoice';
$pageTitle  = 'Invoice';
$activeNav  = 'accounting';
$errors     = [];

if (!$id) { header('Location: ' . APP_URL . '/manager/billing_invoices.php'); exit; }

function loadInvoice(PDO $db, int $id, int $propertyId): ?array {
    $stmt = $db->prepare("SELECT bi.*, u.unit_no, u.block, us.full_name AS resident_name, us.phone AS resident_phone FROM billing_invoices bi LEFT JOIN units u ON bi.unit_id = u.id LEFT JOIN users us ON bi.resident_user_id = us.id WHERE bi.id = ? AND bi.property_id = ?");
    $stmt->execute([$id, $propertyId]);
    return $stmt->fetch() ?: null;
}

$inv = loadInvoice($db, $id, $propertyId);
if (!$inv) { setFlash('error', 'Invoice not found.'); header('Location: ' . APP_URL . '/manager/billing_invoices.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'pay') {
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $method = $_POST['method'] ?? 'bank_transfer';
        $ref    = trim($_POST['reference'] ?? '');
        $paidAt = $_POST['paid_at'] ?? date('Y-m-d');
        try {
            recordPayment($db, $propertyId, $id, $amount, $method, $ref ?: null, $paidAt, $userId);
            setFlash('success', 'Payment recorded.');
            header('Location: invoice_view.php?id=' . $id); exit;
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    } elseif ($action === 'void') {
        if ((float)$inv['amount_paid'] > 0) {
            $errors[] = 'Cannot void an invoice that has payments. Reverse the payments first.';
        } else {
            try {
                $db->beginTransaction();
                // Reverse the original invoice journal (swap debit/credit).
                if ($inv['journal_id']) {
                    $arId = glAccountId($db, $propertyId, '1100');
                    $orig = $db->prepare("SELECT account_id, debit, credit FROM gl_journal_lines WHERE journal_id = ?");
                    $orig->execute([$inv['journal_id']]);
                    $rev = [];
                    foreach ($orig->fetchAll() as $l) {
                        $rev[] = ['account_id'=>(int)$l['account_id'], 'debit'=>(float)$l['credit'], 'credit'=>(float)$l['debit'], 'memo'=>'Void ' . $inv['invoice_no']];
                    }
                    postJournal($db, $propertyId, date('Y-m-d'), 'Void invoice ' . $inv['invoice_no'], $rev, $userId, 'invoice', $id);
                }
                $db->prepare("UPDATE billing_invoices SET status = 'void' WHERE id = ?")->execute([$id]);
                $db->commit();
                setFlash('success', 'Invoice voided.');
                header('Location: invoice_view.php?id=' . $id); exit;
            } catch (Throwable $e) {
                $db->rollBack();
                $errors[] = $e->getMessage();
            }
        }
    }
    $inv = loadInvoice($db, $id, $propertyId);   // refresh after a failed action
}

// Lines + payments
$stmt = $db->prepare("SELECT * FROM billing_invoice_lines WHERE invoice_id = ? ORDER BY id");
$stmt->execute([$id]);
$lines = $stmt->fetchAll();

$stmt = $db->prepare("SELECT bp.*, us.full_name AS recorded_by_name FROM billing_payments bp LEFT JOIN users us ON bp.recorded_by = us.id WHERE bp.invoice_id = ? ORDER BY bp.created_at DESC");
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

$due       = round((float)$inv['total'] - (float)$inv['amount_paid'], 2);
$statusCol = match($inv['status']) { 'paid'=>'#059669','partial'=>'#d97706','void'=>'#6b7280',default=>'#dc2626' };

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header" style="display:flex;align-items:center;gap:10px;">
  <a href="<?= APP_URL ?>/manager/billing_invoices.php" style="color:var(--text-3);font-size:1.2rem;">←</a>
  <div><h2>🧾 <?= htmlspecialchars($inv['invoice_no']) ?></h2><p><?= $inv['period']?htmlspecialchars($inv['period']):date('d M Y',strtotime($inv['issue_date'])) ?></p></div>
</div>

<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;">
    <div>
      <div style="font-weight:800;font-size:1.05rem;">Blk <?= htmlspecialchars($inv['block']??'') ?> · <?= htmlspecialchars($inv['unit_no']??'') ?></div>
      <div class="text-sm text-muted"><?= htmlspecialchars($inv['resident_name'] ?? 'No resident linked') ?></div>
    </div>
    <span style="font-size:0.78rem;font-weight:700;color:<?= $statusCol ?>;background:<?= $statusCol ?>18;padding:4px 12px;border-radius:10px;"><?= strtoupper($inv['status']) ?></span>
  </div>

  <table style="width:100%;border-collapse:collapse;font-size:0.88rem;">
    <tbody>
      <?php foreach ($lines as $l): ?>
      <tr style="border-bottom:1px solid var(--border);">
        <td style="padding:8px 0;"><?= htmlspecialchars($l['description']) ?></td>
        <td style="padding:8px 0;text-align:right;font-weight:600;"><?= money((float)$l['amount']) ?></td>
      </tr>
      <?php endforeach; ?>
      <tr><td style="padding:10px 0;font-weight:800;">Total</td><td style="padding:10px 0;text-align:right;font-weight:800;"><?= money((float)$inv['total']) ?></td></tr>
      <tr><td style="padding:2px 0;color:var(--success);">Paid</td><td style="padding:2px 0;text-align:right;color:var(--success);"><?= money((float)$inv['amount_paid']) ?></td></tr>
      <tr><td style="padding:2px 0;font-weight:700;">Balance Due</td><td style="padding:2px 0;text-align:right;font-weight:700;color:<?= $due>0?'var(--danger)':'var(--success)' ?>;"><?= money($due) ?></td></tr>
    </tbody>
  </table>
</div>

<?php if ($inv['status'] !== 'void' && $due > 0): ?>
<div class="card">
  <div class="card-header"><span class="card-title">Record Payment</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="pay">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Amount (RM)</label><input type="number" step="0.01" min="0.01" max="<?= $due ?>" name="amount" class="form-control" value="<?= number_format($due,2,'.','') ?>" required></div>
      <div class="form-group"><label class="form-label">Date</label><input type="date" name="paid_at" class="form-control" value="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="form-group">
      <label class="form-label">Method</label>
      <select name="method" class="form-control">
        <option value="bank_transfer">Bank Transfer</option>
        <option value="cash">Cash</option>
        <option value="cheque">Cheque</option>
        <option value="online">Online</option>
      </select>
    </div>
    <div class="form-group mb-0"><label class="form-label">Reference / Receipt No.</label><input type="text" name="reference" class="form-control" placeholder="Optional"></div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:14px;">✅ Record Payment</button>
  </form>
</div>
<?php endif; ?>

<?php if (!empty($payments)): ?>
<div class="card">
  <div class="card-header"><span class="card-title">Payment History</span></div>
  <?php foreach ($payments as $p): ?>
  <div class="list-item">
    <div class="li-icon" style="background:#dcfce7;">✅</div>
    <div class="li-body">
      <div class="li-title"><?= money((float)$p['amount']) ?></div>
      <div class="li-sub"><?= ucfirst(str_replace('_',' ',$p['method'])) ?> · <?= date('d M Y',strtotime($p['paid_at'])) ?><?= $p['reference']?' · '.htmlspecialchars($p['reference']):'' ?> · by <?= htmlspecialchars($p['recorded_by_name']??'—') ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($inv['status'] !== 'void' && (float)$inv['amount_paid'] == 0): ?>
<form method="POST" onsubmit="return confirm('Void this invoice? This reverses its ledger entry.')" style="margin-top:8px;">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
  <input type="hidden" name="action" value="void">
  <button type="submit" class="btn btn-outline btn-block btn-sm" style="color:var(--danger);border-color:var(--danger);">🚫 Void Invoice</button>
</form>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
