<?php
// ============================================================
// BuildingOps — Manager: Unit Billing (share units / sqft / rates)
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Unit Billing';
$pageTitle  = 'Unit Billing';
$activeNav  = 'accounting';

acctEnsureSetup($db, $propertyId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $unitId = (int)($_POST['unit_id'] ?? 0);
    // Confirm the unit belongs to this property.
    $chk = $db->prepare("SELECT id FROM units WHERE id = ? AND property_id = ?");
    $chk->execute([$unitId, $propertyId]);
    if ($chk->fetch()) {
        $sqft   = max(0, (float)($_POST['built_up_sqft'] ?? 0));
        $share  = max(0, (float)($_POST['share_units'] ?? 0));
        $maint  = max(0, (float)($_POST['monthly_maintenance'] ?? 0));
        $sink   = max(0, (float)($_POST['monthly_sinking'] ?? 0));
        $owner  = trim($_POST['owner_name'] ?? '');
        $oemail = trim($_POST['owner_email'] ?? '');
        $ophone = trim($_POST['owner_phone'] ?? '');
        $db->prepare("INSERT INTO unit_billing (unit_id, property_id, built_up_sqft, share_units, monthly_maintenance, monthly_sinking, owner_name, owner_email, owner_phone)
                      VALUES (?,?,?,?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE built_up_sqft=VALUES(built_up_sqft), share_units=VALUES(share_units), monthly_maintenance=VALUES(monthly_maintenance), monthly_sinking=VALUES(monthly_sinking), owner_name=VALUES(owner_name), owner_email=VALUES(owner_email), owner_phone=VALUES(owner_phone)")
           ->execute([$unitId, $propertyId, $sqft, $share, $maint, $sink, $owner, $oemail, $ophone]);
        setFlash('success', 'Unit billing updated.');
    }
    header('Location: billing_rates.php'); exit;
}

$stmt = $db->prepare("SELECT u.*, ub.built_up_sqft, ub.share_units, ub.monthly_maintenance, ub.monthly_sinking, ub.owner_name, ub.owner_email, ub.owner_phone
                      FROM units u LEFT JOIN unit_billing ub ON ub.unit_id = u.id
                      WHERE u.property_id = ? ORDER BY u.block, u.floor, u.unit_no");
$stmt->execute([$propertyId]);
$units = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>⚙️ Unit Billing</h2><p>Monthly charges, share units &amp; sqft per unit</p></div>

<div class="card" style="background:var(--surface2);"><div class="text-sm text-muted">Set each unit's monthly maintenance and sinking fund charge. These feed the monthly bill generator. Share units / sqft are stored for share-based apportionment.</div></div>

<?php foreach ($units as $u): ?>
<div class="card">
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="unit_id" value="<?= $u['id'] ?>">
    <div style="font-weight:800;margin-bottom:10px;">Blk <?= htmlspecialchars($u['block']??'') ?> · <?= htmlspecialchars($u['unit_no']) ?> <span class="badge <?= $u['status']==='occupied'?'badge-green':'badge-gray' ?>" style="margin-left:6px;"><?= ucfirst($u['status']) ?></span></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
      <div class="form-group"><label class="form-label text-xs">Maintenance (RM)</label><input type="number" step="0.01" min="0" name="monthly_maintenance" class="form-control" value="<?= htmlspecialchars(number_format((float)($u['monthly_maintenance']??0),2,'.','')) ?>"></div>
      <div class="form-group"><label class="form-label text-xs">Sinking Fund (RM)</label><input type="number" step="0.01" min="0" name="monthly_sinking" class="form-control" value="<?= htmlspecialchars(number_format((float)($u['monthly_sinking']??0),2,'.','')) ?>"></div>
      <div class="form-group"><label class="form-label text-xs">Built-up (sqft)</label><input type="number" step="0.01" min="0" name="built_up_sqft" class="form-control" value="<?= htmlspecialchars(number_format((float)($u['built_up_sqft']??0),2,'.','')) ?>"></div>
      <div class="form-group"><label class="form-label text-xs">Share Units</label><input type="number" step="0.01" min="0" name="share_units" class="form-control" value="<?= htmlspecialchars(number_format((float)($u['share_units']??0),2,'.','')) ?>"></div>
    </div>
    <div class="form-group"><label class="form-label text-xs">Owner Name</label><input type="text" name="owner_name" class="form-control" value="<?= htmlspecialchars($u['owner_name']??'') ?>"></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
      <div class="form-group mb-0"><label class="form-label text-xs">Owner Email</label><input type="email" name="owner_email" class="form-control" value="<?= htmlspecialchars($u['owner_email']??'') ?>"></div>
      <div class="form-group mb-0"><label class="form-label text-xs">Owner Phone</label><input type="text" name="owner_phone" class="form-control" value="<?= htmlspecialchars($u['owner_phone']??'') ?>"></div>
    </div>
    <button type="submit" class="btn btn-primary btn-sm" style="margin-top:10px;">💾 Save</button>
  </form>
</div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
