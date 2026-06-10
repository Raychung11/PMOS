<?php
// ============================================================
// BuildingOps — Manager: Chart of Accounts
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Chart of Accounts';
$pageTitle  = 'Chart of Accounts';
$activeNav  = 'accounting';
$errors     = [];

glEnsureAccounts($db, $propertyId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $code = trim($_POST['code'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? '';
    if ($code === '' || $name === '') $errors[] = 'Code and name are required.';
    if (!in_array($type, ['asset','liability','equity','income','expense'], true)) $errors[] = 'Invalid account type.';
    if (empty($errors)) {
        $dup = $db->prepare("SELECT id FROM gl_accounts WHERE property_id = ? AND code = ?");
        $dup->execute([$propertyId, $code]);
        if ($dup->fetch()) $errors[] = 'That account code already exists.';
    }
    if (empty($errors)) {
        $db->prepare("INSERT INTO gl_accounts (property_id, code, name, type) VALUES (?,?,?,?)")
           ->execute([$propertyId, $code, $name, $type]);
        setFlash('success', 'Account added.');
        header('Location: gl_accounts.php'); exit;
    }
}

$stmt = $db->prepare("SELECT a.*, COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr FROM gl_accounts a LEFT JOIN gl_journal_lines l ON l.account_id = a.id WHERE a.property_id = ? GROUP BY a.id ORDER BY a.code");
$stmt->execute([$propertyId]);
$accounts = $stmt->fetchAll();

$typeColor = ['asset'=>'badge-blue','liability'=>'badge-amber','equity'=>'badge-purple','income'=>'badge-green','expense'=>'badge-red'];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📚 Chart of Accounts</h2><p><?= count($accounts) ?> ledger accounts</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><span class="card-title">Add Account</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div style="display:grid;grid-template-columns:90px 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Code</label><input type="text" name="code" class="form-control" placeholder="6000" required></div>
      <div class="form-group"><label class="form-label">Name</label><input type="text" name="name" class="form-control" placeholder="Account name" required></div>
    </div>
    <div class="form-group mb-0"><label class="form-label">Type</label>
      <select name="type" class="form-control" required>
        <option value="asset">Asset</option>
        <option value="liability">Liability</option>
        <option value="equity">Equity</option>
        <option value="income">Income</option>
        <option value="expense">Expense</option>
      </select>
    </div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:12px;">+ Add Account</button>
  </form>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Ledger Accounts</span></div>
  <?php foreach ($accounts as $a):
    $net = (float)$a['dr'] - (float)$a['cr'];
    $bal = glIsDebitNormal($a['type']) ? $net : -$net;
  ?>
  <div class="list-item">
    <div class="li-icon" style="background:var(--surface2);font-size:0.8rem;font-weight:700;"><?= htmlspecialchars($a['code']) ?></div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($a['name']) ?></div>
      <div class="li-sub"><span class="badge <?= $typeColor[$a['type']]??'badge-gray' ?>"><?= ucfirst($a['type']) ?></span></div>
    </div>
    <div class="li-right" style="font-weight:700;font-size:0.85rem;"><?= money($bal) ?></div>
  </div>
  <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
