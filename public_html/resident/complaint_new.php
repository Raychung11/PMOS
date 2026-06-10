<?php
// ============================================================
// BuildingOps — Resident: Submit Complaint
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident']);

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$unitId     = currentUnitId();
$pageName   = 'Report Issue';
$pageTitle  = 'Submit Complaint';
$activeNav  = 'complaint';
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $category    = trim($_POST['category'] ?? '');
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $priority    = trim($_POST['priority'] ?? 'medium');

    if (empty($category))    $errors[] = 'Category is required.';
    if (empty($title))       $errors[] = 'Title is required.';
    if (empty($description)) $errors[] = 'Description is required.';

    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO complaints (property_id, resident_user_id, unit_id, category, title, description, priority, status) VALUES (?,?,?,?,?,?,?,'open')");
        $stmt->execute([$propertyId, $userId, $unitId, $category, $title, $description, $priority]);
        $cid = $db->lastInsertId();

        // Handle photo upload
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === 0) {
            $ext     = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','webp'];
            if (in_array($ext, $allowed) && $_FILES['photo']['size'] <= 5 * 1024 * 1024) {
                $filename = 'complaint_' . $cid . '_' . time() . '.' . $ext;
                $dest     = __DIR__ . '/../uploads/complaint_photos/' . $filename;
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $dest)) {
                    $db->prepare("INSERT INTO complaint_attachments (complaint_id, file_path) VALUES (?,?)")->execute([$cid, 'complaint_photos/' . $filename]);
                }
            }
        }

        setFlash('success', 'Your complaint has been submitted. We\'ll update you soon.');
        header('Location: ' . APP_URL . '/resident/my_complaints.php');
        exit;
    }
}

require_once __DIR__ . '/../includes/header.php';
$categories = ['Lift','Plumbing','Electrical','Cleanliness','Noise','Security','Parking','Facilities','Internet','Pest','Other'];
?>

<div class="page-header">
  <h2>🔔 Report an Issue</h2>
  <p>We'll handle your complaint promptly</p>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

  <div class="card">
    <div class="form-section"><div class="form-section-title">Issue Details</div></div>

    <div class="form-group">
      <label class="form-label">Category <span class="required">*</span></label>
      <select name="category" class="form-control" required>
        <option value="">— Select Category —</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= $c ?>" <?= ($_POST['category'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label class="form-label">Priority</label>
      <div style="display:grid; grid-template-columns:repeat(4,1fr); gap:6px;">
        <?php foreach (['low'=>'🟢 Low','medium'=>'🟡 Medium','high'=>'🟠 High','urgent'=>'🔴 Urgent'] as $val => $lbl): ?>
        <label style="cursor:pointer; text-align:center; padding:8px 4px; border-radius:8px; border:1.5px solid var(--border); font-size:0.72rem; font-weight:600; font-family:'Plus Jakarta Sans',sans-serif; transition:all 0.15s;" id="prio-<?= $val ?>">
          <input type="radio" name="priority" value="<?= $val ?>" style="display:none;" <?= ($_POST['priority'] ?? 'medium') === $val ? 'checked' : '' ?> onchange="selectPrio('<?= $val ?>')">
          <?= $lbl ?>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Title / Subject <span class="required">*</span></label>
      <input type="text" name="title" class="form-control" placeholder="e.g. Lift not working at Block A"
             value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" required>
    </div>

    <div class="form-group">
      <label class="form-label">Description <span class="required">*</span></label>
      <textarea name="description" class="form-control" rows="4" placeholder="Describe the issue in detail. Include location, time, and any other relevant info." required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
    </div>

    <div class="form-group mb-0">
      <label class="form-label">Photo (optional)</label>
      <input type="file" name="photo" class="form-control" accept="image/*" capture="environment">
      <div class="form-hint">Max 5MB · JPG, PNG, or WEBP</div>
    </div>
  </div>

  <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-bottom:24px;">
    📤 Submit Report
  </button>
</form>

<script>
const prioColors = { low:'#10b981', medium:'#f59e0b', high:'#f97316', urgent:'#ef4444' };
function selectPrio(val) {
  ['low','medium','high','urgent'].forEach(p => {
    const el = document.getElementById('prio-' + p);
    el.style.borderColor = p === val ? prioColors[p] : 'var(--border)';
    el.style.background  = p === val ? prioColors[p] + '18' : '#fff';
    el.style.color       = p === val ? prioColors[p] : '';
  });
  document.querySelector('input[name="priority"][value="' + val + '"]').checked = true;
}
// Init
selectPrio('<?= htmlspecialchars($_POST['priority'] ?? 'medium') ?>');
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
