<?php
// ============================================================
// BuildingOps — Shared Header
// ============================================================
$role       = currentUserRole();
$userName   = currentUserName();
$propertyId = currentPropertyId();
$pageName   = $pageName ?? 'BuildingOps';
$pageTitle  = $pageTitle ?? APP_NAME;
$activeNav  = $activeNav ?? '';

// Unread counts for badges
$db = getDB();
$flashMsg = getFlash();

// Count open complaints (for manager/guard)
$openComplaints = 0;
if (isManager()) {
    $stmt = $db->prepare("SELECT COUNT(*) FROM complaints WHERE property_id = ? AND status = 'open'");
    $stmt->execute([$propertyId]);
    $openComplaints = (int)$stmt->fetchColumn();
}

// Count today's pending visitor passes (for guard)
$pendingVisitors = 0;
if (isGuard()) {
    $stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE property_id = ? AND visit_date = CURDATE() AND status = 'approved'");
    $stmt->execute([$propertyId]);
    $pendingVisitors = (int)$stmt->fetchColumn();
}

// Avatar initials
$initials = strtoupper(implode('', array_map(fn($w) => $w[0], explode(' ', trim($userName)))));
$initials  = substr($initials, 0, 2);

// superadmin reuses the manager profile page (no /superadmin/ directory exists)
$profileDir = ($role === 'superadmin') ? 'manager' : $role;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#7c3aed">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <title><?= htmlspecialchars($pageTitle) ?> — <?= APP_NAME ?></title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css">
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏢</text></svg>">
</head>
<body>

<?php if ($role === 'manager' || $role === 'superadmin'): ?>
<!-- ── DESKTOP SIDEBAR (manager) ── -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="sb-brand-icon">🏢</div>
    <div>
      <div class="sb-brand-text"><?= APP_NAME ?></div>
      <div class="sb-brand-sub">Manager Panel</div>
    </div>
  </div>
  <nav class="sb-nav">
    <div class="sb-section-label">Overview</div>
    <a href="<?= APP_URL ?>/manager/dashboard.php" class="sb-item <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
      <span class="sb-icon">📊</span> Dashboard
    </a>
    <div class="sb-section-label">Visitors</div>
    <a href="<?= APP_URL ?>/manager/visitors.php" class="sb-item <?= $activeNav === 'visitors' ? 'active' : '' ?>">
      <span class="sb-icon">🚶</span> Visitor Log
    </a>
    <a href="<?= APP_URL ?>/manager/visitor_blacklist.php" class="sb-item <?= $activeNav === 'blacklist' ? 'active' : '' ?>">
      <span class="sb-icon">🚫</span> Blacklist
    </a>
    <a href="<?= APP_URL ?>/manager/visitor_reports.php" class="sb-item <?= $activeNav === 'reports' ? 'active' : '' ?>">
      <span class="sb-icon">📋</span> Reports
    </a>
    <div class="sb-section-label">Operations</div>
    <a href="<?= APP_URL ?>/manager/complaints.php" class="sb-item <?= $activeNav === 'complaints' ? 'active' : '' ?>">
      <span class="sb-icon">🔔</span> Complaints
      <?php if ($openComplaints > 0): ?>
        <span class="sb-badge"><?= $openComplaints ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= APP_URL ?>/manager/announcements.php" class="sb-item <?= $activeNav === 'announcements' ? 'active' : '' ?>">
      <span class="sb-icon">📢</span> Announcements
    </a>
    <div class="sb-section-label">Finance</div>
    <a href="<?= APP_URL ?>/manager/accounting.php" class="sb-item <?= $activeNav === 'accounting' ? 'active' : '' ?>">
      <span class="sb-icon">💰</span> Accounts &amp; Billing
    </a>
    <div class="sb-section-label">Management</div>
    <a href="<?= APP_URL ?>/manager/residents.php" class="sb-item <?= $activeNav === 'residents' ? 'active' : '' ?>">
      <span class="sb-icon">👥</span> Residents
    </a>
    <a href="<?= APP_URL ?>/manager/units.php" class="sb-item <?= $activeNav === 'units' ? 'active' : '' ?>">
      <span class="sb-icon">🏠</span> Units
    </a>
    <a href="<?= APP_URL ?>/manager/guards.php" class="sb-item <?= $activeNav === 'guards' ? 'active' : '' ?>">
      <span class="sb-icon">🛡️</span> Guards
    </a>
    <a href="<?= APP_URL ?>/manager/documents.php" class="sb-item <?= $activeNav === 'documents' ? 'active' : '' ?>">
      <span class="sb-icon">📁</span> Documents
    </a>
    <a href="<?= APP_URL ?>/manager/import.php" class="sb-item <?= $activeNav === 'import' ? 'active' : '' ?>">
      <span class="sb-icon">⬆️</span> Import Data
    </a>
    <a href="<?= APP_URL ?>/manager/integrations.php" class="sb-item <?= $activeNav === 'integrations' ? 'active' : '' ?>">
      <span class="sb-icon">🔌</span> Integrations
    </a>
    <a href="<?= APP_URL ?>/manager/settings.php" class="sb-item <?= $activeNav === 'settings' ? 'active' : '' ?>">
      <span class="sb-icon">⚙️</span> Settings / AI
    </a>
  </nav>
  <div class="sb-footer">
    <a href="<?= APP_URL ?>/manager/profile.php" class="sb-item">
      <span class="sb-icon">👤</span> <?= htmlspecialchars($userName) ?>
    </a>
    <a href="<?= APP_URL ?>/logout.php" class="sb-item" style="color:var(--danger)">
      <span class="sb-icon">🚪</span> Logout
    </a>
  </div>
</aside>
<?php endif; ?>

<!-- ── TOP NAV (Mobile) ── -->
<nav class="top-nav">
  <div class="nav-brand">
    <div class="brand-icon">🏢</div>
    <?= htmlspecialchars($pageName) ?>
  </div>
  <div class="nav-right">
    <div class="nav-avatar" onclick="window.location='<?= APP_URL ?>/<?= $profileDir ?>/profile.php'"><?= $initials ?></div>
  </div>
</nav>

<!-- ── MAIN CONTENT ── -->
<main class="main-content">

<?php if ($flashMsg): ?>
<div class="alert alert-<?= $flashMsg['type'] === 'error' ? 'danger' : $flashMsg['type'] ?>" role="alert">
  <?= $flashMsg['type'] === 'success' ? '✅' : ($flashMsg['type'] === 'error' ? '❌' : 'ℹ️') ?>
  <?= htmlspecialchars($flashMsg['message']) ?>
</div>
<?php endif; ?>
