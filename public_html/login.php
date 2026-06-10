<?php
// ============================================================
// BuildingOps — Login Page
// ============================================================
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';

// Already logged in?
if (isLoggedIn()) {
    header('Location: ' . getDashboardUrl());
    exit;
}

$error   = '';
$expired = !empty($_GET['expired']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter your email and password.';
    } else {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            // Login success
            session_regenerate_id(true);
            $_SESSION['user_id']     = $user['id'];
            $_SESSION['property_id'] = $user['property_id'];
            $_SESSION['unit_id']     = $user['unit_id'];
            $_SESSION['role']        = $user['role'];
            $_SESSION['full_name']   = $user['full_name'];
            $_SESSION['email']       = $user['email'];
            $_SESSION['last_activity'] = time();

            // Update last login
            $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);

            header('Location: ' . getDashboardUrl());
            exit;
        } else {
            $error = 'Incorrect email or password. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#7c3aed">
  <title>Login — BuildingOps</title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css">
</head>
<body style="padding-bottom:0;">

<div class="login-wrap">

  <div class="login-card">
    <div class="login-logo">
      <div class="logo-icon">🏢</div>
      <h1>BuildingOps</h1>
      <p>Building Operations Platform</p>
    </div>

    <?php if ($expired): ?>
      <div class="alert alert-warning">⏱️ Your session has expired. Please log in again.</div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger">❌ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

      <div class="form-group">
        <label class="form-label" for="email">Email Address</label>
        <input type="email" id="email" name="email" class="form-control"
               placeholder="your@email.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
               autocomplete="email" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Password</label>
        <div style="position:relative;">
          <input type="password" id="password" name="password" class="form-control"
                 placeholder="Enter password"
                 autocomplete="current-password" required
                 style="padding-right:44px;">
          <button type="button" onclick="togglePwd()" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:1.1rem;" title="Show/hide password">👁️</button>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:8px;">
        🔐 Log In
      </button>
    </form>

    <div class="divider-text" style="margin-top:20px;"><span>Don't have an account?</span></div>
    <a href="<?= APP_URL ?>/register.php" class="btn btn-outline btn-block">Register as Resident</a>

    <!-- Demo accounts info -->
    <div style="margin-top:20px; background:var(--surface2); border-radius:var(--radius-sm); padding:12px; font-size:0.78rem; color:var(--text-3);">
      <div style="font-weight:700; color:var(--text-2); margin-bottom:8px;">Demo Accounts (password: <code>password</code>)</div>
      <div style="cursor:pointer; padding:3px 0;" onclick="fillDemo('manager@demo.my')">🏢 Manager: manager@demo.my</div>
      <div style="cursor:pointer; padding:3px 0;" onclick="fillDemo('guard@demo.my')">🛡️ Guard: guard@demo.my</div>
      <div style="cursor:pointer; padding:3px 0;" onclick="fillDemo('resident@demo.my')">🏠 Resident: resident@demo.my</div>
    </div>
  </div>

  <p style="color:rgba(255,255,255,0.5); font-size:0.75rem; margin-top:24px;">
    <?= APP_NAME ?> v<?= APP_VERSION ?> · Powered by SLV Group
  </p>
</div>

<script>
function togglePwd() {
  const f = document.getElementById('password');
  f.type = f.type === 'password' ? 'text' : 'password';
}
function fillDemo(email) {
  document.getElementById('email').value = email;
  document.getElementById('password').value = 'password';
}
</script>
</body>
</html>
