<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php'; // redirects to /login.php if not logged in
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Batch Management · MediFlow ERP</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .bm-footer { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:15px; border-top:1px solid #eaf0ed; }
    .bm-page-controls { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
    .bm-page-btn { min-width:34px; height:34px; border:1px solid #dce7e3; border-radius:8px; background:#fff; color:#49615a; font-size:12px; font-weight:650; }
    .bm-page-btn:hover:not(:disabled) { background:#eef8f4; color:#087e68; }
    .bm-page-btn[aria-current="page"] { background:#118b73; color:#fff; border-color:#118b73; }
    .bm-page-btn:disabled { opacity:.45; cursor:not-allowed; }
    .bm-page-ellipsis { color:#85928e; padding:0 3px; }
    .bm-per-page { width:auto; min-width:75px; border-color:#dce7e3; font-size:12px; }
  </style>
</head>
<body data-page="batch-management">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-collection me-2 text-success"></i>Batch Management</h1>
            <p class="page-sub" id="bmCount"></p>
          </div>
          <div class="ms-auto d-flex gap-2">
            <button class="btn btn-light-mf" id="bmExport"><i class="bi bi-download me-1"></i>Export CSV</button>
            <a class="btn btn-mf" href="expiry-management.php"><i class="bi bi-calendar2-x me-1"></i>Expiry Center</a>
          </div>
        </div>

        <!-- Summary chips -->
        <div class="row g-3 mb-3" id="bmKpis"></div>

        <!-- Filters -->
        <div class="card-mf p-3 mb-3">
          <div class="row g-2">
            <div class="col-md-3">
              <div class="input-group"><span class="input-group-text"><i class="bi bi-search"></i></span>
              <input class="form-control" id="bmSearch" placeholder="Medicine or batch no…"></div>
            </div>
            <div class="col-6 col-md-3"><select class="form-select" id="bmMfg"><option value="">All Manufacturers</option></select></div>
            <div class="col-6 col-md-2">
              <select class="form-select" id="bmStatus">
                <option value="">All Status</option>
                <option>Active</option><option>Low Stock</option><option>Near Expiry</option><option>Expired</option><option>Expiry not recorded</option>
              </select>
            </div>
            <div class="col-6 col-md-2"><input type="month" class="form-control" id="bmExpMonth" title="Filter by expiry month"></div>
            <div class="col-6 col-md-2 d-flex gap-2">
              <select class="form-select" id="bmSort">
                <option value="expiry">Sort: Expiry ↑</option>
                <option value="qty">Sort: Qty ↓</option>
                <option value="value">Sort: Value ↓</option>
              </select>
            </div>
          </div>
        </div>

        <div class="card-mf">
          <div class="table-scroll" style="max-height:none">
            <table class="table table-mf">
              <thead>
                <tr>
                  <th>Medicine</th><th>Batch No</th><th>Manufacturer</th><th>Purchase Date</th><th>Expiry Date</th>
                  <th class="text-end">Purchase Rate</th><th class="text-end">MRP</th>
                  <th class="text-end">Current Qty</th><th class="text-end">Reserved</th><th>Status</th><th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody id="bmBody"></tbody>
            </table>
          </div>
          <div class="bm-footer">
            <span class="text-2 small" id="bmPageInfo"></span>
            <div class="bm-page-controls"><label for="bmPerPage" class="small text-2">Rows per page</label><select id="bmPerPage" class="form-select form-select-sm bm-per-page"><option value="15">15</option><option value="30">30</option><option value="50">50</option><option value="100">100</option></select>
              <nav class="d-flex align-items-center gap-1" aria-label="Batch ledger pages"><button type="button" class="bm-page-btn" id="bmPrev" aria-label="Previous page"><i class="bi bi-chevron-left"></i></button><span id="bmPager" class="d-flex align-items-center gap-1"></span><button type="button" class="bm-page-btn" id="bmNext" aria-label="Next page"><i class="bi bi-chevron-right"></i></button></nav>
            </div>
          </div>
        </div>

      </main>
    </div>
  </div>

  <!-- Batch detail modal -->
  <div class="modal fade" id="bmDetailModal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Batch Details</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body" id="bmDetailBody"></div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Close</button>
          <button class="btn btn-mf-soft" id="bmDetailReturn"><i class="bi bi-box-arrow-in-left me-1"></i>Create Return</button>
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
      const state = { search: '', mfg: '', status: '', expMonth: '', sort: 'expiry', page: 1, per: 15 };

      D.manufacturers.forEach((m) => $('#bmMfg').insertAdjacentHTML('beforeend', `<option>${m}</option>`));

      function expiryISO(value) {
        const iso = typeof value === 'string' ? value.trim().slice(0, 10) : '';
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
        const d = new Date(iso + 'T00:00:00Z');
        return Number.isFinite(d.getTime()) && d.toISOString().slice(0, 10) === iso ? iso : '';
      }
      function statusOf(b) { const iso = expiryISO(b.expiry); return iso ? MF.batchStatus({...b, expiry: iso}) : 'Expiry not recorded'; }
      function daysRemaining(b) {
        const iso = expiryISO(b.expiry); if (!iso) return 'Not recorded';
        const days = MF.daysTo(iso); if (!Number.isFinite(days)) return 'Unavailable';
        return days < 0 ? 'Expired ' + Math.abs(days) + ' days ago' : days + ' days';
      }

      function filtered() {
        const q = state.search.toLowerCase();
        let list = D.batches.filter((b) => {
          const m = MF.med(b.medId);
          if (q && !(m.name.toLowerCase().includes(q) || b.batchNo.toLowerCase().includes(q))) return false;
          if (state.mfg && m.manufacturer !== state.mfg) return false;
          if (state.status && statusOf(b) !== state.status) return false;
          if (state.expMonth && !expiryISO(b.expiry).startsWith(state.expMonth)) return false;
          return true;
        });
        if (state.sort === 'expiry') list.sort((a, b) => { const x = expiryISO(a.expiry), y = expiryISO(b.expiry); return x && y ? x.localeCompare(y) : x ? -1 : y ? 1 : 0; });
        if (state.sort === 'qty') list.sort((a, b) => b.qty - a.qty);
        if (state.sort === 'value') list.sort((a, b) => b.qty * b.purchaseRate - a.qty * a.purchaseRate);
        return list;
      }

      function renderKpis() {
        const counts = { Active: 0, 'Low Stock': 0, 'Near Expiry': 0, Expired: 0 };
        D.batches.forEach((b) => { const status = statusOf(b); if (Object.prototype.hasOwnProperty.call(counts, status)) counts[status]++; });
        $('#bmKpis').innerHTML = [
          ['Active', counts.Active, 'success', 'check-circle'],
          ['Low Stock', counts['Low Stock'], 'warning', 'exclamation-triangle'],
          ['Near Expiry', counts['Near Expiry'], 'warning', 'calendar-x'],
          ['Expired', counts.Expired, 'danger', 'x-circle']
        ].map(([l, v, tone, icon]) => `
          <div class="col-6 col-xl-3"><div class="card-mf kpi-card">
            <div class="kpi-icon tone-${tone}"><i class="bi bi-${icon}"></i></div>
            <div><div class="kpi-label">${l} Batches</div><div class="kpi-value num">${v}</div></div>
          </div></div>`).join('');
      }

      function pageItems(page, pages) {
        const selected = [...new Set([1, 2, pages, page - 1, page, page + 1].filter(n => n >= 1 && n <= pages))].sort((a, b) => a - b);
        const result = []; selected.forEach((n, i) => { if (i && n - selected[i - 1] > 1) result.push(null); result.push(n); }); return result;
      }
      function render() {
        const list = filtered();
        const pages = Math.max(1, Math.ceil(list.length / state.per));
        state.page = Math.min(state.page, pages);
        const slice = list.slice((state.page - 1) * state.per, state.page * state.per);
        $('#bmCount').textContent = `${D.batches.length} batches across ${D.medicines.length} medicines · FEFO selling enabled`;
        $('#bmBody').innerHTML = slice.map((b, index) => {
          const m = MF.med(b.medId);
          return `<tr>
            <td><div class="td-title">${MF.esc(m.name)}</div><div class="td-sub">${MF.esc(m.composition)}</div></td>
            <td class="num td-title">${MF.esc(b.batchNo)}</td>
            <td>${MF.esc(m.manufacturer)}</td>
            <td class="num">${MF.fmtDate(b.purchaseDate)}</td>
            <td class="num">${expiryISO(b.expiry) ? MF.fmtMonthYear(expiryISO(b.expiry)) : 'Not recorded'}</td>
            <td class="text-end num">${MF.fmt(b.purchaseRate, 2)}</td>
            <td class="text-end num">${MF.fmt(b.mrp, 2)}</td>
            <td class="text-end num fw-semibold">${b.qty}</td>
            <td class="text-end num text-2">${b.reserved}</td>
            <td>${MF.statusBadge(statusOf(b))}</td>
            <td class="text-end row-actions">
              <button type="button" class="btn btn-icon btn-light-mf" data-batch-index="${index}" title="View batch details" aria-label="View batch details for ${MF.esc(b.batchNo)}"><i class="bi bi-eye"></i></button>
            </td>
          </tr>`;
        }).join('') || `<tr><td colspan="11"><div class="empty-state"><i class="bi bi-collection"></i>No batches match the filters.</div></td></tr>`;

        $('#bmPageInfo').textContent = `Showing ${slice.length ? (state.page - 1) * state.per + 1 : 0}–${(state.page - 1) * state.per + slice.length} of ${list.length} batches`;
        $('#bmPager').innerHTML = pageItems(state.page, pages).map(n => n === null ? '<span class="bm-page-ellipsis">…</span>' : `<button type="button" class="bm-page-btn" data-pg="${n}" aria-label="Page ${n}" ${n === state.page ? 'aria-current="page"' : ''}>${n}</button>`).join('');
        $('#bmPrev').disabled = state.page <= 1; $('#bmNext').disabled = state.page >= pages;
        $('#bmBody').querySelectorAll('[data-batch-index]').forEach((button) => button.addEventListener('click', () => {
          const batch = slice[Number(button.dataset.batchIndex)];
          if (!batch) { MF.toast('Batch details are no longer available. Refresh the page.', 'err', 'Batch'); return; }
          openDetail(batch);
        }));
      }

      let detailBatch = null;
      function openDetail(b) {
        if (!b) { MF.toast('Batch details are no longer available. Refresh the page.', 'err', 'Batch'); return; }
        detailBatch = b;
        const m = MF.med(b.medId);
        if (!m) { MF.toast('The medicine for this batch is unavailable. Refresh the page.', 'err', 'Batch'); return; }
        $('#bmDetailBody').innerHTML = `
          <div class="d-flex align-items-center gap-3 mb-3">
            <div class="kpi-icon tone-primary"><i class="bi bi-collection"></i></div>
            <div>
              <h6 class="fw-bold mb-0 num">${MF.esc(b.batchNo)}</h6>
              <div class="text-2 small">${MF.esc(m.name)} · ${MF.esc(m.manufacturer)}</div>
            </div>
            <div class="ms-auto">${MF.statusBadge(statusOf(b))}</div>
          </div>
          <div class="row g-3">
            ${[['Purchase Date', MF.fmtDate(b.purchaseDate)], ['Expiry Date', expiryISO(b.expiry) ? MF.fmtMonthYear(expiryISO(b.expiry)) : 'Not recorded'],
               ['Days Remaining', daysRemaining(b)],
               ['Current Qty', MF.esc(String(b.qty ?? '—') + ' ' + String(m.unit || ''))], ['Reserved Qty', MF.esc(b.reserved ?? '—')], ['Purchase Rate', MF.fmt(b.purchaseRate, 2)],
               ['MRP', MF.fmt(b.mrp, 2)], ['Batch Value', MF.fmt(b.qty * b.purchaseRate)]].map(([k, v]) =>
              `<div class="col-6"><div class="kpi-label">${k}</div><div class="fw-semibold num">${v}</div></div>`).join('')}
          </div>`;
        bootstrap.Modal.getOrCreateInstance($('#bmDetailModal')).show();
      }
      $('#bmDetailReturn').addEventListener('click', () => {
        bootstrap.Modal.getInstance($('#bmDetailModal')).hide();
        window.location.href = 'purchase-return.php';
      });

      $('#bmPager').addEventListener('click', (e) => { const button = e.target.closest('[data-pg]'); if (button) { state.page = Number(button.dataset.pg); render(); } });
      $('#bmPrev').addEventListener('click', () => { if (state.page > 1) { state.page--; render(); } });
      $('#bmNext').addEventListener('click', () => { if (!$('#bmNext').disabled) { state.page++; render(); } });
      $('#bmPerPage').addEventListener('change', (e) => { const per = Number(e.target.value); if ([15, 30, 50, 100].includes(per)) { state.per = per; state.page = 1; render(); } });

      ['bmSearch', 'bmMfg', 'bmStatus', 'bmExpMonth', 'bmSort'].forEach((id) =>
        $('#' + id).addEventListener('input', () => {
          state.search = $('#bmSearch').value; state.mfg = $('#bmMfg').value; state.status = $('#bmStatus').value;
          state.expMonth = $('#bmExpMonth').value; state.sort = $('#bmSort').value;
          state.page = 1; render();
        }));

      $('#bmExport').addEventListener('click', () => MF.exportCSV('batches.csv',
        ['Medicine', 'Batch', 'Manufacturer', 'Purchase Date', 'Expiry', 'Pur. Rate', 'MRP', 'Qty', 'Reserved', 'Status'],
        filtered().map((b) => { const m = MF.med(b.medId); return [m.name, b.batchNo, m.manufacturer, b.purchaseDate, b.expiry, b.purchaseRate, b.mrp, b.qty, b.reserved, statusOf(b)]; })));

      renderKpis(); render();
    })();
    });
  </script>
</body>
</html>
