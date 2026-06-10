<?php
// ============================================================
// BuildingOps — Manager: Journal & Expenses
// Record expenses (quick) or balanced manual journal entries.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$userId     = currentUserId();
$pageName   = 'Journal';
$pageTitle  = 'Journal & Expenses';
$activeNav  = 'accounting';
$errors     = [];

glEnsureAccounts($db, $propertyId);

$stmt = $db->prepare("SELECT id, code, name, type FROM gl_accounts WHERE property_id = ? AND is_active = 1 ORDER BY code");
$stmt->execute([$propertyId]);
$accounts = $stmt->fetchAll();
$accountById = [];
foreach ($accounts as $a) $accountById[$a['id']] = $a;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'expense') {
        $acctId  = (int)($_POST['expense_account'] ?? 0);
        $amount  = round((float)($_POST['amount'] ?? 0), 2);
        $payFrom = $_POST['pay_from'] ?? '1010';
        $date    = $_POST['entry_date'] ?? date('Y-m-d');
        $memo    = trim($_POST['memo'] ?? '');
        if (!isset($accountById[$acctId]) || $accountById[$acctId]['type'] !== 'expense') $errors[] = 'Choose a valid expense account.';
        if ($amount <= 0) $errors[] = 'Amount must be positive.';
        if ($memo === '') $errors[] = 'A description is required.';
        if (empty($errors)) {
            try {
                recordExpense($db, $propertyId, $acctId, $amount, $payFrom, $date, $memo, $userId);
                setFlash('success', 'Expense recorded.');
                header('Location: gl_journal.php'); exit;
            } catch (Throwable $e) { $errors[] = $e->getMessage(); }
        }
    } elseif ($action === 'journal') {
        $date = $_POST['entry_date'] ?? date('Y-m-d');
        $memo = trim($_POST['memo'] ?? '');
        $lines = [];
        $accIds = $_POST['line_account'] ?? [];
        $drs    = $_POST['line_debit'] ?? [];
        $crs    = $_POST['line_credit'] ?? [];
        for ($i = 0; $i < count($accIds); $i++) {
            $aid = (int)$accIds[$i];
            if (!$aid) continue;
            $lines[] = ['account_id'=>$aid, 'debit'=>(float)($drs[$i] ?? 0), 'credit'=>(float)($crs[$i] ?? 0)];
        }
        if ($memo === '') $errors[] = 'A memo is required.';
        if (empty($errors)) {
            try {
                postJournal($db, $propertyId, $date, $memo, $lines, $userId, 'manual', null);
                setFlash('success', 'Journal entry posted.');
                header('Location: gl_journal.php'); exit;
            } catch (Throwable $e) { $errors[] = $e->getMessage(); }
        }
    }
}

// Recent journal entries with totals
$stmt = $db->prepare("SELECT j.*, us.full_name AS posted_by_name, COALESCE(SUM(l.debit),0) total FROM gl_journal j LEFT JOIN gl_journal_lines l ON l.journal_id = j.id LEFT JOIN users us ON j.posted_by = us.id WHERE j.property_id = ? GROUP BY j.id ORDER BY j.entry_date DESC, j.id DESC LIMIT 20");
$stmt->execute([$propertyId]);
$journals = $stmt->fetchAll();

$expenseAccounts = array_filter($accounts, fn($a) => $a['type'] === 'expense');
$srcBadge = ['invoice'=>'badge-purple','payment'=>'badge-green','expense'=>'badge-red','manual'=>'badge-gray'];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📒 Journal &amp; Expenses</h2><p>Record expenses or post manual entries</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<!-- QUICK EXPENSE -->
<div class="card">
  <div class="card-header"><span class="card-title">Record an Expense</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="expense">
    <div class="form-group"><label class="form-label">Expense Account</label>
      <select name="expense_account" class="form-control" required>
        <?php foreach ($expenseAccounts as $a): ?><option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['code'].' · '.$a['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Amount (RM)</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required></div>
      <div class="form-group"><label class="form-label">Paid From</label>
        <select name="pay_from" class="form-control">
          <option value="1010">Bank — Maintenance</option>
          <option value="1020">Bank — Sinking Fund</option>
          <option value="1000">Cash in Hand</option>
        </select>
      </div>
    </div>
    <div class="form-group"><label class="form-label">Date</label><input type="date" name="entry_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
    <div class="form-group mb-0"><label class="form-label">Description</label><input type="text" name="memo" class="form-control" placeholder="e.g. Lift servicing — June" required></div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:12px;">💸 Record Expense</button>
  </form>
</div>

<!-- MANUAL JOURNAL ENTRY -->
<div class="card">
  <div class="card-header"><span class="card-title">Manual Journal Entry</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="journal">
    <div class="form-group"><label class="form-label">Date</label><input type="date" name="entry_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
    <div class="form-group"><label class="form-label">Memo</label><input type="text" name="memo" class="form-control" placeholder="Reason for the entry" required></div>
    <div style="font-size:0.72rem;font-weight:700;color:var(--text-3);display:grid;grid-template-columns:1fr 80px 80px;gap:6px;margin-bottom:4px;">
      <span>Account</span><span style="text-align:right;">Debit</span><span style="text-align:right;">Credit</span>
    </div>
    <?php for ($i = 0; $i < 4; $i++): ?>
    <div style="display:grid;grid-template-columns:1fr 80px 80px;gap:6px;margin-bottom:6px;">
      <select name="line_account[]" class="form-control" style="padding:7px;">
        <option value="">—</option>
        <?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['code'].' '.$a['name']) ?></option><?php endforeach; ?>
      </select>
      <input type="number" step="0.01" min="0" name="line_debit[]" class="form-control" style="padding:7px;text-align:right;" placeholder="0">
      <input type="number" step="0.01" min="0" name="line_credit[]" class="form-control" style="padding:7px;text-align:right;" placeholder="0">
    </div>
    <?php endfor; ?>
    <div class="form-hint">Total debits must equal total credits.</div>
    <button type="submit" class="btn btn-secondary btn-block" style="margin-top:10px;">📒 Post Entry</button>
  </form>
</div>

<!-- RECENT ENTRIES -->
<div class="card">
  <div class="card-header"><span class="card-title">Recent Entries</span></div>
  <?php if (empty($journals)): ?>
  <div class="empty-state" style="padding:16px;"><p>No journal entries yet.</p></div>
  <?php else: foreach ($journals as $j): ?>
  <div class="list-item">
    <div class="li-icon" style="background:var(--surface2);">📄</div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($j['memo'] ?? 'Journal entry') ?></div>
      <div class="li-sub"><?= date('d M Y',strtotime($j['entry_date'])) ?> · <span class="badge <?= $srcBadge[$j['source_type']]??'badge-gray' ?>"><?= ucfirst($j['source_type']) ?></span></div>
    </div>
    <div class="li-right" style="font-weight:700;font-size:0.85rem;"><?= money((float)$j['total']) ?></div>
  </div>
  <?php endforeach; endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
