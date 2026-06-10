<?php
// ============================================================
// BuildingOps — Shared Footer
// ============================================================
$role      = currentUserRole();
$activeNav = $activeNav ?? '';
?>
</main>

<?php if ($role === 'resident'): ?>
<!-- ── RESIDENT BOTTOM NAV ── -->
<nav class="bottom-nav">
  <a href="<?= APP_URL ?>/resident/dashboard.php" class="bnav-item <?= $activeNav === 'home' ? 'active' : '' ?>">
    <span class="bnav-icon">🏠</span>
    <span class="bnav-label">Home</span>
  </a>
  <a href="<?= APP_URL ?>/resident/visitor_register.php" class="bnav-item <?= $activeNav === 'visitors' ? 'active' : '' ?>">
    <span class="bnav-icon">🚶</span>
    <span class="bnav-label">Visitors</span>
  </a>
  <a href="<?= APP_URL ?>/resident/complaint_new.php" class="bnav-item <?= $activeNav === 'complaint' ? 'active' : '' ?>">
    <span class="bnav-icon">🔔</span>
    <span class="bnav-label">Report</span>
  </a>
  <a href="<?= APP_URL ?>/resident/announcements.php" class="bnav-item <?= $activeNav === 'news' ? 'active' : '' ?>">
    <span class="bnav-icon">📢</span>
    <span class="bnav-label">News</span>
  </a>
  <a href="<?= APP_URL ?>/resident/profile.php" class="bnav-item <?= $activeNav === 'profile' ? 'active' : '' ?>">
    <span class="bnav-icon">👤</span>
    <span class="bnav-label">Profile</span>
  </a>
</nav>

<?php elseif ($role === 'guard'): ?>
<!-- ── GUARD BOTTOM NAV ── -->
<nav class="bottom-nav">
  <a href="<?= APP_URL ?>/guard/dashboard.php" class="bnav-item <?= $activeNav === 'home' ? 'active' : '' ?>">
    <span class="bnav-icon">🏠</span>
    <span class="bnav-label">Home</span>
  </a>
  <a href="<?= APP_URL ?>/guard/visitor_scan.php" class="bnav-item <?= $activeNav === 'scan' ? 'active' : '' ?>">
    <span class="bnav-icon">📷</span>
    <span class="bnav-label">Scan</span>
    <?php if (($pendingVisitors ?? 0) > 0): ?>
      <span class="bnav-dot"></span>
    <?php endif; ?>
  </a>
  <a href="<?= APP_URL ?>/guard/visitor_list.php" class="bnav-item <?= $activeNav === 'list' ? 'active' : '' ?>">
    <span class="bnav-icon">📋</span>
    <span class="bnav-label">Today</span>
  </a>
  <a href="<?= APP_URL ?>/guard/walkin_log.php" class="bnav-item <?= $activeNav === 'walkin' ? 'active' : '' ?>">
    <span class="bnav-icon">✍️</span>
    <span class="bnav-label">Walk-in</span>
  </a>
  <a href="<?= APP_URL ?>/guard/profile.php" class="bnav-item <?= $activeNav === 'profile' ? 'active' : '' ?>">
    <span class="bnav-icon">👤</span>
    <span class="bnav-label">Profile</span>
  </a>
</nav>

<?php elseif ($role === 'manager' || $role === 'superadmin'): ?>
<!-- ── MANAGER MOBILE BOTTOM NAV (hidden on desktop via CSS) ── -->
<nav class="manager-bottom-nav">
  <a href="<?= APP_URL ?>/manager/dashboard.php" class="bnav-item <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
    <span class="bnav-icon">📊</span>
    <span class="bnav-label">Dashboard</span>
  </a>
  <a href="<?= APP_URL ?>/manager/visitors.php" class="bnav-item <?= $activeNav === 'visitors' ? 'active' : '' ?>">
    <span class="bnav-icon">🚶</span>
    <span class="bnav-label">Visitors</span>
  </a>
  <a href="<?= APP_URL ?>/manager/complaints.php" class="bnav-item <?= $activeNav === 'complaints' ? 'active' : '' ?>">
    <span class="bnav-icon">🔔</span>
    <span class="bnav-label">Complaints</span>
    <?php if (($openComplaints ?? 0) > 0): ?>
      <span class="bnav-dot"></span>
    <?php endif; ?>
  </a>
  <a href="<?= APP_URL ?>/manager/residents.php" class="bnav-item <?= $activeNav === 'residents' ? 'active' : '' ?>">
    <span class="bnav-icon">👥</span>
    <span class="bnav-label">Residents</span>
  </a>
  <a href="<?= APP_URL ?>/manager/announcements.php" class="bnav-item <?= $activeNav === 'announcements' ? 'active' : '' ?>">
    <span class="bnav-icon">📢</span>
    <span class="bnav-label">Notices</span>
  </a>
  <a href="<?= APP_URL ?>/logout.php" class="bnav-item" style="color:var(--danger);" onclick="return confirm('Log out?')">
    <span class="bnav-icon">🚪</span>
    <span class="bnav-label">Logout</span>
  </a>
</nav>
<?php endif; ?>

<script>
// Flash auto-dismiss
document.querySelectorAll('.alert').forEach(el => {
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(-8px)';
    el.style.transition = 'all 0.4s';
    setTimeout(() => el.remove(), 400);
  }, 4000);
});
</script>
</body>
</html>