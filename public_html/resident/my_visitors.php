<?php
// ============================================================
// BuildingOps — Resident: My Visitor Passes
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident']);

$db         = getDB();
$userId     = currentUserId();
$propertyId = currentPropertyId();
$pageName   = 'My Passes';
$pageTitle  = 'My Visitor Passes';
$activeNav  = 'visitors';

$filter = $_GET['filter'] ?? 'upcoming';

$where = "v.resident_user_id = ? AND v.property_id = ?";
$params = [$userId, $propertyId];

if ($filter === 'upcoming') {
    $where .= " AND v.visit_date >= CURDATE() AND v.status NOT IN ('cancelled','expired','rejected')";
} elseif ($filter === 'past') {
    $where .= " AND (v.visit_date < CURDATE() OR v.status IN ('checked_out','cancelled','expired','rejected'))";
} elseif ($filter === 'today') {
    $where .= " AND v.visit_date = CURDATE()";
}

$stmt = $db->prepare("SELECT v.*, u.unit_no, u.block FROM visitors v LEFT JOIN units u ON v.unit_id = u.id WHERE $where ORDER BY v.visit_date DESC, v.created_at DESC");
$stmt->execute($params);
$visitors = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';

function statusBadge(string $s): string {
    return match($s) {
        'approved'    => '<span class="badge badge-purple">Approved</span>',
        'checked_in'  => '<span class="badge badge-green">Checked In</span>',
        'checked_out' => '<span class="badge badge-gray">Done</span>',
        'cancelled'   => '<span class="badge badge-red">Cancelled</span>',
        'expired'     => '<span class="badge badge-gray">Expired</span>',
        'rejected'    => '<span class="badge badge-red">Rejected</span>',
        default       => '<span class="badge badge-gray">' . ucfirst($s) . '</span>',
    };
}
?>

<div class="page-header" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
  <div>
    <h2>🎫 My Visitor Passes</h2>
    <p>Manage your visitor registrations</p>
  </div>
  <a href="<?= APP_URL ?>/resident/visitor_register.php" class="btn btn-primary btn-sm">+ New Pass</a>
</div>

<!-- FILTER TABS -->
<div class="tab-bar">
  <?php foreach (['upcoming' => '⏰ Upcoming', 'today' => '📅 Today', 'past' => '📁 Past'] as $key => $label): ?>
  <a href="?filter=<?= $key ?>" class="tab-btn <?= $filter === $key ? 'active' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<?php if (empty($visitors)): ?>
  <div class="empty-state">
    <div class="empty-icon">🎫</div>
    <h3>No passes found</h3>
    <p>Register a visitor to create their entry pass.</p>
    <a href="<?= APP_URL ?>/resident/visitor_register.php" class="btn btn-primary">Register Visitor</a>
  </div>
<?php else: ?>
  <?php foreach ($visitors as $v):
    $typeIcon = $v['visitor_type'] === 'contractor' ? '🔧' : ($v['visitor_type'] === 'delivery' ? '📦' : '👤');
    $isPast   = $v['visit_date'] < date('Y-m-d') || in_array($v['status'], ['checked_out','cancelled','expired','rejected']);
  ?>
  <a href="<?= APP_URL ?>/resident/visitor_pass.php?id=<?= $v['id'] ?>" class="list-item" style="<?= $isPast ? 'opacity:0.7;' : '' ?>">
    <div class="li-icon" style="background:<?= $v['visitor_type'] === 'contractor' ? '#fef3c7' : ($v['visitor_type'] === 'delivery' ? '#dbeafe' : 'var(--purple-50)') ?>;">
      <?= $typeIcon ?>
    </div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($v['full_name']) ?></div>
      <div class="li-sub">
        <?= date('d M Y', strtotime($v['visit_date'])) ?>
        <?= $v['expected_arrival'] ? ' · ' . date('h:iA', strtotime($v['expected_arrival'])) : '' ?>
        <?= $v['company_name'] ? ' · ' . htmlspecialchars($v['company_name']) : '' ?>
      </div>
    </div>
    <div class="li-right">
      <?= statusBadge($v['status']) ?>
      <?php if (in_array($v['status'], ['approved','pending'])): ?>
      <div class="text-xs text-primary fw-600 mt-8"><?= htmlspecialchars($v['approval_code']) ?></div>
      <?php endif; ?>
    </div>
  </a>
  <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
