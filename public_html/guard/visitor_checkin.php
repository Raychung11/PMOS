<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard','manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();
$id         = cleanInt($_GET['id'] ?? '0');
$pageName   = 'Visitor Detail';
$pageTitle  = 'Visitor Detail';
$activeNav  = 'list';

if (!$id) { header('Location: ' . APP_URL . '/guard/visitor_list.php'); exit; }

$stmt = $db->prepare("SELECT v.*, u.unit_no, u.block, us.full_name AS resident_name, us.phone AS resident_phone FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN users us ON v.resident_user_id = us.id WHERE v.id = ? AND v.property_id = ?");
$stmt->execute([$id, $propertyId]);
$v = $stmt->fetch();

if (!$v) { setFlash('error','Visitor not found.'); header('Location: ' . APP_URL . '/guard/visitor_list.php'); exit; }

$stmt = $db->prepare("SELECT vc.*, g.full_name AS guard_name FROM visitor_checkins vc LEFT JOIN users g ON vc.checked_in_by = g.id WHERE vc.visitor_id = ? ORDER BY vc.id DESC LIMIT 1");
$stmt->execute([$id]);
$checkin = $stmt->fetch();

// Blacklist check
$stmt2 = $db->prepare("SELECT * FROM visitor_blacklist WHERE property_id = ? AND (mobile = ? OR id_no = ? OR vehicle_no = ?) LIMIT 1");
$stmt2->execute([$propertyId, $v['mobile']??'', $v['id_no']??'', $v['vehicle_no']??'']);
$blacklisted = $stmt2->fetch();

$statusColors = ['approved'=>'var(--primary)','checked_in'=>'var(--success)','checked_out'=>'#6b7280','cancelled'=>'var(--danger)','expired'=>'#6b7280','rejected'=>'var(--danger)'];
$col = $statusColors[$v['status']] ?? '#666';

require_once __DIR__ . '/../includes/header.php';
$typeIcon = $v['visitor_type']==='contractor'?'🔧':($v['visitor_type']==='delivery'?'📦':'👤');
?>

<?php if ($blacklisted): ?>
<div class="alert alert-danger">🚫 WARNING: This visitor is BLACKLISTED! Reason: <?= htmlspecialchars($blacklisted['reason']) ?></div>
<?php endif; ?>

<div class="verify-card <?= $v['status']==='checked_in'?'verified':'' ?> <?= $blacklisted?'blacklisted':'' ?>">
  <div class="verify-card-header <?= $v['status']==='checked_in'?'success-bg':($blacklisted?'danger-bg':'purple-bg') ?>">
    <div style="font-size:2.5rem;"><?= $typeIcon ?></div>
    <div>
      <div style="font-weight:800;font-size:1.1rem;font-family:'Plus Jakarta Sans',sans-serif;"><?= htmlspecialchars($v['full_name']) ?></div>
      <?php if ($v['company_name']): ?><div class="text-sm text-muted"><?= htmlspecialchars($v['company_name']) ?></div><?php endif; ?>
      <span style="display:inline-block;margin-top:6px;font-size:0.75rem;font-weight:700;color:<?= $col ?>;background:<?= $col ?>18;padding:3px 12px;border-radius:10px;"><?= strtoupper(str_replace('_',' ',$v['status'])) ?></span>
    </div>
  </div>

  <div style="padding:16px;">
    <div class="pass-info">
      <div class="pass-info-row"><span class="pir-label">🏠 Unit</span><span class="pir-value">Block <?= htmlspecialchars($v['block']??'?') ?> · <?= htmlspecialchars($v['unit_no']??'?') ?></span></div>
      <div class="pass-info-row"><span class="pir-label">👤 Resident</span><span class="pir-value"><?= htmlspecialchars($v['resident_name']??'') ?></span></div>
      <div class="pass-info-row"><span class="pir-label">📅 Visit Date</span><span class="pir-value"><?= date('d M Y (D)',strtotime($v['visit_date'])) ?></span></div>
      <?php if ($v['expected_arrival']): ?><div class="pass-info-row"><span class="pir-label">🕐 Expected Arrival</span><span class="pir-value"><?= date('h:i A',strtotime($v['expected_arrival'])) ?></span></div><?php endif; ?>
      <?php if ($v['vehicle_no']): ?><div class="pass-info-row"><span class="pir-label">🚗 Vehicle</span><span class="pir-value"><?= htmlspecialchars($v['vehicle_no']) ?></span></div><?php endif; ?>
      <?php if ($v['mobile']): ?><div class="pass-info-row"><span class="pir-label">📞 Mobile</span><span class="pir-value"><a href="tel:<?= htmlspecialchars($v['mobile']) ?>"><?= htmlspecialchars($v['mobile']) ?></a></span></div><?php endif; ?>
      <?php if ($v['purpose']): ?><div class="pass-info-row"><span class="pir-label">📝 Purpose</span><span class="pir-value"><?= htmlspecialchars($v['purpose']) ?></span></div><?php endif; ?>
      <?php if ($v['num_visitors'] > 1): ?><div class="pass-info-row"><span class="pir-label">👥 Persons</span><span class="pir-value"><?= $v['num_visitors'] ?></span></div><?php endif; ?>
      <?php if ($v['tools_carried']): ?><div class="pass-info-row"><span class="pir-label">🔧 Tools Carried</span><span class="pir-value"><?= htmlspecialchars($v['tools_carried']) ?></span></div><?php endif; ?>
      <?php if ($v['work_permit_ref']): ?><div class="pass-info-row"><span class="pir-label">📄 Work Permit</span><span class="pir-value"><?= htmlspecialchars($v['work_permit_ref']) ?></span></div><?php endif; ?>
      <?php if ($checkin): ?>
        <div class="pass-info-row"><span class="pir-label">✅ Checked In</span><span class="pir-value"><?= date('h:i A',strtotime($checkin['checked_in_at'])) ?> by <?= htmlspecialchars($checkin['guard_name']??'Guard') ?></span></div>
        <?php if ($checkin['checked_out_at']): ?><div class="pass-info-row"><span class="pir-label">🚪 Checked Out</span><span class="pir-value"><?= date('h:i A',strtotime($checkin['checked_out_at'])) ?></span></div><?php endif; ?>
        <?php if ($checkin['guard_remark']): ?><div class="pass-info-row"><span class="pir-label">📝 Guard Remark</span><span class="pir-value"><?= htmlspecialchars($checkin['guard_remark']) ?></span></div><?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- ACTIONS -->
    <div style="margin-top:16px;display:flex;flex-direction:column;gap:8px;">
      <?php if ($v['status']==='approved' && !$blacklisted): ?>
      <form method="POST" action="<?= APP_URL ?>/api/visitor_checkin.php" onsubmit="return confirm('Confirm visitor entry?')">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="visitor_id" value="<?= $v['id'] ?>">
        <button type="submit" class="btn btn-success btn-block btn-lg">✅ Approve Entry & Check In</button>
      </form>
      <?php endif; ?>

      <?php if ($v['status']==='checked_in'): ?>
      <form method="POST" action="<?= APP_URL ?>/api/visitor_checkout.php" onsubmit="return confirm('Confirm visitor exit?')">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="visitor_id" value="<?= $v['id'] ?>">
        <button type="submit" class="btn btn-primary btn-block btn-lg">🚪 Check Out</button>
      </form>
      <?php endif; ?>

      <?php if ($blacklisted): ?>
      <div class="btn btn-danger btn-block" style="cursor:default;">🚫 ENTRY DENIED — Blacklisted</div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div style="margin-top:14px;">
  <a href="<?= APP_URL ?>/guard/visitor_list.php" class="btn btn-outline btn-block">← Back to List</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
