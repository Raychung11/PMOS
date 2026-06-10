<?php
// ============================================================
// BuildingOps — Manager: Financial Reports
// Trial Balance + Income & Expenditure (with fund split).
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Reports';
$pageTitle  = 'Financial Reports';
$activeNav  = 'accounting';

acctEnsureSetup($db, $propertyId);

$from = $_GET['from'] ?? date('Y-01-01');
$to   = $_GET['to']   ?? date('Y-m-d');

$trial = trialBalance($db, $propertyId, $to);
$ie    = incomeExpenditure($db, $propertyId, $from, $to);
$ieOp  = incomeExpenditure($db, $propertyId, $from, $to, 'operating');
$ieSk  = incomeExpenditure($db, $propertyId, $from, $to, 'sinking');

$trialDr = array_sum(array_column($trial, 'debit'));
$trialCr = array_sum(array_column($trial, 'credit'));

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📊 Financial Reports</h2><p>Trial balance &amp; income / expenditure</p></div>

<div class="card" style="padding:14px;">
  <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
    <div style="flex:1;"><label class="form-label text-xs">From</label><input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from) ?>"></div>
    <div style="flex:1;"><label class="form-label text-xs">To</label><input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to) ?>"></div>
    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
  </form>
</div>

<!-- FUND SUMMARY -->
<div class="card">
  <div class="card-header"><span class="card-title">By Fund</span><span class="text-xs text-muted"><?= date('d M',strtotime($from)) ?> – <?= date('d M Y',strtotime($to)) ?></span></div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;text-align:center;">
    <div style="padding:10px;background:var(--surface2);border-radius:var(--radius-sm);">
      <div class="text-xs text-muted">Operating Surplus</div>
      <div style="font-weight:800;color:<?= $ieOp['surplus']>=0?'var(--success)':'var(--danger)' ?>;"><?= money($ieOp['surplus']) ?></div>
    </div>
    <div style="padding:10px;background:var(--surface2);border-radius:var(--radius-sm);">
      <div class="text-xs text-muted">Sinking Surplus</div>
      <div style="font-weight:800;color:<?= $ieSk['surplus']>=0?'var(--success)':'var(--danger)' ?>;"><?= money($ieSk['surplus']) ?></div>
    </div>
  </div>
</div>

<!-- INCOME & EXPENDITURE -->
<div class="card">
  <div class="card-header"><span class="card-title">Income &amp; Expenditure</span></div>
  <div style="font-size:0.72rem;font-weight:700;color:var(--success);margin-bottom:4px;">INCOME</div>
  <?php foreach ($ie['income_rows'] as $r): if ($r['amount'] == 0) continue; ?>
  <div style="display:flex;justify-content:space-between;padding:5px 0;font-size:0.88rem;border-bottom:1px solid var(--border);"><span><?= htmlspecialchars($r['name']) ?></span><span style="font-weight:600;"><?= money($r['amount']) ?></span></div>
  <?php endforeach; ?>
  <div style="display:flex;justify-content:space-between;padding:6px 0;font-weight:800;"><span>Total Income</span><span style="color:var(--success);"><?= money($ie['income']) ?></span></div>

  <div style="font-size:0.72rem;font-weight:700;color:var(--danger);margin:10px 0 4px;">EXPENDITURE</div>
  <?php foreach ($ie['expense_rows'] as $r): if ($r['amount'] == 0) continue; ?>
  <div style="display:flex;justify-content:space-between;padding:5px 0;font-size:0.88rem;border-bottom:1px solid var(--border);"><span><?= htmlspecialchars($r['name']) ?></span><span style="font-weight:600;"><?= money($r['amount']) ?></span></div>
  <?php endforeach; ?>
  <div style="display:flex;justify-content:space-between;padding:6px 0;font-weight:800;"><span>Total Expenditure</span><span style="color:var(--danger);"><?= money($ie['expense']) ?></span></div>

  <div style="display:flex;justify-content:space-between;padding:10px 0 0;margin-top:6px;border-top:2px solid var(--border);font-weight:800;font-size:1rem;">
    <span><?= $ie['surplus']>=0?'Surplus':'Deficit' ?></span>
    <span style="color:<?= $ie['surplus']>=0?'var(--primary)':'var(--danger)' ?>;"><?= money($ie['surplus']) ?></span>
  </div>
</div>

<!-- TRIAL BALANCE -->
<div class="card">
  <div class="card-header"><span class="card-title">Trial Balance</span><span class="text-xs text-muted">as at <?= date('d M Y',strtotime($to)) ?></span></div>
  <div style="overflow-x:auto;">
  <table style="width:100%;border-collapse:collapse;font-size:0.82rem;">
    <thead><tr style="background:var(--purple-50);color:var(--purple-700);">
      <th style="padding:8px;text-align:left;">Account</th>
      <th style="padding:8px;text-align:right;">Debit</th>
      <th style="padding:8px;text-align:right;">Credit</th>
    </tr></thead>
    <tbody>
      <?php foreach ($trial as $t): if ($t['debit'] == 0 && $t['credit'] == 0) continue; ?>
      <tr style="border-bottom:1px solid var(--border);">
        <td style="padding:7px 8px;"><?= htmlspecialchars($t['code'].' · '.$t['name']) ?></td>
        <td style="padding:7px 8px;text-align:right;"><?= $t['debit']>0?number_format($t['debit'],2):'' ?></td>
        <td style="padding:7px 8px;text-align:right;"><?= $t['credit']>0?number_format($t['credit'],2):'' ?></td>
      </tr>
      <?php endforeach; ?>
      <tr style="border-top:2px solid var(--border);font-weight:800;">
        <td style="padding:8px;">Total</td>
        <td style="padding:8px;text-align:right;"><?= number_format($trialDr,2) ?></td>
        <td style="padding:8px;text-align:right;"><?= number_format($trialCr,2) ?></td>
      </tr>
    </tbody>
  </table>
  </div>
  <?php if (round($trialDr,2) !== round($trialCr,2)): ?>
  <div class="alert alert-danger" style="margin-top:10px;">⚠️ Trial balance does not tie — debits and credits differ.</div>
  <?php else: ?>
  <div class="text-xs text-muted" style="margin-top:8px;">✅ Debits equal credits — the ledger balances.</div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
