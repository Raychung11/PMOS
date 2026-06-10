<?php
// ============================================================
// BuildingOps — Manager: Billing Rates (per-unit + defaults)
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/accounting.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Billing Rates';
$pageTitle  = 'Billing Rates';
$activeNav  = 'accounting';
$errors     = [];

$stmt = $db->prepare("SELECT * FROM properties WHERE id = ?");
$stmt->execute([$propertyId]);
$prop = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'defaults') {
        $maint = max(0, (float)($_POST['default_maintenance_rate'] ?? 0));
        $sink  = max(0, (float)($_POST['default_sinking_fund_rate'] ?? 0));
        $db->prepare("UPDATE properties SET default_maintenance_rate = ?, default_sinking_fund_rate = ? WHERE id = ?")
           ->execute([$maint, $sink, $propertyId]);
        setFlash('success', 'Default rates updated.');
        header('Location: billing_rates.php'); exit;
    }

    if ($action === 'apply_defaults') {
        // Copy property defaults onto every unit that still has zero rates.
        $db->prepare("UPDATE units SET maintenance_rate = ? WHERE property_id = ? AND maintenance_rate = 0")
           ->execute([(float)$prop['default_maintenance_rate'], $propertyId]);
        $db->prepare("UPDATE units SET sinking_fund_rate = ? WHERE property_id = ? AND sinking_fund_rate = 0")
           ->execute([(float)$prop['default_sinking_fund_rate'], $propertyId]);
        setFlash('success', 'Default rates applied to units with no rate set.');
        header('Location: billing_rates.php'); exit;
    }

    if ($action === 'unit') {
        $unitId = (int)($_POST['unit_id'] ?? 0);
        $maint  = max(0, (float)($_POST['maintenance_rate'] ?? 0));
        $sink   = max(0, (float)($_POST['sinking_fund_rate'] ?? 0));
        $db->prepare("UPDATE units SET maintenance_rate = ?, sinking_fund_rate = ? WHERE id = ? AND property_id = ?")
           ->execute([$maint, $sink, $unitId, $propertyId]);
        setFlash('success', 'Unit rate updated.');
        header('Location: billing_rates.php'); exit;
    }
}

$stmt = $db->prepare("SELECT * FROM units WHERE property_id = ? ORDER BY block, floor, unit_no");
$stmt->execute([$propertyId]);
$units = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>⚙️ Billing Rates</h2><p>Monthly maintenance &amp; sinking fund per unit</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>

<!-- PROPERTY DEFAULTS -->
<div class="card">
  <div class="card-header"><span class="card-title">Default Rates (RM / month)</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="defaults">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Maintenance</label><input type="number" step="0.01" min="0" name="default_maintenance_rate" class="form-control" value="<?= htmlspecialchars(number_format((float)$prop['default_maintenance_rate'],2,'.','')) ?>"></div>
      <div class="form-group"><label class="form-label">Sinking Fund</label><input type="number" step="0.01" min="0" name="default_sinking_fund_rate" class="form-control" value="<?= htmlspecialchars(number_format((float)$prop['default_sinking_fund_rate'],2,'.','')) ?>"></div>
    </div>
    <button type="submit" class="btn btn-primary btn-sm">💾 Save Defaults</button>
  </form>
  <form method="POST" onsubmit="return confirm('Apply default rates to all units that currently have no rate?')" style="margin-top:10px;">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="apply_defaults">
    <button type="submit" class="btn btn-outline btn-sm">↧ Apply defaults to unrated units</button>
  </form>
</div>

<!-- PER-UNIT -->
<div class="card">
  <div class="card-header"><span class="card-title"><?= count($units) ?> Units</span></div>
  <?php if (empty($units)): ?>
    <div class="empty-state" style="padding:16px;"><p>No units yet. Add units first.</p></div>
  <?php else: foreach ($units as $u): ?>
  <form method="POST" style="display:flex;align-items:flex-end;gap:8px;padding:10px 0;border-bottom:1px solid var(--border);">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="unit">
    <input type="hidden" name="unit_id" value="<?= $u['id'] ?>">
    <div style="flex:1;min-width:0;">
      <div style="font-weight:700;font-size:0.85rem;">Blk <?= htmlspecialchars($u['block']??'') ?> · <?= htmlspecialchars($u['unit_no']) ?></div>
      <div class="text-xs text-muted"><?= ucfirst($u['status']) ?></div>
    </div>
    <div style="width:90px;"><label class="form-label text-xs">Maint.</label><input type="number" step="0.01" min="0" name="maintenance_rate" class="form-control" style="padding:7px;" value="<?= htmlspecialchars(number_format((float)$u['maintenance_rate'],2,'.','')) ?>"></div>
    <div style="width:90px;"><label class="form-label text-xs">Sinking</label><input type="number" step="0.01" min="0" name="sinking_fund_rate" class="form-control" style="padding:7px;" value="<?= htmlspecialchars(number_format((float)$u['sinking_fund_rate'],2,'.','')) ?>"></div>
    <button type="submit" class="btn btn-primary btn-sm" style="padding:8px 10px;">💾</button>
  </form>
  <?php endforeach; endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
