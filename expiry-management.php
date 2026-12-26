<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php';
require_once __DIR__ . '/core/MenuGate.php';
MenuGate::enforce();
if (empty($_SESSION['expiry_management_csrf'])) $_SESSION['expiry_management_csrf'] = bin2hex(random_bytes(32));
$expiryCanAdjust = MenuGate::allowed('Stock Adjustment');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Expiry Management · OPTMS-RX</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body data-page="expiry-management">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-calendar2-x me-2 text-success"></i>Expiry Management</h1>
            <p class="page-sub">Expired stock quarantine · 30 / 60 / 90-day expiry radar · supplier returns</p>
          </div>
          <div class="ms-auto">
            <button class="btn btn-light-mf" id="emExport"><i class="bi bi-download me-1"></i>Export Report</button>
          </div>
        </div>

        <!-- KPIs -->
        <div class="row g-3 mb-3" id="emKpis"></div>

        <!-- Filter pills -->
        <div class="card-mf p-3 mb-3">
          <div class="mf-segment" id="emFilter">
            <button data-f="all" class="active">All At-Risk</button>
            <button data-f="expired">Expired</button>
            <button data-f="30">≤ 30 Days</button>
            <button data-f="60">≤ 60 Days</button>
            <button data-f="90">≤ 90 Days</button>
          </div>
        </div>

        <!-- Table -->
        <div class="card-mf">
          <div class="card-head">
            <h2 class="card-title"><i class="bi bi-list-ul"></i>Expiry Radar</h2>
            <div class="card-tools"><span class="badge badge-soft-secondary" id="emRowCount"></span></div>
          </div>
          <div class="table-scroll" style="max-height:none">
            <table class="table table-mf">
              <thead>
                <tr>
                  <th>Medicine</th><th>Batch</th><th>Expiry Date</th><th class="text-center">Days Remaining</th>
                  <th class="text-end">Qty</th><th class="text-end">Purchase Value</th><th class="text-end">MRP Value</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody id="emBody"></tbody>
            </table>
          </div>
        </div>

      </main>
    </div>
  </div>

  <div class="modal fade" id="emViewModal" tabindex="-1" aria-labelledby="emViewTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="emViewTitle">Batch details</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" id="emViewBody"></div><div class="modal-footer"><button type="button" class="btn btn-light-mf" data-bs-dismiss="modal">Close</button></div></div></div></div>
  <!-- Return modal -->
  <div class="modal fade" id="emReturnModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-arrow-in-left me-2 text-success"></i>Create Supplier Return</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body" id="emReturnBody"></div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-mf" id="emReturnSave">Create Return Note</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Adjust modal -->
  <div class="modal fade" id="emAdjustModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-mf-sm">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="bi bi-sliders me-2 text-success"></i>Stock Adjustment</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div id="emAdjustBody"></div><div id="emAdjustError" class="small text-danger mt-2" role="alert" hidden></div></div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-warning" id="emCheckHistory" hidden>Close &amp; check history</button><button type="button" class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-mf" id="emAdjustSave">Post Adjustment</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', async () => {
      await MF.boot();
    (function () {
      const MF = window.MF, D = window.MF_DATA;
      const $ = (s) => document.querySelector(s);
      let filter = 'all', currentBatch = null, pending = null, busy = false;
      const canAdjust = <?php echo $expiryCanAdjust ? 'true' : 'false'; ?>, csrf = <?php echo json_encode($_SESSION['expiry_management_csrf'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
      const pendingKey = 'optms-expiry-adjust-pending-v1';

      const atRisk = () => D.batches.filter((b) => typeof b.expiry === 'string' && b.expiry && Number.isFinite(MF.daysTo(b.expiry)) && MF.daysTo(b.expiry) <= 90).sort((a, b) => a.expiry.localeCompare(b.expiry));

      function bucketValue(maxDays, minDays = -99999) {
        return D.batches.reduce((s, b) => {
          const d = MF.daysTo(b.expiry);
          return (d <= maxDays && d > minDays === false ? 0 : 0) + (d <= maxDays ? b.qty * b.purchaseRate : 0) - 0 + s;
        }, 0);
      }
      // cumulative purchase value of stock expiring within N days (incl. expired)
      const within = (days) => D.batches.filter((b) => MF.daysTo(b.expiry) <= days)
        .reduce((s, b) => s + b.qty * b.purchaseRate, 0);
      const expiredValue = () => D.batches.filter((b) => MF.daysTo(b.expiry) < 0)
        .reduce((s, b) => s + b.qty * b.purchaseRate, 0);

      function renderKpis() {
        $('#emKpis').innerHTML = [
          ['Expired Stock', expiredValue(), 'danger', 'x-circle', 'Quarantine & return'],
          ['Expiring in 30 Days', within(30) - expiredValue(), 'danger', 'calendar-x', 'Push sale or return'],
          ['Expiring in 60 Days', within(60) - within(30), 'warning', 'calendar2-week', 'Plan schemes'],
          ['Expiring in 90 Days', within(90) - within(60), 'info', 'calendar3', 'Monitor weekly']
        ].map(([l, v, tone, icon, hint]) => `
          <div class="col-6 col-xl-3"><div class="card-mf kpi-card h-100">
            <div class="kpi-icon tone-${tone}"><i class="bi bi-${icon}"></i></div>
            <div>
              <div class="kpi-label">${l}</div>
              <div class="kpi-value num">${MF.fmt(v)}</div>
              <div class="small-xs text-2">${hint}</div>
            </div>
          </div></div>`).join('');
      }

      function visibleRows() {
        return atRisk().filter((b) => {
          const d = MF.daysTo(b.expiry);
          if (filter === 'expired') return d < 0;
          if (filter === '30') return d >= 0 && d <= 30;
          if (filter === '60') return d > 30 && d <= 60;
          if (filter === '90') return d > 60 && d <= 90;
          return true;
        });
      }

      function render() {
        const rows = visibleRows();
        $('#emRowCount').textContent = rows.length + ' batches · purchase value ' + MF.fmt(rows.reduce((s, b) => s + b.qty * b.purchaseRate, 0));
        $('#emBody').innerHTML = rows.map((b, index) => {
          const m = MF.med(b.medId), d = MF.daysTo(b.expiry);
          const tone = d < 0 ? 'danger' : d <= 30 ? 'danger' : d <= 60 ? 'warning' : 'info';
          return `<tr>
            <td><div class="td-title">${MF.esc(m.name)}</div><div class="td-sub">${MF.esc(m.manufacturer)}</div></td>
            <td class="num td-title">${MF.esc(b.batchNo)}</td>
            <td class="num">${MF.fmtDate(b.expiry)}</td>
            <td class="text-center"><span class="badge badge-soft-${tone}">${d < 0 ? 'Expired ' + Math.abs(d) + 'd ago' : d + ' days'}</span></td>
            <td class="text-end num fw-semibold">${b.qty}</td>
            <td class="text-end num">${MF.fmt(b.qty * b.purchaseRate)}</td>
            <td class="text-end num text-2">${MF.fmt(b.qty * b.mrp)}</td>
            <td class="text-end row-actions" style="white-space:nowrap">
              <button class="btn btn-sm btn-light-mf" data-a="view" data-index="${index}"><i class="bi bi-eye me-1"></i>View</button>
              <button class="btn btn-sm btn-mf-soft" data-a="return" data-index="${index}"><i class="bi bi-box-arrow-in-left me-1"></i>Return</button>
              <button class="btn btn-sm btn-light-mf" data-a="adjust" data-index="${index}" ${canAdjust && !pending ? '' : 'disabled title="Stock Adjustment permission is required or a request is pending"'}><i class="bi bi-sliders me-1"></i>Adjust</button>
            </td>
          </tr>`;
        }).join('') || `<tr><td colspan="8"><div class="empty-state"><i class="bi bi-emoji-smile"></i>No batches in this expiry window.</div></td></tr>`;
        $('#emBody').querySelectorAll('[data-a]').forEach((btn) => btn.addEventListener('click', () => {
          currentBatch = rows[Number(btn.dataset.index)];
          if (!currentBatch) { MF.toast('Batch unavailable. Refresh the page.', 'err', 'Expiry'); return; }
          if (btn.dataset.a === 'view') viewBatch();
          if (btn.dataset.a === 'return') openReturn();
          if (btn.dataset.a === 'adjust') openAdjust();
        }));
      }

      function viewBatch() {
        const b = currentBatch, m = MF.med(b.medId);
        if (!m) { MF.toast('Medicine details unavailable. Refresh the page.', 'err', 'Expiry'); return; }
        $('#emViewTitle').textContent = 'Batch details · ' + String(b.batchNo || '');
        $('#emViewBody').innerHTML = `<div class="row g-3 small">${[['Medicine', m.name], ['Manufacturer', m.manufacturer], ['Expiry', MF.fmtDate(b.expiry)], ['Qty', String(b.qty ?? '—') + ' ' + String(m.unit || '')], ['Reserved', b.reserved ?? '—'], ['Purchase Rate', MF.fmt(b.purchaseRate, 2)], ['MRP', MF.fmt(b.mrp, 2)], ['Purchase Value', MF.fmt(b.qty * b.purchaseRate)], ['Status', MF.batchStatus(b)]].map(([k,v])=>`<div class="col-6"><div class="text-2">${MF.esc(k)}</div><div class="fw-semibold">${MF.esc(v)}</div></div>`).join('')}</div>`;
        bootstrap.Modal.getOrCreateInstance($('#emViewModal')).show();
      }

      function openReturn() {
        window.location.href = 'purchase-return.php';
      }

      function lockAdjustment(on) {
        const fields = $('#emAdjustFields'); if (fields) fields.disabled = on;
        $('#emAdjustModal').querySelectorAll('[data-bs-dismiss="modal"]').forEach(x => x.disabled = on);
      }
      function clearPending() { pending = null; try { sessionStorage.removeItem(pendingKey); } catch (_) {} $('#emCheckHistory').hidden = true; }
      function openAdjust() {
        if (!canAdjust || pending) return;
        const b = currentBatch, m = b && MF.med(b.medId);
        if (!m || !Number(b.id) || !Number(b.medId)) { MF.toast('Batch or medicine details are unavailable.', 'err', 'Adjustment'); return; }
        $('#emAdjustError').hidden = true; $('#emAdjustSave').disabled = false; $('#emAdjustSave').textContent = 'Post Adjustment'; $('#emCheckHistory').hidden = true;
        $('#emAdjustBody').innerHTML = `<fieldset id="emAdjustFields"><p class="small text-2">Remove whole sale units only. Reserved units cannot be removed. Loose stock is unchanged.</p><div class="mb-2"><label class="form-label">Batch</label><input class="form-control" value="${MF.esc(m.name)} · ${MF.esc(b.batchNo)} · Qty ${MF.esc(b.qty)}" readonly></div><div class="mb-2"><label class="form-label" for="emAdjQty">Quantity to remove</label><input type="number" class="form-control" id="emAdjQty" min="1" max="2147483647" step="1"></div><div><label class="form-label" for="emAdjReason">Reason</label><select class="form-select" id="emAdjReason"><option value="Expired Write-off">Expired Write-off</option><option value="Damage">Damage</option><option value="Theft / Loss">Theft / Loss</option><option value="Stock Recount">Stock Recount</option><option value="Other">Other</option></select></div><div class="mt-2"><label class="form-label" for="emAdjNotes">Notes (optional)</label><input class="form-control" id="emAdjNotes" maxlength="255"></div></fieldset>`;
        lockAdjustment(false); bootstrap.Modal.getOrCreateInstance($('#emAdjustModal')).show();
      }
      function resumePending() {
        if (!pending || !canAdjust) return;
        $('#emAdjustBody').innerHTML = `<p>An earlier adjustment may have been saved. Retry the same request or check history before making a new adjustment.</p><p class="small text-2">Medicine #${Number(pending.medicine_id)} · Batch #${Number(pending.batch_id)} · Change ${Number(pending.qty_change)}</p>`;
        $('#emAdjustError').hidden = false; $('#emAdjustError').textContent = pending.csrf === csrf ? 'The previous result is uncertain.' : 'The original session has changed. Check the original account’s adjustment history; do not retry here.';
        $('#emCheckHistory').hidden = false; $('#emAdjustSave').textContent = 'Retry same request'; $('#emAdjustSave').disabled = pending.csrf !== csrf; lockAdjustment(true);
        bootstrap.Modal.getOrCreateInstance($('#emAdjustModal')).show();
      }
      $('#emCheckHistory').addEventListener('click', () => { if (busy || !pending) return; if (!window.confirm('This adjustment may already have been saved. Check adjustment history before making another. Clear this pending retry and open history?')) return; clearPending(); window.location.href = 'stock-adjustment.php'; });
      $('#emAdjustModal').addEventListener('hide.bs.modal', e => { if (busy || pending) e.preventDefault(); });
      window.addEventListener('beforeunload', e => { if (pending) { e.preventDefault(); e.returnValue = ''; } });
      $('#emAdjustSave').addEventListener('click', async () => {
        if (busy || !canAdjust || (pending && pending.csrf !== csrf)) return;
        const error = $('#emAdjustError'), retry = !!pending; error.hidden = true;
        if (!pending) {
          const raw = $('#emAdjQty').value.trim(), reason = $('#emAdjReason').value, notes = $('#emAdjNotes').value.trim(), b = currentBatch;
          if (!b || !/^\d+$/.test(raw) || Number(raw) < 1 || Number(raw) > 2147483647) { error.textContent = 'Enter a positive whole quantity.'; error.hidden = false; return; }
          if (Number(raw) > Math.max(0, Number(b.qty) - Number(b.reserved || 0))) { error.textContent = 'Quantity exceeds the unreserved stock shown. Refresh before retrying.'; error.hidden = false; return; }
          if (!window.crypto || !crypto.getRandomValues) { error.textContent = 'Secure request creation is unavailable.'; error.hidden = false; return; }
          const key = Array.from(crypto.getRandomValues(new Uint8Array(32)), n => n.toString(16).padStart(2,'0')).join('');
          pending = {csrf, medicine_id:Number(b.medId), batch_id:Number(b.id), qty_change:-Number(raw), reason, notes, request_key:key};
          try { sessionStorage.setItem(pendingKey, JSON.stringify(pending)); } catch (_) { pending = null; error.textContent = 'Session storage is required for safe retries.'; error.hidden = false; return; }
        }
        busy = true; lockAdjustment(true); $('#emAdjustSave').disabled = true;
        try {
          const res = await fetch(MF.Api.base + '/expiry-management-adjust.php', {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'fetch'},body:JSON.stringify(pending)}); let body = null; try { body = await res.json(); } catch (_) {}
          if (res.ok && body && body.ok) { clearPending(); busy = false; lockAdjustment(false); bootstrap.Modal.getInstance($('#emAdjustModal')).hide(); MF.toast('Stock adjustment saved.', 'success', 'Adjustment'); try { await MF.rehydrate(); renderKpis(); render(); } catch (_) { $('#emBody').innerHTML = '<tr><td colspan="8">Saved, but stock could not refresh. Reload the page.</td></tr>'; MF.toast('Saved; reload the page before making another adjustment.', 'warn', 'Adjustment'); } return; }
          if ([400,401,403,405,422].includes(res.status) && body && body.ok === false && !retry) { clearPending(); lockAdjustment(false); error.textContent = body.error || 'Adjustment rejected.'; error.hidden = false; return; }
          throw Error((body && body.error ? body.error + ' ' : '') + 'The result may be uncertain. Retry the same request or check history.');
        } catch (e) { error.textContent = e.message || 'Result uncertain. Retry the same request.'; error.hidden = false; $('#emCheckHistory').hidden = false; }
        finally { busy = false; $('#emAdjustSave').disabled = !!pending && pending.csrf !== csrf; $('#emAdjustSave').textContent = pending ? 'Retry same request' : 'Post Adjustment'; }
      });
      try { const saved = JSON.parse(sessionStorage.getItem(pendingKey) || 'null'); if (saved && /^[a-f0-9]{64}$/.test(String(saved.request_key || '')) && Number.isInteger(saved.medicine_id) && Number.isInteger(saved.batch_id) && Number.isInteger(saved.qty_change) && saved.qty_change < 0) { pending = saved; resumePending(); } } catch (_) {}

      $('#emFilter').querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
        $('#emFilter').querySelectorAll('button').forEach((x) => x.classList.remove('active'));
        b.classList.add('active'); filter = b.dataset.f; render();
      }));

      $('#emExport').addEventListener('click', () => MF.exportCSV('expiry-report.csv',
        ['Medicine', 'Batch', 'Expiry', 'Days', 'Qty', 'Purchase Value', 'MRP Value'],
        atRisk().map((b) => { const m = MF.med(b.medId); return [m.name, b.batchNo, b.expiry, MF.daysTo(b.expiry), b.qty, Math.round(b.qty * b.purchaseRate), Math.round(b.qty * b.mrp)]; })));

      renderKpis(); render();
    })();
    });
  </script>
</body>
</html>
