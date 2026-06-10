<?php
// ============================================================
// BuildingOps — Manager: Data Import (CSV → preview → commit)
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/import.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$userId     = currentUserId();

$types = importTypes();
$type  = $_GET['type'] ?? ($_POST['type'] ?? 'units');
if (!isset($types[$type])) $type = 'units';

// Template download
if (!empty($_GET['template'])) { importTemplate($type); }

$pageName  = 'Import Data';
$pageTitle = 'Import Data';
$activeNav = 'import';
$errors    = [];
$preview   = null;     // evaluated rows for confirmation
$summary   = null;     // commit result

$importDir = rtrim(UPLOAD_DIR, '/') . '/imports/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel') {
        if (!empty($_SESSION['csv_import']['token'])) {
            @unlink($importDir . basename($_SESSION['csv_import']['token']) . '.csv');
        }
        unset($_SESSION['csv_import']);
        header('Location: import.php?type=' . urlencode($type)); exit;
    }

    if ($action === 'upload') {
        if (empty($_FILES['file']['name']) || $_FILES['file']['error'] !== 0) {
            $errors[] = 'Please choose a CSV file to upload.';
        } else {
            $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['csv','txt'], true)) {
                $errors[] = 'Only .csv files are accepted.';
            } elseif ($_FILES['file']['size'] > UPLOAD_MAX_MB * 1024 * 1024) {
                $errors[] = 'File exceeds ' . UPLOAD_MAX_MB . 'MB.';
            } else {
                if (!is_dir($importDir)) @mkdir($importDir, 0775, true);
                $token = bin2hex(random_bytes(16));
                $dest  = $importDir . $token . '.csv';
                if (move_uploaded_file($_FILES['file']['tmp_name'], $dest)) {
                    $_SESSION['csv_import'] = ['token' => $token, 'type' => $type];
                    $parsed  = importParse($dest);
                    $missing = importMissingHeaders($type, $parsed['header']);
                    if ($missing) {
                        $errors[] = 'Missing required column(s): ' . implode(', ', $missing);
                    } elseif (empty($parsed['rows'])) {
                        $errors[] = 'No data rows found in the file.';
                    } else {
                        $preview = importEvaluate($db, $propertyId, $type, $parsed);
                    }
                } else {
                    $errors[] = 'Upload failed. Please try again.';
                }
            }
        }
    }

    if ($action === 'commit') {
        $imp = $_SESSION['csv_import'] ?? null;
        if (!$imp || empty($imp['token'])) {
            $errors[] = 'Your import session expired. Please upload the file again.';
        } else {
            $type = $imp['type'];
            $path = $importDir . basename($imp['token']) . '.csv';
            if (!is_file($path)) {
                $errors[] = 'The uploaded file is no longer available. Please re-upload.';
            } else {
                $parsed  = importParse($path);
                $summary = importCommit($db, $propertyId, $type, $parsed, $userId);
                @unlink($path);
                unset($_SESSION['csv_import']);
                setFlash('success', $summary['created'] . ' record(s) imported.');
            }
        }
    }
}

$cfg = $types[$type];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>⬆️ Import Data</h2><p>Bulk-migrate records from CSV</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div><?php endif; ?>

<!-- TYPE TABS -->
<div class="tab-bar">
  <?php foreach ($types as $k => $c): ?>
  <a href="?type=<?= $k ?>" class="tab-btn <?= $type === $k ? 'active' : '' ?>"><?= htmlspecialchars($c['label']) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($summary): ?>
<!-- COMMIT SUMMARY -->
<div class="card" style="border-left:3px solid var(--success);">
  <div class="card-title" style="margin-bottom:8px;">Import complete — <?= htmlspecialchars($cfg['label']) ?></div>
  <div class="pass-info">
    <div class="pass-info-row"><span class="pir-label">✅ Created</span><span class="pir-value"><?= $summary['created'] ?></span></div>
    <div class="pass-info-row"><span class="pir-label">↩️ Skipped</span><span class="pir-value"><?= $summary['skipped'] ?></span></div>
    <div class="pass-info-row"><span class="pir-label">⚠️ Failed</span><span class="pir-value"><?= $summary['failed'] ?></span></div>
  </div>
  <?php if ($summary['errors']): ?>
  <div class="alert alert-warning" style="margin-top:10px;font-size:0.8rem;"><?= implode('<br>', array_map('htmlspecialchars', $summary['errors'])) ?></div>
  <?php endif; ?>
</div>

<?php if (!empty($summary['credentials'])): ?>
<div class="card">
  <div class="card-header"><span class="card-title">🔑 Temporary Passwords</span></div>
  <div class="alert alert-warning" style="margin-bottom:10px;">Share these with each resident and ask them to change it after first login. They are shown only once.</div>
  <div style="overflow-x:auto;">
  <table style="width:100%;border-collapse:collapse;font-size:0.82rem;">
    <thead><tr style="background:var(--purple-50);color:var(--purple-700);">
      <th style="padding:8px;text-align:left;">Name</th><th style="padding:8px;text-align:left;">Email</th><th style="padding:8px;text-align:left;">Temp Password</th>
    </tr></thead>
    <tbody>
      <?php foreach ($summary['credentials'] as $c): ?>
      <tr style="border-bottom:1px solid var(--border);">
        <td style="padding:7px 8px;"><?= htmlspecialchars($c['name']) ?></td>
        <td style="padding:7px 8px;"><?= htmlspecialchars($c['email']) ?></td>
        <td style="padding:7px 8px;font-family:monospace;font-weight:700;"><?= htmlspecialchars($c['password']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>

<a href="?type=<?= $type ?>" class="btn btn-primary btn-block">Import another file</a>

<?php elseif ($preview): ?>
<!-- PREVIEW -->
<div class="card">
  <div class="card-header"><span class="card-title">Preview — <?= htmlspecialchars($cfg['label']) ?></span></div>
  <div style="display:flex;gap:8px;margin-bottom:10px;font-size:0.8rem;">
    <span class="badge badge-green"><?= $preview['counts']['ok'] ?> ready</span>
    <span class="badge badge-amber"><?= $preview['counts']['skip'] ?> skip</span>
    <span class="badge badge-red"><?= $preview['counts']['error'] ?> error</span>
  </div>
  <div style="overflow-x:auto;">
  <table style="width:100%;border-collapse:collapse;font-size:0.8rem;">
    <thead><tr style="background:var(--purple-50);color:var(--purple-700);">
      <th style="padding:7px;text-align:left;">#</th>
      <?php foreach ($cfg['preview'] as $col): ?><th style="padding:7px;text-align:left;"><?= htmlspecialchars($col) ?></th><?php endforeach; ?>
      <th style="padding:7px;text-align:left;">Status</th>
    </tr></thead>
    <tbody>
      <?php foreach ($preview['rows'] as $i => $r):
        $col = $r['status']==='ok' ? 'var(--success)' : ($r['status']==='skip' ? '#d97706' : 'var(--danger)');
      ?>
      <tr style="border-bottom:1px solid var(--border);">
        <td style="padding:6px 7px;color:var(--text-3);"><?= $i + 1 ?></td>
        <?php foreach ($cfg['preview'] as $col2): ?><td style="padding:6px 7px;"><?= htmlspecialchars((string)($r['fields'][$col2] ?? '')) ?></td><?php endforeach; ?>
        <td style="padding:6px 7px;color:<?= $col ?>;font-weight:600;"><?= strtoupper($r['status']) ?><?= $r['message'] ? ' · '.htmlspecialchars($r['message']) : '' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<div style="display:flex;gap:10px;">
  <form method="POST" style="flex:1;">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="commit">
    <button type="submit" class="btn btn-primary btn-block" <?= $preview['counts']['ok']===0?'disabled style=opacity:0.6':'' ?>>✅ Import <?= $preview['counts']['ok'] ?> row(s)</button>
  </form>
  <form method="POST" style="flex:0 0 auto;">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="cancel">
    <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">
    <button type="submit" class="btn btn-outline">Cancel</button>
  </form>
</div>

<?php else: ?>
<!-- UPLOAD -->
<div class="card">
  <div class="alert alert-info" style="margin-bottom:14px;">ℹ️ Upload a CSV with these columns: <code><?= htmlspecialchars(implode(', ', $cfg['columns'])) ?></code>. Required: <strong><?= htmlspecialchars(implode(', ', $cfg['required'])) ?></strong>. You'll preview and confirm before anything is saved.</div>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="upload">
    <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">
    <div class="form-group">
      <label class="form-label">CSV File</label>
      <input type="file" name="file" class="form-control" accept=".csv,text/csv" required>
      <div class="form-hint">Max <?= UPLOAD_MAX_MB ?>MB</div>
    </div>
    <button type="submit" class="btn btn-primary btn-block btn-lg">⬆️ Upload &amp; Preview</button>
  </form>
  <a href="?type=<?= $type ?>&template=1" class="btn btn-outline btn-block btn-sm" style="margin-top:10px;">⬇️ Download <?= htmlspecialchars($cfg['label']) ?> template</a>
</div>

<?php if ($type === 'residents'): ?>
<div class="card" style="background:var(--surface2);"><div class="text-sm text-muted">Imported residents receive a random temporary password, shown once after import. Link them to an existing unit by <code>unit_no</code>.</div></div>
<?php elseif ($type === 'invoices'): ?>
<div class="card" style="background:var(--surface2);"><div class="text-sm text-muted">Opening balances post to Accounts Receivable against Accumulated Funds, so historic arrears don't inflate current income.</div></div>
<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
