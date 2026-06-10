<?php
// ============================================================
// BuildingOps — Guard Dashboard
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Guardhouse';
$pageTitle  = 'Guard Dashboard';
$activeNav  = 'home';

// Today stats
$stmt = $db->prepare("SELECT COUNT(*) FROM visitors v LEFT JOIN visitor_checkins vc ON v.id = vc.visitor_id WHERE v.property_id = ? AND v.visit_date = CURDATE()");
$stmt->execute([$propertyId]);
$todayTotal = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE property_id = ? AND visit_date = CURDATE() AND status = 'checked_in'");
$stmt->execute([$propertyId]);
$insideNow = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE property_id = ? AND visit_date = CURDATE() AND status = 'approved'");
$stmt->execute([$propertyId]);
$pending = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE property_id = ? AND visit_date = CURDATE() AND status = 'checked_out'");
$stmt->execute([$propertyId]);
$completed = (int)$stmt->fetchColumn();

// Blacklist count
$stmt = $db->prepare("SELECT COUNT(*) FROM visitor_blacklist WHERE property_id = ?");
$stmt->execute([$propertyId]);
$blacklistCount = (int)$stmt->fetchColumn();

// Recent checkins
$stmt = $db->prepare("SELECT v.*, vc.checked_in_at, u.unit_no, u.block FROM visitors v LEFT JOIN visitor_checkins vc ON v.id = vc.visitor_id LEFT JOIN units u ON v.unit_id = u.id WHERE v.property_id = ? AND v.visit_date = CURDATE() ORDER BY vc.checked_in_at DESC, v.created_at DESC LIMIT 8");
$stmt->execute([$propertyId]);
$recent = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div style="display:flex; align-items:flex-start; justify-content:space-between; margin-bottom:20px;">
  <div>
    <h2>🛡️ Guard Dashboard</h2>
    <p class="text-muted text-sm">Today — <?= date('D, d M Y') ?></p>
    <p class="text-sm" style="color:var(--primary); font-weight:600; margin-top:2px;">👤 <?= htmlspecialchars(currentUserName()) ?></p>
  </div>
  <a href="<?= APP_URL ?>/logout.php"
     onclick="return confirm('Log out from BuildingOps?')"
     class="btn btn-sm"
     style="background:#fee2e2; color:var(--danger); border:1px solid #fecaca; flex-shrink:0;">
    🚪 Logout
  </a>
</div>

<!-- STAT CARDS -->
<div class="stat-grid">
  <div class="stat-card purple">
    <div class="stat-icon">🚶</div>
    <div class="stat-value"><?= $todayTotal ?></div>
    <div class="stat-label">Total Today</div>
  </div>
  <div class="stat-card green">
    <div class="stat-icon">🏠</div>
    <div class="stat-value"><?= $insideNow ?></div>
    <div class="stat-label">Inside Now</div>
  </div>
  <div class="stat-card amber">
    <div class="stat-icon">⏳</div>
    <div class="stat-value"><?= $pending ?></div>
    <div class="stat-label">Expected</div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon">✅</div>
    <div class="stat-value"><?= $completed ?></div>
    <div class="stat-label">Completed</div>
  </div>
</div>

<!-- MAIN ACTIONS -->
<div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
  <a href="<?= APP_URL ?>/guard/visitor_scan.php" class="btn btn-primary btn-lg" style="flex-direction:column; gap:6px; padding:20px 10px; border-radius:var(--radius-lg); font-size:0.85rem;">
    <span style="font-size:2rem;">📷</span>
    Scan / Search Pass
  </a>
  <a href="<?= APP_URL ?>/guard/walkin_log.php" class="btn btn-secondary btn-lg" style="flex-direction:column; gap:6px; padding:20px 10px; border-radius:var(--radius-lg); font-size:0.85rem;">
    <span style="font-size:2rem;">✍️</span>
    Log Walk-in
  </a>
</div>

<!-- BLACKLIST ALERT -->
<?php if ($blacklistCount > 0): ?>
<div class="alert alert-danger" style="display:flex; align-items:center; justify-content:space-between;">
  <span>🚫 <?= $blacklistCount ?> blacklisted visitor(s) on record</span>
  <a href="<?= APP_URL ?>/guard/blacklist_check.php" class="btn btn-sm btn-danger" style="padding:4px 10px;">View</a>
</div>
<?php endif; ?>

<!-- RECENT ACTIVITY -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Today's Activity</span>
    <a href="<?= APP_URL ?>/guard/visitor_list.php" class="text-sm text-primary">Full list →</a>
  </div>

  <?php if (empty($recent)): ?>
  <div class="empty-state" style="padding:20px;">
    <div class="empty-icon">🚪</div>
    <p>No visitor activity today yet.</p>
  </div>
  <?php else: ?>
    <?php foreach ($recent as $v):
      $typeIcon = $v['visitor_type'] === 'contractor' ? '🔧' : ($v['visitor_type'] === 'delivery' ? '📦' : '👤');
      $statusStyle = match($v['status']) {
        'checked_in'  => 'color:var(--success);',
        'checked_out' => 'color:var(--text-3);',
        'approved'    => 'color:var(--primary);',
        default       => 'color:var(--text-3);',
      };
    ?>
    <a href="<?= APP_URL ?>/guard/visitor_checkin.php?id=<?= $v['id'] ?>" class="list-item">
      <div class="li-icon"><?= $typeIcon ?></div>
      <div class="li-body">
        <div class="li-title"><?= htmlspecialchars($v['full_name']) ?></div>
        <div class="li-sub">Block <?= htmlspecialchars($v['block'] ?? '?') ?> · <?= htmlspecialchars($v['unit_no'] ?? '?') ?> <?= $v['checked_in_at'] ? '· In: ' . date('h:iA', strtotime($v['checked_in_at'])) : '' ?></div>
      </div>
      <div class="li-right" style="<?= $statusStyle ?> font-size:0.8rem; font-weight:700;">
        <?= ucfirst(str_replace('_',' ', $v['status'])) ?>
      </div>
    </a>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>