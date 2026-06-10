<?php
// ============================================================
// BuildingOps — Resident Dashboard
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident']);

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$unitId     = currentUnitId();
$pageName   = 'Home';
$pageTitle  = 'Dashboard';
$activeNav  = 'home';

// Stats
$stmt = $db->prepare("SELECT COUNT(*) FROM visitors WHERE resident_user_id = ? AND visit_date >= CURDATE() AND status NOT IN ('cancelled','expired','rejected')");
$stmt->execute([$userId]);
$upcomingVisitors = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM complaints WHERE resident_user_id = ? AND status NOT IN ('closed')");
$stmt->execute([$userId]);
$openComplaints = (int)$stmt->fetchColumn();

// Latest visitor passes
$stmt = $db->prepare("SELECT v.*, u.unit_no FROM visitors v LEFT JOIN units u ON v.unit_id = u.id WHERE v.resident_user_id = ? ORDER BY v.visit_date DESC, v.created_at DESC LIMIT 5");
$stmt->execute([$userId]);
$recentVisitors = $stmt->fetchAll();

// Latest announcements
$stmt = $db->prepare("SELECT * FROM announcements WHERE property_id = ? AND (publish_at IS NULL OR publish_at <= NOW()) AND (expire_at IS NULL OR expire_at > NOW()) ORDER BY is_pinned DESC, created_at DESC LIMIT 3");
$stmt->execute([$propertyId]);
$announcements = $stmt->fetchAll();

// User & unit info
$stmt = $db->prepare("SELECT u.full_name, u.phone, un.unit_no, un.block FROM users u LEFT JOIN units un ON u.unit_id = un.id WHERE u.id = ?");
$stmt->execute([$userId]);
$userInfo = $stmt->fetch();

require_once __DIR__ . '/../includes/header.php';

function statusBadge(string $status): string {
    return match($status) {
        'approved'    => '<span class="badge badge-purple">Approved</span>',
        'checked_in'  => '<span class="badge badge-green">Checked In</span>',
        'checked_out' => '<span class="badge badge-gray">Completed</span>',
        'cancelled'   => '<span class="badge badge-red">Cancelled</span>',
        'expired'     => '<span class="badge badge-gray">Expired</span>',
        'rejected'    => '<span class="badge badge-red">Rejected</span>',
        default       => '<span class="badge badge-gray">' . ucfirst($status) . '</span>',
    };
}
?>

<!-- GREETING -->
<div style="margin-bottom:20px;">
  <h2 style="margin-bottom:2px;">Hi, <?= htmlspecialchars(explode(' ', $userInfo['full_name'])[0]) ?> 👋</h2>
  <p class="text-muted text-sm">
    <?= htmlspecialchars('Block ' . ($userInfo['block'] ?? '') . ' — Unit ' . ($userInfo['unit_no'] ?? 'N/A')) ?>
  </p>
</div>

<!-- STAT CARDS -->
<div class="stat-grid">
  <div class="stat-card purple">
    <div class="stat-icon">🚶</div>
    <div class="stat-value"><?= $upcomingVisitors ?></div>
    <div class="stat-label">Upcoming Visitors</div>
  </div>
  <div class="stat-card amber">
    <div class="stat-icon">🔔</div>
    <div class="stat-value"><?= $openComplaints ?></div>
    <div class="stat-label">Active Reports</div>
  </div>
</div>

<!-- QUICK ACTIONS -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Quick Actions</span>
  </div>
  <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
    <a href="<?= APP_URL ?>/resident/visitor_register.php" class="btn btn-primary" style="flex-direction:column; gap:4px; padding:14px 10px; font-size:0.8rem; border-radius:var(--radius);">
      <span style="font-size:1.5rem;">🚶</span>
      Register Visitor
    </a>
    <a href="<?= APP_URL ?>/resident/my_visitors.php" class="btn btn-secondary" style="flex-direction:column; gap:4px; padding:14px 10px; font-size:0.8rem; border-radius:var(--radius);">
      <span style="font-size:1.5rem;">🎫</span>
      My Passes
    </a>
    <a href="<?= APP_URL ?>/resident/complaint_new.php" class="btn btn-secondary" style="flex-direction:column; gap:4px; padding:14px 10px; font-size:0.8rem; border-radius:var(--radius);">
      <span style="font-size:1.5rem;">🔔</span>
      Report Issue
    </a>
    <a href="<?= APP_URL ?>/resident/billing.php" class="btn btn-secondary" style="flex-direction:column; gap:4px; padding:14px 10px; font-size:0.8rem; border-radius:var(--radius);">
      <span style="font-size:1.5rem;">💳</span>
      My Bills
    </a>
    <a href="<?= APP_URL ?>/resident/documents.php" class="btn btn-secondary" style="flex-direction:column; gap:4px; padding:14px 10px; font-size:0.8rem; border-radius:var(--radius);">
      <span style="font-size:1.5rem;">📁</span>
      Documents
    </a>
  </div>
</div>

<!-- RECENT VISITOR PASSES -->
<div class="card">
  <div class="card-header">
    <span class="card-title">Recent Passes</span>
    <a href="<?= APP_URL ?>/resident/my_visitors.php" class="text-sm text-primary">View all →</a>
  </div>

  <?php if (empty($recentVisitors)): ?>
    <div class="empty-state" style="padding:20px;">
      <div class="empty-icon">🎫</div>
      <p>No visitor passes yet.<br>Register your first visitor!</p>
      <a href="<?= APP_URL ?>/resident/visitor_register.php" class="btn btn-primary btn-sm">Register Visitor</a>
    </div>
  <?php else: ?>
    <?php foreach ($recentVisitors as $v): ?>
    <a href="<?= APP_URL ?>/resident/visitor_pass.php?id=<?= $v['id'] ?>" class="list-item">
      <div class="li-icon">
        <?= $v['visitor_type'] === 'contractor' ? '🔧' : ($v['visitor_type'] === 'delivery' ? '📦' : '👤') ?>
      </div>
      <div class="li-body">
        <div class="li-title"><?= htmlspecialchars($v['full_name']) ?></div>
        <div class="li-sub"><?= date('d M Y', strtotime($v['visit_date'])) ?> <?= !empty($v['expected_arrival']) ? '· ' . date('h:iA', strtotime($v['expected_arrival'])) : '' ?></div>
      </div>
      <div class="li-right">
        <?= statusBadge($v['status']) ?>
        <?php if (in_array($v['status'], ['approved','pending'])): ?>
          <div class="text-xs text-muted mt-8"><?= htmlspecialchars($v['approval_code']) ?></div>
        <?php endif; ?>
      </div>
    </a>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- ANNOUNCEMENTS -->
<?php if (!empty($announcements)): ?>
<div class="card">
  <div class="card-header">
    <span class="card-title">📢 Notices</span>
    <a href="<?= APP_URL ?>/resident/announcements.php" class="text-sm text-primary">All →</a>
  </div>
  <?php foreach ($announcements as $a): ?>
  <div style="padding:12px 0; border-bottom:1px solid var(--border);">
    <?php if ($a['is_pinned']): ?><span class="badge badge-purple" style="margin-bottom:6px;">📌 Pinned</span><?php endif; ?>
    <?php
    $catColor = match($a['category']) {
      'emergency'   => 'badge-red',
      'maintenance' => 'badge-amber',
      'event'       => 'badge-green',
      'jmb'         => 'badge-blue',
      default       => 'badge-gray',
    };
    ?>
    <span class="badge <?= $catColor ?>" style="margin-bottom:6px;"><?= ucfirst($a['category']) ?></span>
    <div style="font-weight:600; font-size:0.9rem; margin-bottom:4px;"><?= htmlspecialchars($a['title']) ?></div>
    <div class="text-sm text-muted"><?= htmlspecialchars(substr($a['body'], 0, 80)) ?>...</div>
    <div class="text-xs text-muted" style="margin-top:4px;"><?= date('d M Y', strtotime($a['created_at'])) ?></div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
