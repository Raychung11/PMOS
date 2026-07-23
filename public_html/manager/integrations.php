<?php
// ============================================================
// BuildingOps — Manager: Integrations (Dahua DEPP)
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/dahua.php';
requireLogin(['manager','superadmin']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Integrations';
$pageTitle  = 'Integrations';
$activeNav  = 'integrations';
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'config') {
        $baseUrl = trim($_POST['base_url'] ?? '');
        $appId   = trim($_POST['app_id'] ?? '');
        $appKey  = trim($_POST['app_key'] ?? '');
        $secret  = trim($_POST['app_secret'] ?? '');
        $whSecret = trim($_POST['webhook_secret'] ?? '');
        $enabled = !empty($_POST['enabled']) ? 1 : 0;
        $autoAnpr = !empty($_POST['auto_checkin_anpr']) ? 1 : 0;
        $autoBarrier = !empty($_POST['auto_open_barrier']) ? 1 : 0;
        $db->prepare("INSERT INTO dahua_config (property_id, base_url, app_id, app_key, app_secret, webhook_secret, enabled, auto_checkin_anpr, auto_open_barrier)
                      VALUES (?,?,?,?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE base_url=VALUES(base_url), app_id=VALUES(app_id), app_key=VALUES(app_key), app_secret=VALUES(app_secret), webhook_secret=VALUES(webhook_secret), enabled=VALUES(enabled), auto_checkin_anpr=VALUES(auto_checkin_anpr), auto_open_barrier=VALUES(auto_open_barrier)")
           ->execute([$propertyId, $baseUrl, $appId, $appKey, $secret, $whSecret, $enabled, $autoAnpr, $autoBarrier]);
        setFlash('success', 'Integration settings saved.');
        header('Location: integrations.php'); exit;
    }

    if ($action === 'add_device') {
        $sn   = trim($_POST['device_sn'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $type = in_array($_POST['type'] ?? '', ['access','anpr','intercom','camera','other'], true) ? $_POST['type'] : 'access';
        $loc  = trim($_POST['location'] ?? '');
        if ($sn === '' || $name === '') { $errors[] = 'Device SN and name are required.'; }
        else {
            try {
                $db->prepare("INSERT INTO dahua_devices (property_id, device_sn, name, type, location) VALUES (?,?,?,?,?)")
                   ->execute([$propertyId, $sn, $name, $type, $loc]);
                setFlash('success', 'Device added.');
                header('Location: integrations.php'); exit;
            } catch (Throwable $e) { $errors[] = 'Could not add device (duplicate SN?).'; }
        }
    }

    if (!empty($_POST['delete_device'])) {
        $db->prepare("DELETE FROM dahua_devices WHERE id = ? AND property_id = ?")->execute([(int)$_POST['delete_device'], $propertyId]);
        setFlash('success', 'Device removed.');
        header('Location: integrations.php'); exit;
    }
}

$cfg = dahuaConfig($db, $propertyId) ?: ['base_url'=>'','app_id'=>'','app_key'=>'','app_secret'=>'','webhook_secret'=>'','enabled'=>0,'auto_checkin_anpr'=>0,'auto_open_barrier'=>0];

$stmt = $db->prepare("SELECT * FROM dahua_devices WHERE property_id = ? ORDER BY type, name");
$stmt->execute([$propertyId]);
$devices = $stmt->fetchAll();

$stmt = $db->prepare("SELECT e.*, v.full_name AS visitor_name FROM dahua_events e LEFT JOIN visitors v ON e.matched_visitor_id = v.id WHERE e.property_id = ? ORDER BY e.id DESC LIMIT 20");
$stmt->execute([$propertyId]);
$events = $stmt->fetchAll();

$webhookUrl = rtrim(APP_URL, '/') . '/api/dahua_event.php?pid=' . $propertyId . ($cfg['webhook_secret'] ? '&token=' . urlencode($cfg['webhook_secret']) : '&token=YOUR_SECRET');
$typeBadge = ['access'=>'badge-purple','anpr'=>'badge-blue','intercom'=>'badge-amber','camera'=>'badge-gray','other'=>'badge-gray'];
$evBadge = ['anpr'=>'badge-blue','access_grant'=>'badge-green','access_deny'=>'badge-red','door_open'=>'badge-green','alarm'=>'badge-red','other'=>'badge-gray'];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>🔌 Integrations</h2><p>Dahua DEPP — access control, ANPR &amp; events</p></div>
<?php if ($errors): ?><div class="alert alert-danger">❌ <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div><?php endif; ?>

<div class="alert alert-info">ℹ️ The connection details (base URL, App ID/Key/Secret) come from your approved <a href="https://depp.dahuasecurity.com/" target="_blank" style="color:inherit;text-decoration:underline;">DEPP</a> protocol package. Until the request signing is filled in from the protocol doc, outbound calls stay inactive — inbound event capture works as soon as devices push to the webhook URL below.</div>

<!-- CONNECTION -->
<div class="card">
  <div class="card-header"><span class="card-title">Connection</span>
    <span class="badge <?= (int)$cfg['enabled']===1?'badge-green':'badge-gray' ?>"><?= (int)$cfg['enabled']===1?'Enabled':'Disabled' ?></span>
  </div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="config">
    <div class="form-group"><label class="form-label">Base URL</label><input type="url" name="base_url" class="form-control" placeholder="https://…" value="<?= htmlspecialchars($cfg['base_url']) ?>"></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="form-group"><label class="form-label">App ID</label><input type="text" name="app_id" class="form-control" value="<?= htmlspecialchars($cfg['app_id']) ?>"></div>
      <div class="form-group"><label class="form-label">App Key</label><input type="text" name="app_key" class="form-control" value="<?= htmlspecialchars($cfg['app_key']) ?>"></div>
    </div>
    <div class="form-group"><label class="form-label">App Secret</label><input type="password" name="app_secret" class="form-control" value="<?= htmlspecialchars($cfg['app_secret']) ?>"></div>
    <div class="form-group"><label class="form-label">Webhook Secret (token)</label><input type="text" name="webhook_secret" class="form-control" placeholder="A random string you also put in the device push URL" value="<?= htmlspecialchars($cfg['webhook_secret']) ?>"></div>
    <div class="form-section" style="margin-bottom:10px;"><div class="form-section-title">Behaviour</div></div>
    <label style="display:flex;align-items:center;gap:10px;padding:6px 0;font-size:0.9rem;font-weight:600;cursor:pointer;"><input type="checkbox" name="enabled" value="1" <?= (int)$cfg['enabled']===1?'checked':'' ?> style="width:18px;height:18px;accent-color:var(--primary);"> Integration enabled</label>
    <label style="display:flex;align-items:center;gap:10px;padding:6px 0;font-size:0.9rem;font-weight:600;cursor:pointer;"><input type="checkbox" name="auto_checkin_anpr" value="1" <?= (int)$cfg['auto_checkin_anpr']===1?'checked':'' ?> style="width:18px;height:18px;accent-color:var(--primary);"> Auto check-in on ANPR plate match</label>
    <label style="display:flex;align-items:center;gap:10px;padding:6px 0;font-size:0.9rem;font-weight:600;cursor:pointer;"><input type="checkbox" name="auto_open_barrier" value="1" <?= (int)$cfg['auto_open_barrier']===1?'checked':'' ?> style="width:18px;height:18px;accent-color:var(--primary);"> Open barrier on guard check-in</label>
    <button type="submit" class="btn btn-primary btn-block" style="margin-top:12px;">💾 Save Connection</button>
  </form>
</div>

<!-- WEBHOOK URL -->
<div class="card">
  <div class="card-header"><span class="card-title">Device Push URL</span></div>
  <div class="text-sm text-muted" style="margin-bottom:8px;">Paste this into each device / DEPP push configuration so events reach BuildingOps:</div>
  <code style="display:block;word-break:break-all;background:var(--surface2);padding:10px;border-radius:var(--radius-sm);font-size:0.78rem;"><?= htmlspecialchars($webhookUrl) ?></code>
</div>

<!-- DEVICES -->
<div class="card">
  <div class="card-header"><span class="card-title">Devices (<?= count($devices) ?>)</span></div>
  <form method="POST" style="margin-bottom:12px;">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="add_device">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
      <div class="form-group"><label class="form-label text-xs">Device SN</label><input type="text" name="device_sn" class="form-control" required></div>
      <div class="form-group"><label class="form-label text-xs">Name</label><input type="text" name="name" class="form-control" placeholder="Main Gate Barrier" required></div>
      <div class="form-group"><label class="form-label text-xs">Type</label>
        <select name="type" class="form-control">
          <option value="access">Access / Barrier</option><option value="anpr">ANPR Camera</option>
          <option value="intercom">Intercom</option><option value="camera">Camera</option><option value="other">Other</option>
        </select>
      </div>
      <div class="form-group"><label class="form-label text-xs">Location</label><input type="text" name="location" class="form-control" placeholder="Block A entrance"></div>
    </div>
    <button type="submit" class="btn btn-secondary btn-sm">+ Add Device</button>
  </form>
  <?php foreach ($devices as $d): ?>
  <div class="list-item">
    <div class="li-icon" style="background:var(--surface2);"><?= $d['type']==='anpr'?'🚗':($d['type']==='access'?'🚧':($d['type']==='intercom'?'📞':'📷')) ?></div>
    <div class="li-body">
      <div class="li-title"><?= htmlspecialchars($d['name']) ?> <span class="badge <?= $typeBadge[$d['type']]??'badge-gray' ?>"><?= ucfirst($d['type']) ?></span></div>
      <div class="li-sub"><?= htmlspecialchars($d['device_sn']) ?><?= $d['location']?' · '.htmlspecialchars($d['location']):'' ?></div>
    </div>
    <form method="POST" onsubmit="return confirm('Remove device?')">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="delete_device" value="<?= $d['id'] ?>">
      <button type="submit" class="btn btn-sm" style="background:#fee2e2;color:var(--danger);padding:3px 8px;">🗑️</button>
    </form>
  </div>
  <?php endforeach; ?>
</div>

<!-- RECENT EVENTS -->
<div class="card">
  <div class="card-header"><span class="card-title">Recent Events</span></div>
  <?php if (empty($events)): ?>
  <div class="empty-state" style="padding:16px;"><p>No device events yet. Once devices push to the URL above they'll appear here.</p></div>
  <?php else: foreach ($events as $e): ?>
  <div class="list-item">
    <div class="li-icon" style="background:var(--surface2);"><?= $e['event_type']==='anpr'?'🚗':'🔔' ?></div>
    <div class="li-body">
      <div class="li-title"><?= $e['plate_no']?htmlspecialchars($e['plate_no']):htmlspecialchars($e['person_name']??'Event') ?> <span class="badge <?= $evBadge[$e['event_type']]??'badge-gray' ?>"><?= str_replace('_',' ',$e['event_type']) ?></span></div>
      <div class="li-sub"><?= $e['event_time']?date('d M h:i A',strtotime($e['event_time'])):'' ?><?= $e['action_taken']?' · '.htmlspecialchars(str_replace('_',' ',$e['action_taken'])):'' ?><?= $e['visitor_name']?' · '.htmlspecialchars($e['visitor_name']):'' ?></div>
    </div>
  </div>
  <?php endforeach; endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
