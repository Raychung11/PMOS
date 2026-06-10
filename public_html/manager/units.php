<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db=getDB(); $propertyId=currentPropertyId();
$pageName='Units'; $pageTitle='Units'; $activeNav='units';
$errors=[];

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    if (!empty($_POST['delete_id'])) {
        $db->prepare("DELETE FROM units WHERE id=? AND property_id=?")->execute([(int)$_POST['delete_id'],$propertyId]);
        setFlash('success','Unit deleted.'); header('Location: units.php'); exit;
    }
    $unitNo = trim($_POST['unit_no']??'');
    $block  = strtoupper(trim($_POST['block']??''));
    $floor  = (int)($_POST['floor']??0);
    $type   = trim($_POST['unit_type']??'');
    $status = $_POST['status']??'vacant';
    if (empty($unitNo)) $errors[]='Unit number required.';
    if (empty($errors)) {
        $db->prepare("INSERT INTO units (property_id,unit_no,block,floor,unit_type,status) VALUES (?,?,?,?,?,?)")->execute([$propertyId,$unitNo,$block,$floor,$type,$status]);
        setFlash('success','Unit added.'); header('Location: units.php'); exit;
    }
}

$stmt=$db->prepare("SELECT u.*,(SELECT full_name FROM users WHERE unit_id=u.id AND role='resident' AND status='active' LIMIT 1) AS resident_name FROM units u WHERE u.property_id=? ORDER BY u.block,u.floor,u.unit_no");
$stmt->execute([$propertyId]); $units=$stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>🏠 Units</h2><p><?= count($units) ?> units in this building</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>
<div class="card">
  <div class="card-header"><span class="card-title">Add Unit</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Unit No <span class="required">*</span></label><input type="text" name="unit_no" class="form-control" placeholder="A-01-01" required></div>
      <div class="form-group"><label class="form-label">Block</label><input type="text" name="block" class="form-control" placeholder="A" style="text-transform:uppercase;"></div>
      <div class="form-group"><label class="form-label">Floor</label><input type="number" name="floor" class="form-control" min="0" value="1"></div>
      <div class="form-group"><label class="form-label">Type</label><input type="text" name="unit_type" class="form-control" placeholder="3 Bedroom"></div>
    </div>
    <div class="form-group mb-0"><label class="form-label">Status</label>
      <select name="status" class="form-control"><option value="vacant">Vacant</option><option value="occupied">Occupied</option></select>
    </div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:14px;">+ Add Unit</button>
  </form>
</div>
<?php foreach ($units as $u): ?>
<div class="list-item">
  <div class="li-icon">🏠</div>
  <div class="li-body">
    <div class="li-title">Block <?= htmlspecialchars($u['block']??'') ?> · <?= htmlspecialchars($u['unit_no']) ?></div>
    <div class="li-sub"><?= htmlspecialchars($u['unit_type']??'') ?> · Floor <?= $u['floor'] ?> · <?= $u['resident_name'] ? htmlspecialchars($u['resident_name']) : 'Vacant' ?></div>
  </div>
  <div class="li-right" style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;">
    <span class="badge <?= $u['status']==='occupied'?'badge-green':'badge-gray' ?>"><?= ucfirst($u['status']) ?></span>
    <form method="POST" onsubmit="return confirm('Delete unit?')">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="delete_id" value="<?= $u['id'] ?>">
      <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:var(--danger);padding:3px 8px;">🗑️</button>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
