<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php'; // redirects to /login.php if not logged in

// Small server-rendered identity lets this page paint the correct store before APIs finish.
$mfStoreIdentity = ['name' => '', 'gstin' => ''];
try {
    $mfTenant = Tenant::current();
    $mfStoreIdentity['name'] = trim((string) ($mfTenant['name'] ?? ''));
    $mfIdentityRows = Tenant::db()->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('store_name', 'store_gstin')");
    foreach ($mfIdentityRows->fetchAll(PDO::FETCH_ASSOC) as $mfIdentityRow) {
        $mfIdentityValue = trim((string) ($mfIdentityRow['setting_value'] ?? ''));
        if ($mfIdentityRow['setting_key'] === 'store_name' && $mfIdentityValue !== '') $mfStoreIdentity['name'] = $mfIdentityValue;
        if ($mfIdentityRow['setting_key'] === 'store_gstin') $mfStoreIdentity['gstin'] = $mfIdentityValue;
    }
} catch (Throwable $mfIdentityError) { /* The asynchronous chrome feed can still fill the identity. */ }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <script>window.MF_STORE_IDENTITY = <?php echo json_encode($mfStoreIdentity, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;</script>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard · Optms Rx</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .dues-preview .table { margin-bottom:0; min-width:570px; }
    .dues-preview .table th { color:#667085; font-size:.75rem; white-space:nowrap; }
    .dues-preview .table td { font-size:.83rem; vertical-align:middle; }
    .dues-preview .due-status { display:inline-block; padding:.2rem .5rem; border-radius:999px; background:#fff4df; color:#9a6700; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .dues-preview .due-note { color:#667085; font-size:.75rem; padding:.65rem 1rem; margin:0; }
    /* Dashboard KPI cards v2 */
    .kpi-card-v2{ padding:.85rem 1rem; min-height:0; }
    .kpi-label-v2{ font-size:.83rem; font-weight:600; color:#475467; }
    .kpi-icon-v2{
      width:34px; height:34px; border-radius:10px; flex-shrink:0;
      display:flex; align-items:center; justify-content:center; font-size:1rem;
    }
    .kpi-icon-v2.tone-green{ background:#e6f6ec; color:#1a9c53; }
    .kpi-icon-v2.tone-blue{ background:#e7f1fd; color:#1c6fea; }
    .kpi-icon-v2.tone-purple{ background:#f1ecfc; color:#7c4fe0; }
    .kpi-icon-v2.tone-indigo{ background:#eceafd; color:#5b4fe0; }
    .kpi-icon-v2.tone-orange{ background:#fdf1e2; color:#d98c15; }
    .kpi-icon-v2.tone-red{ background:#fdeaea; color:#e0473f; }
    .kpi-value-v2{ font-size:1.5rem; font-weight:800; color:#101828; margin:.3rem 0 .4rem; }
    .kpi-delta-v2{ display:flex; align-items:center; gap:.45rem; flex-wrap:wrap; }
    .delta-pill{
      display:inline-flex; align-items:center; gap:.25rem;
      font-size:.75rem; font-weight:700; padding:.15rem .55rem; border-radius:999px;
    }
    .delta-pill.up{ background:#e6f6ec; color:#1a9c53; }
    .delta-pill.down{ background:#fdeaea; color:#e0473f; }
    .kpi-caption{ font-size:.78rem; color:#8a94a6; }

    /* Quick action buttons */
    .btn-kbd{
      font-size:.68rem; font-weight:700; margin-left:.4rem;
      background:rgba(255,255,255,.2); padding:.05rem .4rem; border-radius:5px;
      vertical-align:1px;
    }
  </style>
</head>
<body data-page="dashboard">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <!-- Page head -->
        <div class="page-head">
          <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-sub" id="dashDate">Overview · Optms Rx, Madhepura</p>
          </div>
          <div class="ms-auto d-flex gap-2">
            <a href="expiry-management.php" class="btn btn-light-mf"><i class="bi bi-hourglass-split me-1"></i>Expiry Review</a>
            <a href="purchase.php" class="btn btn-light-mf"><i class="bi bi-bag-plus me-1"></i>New Purchase</a>
            <a href="retail-pos.php" class="btn btn-mf" id="btnNewSale"><i class="bi bi-cart3 me-1"></i>New Sale<span class="btn-kbd">F2</span></a>
          </div>
        </div>

        <!-- KPI cards -->
        <div class="row g-3 mb-3" id="kpiRow"></div>

        <!-- Charts row -->
        <div class="row g-3 mb-3">
          <div class="col-xl-8">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-graph-up"></i>Sales Overview</h2>
                <div class="card-tools">
                  <div class="mf-segment" id="salesPeriod">
                    <button data-p="today" class="active">Today</button>
                    <button data-p="7d">7 Days</button>
                    <button data-p="30d">30 Days</button>
                    <button data-p="month">This Month</button>
                  </div>
                </div>
              </div>
              <div class="p-3"><div class="chart-box"><canvas id="salesChart"></canvas></div><div class="text-center text-2 small mt-2 d-none" id="salesEmptyNote"></div></div>
            </div>
          </div>
          <div class="col-xl-4">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-pie-chart"></i>Sales Split</h2>
                <div class="card-tools"><span class="badge badge-soft-secondary">Today</span></div>
              </div>
              <div class="p-3">
                <div class="chart-box" style="height:200px"><canvas id="splitChart"></canvas></div>
                <div class="mt-2" id="splitLegend"></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Low stock + Near expiry -->
        <div class="row g-3 mb-3">
          <div class="col-xl-6">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-exclamation-triangle"></i>Low Stock Medicines</h2>
                <div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="medicine-master.php?stock=low">View all</a></div>
              </div>
              <div class="table-scroll" style="max-height:330px">
                <table class="table table-mf">
                  <thead><tr><th>Medicine</th><th>Batch</th><th class="text-end">Available</th><th class="text-end">Minimum</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                  <tbody id="lowStockBody"></tbody>
                </table>
              </div>
            </div>
          </div>
          <div class="col-xl-6">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-calendar2-x"></i>Near Expiry Medicines</h2>
                <div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="expiry-management.php">Expiry center</a></div>
              </div>
              <div class="table-scroll" style="max-height:330px">
                <table class="table table-mf">
                  <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="text-end">Qty</th><th class="text-end">Stock Value</th><th class="text-center">Days Left</th></tr></thead>
                  <tbody id="nearExpiryBody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- Recent sales + profit trend -->
        <div class="row g-3 mb-3">
          <div class="col-xl-8">
            <div class="card-mf h-100">
              <div class="card-head">
                <div>
                  <h2 class="card-title"><i class="bi bi-receipt"></i>Recent Sales</h2>
                  <div class="text-2 small mt-1">Latest invoices across counters</div>
                </div>
                <div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="reports.php?tab=sales">All invoices <i class="bi bi-arrow-right ms-1"></i></a></div>
              </div>
              <div class="table-scroll">
                <table class="table table-mf">
                  <thead><tr><th>Invoice</th><th>Customer</th><th>Type</th><th class="text-end">Amount</th><th>Payment</th><th>Status</th><th></th></tr></thead>
                  <tbody id="recentSalesBody"></tbody>
                </table>
              </div>
            </div>
          </div>
          <div class="col-xl-4">
            <div class="card-mf h-100">
              <div class="card-head">
                <div>
                  <h2 class="card-title"><i class="bi bi-cash-stack"></i>Profit Trend</h2>
                  <div class="text-2 small mt-1">Gross profit · last 14 days</div>
                </div>
              </div>
              <div class="p-3">
                <div class="chart-box" style="height:300px"><canvas id="profitChart"></canvas></div>
                <div class="text-center text-2 small mt-2 d-none" id="profitEmptyNote">No profit data yet.</div>
              </div>
            </div>
          </div>
        </div>

        <!-- Recent purchases + top sellers (60 : 40) -->
        <div class="row g-3 mb-3">
          <div class="col-12 w-xl-60">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-truck"></i>Recent Purchases</h2>
                <div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="reports.php?tab=purchase">All purchases</a></div>
              </div>
              <div class="table-scroll" style="max-height:330px">
                <table class="table table-mf">
                  <thead><tr><th>Invoice</th><th>Supplier</th><th class="text-end">Items</th><th class="text-end">Amount</th><th>Payment</th><th>Status</th></tr></thead>
                  <tbody id="recentPurchaseBody"></tbody>
                </table>
              </div>
            </div>
          </div>
          <div class="col-12 w-xl-40">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-trophy"></i>Top Selling Medicines</h2>
                <div class="card-tools"><span class="badge badge-soft-secondary">Last 7 days</span></div>
              </div>
              <table class="table table-mf">
                <thead><tr><th style="width:50px">Rank</th><th>Medicine</th><th class="text-end">Qty Sold</th><th class="text-end">Revenue</th></tr></thead>
                <tbody id="topSellersBody"></tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- Outstanding balances -->
        <div class="row g-3 mb-3">
          <div class="col-12 col-xl-6">
            <section class="card-mf h-100 dues-preview">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-people"></i>Outstanding Customer Dues</h2><div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="customer-dues.php">View all <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div></div>
              <div class="table-responsive"><table class="table"><thead><tr><th>Customer</th><th>Invoice</th><th>Due date</th><th>Amount</th><th>Status</th></tr></thead><tbody id="customerDueRows"><tr><td colspan="5" class="text-center text-muted py-3">Loading dues…</td></tr></tbody></table></div>
              <p class="due-note">Customer account payments are allocated to invoices oldest first for this preview. The Due date column shows the bill creation date, not a payment deadline; invoice date is used when creation date is unavailable.</p>
            </section>
          </div>
          <div class="col-12 col-xl-6">
            <section class="card-mf h-100 dues-preview">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-truck"></i>Outstanding Supplier Dues</h2><div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="supplier-dues.php">View all <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div></div>
              <div class="table-responsive"><table class="table"><thead><tr><th>Supplier</th><th>Bill</th><th>Due date</th><th>Amount</th><th>Status</th></tr></thead><tbody id="supplierDueRows"><tr><td colspan="5" class="text-center text-muted py-3">Loading dues…</td></tr></tbody></table></div>
              <p class="due-note">The Due date column shows the bill creation date, not a payment deadline; invoice date is used when creation date is unavailable.</p>
            </section>
          </div>
        </div>

        <!-- Dues snapshot -->
        <div class="row g-3">
          <div class="col-12">
            <div class="card-mf h-100">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-wallet2"></i>Dues Snapshot</h2>
                <div class="card-tools"><a class="btn btn-sm btn-mf-soft" href="reports.php?tab=dues">Due report</a></div>
              </div>
              <div class="p-3">
                <div class="row g-4">
                  <div class="col-md-6">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                      <div><div class="kpi-label mb-1">Total Customer Dues</div><div class="kpi-value text-danger" id="dueCust">₹0</div></div>
                      <div class="kpi-icon tone-danger"><i class="bi bi-people"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                      <div><div class="kpi-label mb-1">Total Supplier Dues</div><div class="kpi-value text-warning" id="dueSup">₹0</div></div>
                      <div class="kpi-icon tone-warning"><i class="bi bi-truck"></i></div>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="sr-group-label">Aging (customers)</div>
                    <div class="sum-row"><span class="text-2">0–7 days</span><span class="num fw-semibold" id="ageA">₹0</span></div>
                    <div class="sum-row"><span class="text-2">8–30 days</span><span class="num fw-semibold" id="ageB">₹0</span></div>
                    <div class="sum-row"><span class="text-2">31–60 days</span><span class="num fw-semibold" id="ageC">₹0</span></div>
                    <div class="sum-row"><span class="text-2">&gt; 60 days</span><span class="num fw-semibold text-danger" id="ageD">₹0</span></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </main>
    </div>
  </div>

  <style>
    @media (min-width:1200px){ .w-xl-60{flex:0 0 auto;width:60%} .w-xl-40{flex:0 0 auto;width:40%} }
    .split-row{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-radius:12px;margin-bottom:10px;font-weight:600}
    .split-row:last-child{margin-bottom:0}
    .split-row .split-name{display:flex;align-items:center;gap:10px}
    .split-row .split-dot{width:12px;height:12px;border-radius:50%}
    .split-row .split-amt{color:#111827;font-weight:700;font-size:1.05rem}
    .split-retail{background:#e6f0ec;color:#146c55} .split-retail .split-dot{background:#146c55}
    .split-wholesale{background:#fdf3e0;color:#b45309} .split-wholesale .split-dot{background:#f59e0b}
    .sv-label{font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#9ca3af;margin-bottom:4px}
    .sv-value{font-weight:600}
  </style>

  <!-- Sale view modal -->
  <div class="modal fade" id="saleViewModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title d-flex align-items-center gap-2"><span class="kpi-icon tone-green" style="width:36px;height:36px"><i class="bi bi-receipt"></i></span><span id="svInvoice"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="svBody"></div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Close</button>
          <button class="btn btn-mf-soft" id="svPrint"><i class="bi bi-printer me-1"></i>Print</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app.js"></script>
  <script src="assets/js/charts.js"></script>

  <script>
    document.addEventListener('DOMContentLoaded', async () => {
      const MF = window.MF;
      // Date update
      const dateEl = document.getElementById('dashDate');
      if(dateEl) {
        const updateClock = () => {
          if (!dateEl.isConnected) { clearInterval(clockTimer); return; }
          const now = new Date();
          dateEl.textContent = now.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) + ' · ' + now.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true }) + ' · Optms Rx';
        };
        const clockTimer = setInterval(updateClock, 1000);
        updateClock();
      }

      // Start the stats request without waiting for the full application bootstrap.
      // Both timings include network and any server-side session-lock wait.
      const started = performance.now();
      const statsPromise = MF.Api.get('dashboard-stats.php')
        .then(res => ({ res, ms: performance.now() - started }))
        .catch(error => ({ error, ms: performance.now() - started }));
      await MF.boot();
      const bootMs = performance.now() - started;
      
      const D = window.MF_DATA;
      let db = D.dashboard || {};

      // 1. Live stats from api/v1/dashboard-stats.php
      // MF.Api.get returns the full JSON: { ok: true, data: {...} }
      try {
        const result = await statsPromise;
        if (result.error) throw result.error;
        const res = result.res;
        console.debug('[Dashboard timings] bootstrap: ' + Math.round(bootMs) + ' ms; stats: ' + Math.round(result.ms) + ' ms');
        const live = (res && res.data) ? res.data : res;
        if (live && live.todaySales !== undefined) {
          db = { ...db, ...live };
        }
      } catch (err) {
        console.warn('Live API Error:', err);
      }

      // charts.js reads MF_DATA.dashboard directly, so keep it in sync and
      // make sure the parts the charts need always exist.
      const emptyTrend = { labels: [], retail: [], wholesale: [] };
      db.salesTrend = db.salesTrend || { today: emptyTrend, '7d': emptyTrend, '30d': emptyTrend, month: emptyTrend };
      db.salesSplit = db.salesSplit || { retail: 0, wholesale: 0 };
      D.dashboard = db;

      // Keep database wall-clock time intact; never infer a time from a date.
      const creationTime = value => {
        const match = String(value || '').match(/(?:^|[ T])(\d{1,2}):(\d{2}):(\d{2})(?:\.\d+)?(?:$|[ Z+-])/);
        if (!match) return '';
        const hour = Number(match[1]);
        if (hour > 23 || Number(match[2]) > 59 || Number(match[3]) > 59) return '';
        return String(hour % 12 || 12).padStart(2, '0') + ':' + match[2] + ':' + match[3] + (hour < 12 ? ' AM' : ' PM');
      };
      const creationDate = bill => {
        const date = String(bill.created_at || '').match(/^\d{4}-\d{2}-\d{2}/);
        return date ? date[0] : (bill.sale_date || bill.invoice_date || '');
      };
      // Customer bills are raw balances; account-level receipts are not assigned
      // to invoices by that API. Allocate oldest-first for this preview only.
      const loadDuePreview = async (kind) => {
        const customer = kind === 'customer';
        const body = document.getElementById(customer ? 'customerDueRows' : 'supplierDueRows');
        if (!body) return;
        try {
          const response = await MF.Api.get(customer ? 'customer-dues.php' : 'supplier-dues.php');
          const data = response && response.data ? response.data : response;
          if (!data || !Array.isArray(data.bills) || (customer && !Array.isArray(data.customers))) throw new Error('Invalid dues response');
          let bills = data.bills.map(b => ({ ...b }));
          if (customer) {
            const remaining = new Map(data.customers.map(c => [String(c.customer_id), Math.max(0, Math.round((Number(c.payments) || 0) * 100))]));
            bills.sort((a, b) => String(a.sale_date || '').localeCompare(String(b.sale_date || '')) || (Number(a.id) - Number(b.id)));
            bills.forEach(b => {
              const key = String(b.customer_id), raw = Math.max(0, Math.round((Number(b.balance_due) || 0) * 100));
              const paid = Math.min(raw, remaining.get(key) || 0);
              remaining.set(key, (remaining.get(key) || 0) - paid);
              b.balance_due = (raw - paid) / 100;
            });
          }
          bills = bills.filter(b => Number(b.balance_due) > 0.009).slice(0, 5);
          body.innerHTML = bills.length ? bills.map(b => `<tr>
            <td>${MF.esc((customer ? b.customer_name : b.supplier_name) || '—')}</td>
            <td><div class="td-title num">${MF.esc(b.invoice_no || '—')}</div><div class="td-sub">${MF.esc(creationTime(b.created_at) || 'Time unavailable')}</div></td><td>${creationDate(b) ? MF.esc(MF.fmtDate(creationDate(b))) : '—'}</td>
            <td class="num">${MF.fmt(Number(b.balance_due))}</td><td><span class="due-status">Due</span></td>
          </tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted py-3">No outstanding dues.</td></tr>';
        } catch (err) {
          console.warn('Unable to load ' + kind + ' dues:', err);
          body.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Unable to load dues. Please try again.</td></tr>';
        }
      };
      loadDuePreview('customer');
      loadDuePreview('supplier');

      /* F2 → New Sale shortcut */
      document.addEventListener('keydown', (e) => {
        if (e.key !== 'F2') return;
        const tag = document.activeElement && document.activeElement.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
        e.preventDefault();
        document.getElementById('btnNewSale').click();
      });

      /* 2. KPI Cards (With Crash Safeguards || 0) */
      const kpis = [
        { label: "Today's Sales", value: db.todaySales || 0, icon: 'graph-up-arrow', tone: 'green',
          dir: (db.todaySalesDelta || 0) >= 0 ? 'up' : 'down',
          delta: ((db.todaySalesDelta || 0) >= 0 ? '+' : '') + (db.todaySalesDelta || 0) + '%',
          caption: 'vs yesterday' },
          
        { label: "Today's Purchase", value: db.todayPurchase || 0, icon: 'cart3', tone: 'blue',
          dir: (db.todayPurchaseDelta || 0) >= 0 ? 'up' : 'down',
          delta: ((db.todayPurchaseDelta || 0) >= 0 ? '+' : '') + (db.todayPurchaseDelta || 0) + '%',
          caption: 'vs yesterday' },
          
        { label: 'Gross Profit', value: db.grossProfit || 0, icon: 'pie-chart', tone: 'purple',
          dir: (db.grossProfitDelta || 0) >= 0 ? 'up' : 'down',
          delta: ((db.grossProfitDelta || 0) >= 0 ? '+' : '') + (db.grossProfitDelta || 0) + '%',
          caption: db.grossProfitMargin ? db.grossProfitMargin + '% margin' : 'vs yesterday' },
          
        { label: 'Total Stock Value', value: db.stockValue || 0, icon: 'box-seam', tone: 'indigo',
          dir: 'up',
          delta: db.stockUnits ? Math.floor(db.stockUnits) + ' units' : '0 units',
          caption: 'at purchase cost' },
          
        { label: 'Customer Due', value: db.customerDue || 0, icon: 'wallet2', tone: 'orange',
          dir: 'down',
          delta: db.customerDueParties ? db.customerDueParties + ' parties' : '0 parties',
          caption: 'outstanding' },
          
        { label: 'Supplier Due', value: db.supplierDue || 0, icon: 'arrow-left-right', tone: 'red',
          dir: 'down',
          delta: db.supplierDueParties ? db.supplierDueParties + ' suppliers' : '0 suppliers',
          caption: 'payable' }
      ];
      
      const kpiContainer = document.getElementById('kpiRow');
      if (kpiContainer) {
        kpiContainer.innerHTML = kpis.map((k) => `
          <div class="col-6 col-md-4 col-xxl-2">
            <div class="card-mf kpi-card-v2 h-100">
              <div class="d-flex justify-content-between align-items-start">
                <div class="kpi-label-v2">${k.label}</div>
                <div class="kpi-icon-v2 tone-${k.tone}"><i class="bi bi-${k.icon}"></i></div>
              </div>
              <div class="kpi-value-v2 num">${MF.fmt(k.value)}</div>
              <div class="kpi-delta-v2">
                <span class="delta-pill ${k.dir}"><i class="bi bi-arrow-${k.dir}-right"></i>${k.delta}</span>
                <span class="kpi-caption">${k.caption}</span>
              </div>
            </div>
          </div>`).join('');
      }

      /* Empty-state note under the sales chart when the selected period has no sales */
      const updateSalesNote = (p) => {
        const el = document.getElementById('salesEmptyNote');
        if (!el) return;
        const t = (db.salesTrend || {})[p] || {};
        const sum = [...(t.retail || []), ...(t.wholesale || [])].reduce((a, v) => a + Number(v || 0), 0);
        el.textContent = p === 'today' ? 'No sales recorded today yet. Try 7 Days.' : 'No sales recorded in this period.';
        el.classList.toggle('d-none', sum > 0);
      };

      /* 3. Charts & Graphics */
      if (window.MFCharts) {
        try {
          MFCharts.salesOverview('salesChart', 'today');
          MFCharts.salesSplit('splitChart');
        } catch (e) { console.warn('Chart error:', e); }
      }
      
      updateSalesNote('today');
      const split = db.salesSplit || { retail: 0, wholesale: 0 };
      const tot = (split.retail + split.wholesale) || 1;
      
      const legendContainer = document.getElementById('splitLegend');
      if (legendContainer) {
        legendContainer.innerHTML = (split.retail + split.wholesale) === 0 ? '<div class="text-center text-2 small">No sales recorded today yet</div>' : `
          <div class="split-row split-retail"><span class="split-name"><span class="split-dot"></span>Retail</span><span class="split-amt num">${MF.fmt(split.retail)}</span></div>
          <div class="split-row split-wholesale"><span class="split-name"><span class="split-dot"></span>Wholesale</span><span class="split-amt num">${MF.fmt(split.wholesale)}</span></div>`;
      }

      document.querySelectorAll('#salesPeriod button').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('#salesPeriod button').forEach((x) => x.classList.remove('active'));
        b.classList.add('active');
        if(window.MFCharts) MFCharts.salesOverview('salesChart', b.dataset.p);
        updateSalesNote(b.dataset.p);
      }));

      /* ---- Data sections: live arrays from dashboard-stats.php, demo fallback offline ---- */
      const emptyRow = (cols, msg) => `<tr><td colspan="${cols}" class="text-center text-2 py-4">${msg}</td></tr>`;
      const liveList = (k) => (Array.isArray(db[k]) ? db[k] : null);

      /* Low stock */
      const lowStockBody = document.getElementById('lowStockBody');
      if (lowStockBody) {
        let list = liveList('lowStock');
        if (!list && D.medicines) {
          list = D.medicines.filter((m) => MF.stockOf(m.id) <= m.minStock).map((m) => {
            const b = MF.pickBatch(m.id) || MF.batchesOf(m.id)[0];
            return { id: m.id, name: m.name, manufacturer: m.manufacturer, batchNo: b ? b.batchNo : '', stock: MF.stockOf(m.id), minStock: m.minStock };
          });
        }
        list = (list || []).slice().sort((a, b) => a.stock / (a.minStock || 1) - b.stock / (b.minStock || 1));
        lowStockBody.innerHTML = list.length ? list.map((m) => `
          <tr>
            <td><div class="td-title">${MF.esc(m.name)}</div><div class="td-sub">${MF.esc(m.manufacturer)}</div></td>
            <td class="num">${MF.esc(m.batchNo || '—')}</td>
            <td class="text-end num fw-semibold">${MF.num(m.stock)}</td>
            <td class="text-end num text-2">${MF.num(m.minStock)}</td>
            <td>${m.stock / (m.minStock || 1) < 0.5 ? MF.badge('Critical', 'danger') : MF.badge('Low', 'warning')}</td>
            <td class="text-end"><button class="btn btn-sm btn-mf-soft" data-order="${m.id}">Order</button></td>
          </tr>`).join('') : emptyRow(6, 'No low stock medicines');
      }

      /* Near expiry */
      const nearExpiryBody = document.getElementById('nearExpiryBody');
      if (nearExpiryBody) {
        let list = liveList('nearExpiry');
        if (!list && D.batches) {
          list = D.batches.filter((b) => MF.daysTo(b.expiry) <= 90).sort((a, b) => a.expiry.localeCompare(b.expiry)).map((b) => {
            const m = MF.med(b.medId) || {};
            return { name: m.name || '', manufacturer: m.manufacturer || '', batchNo: b.batchNo, expiry: b.expiry, qty: b.qty, stockValue: b.qty * b.purchaseRate, daysLeft: MF.daysTo(b.expiry) };
          });
        }
        list = list || [];
        nearExpiryBody.innerHTML = list.length ? list.map((b) => {
          const days = b.daysLeft;
          const tone = days <= 30 ? 'danger' : days <= 60 ? 'warning' : 'info';
          const label = days < 0 ? 'Expired' : days <= 30 ? 'Critical' : days <= 60 ? 'Expiring Soon' : 'Normal';
          return `<tr>
            <td><div class="td-title">${MF.esc(b.name)}</div><div class="td-sub">${MF.esc(b.manufacturer)}</div></td>
            <td class="num">${MF.esc(b.batchNo)}</td>
            <td class="num">${MF.fmtMonthYear(b.expiry)}</td>
            <td class="text-end num">${MF.num(b.qty)}</td>
            <td class="text-end num">${MF.fmt(b.stockValue)}</td>
            <td class="text-center"><span class="badge badge-soft-${tone}">${days < 0 ? Math.abs(days) + ' d ago' : days + ' days'} · ${label}</span></td>
          </tr>`;
        }).join('') : emptyRow(6, 'No batches expiring in the next 90 days');
      }

      /* Recent sales (eye button opens the invoice modal) */
      const payLabel = (p) => { const k = String(p || '').toLowerCase(); return ({ cash: 'Cash', upi: 'UPI', card: 'Card', credit: 'Credit', split: 'Split', bank: 'Bank' })[k] || (p || '—'); };
      const payTone = (p) => ({ cash: 'success', upi: 'info', card: 'primary', credit: 'danger', split: 'warning', bank: 'secondary' })[String(p || '').toLowerCase()] || 'secondary';
      const recentSalesBody = document.getElementById('recentSalesBody');
      const recentList = (liveList('recentSales') || (D.salesInvoices || []).slice(0, 6));
      if (recentSalesBody) {
        const list = recentList;
        recentSalesBody.innerHTML = list.length ? list.map((i, idx) => `
          <tr>
            <td><div class="td-title num">${MF.esc(i.no)}</div><div class="td-sub">${MF.fmtDate(i.date)}${i.time ? ' · ' + i.time : ''}</div></td>
            <td>${MF.esc(i.customer)}</td>
            <td>${i.type === 'Retail' ? MF.badge('Retail', 'primary') : MF.badge('Wholesale', 'warning')}</td>
            <td class="text-end num fw-semibold">${MF.fmt(i.amount)}</td>
            <td><span class="badge badge-soft-${payTone(i.payment)}">${MF.esc(payLabel(i.payment))}</span></td>
            <td>${MF.statusBadge(i.status)}</td>
            <td class="text-end"><button class="btn btn-sm btn-light-mf" data-view-sale="${idx}" title="View invoice"><i class="bi bi-eye"></i></button></td>
          </tr>`).join('') : emptyRow(7, 'No sales yet');

        recentSalesBody.addEventListener('click', (e) => {
          const btn = e.target.closest('[data-view-sale]');
          if (!btn) return;
          const i = recentList[Number(btn.dataset.viewSale)];
          if (!i) return;
          document.getElementById('svInvoice').textContent = i.no;
          const items = Array.isArray(i.items) ? i.items : [];
          const rows = items.length ? items.map((it) => `
            <tr>
              <td>${MF.esc(it.name)}</td>
              <td class="num">${MF.esc(it.batch || '—')}</td>
              <td class="text-end num">${MF.num(it.qty)}</td>
              <td class="text-end num">${MF.fmt(it.mrp, 2)}</td>
              <td class="text-end num">${MF.fmt(it.rate, 2)}</td>
              <td class="text-end num">${Number(it.gst || 0)}%</td>
              <td class="text-end num fw-semibold">${MF.fmt(it.amount, 2)}</td>
            </tr>`).join('') : emptyRow(7, 'No line items available for this invoice');
          document.getElementById('svBody').innerHTML = `
            <div class="row g-3 mb-3">
              <div class="col-6"><div class="sv-label">Customer</div><div class="sv-value">${MF.esc(i.customer)}</div></div>
              <div class="col-6"><div class="sv-label">Date &amp; Time</div><div class="sv-value">${MF.fmtDate(i.date)}${i.time ? ' · ' + i.time : ''}</div></div>
              <div class="col-6"><div class="sv-label">Type</div><div class="sv-value">${MF.esc(i.type)}</div></div>
              <div class="col-6"><div class="sv-label">Payment</div><div class="d-flex gap-1"><span class="badge badge-soft-${payTone(i.payment)}">${MF.esc(payLabel(i.payment))}</span>${MF.statusBadge(i.status)}</div></div>
            </div>
            <div class="table-scroll">
              <table class="table table-mf">
                <thead><tr><th>Medicine</th><th>Batch</th><th class="text-end">Qty</th><th class="text-end">MRP</th><th class="text-end">Rate</th><th class="text-end">GST</th><th class="text-end">Amount</th></tr></thead>
                <tbody>${rows}</tbody>
              </table>
            </div>
            <div class="d-flex justify-content-end align-items-center gap-4 mt-3">
              <span class="text-2">Grand Total</span>
              <span class="fw-bold fs-4 num" style="color:#146c55">${MF.fmt(i.amount, 2)}</span>
            </div>`;
          bootstrap.Modal.getOrCreateInstance(document.getElementById('saleViewModal')).show();
        });

        document.getElementById('svPrint').addEventListener('click', () => {
          const html = `<h5>${document.getElementById('svInvoice').textContent}</h5>` + document.getElementById('svBody').innerHTML;
          if (MF.printHtml) MF.printHtml(html); else window.print();
        });
      }

      /* Recent purchases */
      const recentPurchaseBody = document.getElementById('recentPurchaseBody');
      if (recentPurchaseBody) {
        const list = (liveList('recentPurchases') || (D.purchaseInvoices || []).slice(0, 6));
        recentPurchaseBody.innerHTML = list.length ? list.map((p) => `
          <tr>
            <td><div class="td-title num">${MF.esc(p.no)}</div><div class="td-sub num">${p.date || p.invoice_date ? MF.esc(MF.fmtDate(p.date || p.invoice_date)) + ' · ' : ''}${MF.esc(p.time || creationTime(p.created_at) || 'Time unavailable')}</div></td>
            <td>${MF.esc(p.supplier)}</td>
            <td class="text-end num">${p.items}</td>
            <td class="text-end num fw-semibold">${MF.fmt(p.amount)}</td>
            <td>${MF.esc(p.payment)}</td>
            <td>${MF.statusBadge(p.status)}</td>
          </tr>`).join('') : emptyRow(6, 'No purchases yet');
      }

      /* Top sellers */
      const topSellersBody = document.getElementById('topSellersBody');
      if (topSellersBody) {
        const medals = ['🥇', '🥈', '🥉'];
        const list = Array.isArray(db.topSellers) ? db.topSellers : [];
        topSellersBody.innerHTML = list.length ? list.map((t) => `
          <tr>
            <td class="fw-bold">${medals[t.rank - 1] || '#' + t.rank}</td>
            <td><div class="td-title">${MF.esc(t.name)}</div><div class="td-sub">${MF.esc(t.manufacturer || (MF.med(t.medId) || {}).manufacturer || '')}</div></td>
            <td class="text-end num">${MF.num(t.qty)}</td>
            <td class="text-end num fw-semibold">${MF.fmt(t.revenue)}</td>
          </tr>`).join('') : emptyRow(4, 'No sales in the last 7 days');
      }

      /* Profit trend (last 14 days) */
      const pt = db.profitTrend || { dates: [], values: [] };
      const profitCanvas = document.getElementById('profitChart');
      if (profitCanvas && window.Chart) {
        const hasProfit = (pt.values || []).some((v) => Number(v) !== 0);
        document.getElementById('profitEmptyNote').classList.toggle('d-none', hasProfit);
        const labels = (pt.dates || []).map((x) => new Date(x + 'T00:00:00').toLocaleDateString('en-IN', { day: '2-digit', month: 'short' }));
        const kfmt = (v) => '₹' + (Math.abs(v) >= 1000 ? (v / 1000) + 'k' : v);
        new Chart(profitCanvas, {
          type: 'line',
          data: { labels, datasets: [{ label: 'Profit', data: pt.values || [], borderColor: '#2f8f77', backgroundColor: 'rgba(47,143,119,.15)', fill: true, tension: 0.4, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 5 }] },
          options: {
            responsive: true, maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => 'Profit: ' + MF.fmt(c.parsed.y) } } },
            scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 7 } }, y: { ticks: { callback: kfmt } } }
          }
        });
      }

      /* Dues snapshot */
      const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
      setText('dueCust', MF.fmt(db.customerDue));
      setText('dueSup', MF.fmt(db.supplierDue));
      if (db.dues && db.dues.aging) {
        setText('ageA', MF.fmt(db.dues.aging.d0_7));
        setText('ageB', MF.fmt(db.dues.aging.d8_30));
        setText('ageC', MF.fmt(db.dues.aging.d31_60));
        setText('ageD', MF.fmt(db.dues.aging.d60p));
      }
    });
  </script>


</body>
</html>
