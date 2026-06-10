<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['manager','superadmin']);
$db         = getDB();
$propertyId = currentPropertyId();

$filter    = $_GET['filter'] ?? 'today';
$dateFrom  = $_GET['from']   ?? date('Y-m-d');
$dateTo    = $_GET['to']     ?? date('Y-m-d');
$search    = trim($_GET['q'] ?? '');
$export    = !empty($_GET['export']);

$where  = "v.property_id = ?";
$params = [$propertyId];
if ($filter === 'today')  { $where .= " AND v.visit_date = CURDATE()"; }
elseif ($filter === 'week')  { $where .= " AND v.visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)"; }
elseif ($filter === 'range') { $where .= " AND v.visit_date BETWEEN ? AND ?"; $params[] = $dateFrom; $params[] = $dateTo; }
if ($search) { $where .= " AND v.full_name LIKE ?"; $params[] = "%$search%"; }

$stmt = $db->prepare("SELECT v.approval_code, v.full_name, v.visitor_type, v.mobile, v.vehicle_no, v.company_name, v.purpose, v.visit_date, v.expected_arrival, v.status, u.unit_no, u.block, vc.checked_in_at, vc.checked_out_at, g.full_name AS guard_name FROM visitors v LEFT JOIN units u ON v.unit_id = u.id LEFT JOIN visitor_checkins vc ON v.id = vc.visitor_id LEFT JOIN users g ON vc.checked_in_by = g.id WHERE $where ORDER BY v.visit_date DESC, v.created_at DESC");
$stmt->execute($params);
$rows = $stmt->fetchAll();

if ($export) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="visitor_report_' . date('Ymd') . '.csv"');
    $f = fopen('php://output', 'w');
    fputcsv($f, ['Pass Code','Visitor Name','Type','Mobile','Vehicle','Company','Purpose','Visit Date','Arrival','Status','Block','Unit','Checked In','Checked Out','Guard']);
    foreach ($rows as $r) {
        fputcsv($f, [$r['approval_code'],$r['full_name'],$r['visitor_type'],$r['mobile'],$r['vehicle_no'],$r['company_name'],$r['purpose'],$r['visit_date'],$r['expected_arrival'],$r['status'],$r['block'],$r['unit_no'],$r['checked_in_at'],$r['checked_out_at'],$r['guard_name']]);
    }
    fclose($f);
    exit;
}

$pageName  = 'Reports';
$pageTitle = 'Visitor Reports';
$activeNav = 'reports';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><h2>📊 Visitor Reports</h2><p>Export and analyse visitor data</p></div>

<div class="card">
  <form method="GET">
    <div class="form-group">
      <label class="form-label">Date Range</label>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div><label class="form-label text-xs">From</label><input type="date" name="from" class="form-control" value="<?= $dateFrom ?>"></div>
        <div><label class="form-label text-xs">To</label><input type="date" name="to" class="form-control" value="<?= $dateTo ?>"></div>
      </div>
    </div>
    <input type="hidden" name="filter" value="range">
    <div style="display:flex;gap:8px;">
      <button type="submit" class="btn btn-secondary" style="flex:1;">🔍 Preview</button>
      <button type="submit" name="export" value="1" class="btn btn-primary" style="flex:1;">📥 Export CSV</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header"><span class="card-title">Quick Exports</span></div>
  <div style="display:flex;flex-direction:column;gap:8px;">
    <a href="?filter=today&export=1" class="btn btn-outline btn-block">📅 Today's Visitor Log</a>
    <a href="?filter=week&export=1"  class="btn btn-outline btn-block">📅 Last 7 Days</a>
  </div>
</div>

<div style="margin-bottom:12px;font-size:0.85rem;color:var(--text-3);"><?= count($rows) ?> records in preview</div>

<div style="overflow-x:auto;">
<table style="width:100%;border-collapse:collapse;font-size:0.82rem;">
  <thead>
    <tr style="background:var(--purple-50);color:var(--purple-700);">
      <th style="padding:10px 12px;text-align:left;border-bottom:2px solid var(--border);font-family:'Plus Jakarta Sans',sans-serif;">Code</th>
      <th style="padding:10px 12px;text-align:left;border-bottom:2px solid var(--border);font-family:'Plus Jakarta Sans',sans-serif;">Visitor</th>
      <th style="padding:10px 12px;text-align:left;border-bottom:2px solid var(--border);font-family:'Plus Jakarta Sans',sans-serif;">Unit</th>
      <th style="padding:10px 12px;text-align:left;border-bottom:2px solid var(--border);font-family:'Plus Jakarta Sans',sans-serif;">Date</th>
      <th style="padding:10px 12px;text-align:left;border-bottom:2px solid var(--border);font-family:'Plus Jakarta Sans',sans-serif;">Status</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($rows as $r):
      $sc = match($r['status']) { 'approved'=>'badge-purple','checked_in'=>'badge-green','checked_out'=>'badge-gray','cancelled'=>'badge-red',default=>'badge-gray' };
    ?>
    <tr style="border-bottom:1px solid var(--border);">
      <td style="padding:9px 12px;font-family:monospace;font-weight:600;color:var(--primary);"><?= htmlspecialchars($r['approval_code']) ?></td>
      <td style="padding:9px 12px;"><?= htmlspecialchars($r['full_name']) ?></td>
      <td style="padding:9px 12px;"><?= htmlspecialchars('Blk '.$r['block'].' '.$r['unit_no']) ?></td>
      <td style="padding:9px 12px;"><?= date('d/m/Y',strtotime($r['visit_date'])) ?></td>
      <td style="padding:9px 12px;"><span class="badge <?= $sc ?>"><?= ucfirst(str_replace('_',' ',$r['status'])) ?></span></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
