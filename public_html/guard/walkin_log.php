<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/qr_generator.php';
requireLogin(['guard','manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$guardId    = currentUserId();
$pageName   = 'Walk-in Log';
$pageTitle  = 'Log Walk-in Visitor';
$activeNav  = 'walkin';
$errors     = [];
$success    = false;

// Get units for dropdown
$stmt = $db->prepare("SELECT id, unit_no, block FROM units WHERE property_id = ? ORDER BY block, unit_no");
$stmt->execute([$propertyId]);
$units = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $fullName  = trim($_POST['full_name'] ?? '');
    $mobile    = trim($_POST['mobile'] ?? '');
    $vehicleNo = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $unitId    = cleanInt($_POST['unit_id'] ?? '0');
    $purpose   = trim($_POST['purpose'] ?? '');
    $type      = $_POST['visitor_type'] ?? 'normal';

    if (empty($fullName)) $errors[] = 'Visitor name is required.';
    if ($unitId < 1)      $errors[] = 'Please select a unit.';

    if (empty($errors)) {
        // Find resident of that unit
        $stmt = $db->prepare("SELECT id FROM users WHERE unit_id = ? AND role = 'resident' AND status = 'active' LIMIT 1");
        $stmt->execute([$unitId]);
        $resident = $stmt->fetch();
        $residentId = $resident ? $resident['id'] : $guardId; // fallback to guard

        $qrToken = generateQRToken();
        $approvalCode = uniqueApprovalCode($db);

        $stmt = $db->prepare("INSERT INTO visitors (property_id, resident_user_id, unit_id, visitor_type, full_name, mobile, vehicle_no, purpose, visit_date, status, qr_token, approval_code, remarks) VALUES (?,?,?,?,?,?,?,?,CURDATE(),'checked_in',?,?,'Walk-in — logged by guard')");
        $stmt->execute([$propertyId, $residentId, $unitId, $type, $fullName, $mobile, $vehicleNo, $purpose, $qrToken, $approvalCode]);
        $vid = $db->lastInsertId();

        // Auto check in
        $db->prepare("INSERT INTO visitor_checkins (visitor_id, checked_in_at, checked_in_by) VALUES (?,NOW(),?)")->execute([$vid, $guardId]);

        setFlash('success', "Walk-in logged and checked in: $fullName");
        header('Location: ' . APP_URL . '/guard/visitor_list.php');
        exit;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <h2>✍️ Log Walk-in</h2>
  <p>Manually register an unannounced visitor</p>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
<?php endif; ?>

<form method="POST">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

  <div class="card">
    <div class="form-section"><div class="form-section-title">Visitor Info</div></div>
    <div class="form-group">
      <label class="form-label">Type</label>
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:8px;">
        <?php foreach (['normal'=>['👤','Guest'],'contractor'=>['🔧','Contractor'],'delivery'=>['📦','Delivery']] as $k=>[$icon,$lbl]): ?>
        <label style="cursor:pointer;text-align:center;padding:10px 4px;border-radius:8px;border:1.5px solid var(--border);font-size:0.72rem;font-weight:700;">
          <input type="radio" name="visitor_type" value="<?= $k ?>" <?= ($k==='normal')?'checked':'' ?> style="display:none;">
          <div style="font-size:1.4rem;margin-bottom:2px;"><?= $icon ?></div><?= $lbl ?>
        </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Visitor Name <span class="required">*</span></label>
      <input type="text" name="full_name" class="form-control" placeholder="Full name" value="<?= htmlspecialchars($_POST['full_name']??'') ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Mobile</label>
      <input type="tel" name="mobile" class="form-control" placeholder="0123456789" value="<?= htmlspecialchars($_POST['mobile']??'') ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Vehicle Plate</label>
      <input type="text" name="vehicle_no" class="form-control" placeholder="WKL1234" style="text-transform:uppercase;" value="<?= htmlspecialchars($_POST['vehicle_no']??'') ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Visiting Unit <span class="required">*</span></label>
      <select name="unit_id" class="form-control" required>
        <option value="">— Select Unit —</option>
        <?php foreach ($units as $u): ?>
        <option value="<?= $u['id'] ?>" <?= ($_POST['unit_id']??'')==$u['id']?'selected':'' ?>>Block <?= htmlspecialchars($u['block']??'') ?> · <?= htmlspecialchars($u['unit_no']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group mb-0">
      <label class="form-label">Purpose</label>
      <input type="text" name="purpose" class="form-control" placeholder="e.g. Delivery, family visit" value="<?= htmlspecialchars($_POST['purpose']??'') ?>">
    </div>
  </div>

  <div class="alert alert-info">ℹ️ Walk-in visitor will be immediately checked in upon submission.</div>

  <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-bottom:24px;">
    ✅ Log Walk-in & Check In
  </button>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
