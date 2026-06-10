<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db=getDB(); $propertyId=currentPropertyId();
$pageName='Guards'; $pageTitle='Guard Accounts'; $activeNav='guards';
$errors=[];

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    if (!empty($_POST['toggle_id'])) {
        $stmt=$db->prepare("SELECT status FROM users WHERE id=? AND property_id=? AND role='guard'");
        $stmt->execute([(int)$_POST['toggle_id'],$propertyId]);
        $u=$stmt->fetch();
        if ($u) { $newStatus=$u['status']==='active'?'inactive':'active'; $db->prepare("UPDATE users SET status=? WHERE id=?")->execute([$newStatus,(int)$_POST['toggle_id']]); setFlash('success','Guard status updated.'); }
        header('Location: guards.php'); exit;
    }
    $name     = trim($_POST['full_name']??'');
    $email    = trim($_POST['email']??'');
    $phone    = trim($_POST['phone']??'');
    $password = $_POST['password']??'';
    if (empty($name))          $errors[]='Name required.';
    if (empty($email))         $errors[]='Email required.';
    if (strlen($password)<6)   $errors[]='Password min 6 characters.';
    // check unique
    if (empty($errors)) {
        $stmt=$db->prepare("SELECT id FROM users WHERE email=?"); $stmt->execute([$email]);
        if ($stmt->fetch()) $errors[]='Email already registered.';
    }
    if (empty($errors)) {
        $hash=password_hash($password,PASSWORD_DEFAULT);
        $db->prepare("INSERT INTO users (property_id,role,full_name,email,phone,password_hash,status) VALUES (?,'guard',?,?,?,?,'active')")->execute([$propertyId,$name,$email,$phone,$hash]);
        setFlash('success',"Guard account created for $name.");
        header('Location: guards.php'); exit;
    }
}

$stmt=$db->prepare("SELECT * FROM users WHERE property_id=? AND role='guard' ORDER BY created_at DESC");
$stmt->execute([$propertyId]); $guards=$stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>🛡️ Guard Accounts</h2><p><?= count($guards) ?> guard(s)</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>
<div class="card">
  <div class="card-header"><span class="card-title">Add Guard Account</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group"><label class="form-label">Full Name <span class="required">*</span></label><input type="text" name="full_name" class="form-control" placeholder="Guard's full name" required></div>
    <div class="form-group"><label class="form-label">Email <span class="required">*</span></label><input type="email" name="email" class="form-control" placeholder="guard@example.com" required></div>
    <div class="form-group"><label class="form-label">Phone</label><input type="tel" name="phone" class="form-control" placeholder="0123456789"></div>
    <div class="form-group mb-0"><label class="form-label">Password <span class="required">*</span></label><input type="password" name="password" class="form-control" placeholder="Min 6 characters" required></div>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:14px;">+ Add Guard</button>
  </form>
</div>
<?php foreach ($guards as $g): ?>
<div class="list-item">
  <div class="li-icon" style="background:var(--purple-50);">🛡️</div>
  <div class="li-body">
    <div class="li-title"><?= htmlspecialchars($g['full_name']) ?></div>
    <div class="li-sub"><?= htmlspecialchars($g['email']) ?> · <?= htmlspecialchars($g['phone']??'') ?></div>
    <div class="text-xs text-muted">Last login: <?= $g['last_login']?date('d M Y h:iA',strtotime($g['last_login'])):'Never' ?></div>
  </div>
  <div class="li-right" style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;">
    <span class="badge <?= $g['status']==='active'?'badge-green':'badge-gray' ?>"><?= ucfirst($g['status']) ?></span>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="toggle_id" value="<?= $g['id'] ?>">
      <button type="submit" class="btn btn-sm btn-secondary" style="padding:4px 10px;font-size:0.72rem;"><?= $g['status']==='active'?'Deactivate':'Activate' ?></button>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
