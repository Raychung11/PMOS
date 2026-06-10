<?php
// ============================================================
// BuildingOps — Manager: Document Library
// Upload PDFs / files for the building; control who can see them.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$userId     = currentUserId();
$pageName   = 'Documents';
$pageTitle  = 'Document Library';
$activeNav  = 'documents';
$errors     = [];

const DOC_MAX_MB = 10;
const DOC_ALLOWED = ['pdf','csv','xls','xlsx','doc','docx','png','jpg','jpeg','txt'];
$docDir = rtrim(UPLOAD_DIR, '/') . '/documents/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!empty($_POST['delete_id'])) {
        $stmt = $db->prepare("SELECT file_path FROM documents WHERE id = ? AND property_id = ?");
        $stmt->execute([(int)$_POST['delete_id'], $propertyId]);
        if ($row = $stmt->fetch()) {
            @unlink($docDir . basename($row['file_path']));
            $db->prepare("DELETE FROM documents WHERE id = ? AND property_id = ?")->execute([(int)$_POST['delete_id'], $propertyId]);
            setFlash('success', 'Document deleted.');
        }
        header('Location: documents.php'); exit;
    }

    $title      = trim($_POST['title'] ?? '');
    $category   = $_POST['category'] ?? 'other';
    $visibility = ($_POST['visibility'] ?? 'all') === 'managers' ? 'managers' : 'all';
    $validCats  = ['bylaws','financial','minutes','notice','form','other'];
    if (!in_array($category, $validCats, true)) $category = 'other';

    if ($title === '') $errors[] = 'A title is required.';
    if (empty($_FILES['file']['name']) || $_FILES['file']['error'] !== 0) {
        $errors[] = 'Please choose a file to upload.';
    } else {
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, DOC_ALLOWED, true)) $errors[] = 'File type not allowed (' . implode(', ', DOC_ALLOWED) . ').';
        elseif ($_FILES['file']['size'] > DOC_MAX_MB * 1024 * 1024) $errors[] = 'File exceeds ' . DOC_MAX_MB . 'MB.';
    }

    if (empty($errors)) {
        if (!is_dir($docDir)) @mkdir($docDir, 0775, true);
        $ext      = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        $stored   = 'doc_' . $propertyId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (move_uploaded_file($_FILES['file']['tmp_name'], $docDir . $stored)) {
            $db->prepare("INSERT INTO documents (property_id, title, category, file_path, file_name, file_type, file_size, visibility, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$propertyId, $title, $category, $stored, $_FILES['file']['name'], $ext, (int)$_FILES['file']['size'], $visibility, $userId]);
            setFlash('success', 'Document uploaded.');
            header('Location: documents.php'); exit;
        }
        $errors[] = 'Upload failed. Please try again.';
    }
}

$stmt = $db->prepare("SELECT d.*, us.full_name AS uploader FROM documents d LEFT JOIN users us ON d.uploaded_by = us.id WHERE d.property_id = ? ORDER BY d.created_at DESC");
$stmt->execute([$propertyId]);
$docs = $stmt->fetchAll();

$catIcon = ['bylaws'=>'📜','financial'=>'💰','minutes'=>'🗒️','notice'=>'📢','form'=>'📝','other'=>'📎'];
$fileIcon = fn($t) => $t==='pdf'?'📄':(in_array($t,['xls','xlsx','csv'])?'📊':(in_array($t,['png','jpg','jpeg'])?'🖼️':'📎'));

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📁 Document Library</h2><p><?= count($docs) ?> file(s)</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><span class="card-title">Upload Document</span></div>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group"><label class="form-label">Title <span class="required">*</span></label><input type="text" name="title" class="form-control" placeholder="e.g. 2025 Audited Accounts" required></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">Category</label>
        <select name="category" class="form-control">
          <option value="bylaws">Bylaws / Rules</option>
          <option value="financial">Financial</option>
          <option value="minutes">Meeting Minutes</option>
          <option value="notice">Notice</option>
          <option value="form">Form</option>
          <option value="other" selected>Other</option>
        </select>
      </div>
      <div class="form-group"><label class="form-label">Visible To</label>
        <select name="visibility" class="form-control">
          <option value="all">All residents</option>
          <option value="managers">Managers only</option>
        </select>
      </div>
    </div>
    <div class="form-group mb-0"><label class="form-label">File <span class="required">*</span></label>
      <input type="file" name="file" class="form-control" required>
      <div class="form-hint">PDF, Office docs, images or CSV · max <?= DOC_MAX_MB ?>MB</div>
    </div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:14px;">⬆️ Upload</button>
  </form>
</div>

<?php if (empty($docs)): ?>
<div class="empty-state"><div class="empty-icon">📁</div><h3>No documents yet</h3></div>
<?php else: foreach ($docs as $d): ?>
<div class="list-item">
  <div class="li-icon" style="background:var(--purple-50);"><?= ($fileIcon)($d['file_type']) ?></div>
  <div class="li-body">
    <div class="li-title"><?= htmlspecialchars($d['title']) ?></div>
    <div class="li-sub"><?= $catIcon[$d['category']]??'📎' ?> <?= ucfirst($d['category']) ?> · <?= number_format($d['file_size']/1024) ?> KB · <?= $d['visibility']==='all'?'All residents':'Managers only' ?></div>
  </div>
  <div class="li-right" style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;">
    <a href="<?= APP_URL ?>/uploads/documents/<?= htmlspecialchars($d['file_path']) ?>" target="_blank" class="btn btn-sm btn-secondary" style="padding:4px 10px;">Open</a>
    <form method="POST" onsubmit="return confirm('Delete this document?')">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="delete_id" value="<?= $d['id'] ?>">
      <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:var(--danger);padding:4px 10px;">🗑️</button>
    </form>
  </div>
</div>
<?php endforeach; endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
