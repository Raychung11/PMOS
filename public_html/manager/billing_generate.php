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

acctEnsureSetup($db, $propertyId);

// Fee type ids by fund (for invoice lines).
$feeByFund = [];
$stmt = $db->prepare("SELECT id, fund FROM fee_types WHERE property_id = ? AND active = 1");
$stmt->execute([$propertyId]);
foreach ($stmt->fetchAll() as $ft) { $feeByFund[$ft['fund']] = $feeByFund[$ft['fund']] ?? (int)$ft['id']; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $period  = $_POST['period'] ?? date('Y-m');
    $dueDate = $_POST['due_date'] ?? date('Y-m-d', strtotime('+14 days'));

    if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
        $errors[] = 'Invalid billing month.';
    } else {
        $issueDate = $period . '-01';
        $stmt = $db->prepare("SELECT u.id, u.unit_no, ub.monthly_maintenance, ub.monthly_sinking
                              FROM units u JOIN unit_billing ub ON ub.unit_id = u.id
                              WHERE u.property_id = ? AND u.status = 'occupied' ORDER BY u.block, u.unit_no");
        $stmt->execute([$propertyId]);
        $units = $stmt->fetchAll();

        $created = 0; $skipped = 0; $noRate = 0; $billed = 0.0;
        foreach ($units as $u) {
            $maint = round((float)$u['monthly_maintenance'], 2);
            $sink  = round((float)$u['monthly_sinking'], 2);
            if ($maint <= 0 && $sink <= 0) { $noRate++; continue; }

            // Idempotent: one bill per unit per period.
            $exists = $db->prepare("SELECT id FROM invoices WHERE property_id = ? AND unit_id = ? AND billing_period = ?");
            $exists->execute([$propertyId, $u['id'], $period]);
            if ($exists->fetch()) { $skipped++; continue; }

            $lines = [];
            if ($maint > 0) $lines[] = ['fee_type_id'=>$feeByFund['operating']??null, 'description'=>"Maintenance fee — $period", 'quantity'=>1, 'unit_price'=>$maint, 'amount'=>$maint, 'fund'=>'operating'];
            if ($sink  > 0) $lines[] = ['fee_type_id'=>$feeByFund['sinking']??null, 'description'=>"Sinking fund — $period", 'quantity'=>1, 'unit_price'=>$sink, 'amount'=>$sink, 'fund'=>'sinking'];

            try {
                issueInvoice($db, $propertyId, (int)$u['id'], $lines, $issueDate, $dueDate, $period, null, $userId);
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

$stmt = $db->prepare("SELECT COUNT(*) FROM units u JOIN unit_billing ub ON ub.unit_id = u.id WHERE u.property_id = ? AND u.status='occupied' AND (ub.monthly_maintenance>0 OR ub.monthly_sinking>0)");
$stmt->execute([$propertyId]);
$billable = (int)$stmt->fetchColumn();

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
  <a href="<?= APP_URL ?>/manager/billing_invoices.php" class="btn btn-primary btn-block btn-sm" style="margin-top:12px;">View invoices →</a>
</div>
<?php endif; ?>

<div class="card">
  <div class="alert alert-info" style="margin-bottom:14px;">ℹ️ <?= $billable ?> occupied unit(s) have a rate set. Re-running a month is safe — already-billed units are skipped.</div>
  <form method="POST" onsubmit="return confirm('Generate invoices for all occupied units?')">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group">
      <label class="form-label">Billing Month <span class="required">*</span></label>
      <input type="month" name="period" class="form-control" value="<?= htmlspecialchars(date('Y-m')) ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Due Date</label>
      <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
    </div>
    <button type="submit" class="btn btn-primary btn-block btn-lg">🧾 Generate Bills</button>
  </form>
  <a href="<?= APP_URL ?>/manager/billing_rates.php" class="btn btn-outline btn-block btn-sm" style="margin-top:10px;">⚙️ Configure unit billing first</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
