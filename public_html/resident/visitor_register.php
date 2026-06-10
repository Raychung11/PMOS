<?php
// ============================================================
// BuildingOps — Resident: Register Visitor
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/qr_generator.php';
requireLogin(['resident']);

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$unitId     = currentUnitId();
$pageName   = 'Register Visitor';
$pageTitle  = 'Register Visitor';
$activeNav  = 'visitors';

$errors  = [];
$success = false;
$newPass = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $type         = $_POST['visitor_type'] ?? 'normal';
    $fullName     = trim($_POST['full_name'] ?? '');
    $mobile       = trim($_POST['mobile'] ?? '');
    $idNo         = trim($_POST['id_no'] ?? '');
    $vehicleNo    = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $companyName  = trim($_POST['company_name'] ?? '');
    $purpose      = trim($_POST['purpose'] ?? '');
    $visitDate    = $_POST['visit_date'] ?? '';
    $arrivalTime  = $_POST['expected_arrival'] ?? '';
    $exitTime     = $_POST['expected_exit'] ?? '';
    $numVisitors  = max(1, (int)($_POST['num_visitors'] ?? 1));
    $workPermit   = trim($_POST['work_permit_ref'] ?? '');
    $toolsCarried = trim($_POST['tools_carried'] ?? '');

    if (empty($fullName))  $errors[] = 'Visitor name is required.';
    if (empty($visitDate)) $errors[] = 'Visit date is required.';
    if ($visitDate < date('Y-m-d')) $errors[] = 'Visit date cannot be in the past.';
    if ($type === 'contractor' && empty($companyName)) $errors[] = 'Company name required for contractor.';

    if (empty($errors)) {
        $qrToken      = generateQRToken();
        $approvalCode = uniqueApprovalCode($db);

        $stmt = $db->prepare("INSERT INTO visitors
            (property_id, resident_user_id, unit_id, visitor_type, full_name, mobile, id_no, vehicle_no, company_name, purpose, visit_date, expected_arrival, expected_exit, num_visitors, status, qr_token, approval_code, work_permit_ref, tools_carried)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'approved',?,?,?,?)");

        $stmt->execute([
            $propertyId, $userId, $unitId, $type,
            $fullName, $mobile, $idNo, $vehicleNo, $companyName, $purpose,
            $visitDate,
            $arrivalTime ?: null,
            $exitTime    ?: null,
            $numVisitors,
            $qrToken, $approvalCode,
            $workPermit   ?: null,
            $toolsCarried ?: null,
        ]);

        $newId = $db->lastInsertId();
        header("Location: " . APP_URL . "/resident/visitor_pass.php?id=$newId&new=1");
        exit;
    }
}

$minDate = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+30 days'));

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <h2>🚶 Register Visitor</h2>
  <p>Your visitor will receive an entry pass</p>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
<?php endif; ?>

<!-- VISITOR TYPE SELECTOR -->
<div class="card" style="padding:14px;">
  <label class="form-label">Visitor Type <span class="required">*</span></label>
  <div id="type-selector" style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px;">
    <?php
    $types = [
      'normal'     => ['icon' => '👤', 'label' => 'Guest',      'color' => 'var(--purple-500)'],
      'contractor' => ['icon' => '🔧', 'label' => 'Contractor', 'color' => '#b45309'],
      'delivery'   => ['icon' => '📦', 'label' => 'Delivery',   'color' => '#1d4ed8'],
    ];
    $selectedType = $_POST['visitor_type'] ?? 'normal';
    foreach ($types as $key => $t): ?>
    <label class="type-btn" id="type-<?= $key ?>" style="cursor:pointer; text-align:center; padding:12px 6px; border-radius:var(--radius); border:2px solid <?= $key === $selectedType ? $t['color'] : 'var(--border)' ?>; background:<?= $key === $selectedType ? 'var(--purple-50)' : '#fff' ?>; transition:all 0.2s;">
      <input type="radio" name="visitor_type" value="<?= $key ?>" <?= $key === $selectedType ? 'checked' : '' ?> style="display:none;" onchange="selectType('<?= $key ?>')">
      <div style="font-size:1.6rem; margin-bottom:4px;"><?= $t['icon'] ?></div>
      <div style="font-size:0.75rem; font-weight:700; font-family:'Plus Jakarta Sans',sans-serif; color:var(--text-2);"><?= $t['label'] ?></div>
    </label>
    <?php endforeach; ?>
  </div>
</div>

<form method="POST" id="visitorForm">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
  <input type="hidden" name="visitor_type" id="visitor_type_hidden" value="<?= htmlspecialchars($selectedType) ?>">

  <!-- VISITOR DETAILS -->
  <div class="card">
    <div class="form-section"><div class="form-section-title">Visitor Details</div></div>

    <div class="form-group">
      <label class="form-label">Full Name <span class="required">*</span></label>
      <input type="text" name="full_name" class="form-control" placeholder="Visitor's full name"
             value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
    </div>

    <div class="form-group">
      <label class="form-label">Mobile Number</label>
      <input type="tel" name="mobile" class="form-control" placeholder="0123456789"
             value="<?= htmlspecialchars($_POST['mobile'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label class="form-label">IC / Passport No.</label>
      <input type="text" name="id_no" class="form-control" placeholder="Optional but recommended"
             value="<?= htmlspecialchars($_POST['id_no'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label class="form-label">Vehicle Plate No.</label>
      <input type="text" name="vehicle_no" class="form-control" placeholder="WKL1234 (leave blank if no car)"
             value="<?= htmlspecialchars($_POST['vehicle_no'] ?? '') ?>" style="text-transform:uppercase;">
    </div>

    <div class="form-group">
      <label class="form-label">Number of Visitors</label>
      <input type="number" name="num_visitors" class="form-control" min="1" max="20"
             value="<?= (int)($_POST['num_visitors'] ?? 1) ?>">
    </div>
  </div>

  <!-- CONTRACTOR EXTRA FIELDS -->
  <div class="card" id="contractor-fields" style="display:<?= $selectedType === 'contractor' ? 'block' : 'none' ?>;">
    <div class="form-section"><div class="form-section-title">🔧 Contractor Info</div></div>

    <div class="form-group">
      <label class="form-label">Company Name <span class="required">*</span></label>
      <input type="text" name="company_name" class="form-control" placeholder="Plumbing company / contractor name"
             value="<?= htmlspecialchars($_POST['company_name'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label class="form-label">Work Permit / Reference</label>
      <input type="text" name="work_permit_ref" class="form-control" placeholder="Optional: permit number"
             value="<?= htmlspecialchars($_POST['work_permit_ref'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label class="form-label">Tools / Items Carried</label>
      <textarea name="tools_carried" class="form-control" placeholder="e.g. Drill, toolbox, PVC pipes..." rows="2"><?= htmlspecialchars($_POST['tools_carried'] ?? '') ?></textarea>
    </div>
  </div>

  <!-- VISIT SCHEDULE -->
  <div class="card">
    <div class="form-section"><div class="form-section-title">Visit Schedule</div></div>

    <div class="form-group">
      <label class="form-label">Visit Date <span class="required">*</span></label>
      <input type="date" name="visit_date" class="form-control"
             value="<?= htmlspecialchars($_POST['visit_date'] ?? date('Y-m-d')) ?>"
             min="<?= $minDate ?>" max="<?= $maxDate ?>" required>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
      <div class="form-group">
        <label class="form-label">Expected Arrival</label>
        <input type="time" name="expected_arrival" class="form-control"
               value="<?= htmlspecialchars($_POST['expected_arrival'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Expected Exit</label>
        <input type="time" name="expected_exit" class="form-control"
               value="<?= htmlspecialchars($_POST['expected_exit'] ?? '') ?>">
      </div>
    </div>

    <div class="form-group mb-0">
      <label class="form-label">Purpose of Visit</label>
      <select name="purpose" class="form-control">
        <option value="">— Select or leave blank —</option>
        <option value="Family visit">Family visit</option>
        <option value="Friend visit">Friend visit</option>
        <option value="Plumbing repair">Plumbing repair</option>
        <option value="Electrical work">Electrical work</option>
        <option value="Renovation">Renovation</option>
        <option value="Delivery">Delivery</option>
        <option value="Cleaning service">Cleaning service</option>
        <option value="Moving in/out">Moving in/out</option>
        <option value="Other">Other</option>
      </select>
    </div>
  </div>

  <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-bottom:24px;">
    🎫 Generate Visitor Pass
  </button>
</form>

<script>
const typeColors = {
  normal:     'var(--purple-500)',
  contractor: '#b45309',
  delivery:   '#1d4ed8',
};

function selectType(type) {
  // Update hidden input
  document.getElementById('visitor_type_hidden').value = type;

  // Update visual
  ['normal','contractor','delivery'].forEach(t => {
    const el = document.getElementById('type-' + t);
    el.style.borderColor = t === type ? typeColors[t] : 'var(--border)';
    el.style.background  = t === type ? 'var(--purple-50)' : '#fff';
  });

  // Show/hide contractor fields
  document.getElementById('contractor-fields').style.display = type === 'contractor' ? 'block' : 'none';

  // Update radio
  document.querySelector('input[name="visitor_type"][value="' + type + '"]').checked = true;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
