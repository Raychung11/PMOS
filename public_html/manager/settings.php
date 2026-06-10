<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db=getDB(); $propertyId=currentPropertyId();
$pageName='Settings'; $pageTitle='Settings'; $activeNav='settings';
$errors=[]; $success=false;

$stmt=$db->prepare("SELECT * FROM properties WHERE id=?"); $stmt->execute([$propertyId]); $prop=$stmt->fetch();

// Fetch AI settings
$stmt=$db->prepare("SELECT * FROM ai_settings WHERE property_id=?"); $stmt->execute([$propertyId]);
$aiRows=$stmt->fetchAll(); $ai=[];
foreach ($aiRows as $r) { $ai[$r['feature']]=$r; }

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $action=$_POST['action']??'';
    if ($action==='property') {
        $name = trim($_POST['name']??$prop['name']);
        $addr = trim($_POST['address']??'');
        $db->prepare("UPDATE properties SET name=?,address=? WHERE id=?")->execute([$name,$addr,$propertyId]);
        setFlash('success','Building info updated.');
    } elseif ($action==='openai') {
        $apiKey = trim($_POST['openai_api_key']??'');
        $db->prepare("UPDATE properties SET openai_api_key=? WHERE id=?")->execute([$apiKey?:null,$propertyId]);
        // Upsert AI feature settings
        foreach (['visitor_bot','complaint_classifier','announcement_draft'] as $feat) {
            $enabled=!empty($_POST['ai_'.$feat])?1:0;
            $db->prepare("INSERT INTO ai_settings (property_id,feature,enabled,provider,model) VALUES (?,?,?,'openai','gpt-4o-mini') ON DUPLICATE KEY UPDATE enabled=?")->execute([$propertyId,$feat,$enabled,$enabled]);
        }
        setFlash('success','AI settings saved.');
    }
    header('Location: settings.php'); exit;
}
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>⚙️ Settings</h2><p>Building and platform configuration</p></div>

<div class="card">
  <div class="card-header"><span class="card-title">🏢 Building Info</span></div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="property">
    <div class="form-group"><label class="form-label">Building Name</label><input type="text" name="name" class="form-control" value="<?= htmlspecialchars($prop['name']) ?>" required></div>
    <div class="form-group mb-0"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"><?= htmlspecialchars($prop['address']??'') ?></textarea></div>
    <button type="submit" class="btn btn-primary" style="margin-top:14px;">💾 Save</button>
  </form>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">🤖 AI Features (OpenAI)</span></div>
  <div class="alert alert-info" style="margin-bottom:14px;">ℹ️ Connect your OpenAI API key to enable AI-powered features like visitor WhatsApp bot, complaint auto-classification, and announcement drafting.</div>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="action" value="openai">
    <div class="form-group">
      <label class="form-label">OpenAI API Key</label>
      <input type="password" name="openai_api_key" class="form-control" placeholder="sk-..." value="<?= htmlspecialchars($prop['openai_api_key']??'') ?>">
      <div class="form-hint">Get your key at platform.openai.com · Stored securely in your database</div>
    </div>
    <div class="form-section" style="margin-bottom:14px;"><div class="form-section-title">Enable AI Features</div></div>
    <?php foreach (['visitor_bot'=>'🤖 Visitor WhatsApp Bot','complaint_classifier'=>'🔖 Auto-classify Complaints','announcement_draft'=>'✍️ AI Announcement Drafting'] as $feat=>$label): $enabled=!empty($ai[$feat]['enabled']); ?>
    <label style="display:flex;align-items:center;gap:12px;cursor:pointer;padding:10px 0;border-bottom:1px solid var(--border);font-size:0.9rem;font-weight:500;">
      <input type="checkbox" name="ai_<?= $feat ?>" value="1" <?= $enabled?'checked':'' ?> style="width:18px;height:18px;accent-color:var(--primary);">
      <?= $label ?>
    </label>
    <?php endforeach; ?>
    <button type="submit" class="btn btn-primary" style="margin-top:14px;">💾 Save AI Settings</button>
  </form>
</div>

<div class="card" style="background:var(--surface2);">
  <div style="font-size:0.8rem;color:var(--text-3);">
    <strong><?= APP_NAME ?></strong> v<?= APP_VERSION ?><br>
    Property Code: <code><?= htmlspecialchars($prop['property_code']??'') ?></code><br>
    Powered by SLV Group
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
