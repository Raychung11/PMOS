<?php
// ============================================================
// BuildingOps — Resident: Documents
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Documents';
$pageTitle  = 'Documents';
$activeNav  = 'documents';

$stmt = $db->prepare("SELECT * FROM documents WHERE property_id = ? AND visibility = 'all' ORDER BY created_at DESC");
$stmt->execute([$propertyId]);
$docs = $stmt->fetchAll();

$catIcon  = ['bylaws'=>'📜','financial'=>'💰','minutes'=>'🗒️','notice'=>'📢','form'=>'📝','other'=>'📎'];
$fileIcon = fn($t) => $t==='pdf'?'📄':(in_array($t,['xls','xlsx','csv'])?'📊':(in_array($t,['png','jpg','jpeg'])?'🖼️':'📎'));

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📁 Documents</h2><p>Building files &amp; forms</p></div>

<?php if (empty($docs)): ?>
<div class="empty-state"><div class="empty-icon">📁</div><h3>No documents yet</h3><p>Building files shared by management will appear here.</p></div>
<?php else: foreach ($docs as $d): ?>
<a href="<?= APP_URL ?>/uploads/documents/<?= htmlspecialchars($d['file_path']) ?>" target="_blank" class="list-item">
  <div class="li-icon" style="background:var(--purple-50);"><?= ($fileIcon)($d['file_type']) ?></div>
  <div class="li-body">
    <div class="li-title"><?= htmlspecialchars($d['title']) ?></div>
    <div class="li-sub"><?= $catIcon[$d['category']]??'📎' ?> <?= ucfirst($d['category']) ?> · <?= number_format($d['file_size']/1024) ?> KB · <?= date('d M Y',strtotime($d['created_at'])) ?></div>
  </div>
  <div class="li-right"><span class="text-sm text-primary">Open →</span></div>
</a>
<?php endforeach; endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
