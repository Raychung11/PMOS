<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident','manager','superadmin']);
$db=getDB(); $userId=currentUserId(); $propertyId=currentPropertyId();
$pageName='My Profile'; $pageTitle='Profile'; $activeNav='profile';
$errors=[];

$stmt=$db->prepare("SELECT u.*,un.unit_no,un.block,p.name AS property_name FROM users u LEFT JOIN units un ON u.unit_id=un.id LEFT JOIN properties p ON u.property_id=p.id WHERE u.id=?");
$stmt->execute([$userId]); $user=$stmt->fetch();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    if (!empty($_POST['change_password'])) {
        $current=$_POST['current_password']??'';
        $new=$_POST['new_password']??'';
        $confirm=$_POST['confirm_password']??'';
        if (!password_verify($current,$user['password_hash'])) $errors[]='Current password incorrect.';
        elseif (strlen($new)<8) $errors[]='New password min 8 characters.';
        elseif ($new!==$confirm) $errors[]='Passwords do not match.';
        if (empty($errors)) {
            $db->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($new,PASSWORD_DEFAULT),$userId]);
            setFlash('success','Password changed.'); header('Location: profile.php'); exit;
        }
    } else {
        $phone=trim($_POST['phone']??'');
        $vehicle=strtoupper(trim($_POST['vehicle_no']??''));
        $wa=trim($_POST['whatsapp_no']??'');
        $db->prepare("UPDATE users SET phone=?,vehicle_no=?,whatsapp_no=? WHERE id=?")->execute([$phone,$vehicle,$wa,$userId]);
        setFlash('success','Profile updated.'); header('Location: profile.php'); exit;
    }
}
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>👤 My Profile</h2></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>',array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>
<div class="card" style="text-align:center;padding:24px;">
  <div style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--purple-400),var(--purple-700));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:1.8rem;margin:0 auto 12px;">
    <?= strtoupper(substr($user['full_name'],0,1)) ?>
  </div>
  <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1.1rem;"><?= htmlspecialchars($user['full_name']) ?></div>
  <div class="text-sm text-muted"><?= ucfirst($user['role']) ?> · <?= htmlspecialchars($user['property_name']??'') ?></div>
  <?php if ($user['unit_no']): ?><div class="text-sm text-primary fw-600" style="margin-top:4px;">Block <?= htmlspecialchars($user['block']??'') ?> · <?= htmlspecialchars($user['unit_no']) ?></div><?php endif; ?>
</div>
<div class="card">
  <div class="card-header"><span class="card-title">Edit Contact Info</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="form-group"><label class="form-label">Email</label><input type="email" class="form-control" value="<?= htmlspecialchars($user['email']??'') ?>" disabled style="opacity:0.6;"></div>
    <div class="form-group"><label class="form-label">Phone</label><input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone']??'') ?>"></div>
    <div class="form-group"><label class="form-label">WhatsApp</label><input type="tel" name="whatsapp_no" class="form-control" value="<?= htmlspecialchars($user['whatsapp_no']??'') ?>"></div>
    <div class="form-group mb-0"><label class="form-label">Vehicle Plate</label><input type="text" name="vehicle_no" class="form-control" value="<?= htmlspecialchars($user['vehicle_no']??'') ?>" style="text-transform:uppercase;"></div>
    <button type="submit" class="btn btn-primary" style="margin-top:14px;">💾 Save Changes</button>
  </form>
</div>
<div class="card">
  <div class="card-header"><span class="card-title">Change Password</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="change_password" value="1">
    <div class="form-group"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control" required></div>
    <div class="form-group"><label class="form-label">New Password</label><input type="password" name="new_password" class="form-control" placeholder="Min 8 characters" required></div>
    <div class="form-group mb-0"><label class="form-label">Confirm New Password</label><input type="password" name="confirm_password" class="form-control" required></div>
    <button type="submit" class="btn btn-secondary" style="margin-top:14px;">🔐 Change Password</button>
  </form>
</div>
<div style="margin-top:8px;">
  <a href="<?= APP_URL ?>/logout.php" class="btn btn-outline btn-block" style="color:var(--danger);border-color:var(--danger);">🚪 Logout</a>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
