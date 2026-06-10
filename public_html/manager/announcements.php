<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db=$db??getDB(); $db=getDB();
$propertyId=currentPropertyId();
$pageName='Announcements'; $pageTitle='Announcements'; $activeNav='announcements';

if ($_SERVER['REQUEST_METHOD']==='POST' && !empty($_POST['delete_id'])) {
    verifyCsrf();
    $db->prepare("DELETE FROM announcements WHERE id=? AND property_id=?")->execute([(int)$_POST['delete_id'],$propertyId]);
    setFlash('success','Announcement deleted.'); header('Location: announcements.php'); exit;
}

$stmt=$db->prepare("SELECT a.*,u.full_name AS posted_by_name FROM announcements a LEFT JOIN users u ON a.posted_by=u.id WHERE a.property_id=? ORDER BY a.is_pinned DESC,a.created_at DESC");
$stmt->execute([$propertyId]); $announcements=$stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
$catColors=['emergency'=>'badge-red','maintenance'=>'badge-amber','event'=>'badge-green','jmb'=>'badge-blue','general'=>'badge-purple'];
?>
<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
  <div><h2>📢 Announcements</h2><p>Building notices and broadcasts</p></div>
  <a href="<?= APP_URL ?>/manager/announcement_new.php" class="btn btn-primary btn-sm">+ New</a>
</div>
<?php if (empty($announcements)): ?>
<div class="empty-state"><div class="empty-icon">📢</div><h3>No announcements yet</h3><a href="<?= APP_URL ?>/manager/announcement_new.php" class="btn btn-primary">Post Announcement</a></div>
<?php else: foreach ($announcements as $a): $cc=$catColors[$a['category']]??'badge-gray'; ?>
<div class="card" style="<?= $a['is_pinned']?'border-color:var(--primary);border-width:2px;':'' ?>">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
    <div style="flex:1;">
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
        <?php if ($a['is_pinned']): ?><span class="badge badge-purple">📌 Pinned</span><?php endif; ?>
        <span class="badge <?= $cc ?>"><?= ucfirst($a['category']) ?></span>
      </div>
      <div style="font-weight:700;font-size:0.95rem;margin-bottom:4px;"><?= htmlspecialchars($a['title']) ?></div>
      <div class="text-sm text-muted"><?= htmlspecialchars(substr($a['body'],0,100)) ?>...</div>
      <div class="text-xs text-muted" style="margin-top:6px;"><?= date('d M Y h:i A',strtotime($a['created_at'])) ?></div>
    </div>
    <form method="POST" onsubmit="return confirm('Delete this announcement?')" style="flex-shrink:0;">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="delete_id" value="<?= $a['id'] ?>">
      <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:var(--danger);">🗑️</button>
    </form>
  </div>
</div>
<?php endforeach; endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
