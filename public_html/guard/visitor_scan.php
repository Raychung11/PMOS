<?php
// ============================================================
// BuildingOps — Guard: Scan / Search Visitor Pass
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
requireLogin(['guard']);

$db         = getDB();
$propertyId = currentPropertyId();
$pageName   = 'Scan Pass';
$pageTitle  = 'Scan Visitor Pass';
$activeNav  = 'scan';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <h2>📷 Verify Visitor</h2>
  <p>Scan QR code or enter the pass code</p>
</div>

<!-- TAB BAR -->
<div class="tab-bar" id="scan-tabs">
  <button class="tab-btn active" onclick="showTab('qr')">📷 QR Scan</button>
  <button class="tab-btn" onclick="showTab('code')">🔢 Enter Code</button>
  <button class="tab-btn" onclick="showTab('search')">🔍 Search</button>
</div>

<!-- QR SCAN TAB -->
<div id="tab-qr">
  <div class="card" style="text-align:center; padding:24px 16px;">
    <div style="margin-bottom:16px;">
      <div id="reader" style="width:100%; max-width:280px; margin:0 auto; border-radius:var(--radius); overflow:hidden; background:#000; aspect-ratio:1;"></div>
    </div>
    <div id="qr-status" class="alert alert-info" style="display:none;"></div>
    <p class="text-sm text-muted">Point camera at visitor's QR code</p>
    <button id="start-scan-btn" onclick="startScan()" class="btn btn-primary" style="margin-top:12px;">
      📷 Start Camera
    </button>
    <button id="stop-scan-btn" onclick="stopScan()" class="btn btn-secondary" style="margin-top:12px; display:none;">
      ⏹️ Stop Camera
    </button>
  </div>
</div>

<!-- CODE ENTRY TAB -->
<div id="tab-code" style="display:none;">
  <div class="card">
    <div class="form-group">
      <label class="form-label">Enter 6-Character Pass Code</label>
      <input type="text" id="code-input" class="form-control"
             placeholder="e.g. AB3X7K"
             maxlength="10"
             style="text-transform:uppercase; font-size:1.5rem; font-weight:700; letter-spacing:0.15em; text-align:center; font-family:'Plus Jakarta Sans',sans-serif;"
             oninput="this.value=this.value.toUpperCase()">
    </div>
    <button onclick="searchByCode()" class="btn btn-primary btn-block btn-lg">
      🔍 Find Pass
    </button>
  </div>
</div>

<!-- SEARCH TAB -->
<div id="tab-search" style="display:none;">
  <div class="card">
    <div class="form-group">
      <label class="form-label">Search by Name / Phone / Plate No.</label>
      <input type="text" id="search-input" class="form-control" placeholder="e.g. Ahmad, 012345, WKL1234"
             oninput="liveSearch(this.value)">
    </div>
    <div id="search-results"></div>
  </div>
</div>

<!-- RESULT AREA -->
<div id="visitor-result" style="display:none; margin-top:16px;"></div>

<!-- html5-qrcode library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let html5QrCode = null;
let searchTimer = null;

// ── Tab switching
function showTab(name) {
  ['qr','code','search'].forEach(t => {
    document.getElementById('tab-' + t).style.display = t === name ? 'block' : 'none';
  });
  document.querySelectorAll('#scan-tabs .tab-btn').forEach((btn, i) => {
    btn.classList.toggle('active', ['qr','code','search'][i] === name);
  });
  if (name !== 'qr') stopScan();
}

// ── QR Scan
function startScan() {
  html5QrCode = new Html5Qrcode("reader");
  html5QrCode.start(
    { facingMode: "environment" },
    { fps: 10, qrbox: { width: 220, height: 220 } },
    onScanSuccess
  ).then(() => {
    document.getElementById('start-scan-btn').style.display = 'none';
    document.getElementById('stop-scan-btn').style.display  = 'inline-flex';
  }).catch(err => {
    setQRStatus('danger', '❌ Camera error: ' + err);
  });
}

function stopScan() {
  if (html5QrCode) {
    html5QrCode.stop().catch(() => {}).then(() => {
      document.getElementById('start-scan-btn').style.display = 'inline-flex';
      document.getElementById('stop-scan-btn').style.display  = 'none';
    });
    html5QrCode = null;
  }
}

function onScanSuccess(decodedText) {
  stopScan();
  setQRStatus('info', '⏳ Verifying...');
  // decodedText is a URL like: /api/visitor_verify.php?token=xxx
  const url = new URL(decodedText);
  const token = url.searchParams.get('token');
  if (token) {
    fetchVisitorByToken(token);
  } else {
    setQRStatus('danger', '❌ Invalid QR code. Not a BuildingOps pass.');
  }
}

function setQRStatus(type, msg) {
  const el = document.getElementById('qr-status');
  el.style.display = 'flex';
  el.className = 'alert alert-' + type;
  el.innerHTML = msg;
}

// ── Code Search
function searchByCode() {
  const code = document.getElementById('code-input').value.trim().toUpperCase();
  if (code.length < 4) { alert('Please enter the pass code.'); return; }
  fetchVisitor('code', code);
}

// ── Live Search
let searchTimeout;
function liveSearch(query) {
  clearTimeout(searchTimeout);
  if (query.length < 2) { document.getElementById('search-results').innerHTML = ''; return; }
  searchTimeout = setTimeout(() => fetchVisitor('search', query), 400);
}

// ── Token lookup
function fetchVisitorByToken(token) {
  fetchVisitor('token', token);
}

// ── Main fetch
function fetchVisitor(type, value) {
  const params = new URLSearchParams({ type, value, property_id: '<?= $propertyId ?>' });
  fetch('<?= APP_URL ?>/api/visitor_search.php?' + params)
    .then(r => r.json())
    .then(data => {
      if (type === 'search') {
        renderSearchResults(data);
      } else {
        renderVisitorCard(data);
      }
    })
    .catch(() => renderError('Network error. Please try again.'));
}

function renderSearchResults(data) {
  const el = document.getElementById('search-results');
  if (!data.length) { el.innerHTML = '<p class="text-muted text-sm" style="padding:12px 0;">No visitors found.</p>'; return; }
  el.innerHTML = data.map(v => `
    <div onclick="loadVisitor(${v.id})" class="list-item" style="cursor:pointer;">
      <div class="li-icon">${v.visitor_type === 'contractor' ? '🔧' : v.visitor_type === 'delivery' ? '📦' : '👤'}</div>
      <div class="li-body">
        <div class="li-title">${escHtml(v.full_name)}</div>
        <div class="li-sub">${escHtml(v.unit_no || '')} · ${escHtml(v.visit_date)}</div>
      </div>
      <div class="li-right"><span class="badge badge-purple">${escHtml(v.approval_code)}</span></div>
    </div>
  `).join('');
}

function loadVisitor(id) {
  fetchVisitor('id', id);
  document.getElementById('tab-search').style.display = 'none';
}

function renderVisitorCard(data) {
  const result = document.getElementById('visitor-result');
  if (data.error) {
    result.style.display = 'block';
    result.innerHTML = `<div class="alert alert-danger">❌ ${escHtml(data.error)}</div>`;
    if (document.getElementById('qr-status')) setQRStatus('danger', '❌ ' + data.error);
    return;
  }

  const v = data.visitor;
  const isBlacklisted = data.blacklisted;
  const canCheckin    = v.status === 'approved';
  const canCheckout   = v.status === 'checked_in';
  const statusColors  = { approved:'var(--primary)', checked_in:'var(--success)', checked_out:'#6b7280', cancelled:'var(--danger)', expired:'#6b7280', rejected:'var(--danger)' };
  const col = statusColors[v.status] || '#666';

  result.style.display = 'block';
  result.scrollIntoView({ behavior: 'smooth', block: 'start' });

  const checkinHtml = data.checkin ? `
    <div class="pass-info-row"><span class="pir-label">✅ Checked In</span><span class="pir-value">${data.checkin.checked_in_at_fmt}</span></div>
    ${data.checkin.checked_out_at_fmt ? `<div class="pass-info-row"><span class="pir-label">🚪 Checked Out</span><span class="pir-value">${data.checkin.checked_out_at_fmt}</span></div>` : ''}
  ` : '';

  result.innerHTML = `
    ${isBlacklisted ? `<div class="alert alert-danger" style="animation:pulse-danger 1s ease-in-out 3;">🚫 WARNING: This visitor is on the BLACKLIST! Reason: ${escHtml(isBlacklisted.reason)}</div>` : ''}
    <div class="verify-card ${canCheckin ? 'verified' : ''} ${isBlacklisted ? 'blacklisted' : ''}" style="margin-bottom:16px;">
      <div class="verify-card-header ${canCheckin ? 'success-bg' : isBlacklisted ? 'danger-bg' : 'purple-bg'}">
        <div style="font-size:2rem;">${v.visitor_type === 'contractor' ? '🔧' : v.visitor_type === 'delivery' ? '📦' : '👤'}</div>
        <div style="flex:1;">
          <div style="font-weight:800; font-size:1.05rem; font-family:'Plus Jakarta Sans',sans-serif;">${escHtml(v.full_name)}</div>
          ${v.company_name ? `<div class="text-sm text-muted">${escHtml(v.company_name)}</div>` : ''}
          <span style="display:inline-block; margin-top:4px; font-size:0.72rem; font-weight:700; color:${col}; background:${col}18; padding:2px 10px; border-radius:10px;">${v.status.replace('_',' ').toUpperCase()}</span>
        </div>
      </div>
      <div style="padding:16px;">
        <div class="pass-info">
          <div class="pass-info-row"><span class="pir-label">🏠 Unit</span><span class="pir-value">Block ${escHtml(v.block || '?')} · ${escHtml(v.unit_no || '?')}</span></div>
          <div class="pass-info-row"><span class="pir-label">👤 Resident</span><span class="pir-value">${escHtml(v.resident_name || '')}</span></div>
          <div class="pass-info-row"><span class="pir-label">📅 Visit Date</span><span class="pir-value">${escHtml(v.visit_date_fmt)}</span></div>
          ${v.expected_arrival ? `<div class="pass-info-row"><span class="pir-label">🕐 Arrival</span><span class="pir-value">${escHtml(v.expected_arrival_fmt)}</span></div>` : ''}
          ${v.vehicle_no ? `<div class="pass-info-row"><span class="pir-label">🚗 Vehicle</span><span class="pir-value">${escHtml(v.vehicle_no)}</span></div>` : ''}
          ${v.mobile ? `<div class="pass-info-row"><span class="pir-label">📞 Mobile</span><span class="pir-value">${escHtml(v.mobile)}</span></div>` : ''}
          ${v.purpose ? `<div class="pass-info-row"><span class="pir-label">📝 Purpose</span><span class="pir-value">${escHtml(v.purpose)}</span></div>` : ''}
          ${v.num_visitors > 1 ? `<div class="pass-info-row"><span class="pir-label">👥 Persons</span><span class="pir-value">${v.num_visitors}</span></div>` : ''}
          ${v.tools_carried ? `<div class="pass-info-row"><span class="pir-label">🔧 Tools</span><span class="pir-value">${escHtml(v.tools_carried)}</span></div>` : ''}
          ${checkinHtml}
        </div>

        <div style="margin-top:14px; display:flex; flex-direction:column; gap:8px;">
          ${canCheckin && !isBlacklisted ? `<button onclick="doCheckin(${v.id})" class="btn btn-success btn-block btn-lg">✅ Approve Entry & Check In</button>` : ''}
          ${canCheckout ? `<button onclick="doCheckout(${v.id})" class="btn btn-primary btn-block btn-lg">🚪 Check Out</button>` : ''}
          ${isBlacklisted ? `<div class="btn btn-danger btn-block" style="cursor:default;">🚫 ENTRY DENIED — Blacklisted</div>` : ''}
          ${!canCheckin && !canCheckout && !isBlacklisted ? `<div class="alert alert-warning" style="margin:0;">⚠️ This pass cannot be used for entry (status: ${v.status}).</div>` : ''}
          <button onclick="addRemark(${v.id})" class="btn btn-outline btn-block">📝 Add Guard Remark</button>
        </div>
      </div>
    </div>
  `;
}

function doCheckin(visitorId) {
  if (!confirm('Confirm visitor entry?')) return;
  postAction('<?= APP_URL ?>/api/visitor_checkin.php', { visitor_id: visitorId })
    .then(r => r.json())
    .then(data => {
      if (data.success) { fetchVisitor('id', visitorId); }
      else { alert('Error: ' + (data.error || 'Unknown error')); }
    });
}

function doCheckout(visitorId) {
  if (!confirm('Confirm visitor exit?')) return;
  postAction('<?= APP_URL ?>/api/visitor_checkout.php', { visitor_id: visitorId })
    .then(r => r.json())
    .then(data => {
      if (data.success) { fetchVisitor('id', visitorId); }
      else { alert('Error: ' + (data.error || 'Unknown error')); }
    });
}

function addRemark(visitorId) {
  const remark = prompt('Enter remark for this visitor:');
  if (!remark) return;
  postAction('<?= APP_URL ?>/api/visitor_remark.php', { visitor_id: visitorId, remark })
    .then(r => r.json())
    .then(data => { if (data.success) alert('Remark saved.'); });
}

function postAction(url, body) {
  body.csrf_token = '<?= csrfToken() ?>';
  return fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
}

function renderError(msg) {
  const result = document.getElementById('visitor-result');
  result.style.display = 'block';
  result.innerHTML = `<div class="alert alert-danger">❌ ${escHtml(msg)}</div>`;
}

function escHtml(str) {
  if (!str && str !== 0) return '';
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
