<?php
// ============================================================
// BuildingOps — Resident Self-Registration
// ============================================================
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';

if (isLoggedIn()) { header('Location: ' . getDashboardUrl()); exit; }

$db     = getDB();
$errors = [];
$data   = [];

// Load available properties and units
$properties = $db->query("SELECT id, name, property_code FROM properties WHERE status = 'active' ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $data = [
        'full_name'   => trim($_POST['full_name'] ?? ''),
        'email'       => trim($_POST['email'] ?? ''),
        'phone'       => trim($_POST['phone'] ?? ''),
        'password'    => $_POST['password'] ?? '',
        'password2'   => $_POST['password2'] ?? '',
        'property_id' => cleanInt($_POST['property_id'] ?? '0'),
        'unit_id'     => cleanInt($_POST['unit_id'] ?? '0'),
        'ic_no'       => trim($_POST['ic_no'] ?? ''),
        'vehicle_no'  => strtoupper(trim($_POST['vehicle_no'] ?? '')),
    ];

    if (empty($data['full_name']))   $errors[] = 'Full name is required.';
    if (empty($data['email']))       $errors[] = 'Email is required.';
    if (empty($data['phone']))       $errors[] = 'Phone number is required.';
    if (strlen($data['password']) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($data['password'] !== $data['password2']) $errors[] = 'Passwords do not match.';
    if ($data['property_id'] < 1)   $errors[] = 'Please select your building.';
    if ($data['unit_id'] < 1)       $errors[] = 'Please select your unit.';

    // Check email unique
    if (empty($errors)) {
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$data['email']]);
        if ($stmt->fetch()) $errors[] = 'This email is already registered. Please log in.';
    }

    if (empty($errors)) {
        $hash = password_hash($data['password'], PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO users (property_id, unit_id, role, full_name, email, phone, password_hash, ic_no, vehicle_no, whatsapp_no, status) VALUES (?,?,?,?,?,?,?,?,?,?,'pending')");
        $stmt->execute([
            $data['property_id'], $data['unit_id'], 'resident',
            $data['full_name'], $data['email'], $data['phone'],
            $hash, $data['ic_no'], $data['vehicle_no'], $data['phone'],
        ]);
        // Account pending manager approval
        header('Location: ' . APP_URL . '/login.php?registered=1');
        exit;
    }
}

// Load units for selected property
$units = [];
if (!empty($data['property_id'])) {
    $stmt = $db->prepare("SELECT id, unit_no, block, floor FROM units WHERE property_id = ? AND status = 'occupied' ORDER BY block, floor, unit_no");
    $stmt->execute([$data['property_id']]);
    $units = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register — BuildingOps</title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css">
</head>
<body style="padding-bottom:0;">
<div class="login-wrap" style="justify-content:flex-start; padding-top:30px;">
  <div class="login-card" style="max-width:420px;">
    <div class="login-logo">
      <div class="logo-icon">🏠</div>
      <h1>Register</h1>
      <p>Create your resident account</p>
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
    <?php endif; ?>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

      <div class="form-section"><div class="form-section-title">Personal Info</div></div>

      <div class="form-group">
        <label class="form-label">Full Name <span class="required">*</span></label>
        <input type="text" name="full_name" class="form-control" placeholder="As per IC" value="<?= htmlspecialchars($data['full_name'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label">Email Address <span class="required">*</span></label>
        <input type="email" name="email" class="form-control" placeholder="your@email.com" value="<?= htmlspecialchars($data['email'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label">Phone / WhatsApp <span class="required">*</span></label>
        <input type="tel" name="phone" class="form-control" placeholder="0123456789" value="<?= htmlspecialchars($data['phone'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label">IC Number</label>
        <input type="text" name="ic_no" class="form-control" placeholder="990101-01-1234" value="<?= htmlspecialchars($data['ic_no'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label class="form-label">Vehicle Plate No.</label>
        <input type="text" name="vehicle_no" class="form-control" placeholder="WKL1234" value="<?= htmlspecialchars($data['vehicle_no'] ?? '') ?>" style="text-transform:uppercase;">
      </div>

      <div class="form-section" style="margin-top:8px;"><div class="form-section-title">Unit & Building</div></div>

      <div class="form-group">
        <label class="form-label">Your Building <span class="required">*</span></label>
        <select name="property_id" class="form-control" onchange="this.form.submit()" required>
          <option value="">— Select Building —</option>
          <?php foreach ($properties as $p): ?>
            <option value="<?= $p['id'] ?>" <?= ($data['property_id'] ?? '') == $p['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($p['name']) ?> (<?= $p['property_code'] ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php if (!empty($units)): ?>
      <div class="form-group">
        <label class="form-label">Your Unit <span class="required">*</span></label>
        <select name="unit_id" class="form-control" required>
          <option value="">— Select Unit —</option>
          <?php foreach ($units as $u): ?>
            <option value="<?= $u['id'] ?>" <?= ($data['unit_id'] ?? '') == $u['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars('Block ' . $u['block'] . ' — ' . $u['unit_no']) ?> (Floor <?= $u['floor'] ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php elseif (!empty($data['property_id'])): ?>
      <div class="alert alert-warning">⚠️ No occupied units found. Please contact your building manager.</div>
      <?php endif; ?>

      <div class="form-section" style="margin-top:8px;"><div class="form-section-title">Set Password</div></div>

      <div class="form-group">
        <label class="form-label">Password <span class="required">*</span></label>
        <input type="password" name="password" class="form-control" placeholder="Min 8 characters" required>
      </div>

      <div class="form-group">
        <label class="form-label">Confirm Password <span class="required">*</span></label>
        <input type="password" name="password2" class="form-control" placeholder="Repeat password" required>
      </div>

      <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:8px;">
        ✅ Create Account
      </button>
    </form>

    <div class="divider-text" style="margin-top:20px;"><span>Already registered?</span></div>
    <a href="<?= APP_URL ?>/login.php" class="btn btn-outline btn-block">Back to Login</a>

    <p style="font-size:0.75rem; color:var(--text-3); text-align:center; margin-top:16px;">
      Your account will be activated after manager approval.
    </p>
  </div>
</div>
</body>
</html>
