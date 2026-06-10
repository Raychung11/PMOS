<?php
// ============================================================
// BuildingOps — Manager: Generate Monthly Invoices
// Bills every occupied unit for maintenance + sinking fund.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$userId     = currentUserId();
$pageName   = 'Generate Bills';
$pageTitle  = 'Generate Monthly Bills';
$activeNav  = 'accounting';
$errors     = [];
$result     = null;

$stmt = $db->prepare("SELECT * FROM properties WHERE id = ?");
$stmt->execute([$propertyId]);
$prop = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $period  = $_POST['period'] ?? date('Y-m');               // YYYY-MM
    $dueDate = $_POST['due_date'] ?? date('Y-m-d', strtotime('+14 days'));

    if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
        $errors[] = 'Invalid billing month.';
    } else {
        $issueDate = $period . '-01';
        $defMaint  = (float)$prop['default_maintenance_rate'];
        $defSink   = (float)$prop['default_sinking_fund_rate'];

        // Occupied units + their active resident (if any).
        $stmt = $db->prepare("SELECT u.*, (SELECT id FROM users WHERE unit_id = u.id AND role='resident' AND status='active' ORDER BY id LIMIT 1) AS resident_id FROM units u WHERE u.property_id = ? AND u.status = 'occupied' ORDER BY u.block, u.unit_no");
        $stmt->execute([$propertyId]);
        $units = $stmt->fetchAll();

        $created = 0; $skipped = 0; $noRate = 0; $billed = 0.0;
        foreach ($units as $u) {
            $maint = (float)$u['maintenance_rate'] ?: $defMaint;
            $sink  = (float)$u['sinking_fund_rate'] ?: $defSink;
            if ($maint <= 0 && $sink <= 0) { $noRate++; continue; }

            $invoiceNo = "INV-$period-U{$u['id']}";           // unique per unit/period → idempotent
            $exists = $db->prepare("SELECT id FROM billing_invoices WHERE property_id = ? AND invoice_no = ?");
            $exists->execute([$propertyId, $invoiceNo]);
            if ($exists->fetch()) { $skipped++; continue; }

            $lines = [];
            if ($maint > 0) $lines[] = ['charge_type'=>'maintenance',  'description'=>"Maintenance fee — $period", 'amount'=>$maint];
            if ($sink  > 0) $lines[] = ['charge_type'=>'sinking_fund', 'description'=>"Sinking fund — $period",    'amount'=>$sink];

            try {
                issueInvoice($db, $propertyId, (int)$u['id'], $u['resident_id'] ? (int)$u['resident_id'] : null,
                             $invoiceNo, $period, $issueDate, $dueDate, $lines, null, $userId);
                $created++; $billed += $maint + $sink;
            } catch (Throwable $e) {
                error_log("Billing generate failed for unit {$u['id']}: " . $e->getMessage());
                $errors[] = "Unit {$u['unit_no']}: " . $e->getMessage();
            }
        }
        $result = compact('created','skipped','noRate','billed','period');
        if ($created > 0) setFlash('success', "$created invoice(s) generated for $period · " . money($billed) . " billed.");
    }
}

// Preview: how many occupied units would be billed for the default month.
$previewPeriod = date('Y-m');
$stmt = $db->prepare("SELECT COUNT(*) FROM units WHERE property_id = ? AND status='occupied'");
$stmt->execute([$propertyId]);
$occupied = (int)$stmt->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>🧾 Generate Monthly Bills</h2><p>Bill all occupied units at once</p></div>

<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<?php if ($result): ?>
<div class="card" style="border-left:3px solid var(--success);">
  <div class="card-title" style="margin-bottom:8px;">Run complete — <?= htmlspecialchars($result['period']) ?></div>
  <div class="pass-info">
    <div class="pass-info-row"><span class="pir-label">✅ Created</span><span class="pir-value"><?= $result['created'] ?></span></div>
    <div class="pass-info-row"><span class="pir-label">↩️ Already billed (skipped)</span><span class="pir-value"><?= $result['skipped'] ?></span></div>
    <div class="pass-info-row"><span class="pir-label">⚠️ No rate set</span><span class="pir-value"><?= $result['noRate'] ?></span></div>
    <div class="pass-info-row"><span class="pir-label">💰 Total billed</span><span class="pir-value"><?= money($result['billed']) ?></span></div>
  </div>
  <a href="<?= APP_URL ?>/manager/billing_invoices.php?period=<?= urlencode($result['period']) ?>" class="btn btn-primary btn-block btn-sm" style="margin-top:12px;">View invoices →</a>
</div>
<?php endif; ?>

<div class="card">
  <div class="alert alert-info" style="margin-bottom:14px;">ℹ️ <?= $occupied ?> occupied unit(s). Each unit is billed its own rate, falling back to the property default. Re-running a month is safe — already-billed units are skipped.</div>
  <form method="POST" onsubmit="return confirm('Generate invoices for all occupied units?')">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group">
      <label class="form-label">Billing Month <span class="required">*</span></label>
      <input type="month" name="period" class="form-control" value="<?= htmlspecialchars($previewPeriod) ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Due Date</label>
      <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
    </div>
    <button type="submit" class="btn btn-primary btn-block btn-lg">🧾 Generate Bills</button>
  </form>
  <a href="<?= APP_URL ?>/manager/billing_rates.php" class="btn btn-outline btn-block btn-sm" style="margin-top:10px;">⚙️ Configure rates first</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
