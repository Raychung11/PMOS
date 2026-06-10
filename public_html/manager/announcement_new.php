<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db=$db??getDB(); $db=getDB();
$propertyId=currentPropertyId(); $userId=currentUserId();
$pageName='New Announcement'; $pageTitle='Post Announcement'; $activeNav='announcements';
$errors=[];

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $title    = trim($_POST['title']??'');
    $body     = trim($_POST['body']??'');
    $category = $_POST['category']??'general';
    $pinned   = !empty($_POST['is_pinned'])?1:0;
    $expiry   = !empty($_POST['expire_at'])?$_POST['expire_at']:null;
    if (empty($title)) $errors[]='Title is required.';
    if (empty($body))  $errors[]='Body is required.';
    if (empty($errors)) {
        $db->prepare("INSERT INTO announcements (property_id,posted_by,title,body,category,is_pinned,expire_at) VALUES (?,?,?,?,?,?,?)")->execute([$propertyId,$userId,$title,$body,$category,$pinned,$expiry]);
        setFlash('success','Announcement posted successfully.');
        header('Location: announcements.php'); exit;
    }
}
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📢 Post Announcement</h2><p>Notify all residents in your building</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>
<form method="POST">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
  <div class="card">
    <div class="form-group">
      <label class="form-label">Category</label>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:4px;">
        <?php foreach (['general'=>['📢','General'],'maintenance'=>['🔧','Maintenance'],'emergency'=>['🚨','Emergency'],'event'=>['🎉','Event'],'jmb'=>['📋','JMB']] as $k=>[$ico,$lbl]): ?>
        <label style="cursor:pointer;text-align:center;padding:10px 4px;border-radius:8px;border:1.5px solid var(--border);font-size:0.72rem;font-weight:700;font-family:'Plus Jakarta Sans',sans-serif;">
          <input type="radio" name="category" value="<?= $k ?>" style="display:none;" <?= $k==='general'?'checked':'' ?>>
          <div style="font-size:1.4rem;margin-bottom:2px;"><?= $ico ?></div><?= $lbl ?>
        </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Title <span class="required">*</span></label>
      <input type="text" name="title" class="form-control" placeholder="Announcement title" value="<?= htmlspecialchars($_POST['title']??'') ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Message <span class="required">*</span></label>
      <textarea name="body" class="form-control" rows="5" placeholder="Write your announcement here…" required><?= htmlspecialchars($_POST['body']??'') ?></textarea>
    </div>
    <div class="form-group">
      <label class="form-label">Expiry Date (optional)</label>
      <input type="date" name="expire_at" class="form-control" value="<?= htmlspecialchars($_POST['expire_at']??'') ?>" min="<?= date('Y-m-d',strtotime('+1 day')) ?>">
      <div class="form-hint">Leave blank to keep announcement visible indefinitely</div>
    </div>
    <div class="form-group mb-0">
      <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:0.9rem;font-weight:600;">
        <input type="checkbox" name="is_pinned" value="1" style="width:18px;height:18px;accent-color:var(--primary);">
        📌 Pin this announcement to the top
      </label>
    </div>
  </div>
  <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-bottom:24px;">📢 Post Announcement</button>
</form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
