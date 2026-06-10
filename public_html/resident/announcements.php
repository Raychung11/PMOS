<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['resident']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Notices';
$pageTitle  = 'Announcements';
$activeNav  = 'news';

$stmt = $db->prepare("SELECT a.*, u.full_name AS posted_by_name FROM announcements a LEFT JOIN users u ON a.posted_by = u.id WHERE a.property_id = ? AND (a.publish_at IS NULL OR a.publish_at <= NOW()) AND (a.expire_at IS NULL OR a.expire_at > NOW()) ORDER BY a.is_pinned DESC, a.created_at DESC");
$stmt->execute([$propertyId]);
$announcements = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';

$catConfig = [
    'emergency'   => ['bg'=>'#fee2e2','color'=>'#b91c1c','icon'=>'🚨'],
    'maintenance' => ['bg'=>'#fef3c7','color'=>'#b45309','icon'=>'🔧'],
    'event'       => ['bg'=>'#dcfce7','color'=>'#15803d','icon'=>'🎉'],
    'jmb'         => ['bg'=>'#dbeafe','color'=>'#1d4ed8','icon'=>'📋'],
    'general'     => ['bg'=>'var(--purple-50)','color'=>'var(--purple-700)','icon'=>'📢'],
];
?>

<div class="page-header">
  <h2>📢 Notices</h2>
  <p>Building announcements and updates</p>
</div>

<?php if (empty($announcements)): ?>
<div class="empty-state">
  <div class="empty-icon">📢</div>
  <h3>No announcements yet</h3>
  <p>Building notices will appear here.</p>
</div>
<?php else: ?>
  <?php foreach ($announcements as $a):
    $cfg = $catConfig[$a['category']] ?? $catConfig['general'];
  ?>
  <div class="card" style="margin-bottom:12px; <?= $a['is_pinned'] ? 'border-color:var(--primary); border-width:2px;' : '' ?>">
    <div style="display:flex; align-items:center; gap:10px; margin-bottom:10px;">
      <div style="width:38px;height:38px;border-radius:10px;background:<?= $cfg['bg'] ?>;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;">
        <?= $cfg['icon'] ?>
      </div>
      <div style="flex:1;">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <?php if ($a['is_pinned']): ?><span class="badge badge-purple">📌 Pinned</span><?php endif; ?>
          <span class="badge" style="background:<?= $cfg['bg'] ?>;color:<?= $cfg['color'] ?>;"><?= ucfirst($a['category']) ?></span>
        </div>
        <div style="font-size:0.72rem;color:var(--text-3);margin-top:2px;"><?= date('d M Y · h:i A', strtotime($a['created_at'])) ?></div>
      </div>
    </div>
    <div style="font-weight:700;font-size:1rem;margin-bottom:8px;"><?= htmlspecialchars($a['title']) ?></div>
    <div style="font-size:0.875rem;color:var(--text-2);line-height:1.6;white-space:pre-line;"><?= htmlspecialchars($a['body']) ?></div>
    <?php if ($a['attachment_path']): ?>
    <div style="margin-top:10px;">
      <a href="<?= APP_URL ?>/uploads/announcements/<?= htmlspecialchars($a['attachment_path']) ?>" target="_blank" class="btn btn-secondary btn-sm">📎 View Attachment</a>
    </div>
    <?php endif; ?>
    <div style="margin-top:8px;font-size:0.72rem;color:var(--text-3);">Posted by <?= htmlspecialchars($a['posted_by_name']) ?></div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
