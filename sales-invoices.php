<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php';
if (is_file(__DIR__ . '/core/MenuGate.php')) { require_once __DIR__ . '/core/MenuGate.php'; MenuGate::enforce(); }  // roles matrix + platform kill-switch — typed URLs obey
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sales Invoices · Optms Rx</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .si-stat { background:#f8fafc; border:1px solid #e7edf4; border-radius:14px; padding:12px 14px; }
    .si-stat span { display:block; font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#6c757d; }
    .si-stat strong { display:block; margin-top:3px; font-size:1.2rem; font-weight:750; letter-spacing:-.02em; color:#1b2430; }
    .si-stat.accent { background:#e8eef8; border-color:#d7e2f2; }
    .si-kebab { width:32px; height:32px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; padding:0; }
    .si-act-menu { min-width:196px; padding:6px; border:1px solid #e7edf4; border-radius:12px; box-shadow:0 12px 32px rgba(16,32,64,.14); z-index:1080; }
    .si-act-menu .dropdown-item { display:flex; align-items:center; gap:10px; font-size:.84rem; font-weight:600; border-radius:8px; padding:.48rem .65rem; }
    .si-act-menu .dropdown-item i { width:1.05rem; color:#16325c; }
    .si-act-menu .dropdown-item:hover { background:#f4f7fb; }
    .si-name { font-weight:700; color:#1b2430; }
    .si-muted { display:block; margin-top:2px; color:#8b9bb0; font-size:.75rem; font-weight:600; line-height:1.3; }
    .si-batch { display:inline-flex; align-items:center; gap:4px; margin-top:4px; background:#f4f7fb; color:#16325c; border:1px solid #e4ebf4; border-radius:4px; padding:2px 6px; font-size:11px; font-weight:700; }
    .si-batch i { font-size:12px; }
    .si-wide { table-layout:fixed; width:100%; }
    .si-ledger { border:1px solid #e3ebf4; border-radius:16px; background:#fff; overflow:hidden; box-shadow:0 1px 2px rgba(22,50,92,.04), 0 10px 28px rgba(22,50,92,.04); }
    .si-ledger-search { display:flex; align-items:center; gap:10px; padding:12px 16px; border-bottom:1px solid #e7eef6; background:#fff; flex-wrap:wrap; }
    .si-ledger-search > i { color:#8b9bb0; font-size:15px; }
    .si-ledger-search input[type="text"], .si-ledger-search input:not([type]) { border:0; outline:0; box-shadow:none !important; background:transparent; width:100%; min-width:180px; flex:1; padding:4px 0; font-size:.92rem; color:#1b2430; }
    .si-ledger-search input::placeholder { color:#9aa8b8; }
    .si-date { width:auto !important; flex:0 0 auto !important; border:1px solid #e3ebf4 !important; border-radius:8px !important; padding:4px 8px !important; font-size:.8rem !important; color:#516278 !important; background:#fff !important; }
    .si-filters { display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:10px 16px; border-bottom:1px solid #e7eef6; background:#fbfcfe; }
    .si-filters .si-label { font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#8b9bb0; margin-right:2px; }
    .si-chip { border:1px solid #e3ebf4; background:#fff; color:#516278; border-radius:999px; padding:4px 10px; font-size:.75rem; font-weight:700; }
    .si-chip.active { background:#16325c; border-color:#16325c; color:#fff; }
    .si-ledger .table-mf { margin:0; }
    .si-ledger .table-mf thead th { background:#f7f9fc; color:#7b8798; font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; border-bottom:1px solid #e7eef6; padding:12px 14px; white-space:nowrap; }
    .si-ledger .table-mf tbody td { border-bottom:1px solid #f0f4f8; padding:13px 14px; vertical-align:middle; }
    .si-ledger .table-mf tbody tr:last-child td { border-bottom:0; }
    .si-ledger .table-mf tbody tr:hover td { background:#f8fbfe; }
    .si-ledger-foot { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 16px; border-top:1px solid #e3ebf4; background:#fff; }
    .si-ledger-foot .pagination { gap:4px; }
    .si-ledger-foot .page-link { border:1px solid #e3ebf4; color:#516278; border-radius:8px; min-width:32px; text-align:center; font-weight:650; padding:.3rem .55rem; }
    .si-ledger-foot .page-item.active .page-link { background:#16325c; border-color:#16325c; color:#fff; }
    .si-ledger-foot .page-link:hover { background:#f4f7fb; color:#16325c; }
    .si-ledger-note { color:#8b9bb0; font-size:.78rem; line-height:1.45; padding:10px 16px 12px; margin:0; border-top:1px solid #eef3f8; background:#fbfcfe; }
    .si-due { color:#B02A37; font-weight:700; }
    /* ------- Premium invoice ledger pass ------- */
    .si-ellipsis { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .si-time { display:block; font-size:.68rem; font-weight:650; color:#8B9BB0; white-space:nowrap; }
    .si-doc { display:inline-block; max-width:150px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; vertical-align:bottom; font-weight:650; color:#1B2430; }
    .si-reg { color:#176B5B; letter-spacing:.01em; }
    .si-reg b { font-weight:700; }
    .si-doc-add { border:1px dashed #C7D3E0; background:#F8FAFC; color:#516278; border-radius:7px; font-size:.7rem; font-weight:700; padding:2px 8px; display:inline-flex; align-items:center; gap:4px; cursor:pointer; transition:all .15s ease; }
    .si-doc-add i { font-size:.72rem; color:#8B9BB0; }
    .si-doc-add:hover { border-color:var(--mf-primary); color:var(--mf-primary-dark); background:var(--mf-primary-soft); }
    .si-num { font-variant-numeric:tabular-nums; }
    .si-bar { height:4px; width:78px; max-width:100%; border-radius:4px; background:#EDF1F4; margin:5px 0 0 auto; overflow:hidden; }
    .si-bar i { display:block; height:100%; border-radius:4px; background:linear-gradient(90deg,#34B399,#176B5B); }
    .si-row-due > td:first-child { box-shadow:inset 3px 0 0 #E5484D; }
    .si-ledger .table-mf tbody tr.si-row-due:hover td { background:#FEF6F6; }
    @media (max-width:1199.98px) { .si-h-lg { display:none; } }
    @media (max-width:767.98px) { .si-h-md { display:none; } }
    #siDocDialog { position:fixed; inset:0; margin:auto; width:min(430px,94vw); max-height:86dvh; border:0; border-radius:16px; padding:16px; box-shadow:0 30px 90px rgba(16,32,64,.35); background:#fff; z-index:1085; font-family:system-ui,-apple-system,'Segoe UI',sans-serif; }
    #siDocDialog::backdrop { background:rgba(15,23,42,.38); backdrop-filter:blur(6px) saturate(1.03); }

    /* Sales ledger refresh */
    #siStats { align-items:stretch; }
    #siStats > div { display:flex; }
    .si-stat,.si-stat.accent { position:relative; width:100%; min-height:102px; padding:15px 15px 12px; border:1px solid #e2e7ed; border-radius:12px; background:#fff; box-shadow:0 2px 5px rgba(16,34,52,.035); }
    .si-stat span { letter-spacing:0; text-transform:none; font-size:.72rem; color:#566472; }
    .si-stat strong { margin-top:6px; font-size:1.18rem; color:#172338; }
    .si-stat small { display:block; margin-top:4px; color:#84909d; font-size:.65rem; }
    .si-stat .si-stat-icon { position:absolute; top:13px; right:13px; width:29px; height:29px; display:flex; align-items:center; justify-content:center; border-radius:8px; color:#3076ad; background:#e3f1ff; font-size:.9rem; }
    .si-stat.is-billed .si-stat-icon { color:#168d85; background:#def7f3; }.si-stat.is-collected .si-stat-icon { color:#178b69; background:#daf8e9; }.si-stat.is-due .si-stat-icon { color:#bb8a21; background:#fff1c8; }.si-stat.is-returned .si-stat-icon { color:#c45b58; background:#ffe7e5; }
    .si-stat.is-collected strong { color:#158a77; }.si-stat.is-due strong { color:#b47b17; }.si-stat.is-returned strong { color:#c45151; }
    .si-ledger { border-radius:12px; overflow:visible; }
    .si-ledger-search { border-radius:12px 12px 0 0; background:#fff; padding:12px 14px; }
    .si-ledger-search input#siSearch { border:1px solid #dbe2e8; border-radius:7px; padding:7px 10px 7px 32px; margin-left:-28px; font-size:.78rem; }
    .si-ledger-search > i { z-index:1; font-size:13px; }
    .si-date { padding:6px 8px !important; font-size:.73rem !important; }
    .si-filters { background:#fff; padding:8px 14px; gap:6px; }.si-filters .si-label { color:#687684; letter-spacing:0; text-transform:none; font-size:.71rem; font-weight:600; }
    .si-chip { border-color:#dce3ea; border-radius:6px; font-size:.68rem; padding:4px 9px; color:#344253; }.si-chip.active { background:#168f80; border-color:#168f80; color:#fff; }
    .si-chip .si-chip-count { margin-left:3px; padding:1px 5px; border-radius:5px; background:#edf2f6; color:#6b7887; }.si-chip.active .si-chip-count { color:#fff; background:rgba(255,255,255,.22); }
    .si-table-wrap { max-height:none; overflow-x:auto; overflow-y:visible; }.si-wide { min-width:1200px; table-layout:auto; }
    .si-ledger .table-mf thead th { font-size:.63rem; padding:10px 10px; letter-spacing:.02em; background:#f6f8fa; color:#667381; }
    .si-ledger .table-mf tbody td { padding:10px 10px; font-size:.75rem; }.si-time { color:#82909f; font-weight:500; line-height:1.4; }
    .si-pay-pill { display:inline-block; padding:3px 7px; border-radius:5px; background:#ecf2f7; color:#53667b; font-size:.67rem; font-weight:700; }
    .si-pay-pill.is-cash { background:#dcf6e9; color:#247d5a; }.si-pay-pill.is-upi { background:#f0e7fc; color:#8250a7; }.si-pay-pill.is-credit { background:#fff1c9; color:#946e1a; }.si-pay-pill.is-bank,.si-pay-pill.is-card { background:#e3efff; color:#3c69a4; }.si-pay-pill.is-split { background:#dff5f0; color:#187d70; }
    .si-actions { display:flex; justify-content:flex-end; align-items:center; gap:2px; }.si-actions > button { border:0; background:transparent; color:#657887; width:29px; height:30px; border-radius:7px; }.si-actions > button:hover { background:#e9f4f2; color:#137766; }.si-actions .si-kebab { border:0; background:transparent; width:29px; }
    @media (max-width:1199.98px) { .si-wide .si-h-lg { display:table-cell; } }
    @media (max-width:767.98px) { .si-wide .si-h-md { display:table-cell; } }

    /* Invoice badges and drawer */
    .si-wide .badge { font-size:.68rem; font-weight:700; }
    .si-pay-pill i { margin-right:4px; font-size:.72rem; }
    .si-ledger .table-mf td.si-due { color:#c73538 !important; font-weight:750; }
    .modal.fade.si-drawer .modal-dialog { position:fixed; right:0; top:0; bottom:0; width:min(620px,100%); max-width:none; height:100%; max-height:none; margin:0; transform:translateX(100%); transition:transform .22s ease-out; }
    .modal.fade.si-drawer.show .modal-dialog { transform:translateX(0); }
    .si-drawer .modal-content { height:100%; border:0; border-radius:0; box-shadow:-14px 0 48px rgba(22,37,53,.18); }
    .si-drawer-toolbar { flex-wrap:nowrap; gap:10px; padding:12px 16px; border-bottom:1px solid #e9eef1; }
    .si-close,.si-toolbar-print { display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border:1px solid #dce4ea; border-radius:8px; background:#fff; color:#5d7180; }
    .si-close:hover,.si-toolbar-print:hover { background:#eef9f6; color:#177866; }.si-toolbar-label { flex:1; color:#526575; font-size:.78rem; font-weight:700; }
    .si-drawer .modal-content { display:flex; flex-direction:column; min-height:0; }
    .si-drawer-toolbar, .si-fixed-heading, .si-drawer-footer { flex:none; }
    .si-fixed-heading { padding:16px; border-bottom:1px solid #e5ebef; background:#fff; }
    .si-fixed-heading .si-drawer-heading { margin:0; }
    .si-drawer-body { flex:1 1 auto; min-height:0; overflow-y:auto; padding:16px; background:#fff; }.si-drawer-footer { padding:12px 16px; border-top:1px solid #e5ebef; gap:8px; }
    .si-drawer-heading { display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap; margin-bottom:14px; }.si-drawer-heading h2 { margin:0; font-size:1.05rem; font-weight:800; color:#172334; }.si-drawer-heading .si-drawer-stamp { color:#788795; font-size:.73rem; margin-top:4px; }.si-drawer-badges { display:flex; gap:5px; flex-wrap:wrap; align-items:center; }.si-drawer-badges .badge { font-size:.68rem; }
    .si-drawer-total { display:flex; justify-content:space-between; gap:10px; align-items:center; padding:13px 14px; border:1px solid #ccebdd; border-radius:9px; background:#effbf5; color:#245e4c; margin-bottom:12px; }.si-drawer-total.is-unpaid { border-color:#f1dfbb; background:#fff9eb; color:#815b1d; }.si-drawer-total b { font-size:.88rem; }.si-drawer-total small { display:block; margin-top:4px; color:#71857a; font-size:.7rem; }
    .si-drawer-section { border:1px solid #e1e7ec; border-radius:9px; background:#fbfcfd; margin-bottom:12px; overflow:hidden; }.si-drawer-section-inner { padding:13px 14px; }.si-drawer-kicker { text-transform:uppercase; color:#7a8895; font-size:.65rem; font-weight:800; letter-spacing:.025em; margin:0 0 6px; }.si-drawer-name { font-size:.8rem; font-weight:700; color:#253341; }.si-drawer-sub { color:#788795; font-size:.71rem; margin-top:3px; overflow-wrap:anywhere; }.si-drawer-items-head { padding:10px 14px; border-bottom:1px solid #e3e9ed; background:#f6f8fa; }.si-drawer .table-mf { margin:0; min-width:520px; }.si-drawer .table-mf th { font-size:.64rem; color:#71808e; padding:8px 10px; }.si-drawer .table-mf td { font-size:.73rem; padding:9px 10px; vertical-align:top; }.si-drawer-totals { border-top:1px solid #e3e9ed; padding:10px 14px 12px; }.si-drawer-total-row { display:flex; justify-content:space-between; gap:10px; font-size:.73rem; color:#72808d; padding:2px 0; }.si-drawer-total-row strong { color:#2b3947; }.si-drawer-total-row.is-grand { border-top:1px solid #e1e8ed; margin-top:6px; padding-top:8px; font-size:.85rem; font-weight:800; color:#263644; }.si-drawer-total-row .is-due { color:#c73538; }
    .si-drawer-loading { padding:35px 8px; text-align:center; color:#71808e; font-size:.8rem; }
    @media(max-width:480px) { .si-drawer-footer { justify-content:flex-start; }.si-drawer-footer .btn { font-size:.73rem; }.si-drawer-body { padding:12px; } }
    @media(prefers-reduced-motion:reduce) { .si-drawer .modal-dialog { transition:none; } }
    .si-reference-block + .si-reference-block { border-top:1px solid #dce4e9; margin-top:14px; padding-top:14px; }
    .si-receipt-pill { display:inline-flex; flex-wrap:wrap; gap:5px; padding:4px 8px; border-radius:5px; font-size:.72rem; font-weight:700; color:#187b5a; background:#def5e9; }
    .si-receipt-pill.is-pending { color:#855810; background:#fff0d8; }
    .si-reference-value { font-size:.74rem; color:#38495c; font-weight:600; }
    .si-drawer-summary-align { max-width:245px; margin-left:auto; }.si-drawer-total-row .is-paid { color:#138363; }.si-audit-line { display:flex; gap:9px; align-items:flex-start; font-size:.72rem; color:#536474; padding:4px 0; }.si-audit-dot { flex:0 0 7px; width:7px; height:7px; border-radius:50%; background:#a5b5c1; margin-top:5px; }.si-audit-time { font-weight:700; color:#405469; white-space:nowrap; }.si-wa-disabled { opacity:.45; cursor:not-allowed; }
  </style>
</head>
<body data-page="sales-invoices">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">
        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-file-earmark-text me-2 text-success"></i>Sales Invoices</h1>
            <p class="page-sub" id="siCount">Posted bills from the sales ledger. This is not the sales report.</p>
          </div>
          <div class="ms-auto d-flex gap-2 flex-wrap justify-content-end">
            <a class="btn btn-mf-outline" href="reports.php?tab=sales"><i class="bi bi-graph-up me-1"></i>Open sales report</a>
            <button class="btn btn-light-mf" id="siExport" type="button"><i class="bi bi-download me-1"></i>Export CSV</button>
            <a class="btn btn-mf-soft" href="wholesale-billing.php"><i class="bi bi-receipt me-1"></i>Wholesale</a>
            <a class="btn btn-mf" href="retail-pos.php"><i class="bi bi-cart-plus me-1"></i>New retail sale</a>
          </div>
        </div>

        <div class="row g-3 mb-3" id="siStats"></div>

        <div class="card-mf si-ledger">
          <div class="si-ledger-search">
            <i class="bi bi-search"></i>
            <input id="siSearch" name="si-list-filter" placeholder="Search invoice, customer, phone, doctor…" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true">
            <input class="si-date" id="siFrom" type="date" aria-label="From date">
            <input class="si-date" id="siTo" type="date" aria-label="To date">
          </div>
          <div class="si-filters" id="siFilters"></div>
          <div class="table-scroll si-table-wrap">
            <table class="table table-mf si-wide">
              <thead>
                <tr>
                  <th style="width:12%">Invoice</th>
                  <th style="width:9%">Type</th>
                  <th style="width:13%">Customer</th>
                  <th style="width:16%">Doctor / Reg. No.</th>
                  <th class="text-end si-h-md" style="width:6%">Items</th>
                  <th class="si-h-lg" style="width:8%">Payment</th>
                  <th class="text-end" style="width:8%">Total</th>
                  <th class="text-end" style="width:8%">Paid</th>
                  <th class="text-end" style="width:8%">Due</th>
                  <th style="width:6%">Status</th>
                  <th class="text-end" style="width:6%">Actions</th>
                </tr>
              </thead>
              <tbody id="siBody"></tbody>
            </table>
          </div>
          <div class="si-ledger-foot">
            <span class="text-2 small" id="siPageInfo"></span>
            <ul class="pagination pagination-sm mb-0" id="siPager"></ul>
          </div>
          <p class="si-ledger-note">Invoice totals, paid and due are stored on the sale. Item count and returns are computed live from sale items and sales returns. This page is not the sales report.</p>
        </div>
      </main>
    </div>
  </div>

  <!-- Invoice side drawer: modal semantics preserve focus and keyboard access -->
  <div class="modal fade si-drawer" id="siViewModal" tabindex="-1" aria-labelledby="siViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
      <div class="modal-header si-drawer-toolbar"><button class="si-close" data-bs-dismiss="modal" type="button" aria-label="Close invoice"><i class="bi bi-x-lg"></i></button><span class="si-toolbar-label">Invoice details</span><button class="si-toolbar-print" id="siPrintTop" type="button" aria-label="Print invoice" title="Print invoice"><i class="bi bi-printer"></i></button><button class="si-toolbar-print" id="siPdfTop" type="button" aria-label="Download PDF" title="Download PDF"><i class="bi bi-download"></i></button><button class="si-toolbar-print si-wa-disabled" type="button" disabled aria-label="WhatsApp sending unavailable" title="WhatsApp integration pending"><i class="bi bi-whatsapp"></i></button></div>
      <div class="si-fixed-heading" id="siFixedHeading"><h2 id="siViewTitle" class="visually-hidden">Invoice details</h2></div>
      <div class="modal-body si-drawer-body" id="siViewBody" aria-live="polite"></div>
      <div class="modal-footer si-drawer-footer"><button class="btn btn-mf" id="siPrint" type="button"><i class="bi bi-printer me-1"></i>Print invoice</button><button class="btn btn-success" type="button" disabled title="Session tracking integration is pending"><i class="bi bi-whatsapp me-1"></i>Share WhatsApp</button><button class="btn btn-light-mf" type="button" id="siPdf"><i class="bi bi-download me-1"></i>Download PDF</button><a class="btn btn-light-mf" href="sales-return.php">Sales return</a></div>
    </div></div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app-v11.js"></script>
  <script>
    (function () {
      const MF = window.MF, D = window.MF_DATA || {};
      const $ = (s) => document.querySelector(s);
      const PAY = { cash: 'Cash', upi: 'UPI', card: 'Card', bank: 'Bank', credit: 'Credit', split: 'Split' };
      const state = { rows: [], q: '', channel: 'all', status: 'all', from: '', to: '', page: 1, per: 12, current: null, opened: false, me: '' };
      try { MF.Api.get('whoami.php').then((r) => { const u = (r && r.data) || {}; state.me = u.name || ''; }).catch(() => {}); } catch (e) { }

      /* ---------------- print identity: numbers in words (Indian), AM/PM stamp ---------------- */
      const SI_MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      function numWords(n) {
        const a = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        const b = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        const two = (x) => (x < 20 ? a[x] : b[(x / 10) >> 0] + (x % 10 ? ' ' + a[x % 10] : ''));
        const three = (x) => (x > 99 ? a[(x / 100) >> 0] + ' Hundred' + (x % 100 ? ' ' : '') : '') + two(x % 100);
        n = Math.round(Math.abs(Number(n) || 0));
        if (!n) return 'Zero';
        let out = '';
        [[(n / 1e7) >> 0, 'Crore'], [((n % 1e7) / 1e5) >> 0, 'Lakh'], [((n % 1e5) / 1e3) >> 0, 'Thousand'], [n % 1e3, '']]
          .forEach(([v, w2]) => { if (v) out += three(v) + ' ' + (w2 ? w2 + ' ' : ''); });
        return out.trim();
      }
      const amtWords = (n) => 'Rupees ' + numWords(n) + ' Only';
      function nowStamp() {
        const d = new Date(), p2 = (x) => String(x).padStart(2, '0');
        let h = d.getHours(); const ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12;
        return p2(d.getDate()) + ' ' + SI_MON[d.getMonth()] + ' ' + d.getFullYear() + ' · ' + p2(h) + ':' + p2(d.getMinutes()) + ' ' + ap;
      }

      function saleClock(raw) {
        const match = String(raw || '').match(/[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
        if (!match) return '';
        const h = Number(match[1]), m = Number(match[2]), sec = match[3];
        if (h > 23 || m > 59 || (sec != null && Number(sec) > 59)) return '';
        return String(h % 12 || 12).padStart(2, '0') + ':' + match[2] + (sec == null ? '' : ':' + sec) + (h >= 12 ? ' PM' : ' AM');
      }

      function formatPhone(raw) {
        const text = String(raw || '').trim();
        if (!text) return '';
        let digits = text.replace(/\D/g, '');
        if (digits.length === 10) digits = '91' + digits;
        if (digits.length === 12 && digits.startsWith('91')) {
          const n = digits.slice(2);
          return '+91 ' + n.slice(0, 5) + ' ' + n.slice(5);
        }
        return text.replace(/\s+/g, ' ');
      }

      function statusOf(row) {
        const grand = Number(row.grand_total) || 0;
        const refund = Number(row.refund_amount) || 0;
        const due = row.balance_due == null || row.balance_due === '' ? null : Number(row.balance_due);
        const paid = row.amount_paid == null || row.amount_paid === '' ? null : Number(row.amount_paid);
        if (refund > 0.009 && grand > 0 && refund + 0.05 >= grand) return 'Returned';
        if (refund > 0.009) return 'Part returned';
        if (due != null && due <= 0.009) return 'Paid';
        if (paid != null && paid > 0.009 && due != null && due > 0.009) return 'Partial';
        if (due != null && due > 0.009) return 'Due';
        const known = String(row.status || '');
        if (/part/i.test(known) && /return/i.test(known)) return 'Part returned';
        if (/return/i.test(known)) return 'Returned';
        if (/partial|credit/i.test(known)) return 'Partial';
        if (/due/i.test(known)) return 'Due';
        if (/paid/i.test(known)) return 'Paid';
        return due == null ? 'Paid' : 'Due';
      }

      function shape(raw, idx) {
        const amount = Number(raw.amount ?? raw.grand_total ?? raw.grandTotal ?? 0);
        const paid = raw.amount_paid != null ? Number(raw.amount_paid) : (raw.paid != null ? Number(raw.paid) : null);
        const due = raw.balance_due != null ? Number(raw.balance_due) : (raw.due != null ? Number(raw.due) : null);
        const channel = String(raw.channel || raw.type || 'retail').toLowerCase().includes('whole') ? 'wholesale' : 'retail';
        const lines = Array.isArray(raw.items) ? raw.items : (Array.isArray(raw.lines) ? raw.lines : []);
        const row = {
          id: raw.id || (!MF.Api.live && Number.isInteger(idx) ? idx + 1 : null),
          invoice_no: raw.invoice_no || raw.no || '',
          sale_date: String(raw.sale_date || raw.date || '').slice(0, 10),
          sale_at: String(raw.created_at || raw.sale_at || ''),
          sale_time: saleClock(raw.created_at || raw.sale_at || ''),
          doctor_id: raw.doctor_id != null && raw.doctor_id !== '' ? Number(raw.doctor_id) : null,
          channel,
          customer_id: raw.customer_id || null,
          customer_name: raw.customer_name || raw.customer || 'Walk-in',
          customer_phone: raw.customer_phone || raw.phone || raw.mobile || '',
          doctor_name: raw.doctor_name || raw.doctor || '',
          doctor_reg_no: raw.doctor_reg_no || '',
          doctor_specialty: raw.doctor_specialty || '',
          gstin: raw.gstin || '',
          dl_no: raw.dl_no || raw.dl || '',
          subtotal: Number(raw.subtotal ?? amount),
          discount: Number(raw.discount || 0),
          gst_amount: Number(raw.gst_amount || raw.gst || 0),
          cgst: Number(raw.cgst || 0),
          sgst: Number(raw.sgst || 0),
          igst: Number(raw.igst || 0),
          round_off: Number(raw.round_off || raw.roundOff || 0),
          grand_total: amount,
          payment_mode: String(raw.payment_mode || raw.payment || raw.mode || 'cash').toLowerCase(),
          cash_amount: Number(raw.cash_amount || 0),
          upi_amount: Number(raw.upi_amount || 0),
          amount_paid: paid,
          balance_due: due,
          item_count: Number(raw.item_count || lines.length || 0),
          qty: Number(raw.qty || 0),
          free_qty: Number(raw.free_qty || 0),
          return_count: Number(raw.return_count || 0),
          refund_amount: Number(raw.refund_amount || raw.refund || 0),
          status: raw.status || ''
        };
        row.status = statusOf(row);
        if (paid == null) row.amount_paid = row.status === 'Paid' ? amount : 0;
        if (due == null) row.balance_due = Math.max(amount - row.amount_paid, 0);
        row.status = statusOf(row);
        row.items = lines.map((l, i) => ({
          id: l.id || i + 1,
          medicine_name: l.medicine_name || l.name || l.medicine || '',
          batch_no: l.batch_no || l.batchNo || l.batch || '',
          expiry_date: l.expiry_date || l.expiry || '',
          qty: Number(l.qty || 0),
          free_qty: Number(l.free_qty || l.freeQty || 0),
          rate: Number(l.rate || 0),
          disc_pct: Number(l.disc_pct || l.discPct || 0),
          gst_pct: Number(l.gst_pct || l.gstPct || 0),
          amount: Number(l.amount || l.net || 0),
          unit_sold: l.unit_sold || '',
          pack_qty_at_sale: l.pack_qty_at_sale == null ? null : Number(l.pack_qty_at_sale),
          pack_label: l.pack_label || l.unit || '',
          piece_label: l.piece_label || '',
          returned_qty: Number(l.returned_qty || 0)
        }));
        return row;
      }

      function demoPayload() {
        return ((D.salesInvoices || [])).map(shape);
      }

      function payLabel(mode) { return PAY[mode] || (mode ? mode.charAt(0).toUpperCase() + mode.slice(1) : '—'); }

      function paymentBadge(mode) {
        const icons = { cash:'cash-stack', upi:'qr-code-scan', card:'credit-card', bank:'bank', credit:'journal-text', split:'diagram-3' };
        const key = Object.prototype.hasOwnProperty.call(icons, mode) ? mode : 'other';
        return `<span class="si-pay-pill is-${key}"><i class="bi bi-${icons[key] || 'wallet2'}" aria-hidden="true"></i>${MF.esc(payLabel(mode))}</span>`;
      }

      function statusBadge(s) {
        const tone = { Paid: 'success', Due: 'danger', Partial: 'warning', Returned: 'danger', 'Part returned': 'warning' }[s] || 'secondary';
        return MF.badge(s || '—', tone);
      }

      function channelBadge(ch) {
        return MF.badge(ch === 'wholesale' ? 'Wholesale' : 'Retail', ch === 'wholesale' ? 'info' : 'success');
      }

      function filtered() {
        const q = state.q.toLowerCase();
        return state.rows.filter((r) => {
          if (state.channel !== 'all' && r.channel !== state.channel) return false;
          if (state.status === 'returned' && r.status !== 'Returned' && r.status !== 'Part returned') return false;
          if (state.status !== 'all' && state.status !== 'returned' && r.status.toLowerCase() !== state.status) return false;
          const date = String(r.sale_date || '').slice(0, 10);
          if (state.from && date && date < state.from) return false;
          if (state.to && date && date > state.to) return false;
          if (!q) return true;
          return [r.invoice_no, r.customer_name, r.customer_phone, r.doctor_name, r.doctor_reg_no, r.doctor_specialty, r.payment_mode, r.channel, r.status].join(' ').toLowerCase().includes(q);
        });
      }

      function pageButtons(pages, current) {
        const want = new Set([1, pages, current - 1, current, current + 1]);
        const nums = [...want].filter((n) => n >= 1 && n <= pages).sort((a, b) => a - b);
        let html = '';
        let prev = 0;
        nums.forEach((n) => {
          if (n - prev > 1) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
          html += `<li class="page-item ${n === current ? 'active' : ''}"><button class="page-link" type="button" data-pg="${n}">${n}</button></li>`;
          prev = n;
        });
        return html;
      }

      function renderFilters() {
        const chip = (group, value, label) => {
          const count = group === 'channel' ? state.rows.filter(r => value === 'all' || r.channel === value).length : null;
          return `<button type="button" class="si-chip ${state[group] === value ? 'active' : ''}" data-g="${group}" data-v="${value}" aria-pressed="${state[group] === value}">${label}${count === null ? '' : `<span class="si-chip-count">${count}</span>`}</button>`;
        };
        $('#siFilters').innerHTML = `
          <span class="si-label">Channel</span>
          ${chip('channel', 'all', 'All')}${chip('channel', 'retail', 'Retail')}${chip('channel', 'wholesale', 'Wholesale')}
          <span class="si-label ms-2">Status</span>
          ${chip('status', 'all', 'All')}${chip('status', 'paid', 'Paid')}${chip('status', 'due', 'Due')}${chip('status', 'partial', 'Partial')}${chip('status', 'returned', 'Returned')}`;
        $('#siFilters').querySelectorAll('[data-g]').forEach((b) => b.addEventListener('click', () => {
          state[b.dataset.g] = b.dataset.v;
          state.page = 1;
          render();
        }));
      }

      function render() {
        const list = filtered();
        const pages = Math.max(1, Math.ceil(list.length / state.per));
        state.page = Math.min(state.page, pages);
        const slice = list.slice((state.page - 1) * state.per, state.page * state.per);
        const sum = (key) => list.reduce((s, r) => s + (Number(r[key]) || 0), 0);
        $('#siCount').textContent = `${list.length} invoice${list.length === 1 ? '' : 's'} · posted bills, not the sales report`;
        const stat = (label, value, caption, icon, tone) => `<div class="col-6 col-md"><div class="si-stat ${tone}"><span>${label}</span><strong>${value}</strong><small>${caption}</small><i class="bi bi-${icon} si-stat-icon" aria-hidden="true"></i></div></div>`;
        $('#siStats').innerHTML = stat('Invoices', MF.num(list.length), 'Total invoiced', 'file-earmark-text', '')
          + stat('Billed', MF.fmt(sum('grand_total')), 'Gross bill value', 'receipt', 'is-billed')
          + stat('Collected', MF.fmt(sum('amount_paid')), 'Recorded on invoices', 'cash-coin', 'is-collected')
          + stat('Due', MF.fmt(sum('balance_due')), 'Recorded invoice balance', 'clock', 'is-due')
          + stat('Returned', MF.fmt(sum('refund_amount')), 'Sales returns', 'arrow-return-left', 'is-returned');
        $('#siBody').innerHTML = slice.map((r) => {
          const phone = formatPhone(r.customer_phone);
          const dueCls = Number(r.balance_due) > 0.009 ? 'si-due' : 'num';
          const rowCls = Number(r.balance_due) > 0.009 ? 'si-row-due' : '';
          return `<tr${rowCls ? ` class="${rowCls}"` : ''}>
            <td>
              <div class="si-name num">${MF.esc(r.invoice_no || '—')}</div>
              <span class="si-time">${r.sale_date ? MF.esc(MF.fmtDate(r.sale_date)) : '—'}${r.sale_time ? ' · ' + MF.esc(r.sale_time) : ''}</span>
            </td>
            <td>${channelBadge(r.channel)}</td>
            <td>
              <div class="fw-semibold si-ellipsis" title="${MF.esc(r.customer_name || 'Walk-in')}">${MF.esc(r.customer_name || 'Walk-in')}</div>
              ${phone ? `<span class="si-muted">${MF.esc(phone)}</span>` : ''}
            </td>
            <td class="si-doccell">${r.channel === 'wholesale' ? `<span class="si-muted">Not required for wholesale</span>${r.doctor_name ? `<span class="si-muted">Recorded: ${MF.esc(r.doctor_name)}</span>` : ''}` : r.doctor_name ? `<div class="si-doc" title="${MF.esc(r.doctor_name)}">${MF.esc(r.doctor_name)}</div>${r.doctor_specialty ? `<span class="si-muted">${MF.esc(r.doctor_specialty)}</span>` : ''}${r.doctor_reg_no ? `<span class="si-muted si-reg"><b>Reg. No. ${MF.esc(r.doctor_reg_no)}</b></span>` : ''}` : `<button type="button" class="si-doc-add" data-a="doctor" data-id="${MF.esc(r.id)}" data-inv="${MF.esc(r.invoice_no)}"><i class="bi bi-person-plus"></i>Attach</button>`}</td>
            <td class="text-end si-h-md"><div class="num fw-semibold">${MF.num(r.item_count)}</div><div class="text-2 small-xs">${MF.num(r.qty)} qty</div></td>
            <td class="si-h-lg">${paymentBadge(r.payment_mode)}</td>
            <td class="text-end num fw-semibold">${MF.fmt(r.grand_total)}</td>
            <td class="text-end num si-num">${MF.fmt(r.amount_paid)}</td>
            <td class="text-end ${dueCls}">${MF.fmt(r.balance_due)}</td>
            <td>${statusBadge(r.status)}</td>
            <td class="text-end">
              <div class="si-actions">
                <button type="button" data-a="view" data-id="${MF.esc(r.id)}" aria-label="View invoice ${MF.esc(r.invoice_no)}" title="View"><i class="bi bi-eye"></i></button>
                <button type="button" data-a="print" data-id="${MF.esc(r.id)}" aria-label="Print invoice ${MF.esc(r.invoice_no)}" title="Print"><i class="bi bi-printer"></i></button>
                <div class="dropdown"><button type="button" class="btn btn-icon btn-light-mf si-kebab" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Actions"><i class="bi bi-three-dots-vertical"></i></button>
                <ul class="dropdown-menu dropdown-menu-end si-act-menu">
                  <li><button type="button" class="dropdown-item" data-a="view" data-id="${MF.esc(r.id)}"><i class="bi bi-eye"></i><span>View</span></button></li>
                  <li><button type="button" class="dropdown-item" data-a="print" data-id="${MF.esc(r.id)}"><i class="bi bi-printer"></i><span>Print</span></button></li>
                  <li>${r.channel === 'wholesale' ? '<span class="dropdown-item disabled" aria-disabled="true"><i class="bi bi-person-badge"></i><span>Doctor not required</span></span>' : `<button type="button" class="dropdown-item" data-a="doctor" data-id="${MF.esc(r.id)}" data-inv="${MF.esc(r.invoice_no)}"><i class="bi bi-person-badge"></i><span>${r.doctor_name ? 'Change doctor' : 'Attach doctor'}</span></button>`}</li>
                  <li><a class="dropdown-item" href="sales-return.php"><i class="bi bi-arrow-counterclockwise"></i><span>Sales return</span></a></li>
                </ul></div>
              </div>
            </td>
          </tr>`;
        }).join('') || '<tr><td colspan="11"><div class="empty-state"><i class="bi bi-file-earmark-text"></i>No invoices match.</div></td></tr>';
        const start = slice.length ? (state.page - 1) * state.per + 1 : 0;
        $('#siPageInfo').textContent = `Showing ${start}–${(state.page - 1) * state.per + slice.length} of ${list.length}`;
        $('#siPager').innerHTML = pageButtons(pages, state.page);
        $('#siPager').querySelectorAll('[data-pg]').forEach((b) => b.addEventListener('click', () => { state.page = +b.dataset.pg; render(); }));
        $('#siBody').querySelectorAll('[data-a]').forEach((b) => b.addEventListener('click', () => {
          const row = state.rows.find((r) => String(r.id) === String(b.dataset.id));
          if (!row) return;
          if (b.dataset.a === 'doctor') attachDoctor(row, b.dataset.inv || row.invoice_no);
          else if (b.dataset.a === 'print') printInvoice(row);
          else openView(row);
        }));
        renderFilters();
      }

      function itemUnitLabel(n, label) { let x=String(label || '').trim(); if (/^tabs?$/i.test(x)) x='Tablet'; if (!x) return ''; if (/^(g|mg|mcg|ml|l|iu|kg)$/i.test(x)) return x; return Number(n)===1 ? x.replace(/s$/i,'') : (/s$/i.test(x) ? x : x+'s'); }
      function itemQtyHtml(l) {
        const n=Number(l.qty)||0, unit=String(l.unit_sold || '').toLowerCase(), size=Number(l.pack_qty_at_sale);
        const pack=itemUnitLabel(n,l.pack_label), piece=itemUnitLabel(n,l.piece_label);
        if (unit==='loose') return `${MF.num(n)} ${MF.esc(piece || itemUnitLabel(n,'piece'))}<div class="si-drawer-sub">Loose</div>`;
        if (unit==='pack') { let out=`${MF.num(n)} ${MF.esc(pack || itemUnitLabel(n,'pack'))}`; if (Number.isInteger(size) && size>1) { const qty=n*size; out+=`<div class="si-drawer-sub">${MF.num(qty)} ${MF.esc(itemUnitLabel(qty,l.piece_label) || 'pieces')}</div>`; } return out; }
        return `${MF.num(n)}<div class="si-drawer-sub">Unit not recorded</div>`;
      }
      function itemRateHtml(l) {
        const unit=String(l.unit_sold || '').toLowerCase(); let label='';
        if (unit==='pack') label=itemUnitLabel(1,l.pack_label) || 'pack';
        if (unit==='loose') label=itemUnitLabel(1,l.piece_label) || 'piece';
        return MF.fmt(l.rate,2)+(label ? ` <span class="si-drawer-sub" style="display:inline">/ ${MF.esc(label)}</span>` : '');
      }
      function taxCheck(extras, current) {
        const snap=extras.taxSnapshot; if (!snap) return '';
        const inter=snap.origin!==snap.supply, mismatch=inter ? (Number(current.cgst)||Number(current.sgst)) : Number(current.igst);
        return `<div class="si-drawer-sub">Tax states at sale: store ${MF.esc(snap.origin)} · place of supply ${MF.esc(snap.supply)}</div>`+(mismatch ? '<div class="si-drawer-sub" style="color:#b45309">Saved tax does not match the saved state comparison. Review the original invoice; recorded tax amounts are shown unchanged.</div>' : '');
      }
      function gstRows(r) {
        const parts = [];
        const items = Array.isArray(r.items) ? r.items : [];
        const rates = [...new Set(items.map(i => Number(i.gst_pct)).filter(n => Number.isFinite(n) && n > 0))];
        // Rates only annotate stored totals: never calculate or reclassify tax amounts.
        const label = (kind) => {
          if (rates.length === 1) return kind + ' (' + (kind === 'IGST' ? rates[0] : rates[0] / 2) + '%)';
          return kind + (rates.length > 1 ? ' (multiple GST rates)' : '');
        };
        if (Number(r.cgst)) parts.push([label('CGST'), r.cgst]);
        if (Number(r.sgst)) parts.push([label('SGST'), r.sgst]);
        if (Number(r.igst)) parts.push([label('IGST'), r.igst]);
        if (!parts.length) parts.push(['GST', r.gst_amount || 0]);
        return parts;
      }

      function batchCell(item) {
        if (!item.batch_no && !item.expiry_date) return '<span class="text-2">—</span>';
        const date = item.expiry_date ? `<div class="text-2 small-xs">${MF.fmtDate(String(item.expiry_date).slice(0, 10))}</div>` : '';
        const badge = item.batch_no ? `<span class="si-batch"><i class="bi bi-upc"></i>${MF.esc(item.batch_no)}</span>` : '';
        return date + badge;
      }

      function itemsTable(items) {
        if (!items.length) return '<div class="empty-state py-3"><i class="bi bi-list-ul"></i>Line items load from the sales invoice API.</div>';
        return `<div class="table-responsive"><table class="table table-mf mb-0">
          <thead><tr><th>Medicine</th><th>Batch</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Disc%</th><th class="text-end">GST%</th><th class="text-end">Amount</th></tr></thead>
          <tbody>${items.map((l) => `<tr>
            <td><div class="fw-semibold">${MF.esc(l.medicine_name || '—')}</div>${l.returned_qty ? `<span class="si-muted">Returned ${MF.num(l.returned_qty)}</span>` : ''}</td>
            <td>${batchCell(l)}</td>
            <td class="text-end num">${MF.num(l.qty)}${l.free_qty ? `<div class="text-2 small-xs">+${MF.num(l.free_qty)} free</div>` : ''}${l.unit_sold === 'loose' ? '<div class="text-2 small-xs">Loose</div>' : ''}</td>
            <td class="text-end num">${MF.fmt(l.rate, 2)}</td>
            <td class="text-end num">${Number(l.disc_pct) ? MF.fmt(l.disc_pct, 1) : '<span class="text-2">—</span>'}</td>
            <td class="text-end num">${Number(l.gst_pct) ? MF.fmt(l.gst_pct, 1) : '<span class="text-2">—</span>'}</td>
            <td class="text-end num fw-semibold">${MF.fmt(l.amount)}</td>
          </tr>`).join('')}</tbody>
        </table></div>`;
      }

      function totalsHtml(r) {
        const rows = [['Subtotal', r.subtotal], ['Discount', r.discount]].concat(gstRows(r), [['Round off', r.round_off]]);
        return `<div class="ms-auto mt-3" style="max-width:280px">
          ${rows.map(([label, value]) => `<div class="d-flex justify-content-between py-1"><span class="text-2">${label}</span><span class="num">${MF.fmt(value, 2)}</span></div>`).join('')}
          <div class="d-flex justify-content-between py-1 border-top mt-1"><strong>Total</strong><strong class="num">${MF.fmt(r.grand_total)}</strong></div>
          <div class="mt-1 small-xs text-2" style="line-height:1.45">In words: <b>${MF.esc(amtWords(r.grand_total))}</b></div>
          <div class="d-flex justify-content-between py-1"><span class="text-2">Paid</span><span class="num">${MF.fmt(r.amount_paid)}</span></div>
          <div class="d-flex justify-content-between py-1"><span class="text-2">Due</span><span class="num">${MF.fmt(r.balance_due)}</span></div>
          ${Number(r.refund_amount) ? `<div class="d-flex justify-content-between py-1"><span class="text-2">Refunded</span><span class="num">${MF.fmt(r.refund_amount)}</span></div>` : ''}
        </div>`;
      }

      function invoiceHtml(r) {
        const store = D.store || {};
        const phone = formatPhone(r.customer_phone);
        const split = r.payment_mode === 'split' && r.channel !== 'wholesale' ? ` — Cash ${MF.fmt(r.cash_amount, 2)} + UPI ${MF.fmt(r.upi_amount, 2)}` : '';
        const when = r.sale_time || '';
        const rows = (r.items || []).map((l, i) => `
          <tr>
            <td class="c">${i + 1}</td>
            <td>${MF.esc(l.medicine_name || '—')}${l.returned_qty ? `<div class="s">returned ${MF.num(l.returned_qty)}</div>` : ''}</td>
            <td>${MF.esc(l.batch_no || '—')}</td>
            <td>${l.expiry_date ? MF.fmtDate(String(l.expiry_date).slice(0, 10)) : '—'}</td>
            <td class="r">${MF.num(l.qty)}${l.free_qty ? ' +' + MF.num(l.free_qty) : ''}${l.unit_sold === 'loose' ? '<div class="s">loose</div>' : ''}</td>
            <td class="r">${MF.fmt(l.rate, 2)}</td>
            <td class="r">${Number(l.disc_pct) ? MF.fmt(l.disc_pct, 1) : '—'}</td>
            <td class="r">${Number(l.gst_pct) ? MF.fmt(l.gst_pct, 1) : '—'}</td>
            <td class="r b">${MF.fmt(l.amount)}</td>
          </tr>`).join('');
        const gstLines = gstRows(r).map(([k, v]) => `<div class="tl"><span>${k}</span><span>${MF.fmt(v, 2)}</span></div>`).join('');
        return `<style>
          @page { size: A5; margin: 10mm; }
          body { font-family: Arial, Helvetica, sans-serif; color:#111827; font-size:9.5px; line-height:1.45; }
          .band { border:1.5px solid #176B5B; border-radius:8px; padding:7px 9px; display:flex; gap:9px; align-items:center; }
          .lg { width:36px; height:36px; border-radius:9px; background:#176B5B; color:#fff; display:flex; align-items:center; justify-content:center; font-size:15px; font-weight:800; }
          .nm { font-size:14.5px; font-weight:800; } .sb { font-size:7.6px; color:#4b5563; margin-top:2px; line-height:1.5; }
          .rt { margin-left:auto; text-align:right; font-size:7.8px; color:#4b5563; line-height:1.55; }
          .tag { display:inline-block; border:1.4px solid #176B5B; color:#176B5B; font-size:7.5px; font-weight:800; letter-spacing:.12em; padding:1px 7px; border-radius:4px; text-transform:uppercase; }
          .meta { display:flex; gap:6px; margin:8px 0; }
          .meta > div { flex:1; border:1px solid #d1d5db; border-radius:6px; padding:5px 7px; font-size:8px; }
          .lbl { font-size:6.8px; text-transform:uppercase; letter-spacing:.07em; color:#6b7280; font-weight:800; margin-bottom:2px; }
          .who { font-weight:700; font-size:9.5px; } .s { font-size:7.5px; color:#6b7280; }
          table { width:100%; border-collapse:collapse; margin-top:4px; }
          th, td { border:1px solid #c9d2dd; padding:3.5px 4px; text-align:left; vertical-align:top; }
          th { background:#eef2f7; font-size:7px; text-transform:uppercase; letter-spacing:.05em; color:#1f2937; border-bottom:1.4px solid #111827; }
          tbody tr:nth-child(even) { background:#f8fafc; }
          thead { display:table-header-group; } tr { page-break-inside:avoid; }
          .r { text-align:right; } .c { text-align:center; } .b { font-weight:700; }
          .tw { display:flex; justify-content:flex-end; margin-top:6px; page-break-inside:avoid; }
          .tot { width:62mm; border:1px solid #c9d2dd; border-radius:6px; padding:5px 8px; }
          .tl { display:flex; justify-content:space-between; padding:1px 0; font-size:8.5px; color:#374151; }
          .grand { display:flex; justify-content:space-between; border-top:1.4px solid #111827; margin-top:4px; padding-top:4px; font-size:11px; font-weight:800; }
          .awr { margin-top:5px; border:0.5px dashed #9ca3af; border-radius:6px; padding:4px 8px; font-size:8.2px; color:#374151; page-break-inside:avoid; }
          .pft { margin-top:14px; border-top:0.5px solid #d1d5db; padding-top:4px; font-size:7.4px; color:#6b7280; display:flex; justify-content:space-between; gap:10px; page-break-inside:avoid; }
          .pay { margin-top:6px; border:1px dashed #9ca3af; border-radius:6px; padding:5px 8px; font-size:8.5px; display:flex; justify-content:space-between; page-break-inside:avoid; }
          .decl { margin-top:7px; font-size:7px; color:#6b7280; line-height:1.55; }
          .sg { margin-top:20px; display:flex; justify-content:space-between; font-size:8px; page-break-inside:avoid; }
          .sg div { border-top:1.1px solid #111827; padding-top:3px; min-width:34mm; text-align:center; }
        </style>
        <div class="band">
          <div class="lg">Rx</div>
          <div><div class="nm">${MF.esc(store.name || 'Optms Rx')}</div>
            <div class="sb">${MF.esc(store.address || '')}${store.phone ? ' · Ph: ' + MF.esc(store.phone) : ''}</div>
            <div class="sb">${store.gstin ? 'GSTIN: <b>' + MF.esc(store.gstin) + '</b>' : ''}${store.dl_no ? (store.gstin ? ' · ' : '') + 'Drug Licence: <b>' + MF.esc(store.dl_no) + '</b>' : ''}</div>
          </div>
          <div class="rt"><span class="tag">${MF.esc(r.channel === 'wholesale' ? 'Wholesale' : 'Retail')} Invoice</span><br>
            <b style="font-size:10px;color:#111827">${MF.esc(r.invoice_no || '—')}</b><br>
            ${r.sale_date ? MF.fmtDate(r.sale_date) : ''}${when ? ' · ' + when : ''}</div>
        </div>
        <div class="meta">
          <div><div class="lbl">Billed to</div><div class="who">${MF.esc(r.customer_name || 'Walk-in')}</div>
            ${phone ? `<div class="s">${MF.esc(phone)}</div>` : ''}
            ${r.gstin ? `<div class="s">GSTIN ${MF.esc(r.gstin)}</div>` : ''}${r.dl_no ? `<div class="s">DL ${MF.esc(r.dl_no)}</div>` : ''}
          </div>
          <div><div class="lbl">Prescriber</div><div class="who">${r.doctor_name ? MF.esc(r.doctor_name) : '—'}</div>
            ${r.doctor_specialty ? `<div class="s">${MF.esc(r.doctor_specialty)}</div>` : ''}
            ${r.doctor_reg_no ? `<div class="s"><b>Reg. No. ${MF.esc(r.doctor_reg_no)}</b></div>` : ''}
          </div>
        </div>
        <table>
          <thead><tr><th style="width:16px">Sr</th><th>Item</th><th style="width:52px">Batch</th><th style="width:52px">Expiry</th>
            <th class="r" style="width:34px">Qty</th><th class="r" style="width:44px">Rate</th><th class="r" style="width:30px">Disc%</th><th class="r" style="width:30px">GST%</th><th class="r" style="width:56px">Amount</th></tr></thead>
          <tbody>${rows || '<tr><td colspan="9" class="c" style="padding:10px">Line items not loaded.</td></tr>'}</tbody>
        </table>
        <div class="tw"><div class="tot">
          <div class="tl"><span>Subtotal</span><span>${MF.fmt(r.subtotal, 2)}</span></div>
          ${Number(r.discount) ? `<div class="tl"><span>Discount</span><span>− ${MF.fmt(r.discount, 2)}</span></div>` : ''}
          ${gstLines}
          ${Number(r.round_off) ? `<div class="tl"><span>Round off</span><span>${MF.fmt(r.round_off, 2)}</span></div>` : ''}
          <div class="grand"><span>GRAND TOTAL</span><span>${MF.fmt(r.grand_total, 2)}</span></div>
        </div></div>
        <div class="awr">Amount in words: <b>${MF.esc(amtWords(r.grand_total))}</b></div>
        <div class="pay">
          <span>Payment: <b>${MF.esc(payLabel(r.payment_mode))}</b>${split}</span>
          <span>Paid <b>${MF.fmt(r.amount_paid, 2)}</b> · Balance due <b>${MF.fmt(r.balance_due, 2)}</b></span>
        </div>
        ${Number(r.refund_amount) > 0.009 ? `<div class="decl" style="color:#B45309"><b>Note:</b> ${MF.fmt(r.refund_amount, 2)} returned against this invoice${r.return_count ? ` (${r.return_count} return${r.return_count > 1 ? 's' : ''})` : ''}; see the returns register.</div>` : ''}
        <div class="decl">System-generated invoice.</div>
        <div class="sg"><div>Customer signature</div><div>For ${MF.esc(store.name || 'Optms Rx')}</div></div>
        <div class="pft"><span>Printed by: <b>${MF.esc(state.me || 'System user')}</b></span><span>Printed on: <b>${nowStamp()}</b></span><span>Optms Rx · Sales Invoice</span></div>`;
      }

      function siSilentPrint(innerHtml) {
        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
        document.body.appendChild(frame);
        const doc = frame.contentWindow.document;
        doc.open();
        doc.write('<!doctype html><html><head><meta charset="utf-8"><title>Invoice</title></head><body>' + innerHtml + '</body></html>');
        doc.close();
        const done = () => setTimeout(() => { try { frame.remove(); } catch (e) { } }, 500);
        try {
          frame.contentWindow.addEventListener('afterprint', done);
          frame.contentWindow.focus();
          setTimeout(() => { try { frame.contentWindow.print(); } finally { done(); } }, 90);
        } catch (e) { done(); }
      }

      async function withItems(row) {
        if ((row.items && row.items.length) || !MF.Api.live || !row.id) return row;
        const res = await MF.Api.get('sales-invoices.php?id=' + encodeURIComponent(row.id));
        const data = res.data || {};
        const invoice = shape(Object.assign({}, row, data.invoice || {}, { items: data.items || [] }));
        const idx = state.rows.findIndex((r) => String(r.id) === String(row.id));
        if (idx >= 0) state.rows[idx] = invoice;
        return invoice;
      }

      const SI_STATES = { '01':'Jammu and Kashmir','02':'Himachal Pradesh','03':'Punjab','04':'Chandigarh','05':'Uttarakhand','06':'Haryana','07':'Delhi','08':'Rajasthan','09':'Uttar Pradesh','10':'Bihar','11':'Sikkim','12':'Arunachal Pradesh','13':'Nagaland','14':'Manipur','15':'Mizoram','16':'Tripura','17':'Meghalaya','18':'Assam','19':'West Bengal','20':'Jharkhand','21':'Odisha','22':'Chhattisgarh','23':'Madhya Pradesh','24':'Gujarat','26':'Dadra and Nagar Haveli and Daman and Diu','27':'Maharashtra','29':'Karnataka','30':'Goa','31':'Lakshadweep','32':'Kerala','33':'Tamil Nadu','34':'Puducherry','35':'Andaman and Nicobar Islands','36':'Telangana','37':'Andhra Pradesh','38':'Ladakh' };
      function supplyState(code) { code = String(code || ''); return SI_STATES[code] ? SI_STATES[code] + ' (' + code + ')' : ''; }
      function auditStamp(value) { const t = String(value || ''); const d = /^\d{4}-\d{2}-\d{2}/.test(t) ? MF.fmtDate(t.slice(0,10)) : ''; const c = saleClock(t); return [d,c].filter(Boolean).join(' · ') || 'Time unavailable'; }

      function rxDetails(extras, current) {
        const rx=extras.prescription, status=extras.rxLinkStatus || (extras.rxLinkAvailable ? 'unlinked' : 'unavailable');
        let line;
        if (rx) {
          const url=String(rx.image_path || '');
          const safe=/^api\/v1\/rx-capture\.php\?image=[1-9][0-9]*$/.test(url) || /^rx-inbox-store\/[A-Za-z0-9._-]+$/.test(url);
          const name=MF.esc(rx.rx_no || ('Prescription #' + rx.id));
          if (safe) line=`<a href="${MF.esc(url)}" target="_blank" rel="noopener noreferrer">${name} · View attachment</a>`;
          else if (rx.image_status==='unsupported') line=name+' · Image recorded, but its format or location is not supported';
          else line=name+' · No image attached';
          if (rx.doctor_name && String(rx.doctor_id || '') !== String(current.doctor_id || '')) line+=`<div class="si-drawer-sub">Prescription prescriber: ${MF.esc(rx.doctor_name)}${rx.doctor_reg_no ? ' · Reg. No: ' + MF.esc(rx.doctor_reg_no) : ''} <span>(linked prescription record)</span></div>`;
        } else if (status==='unlinked') line='No prescription linked to this invoice';
        else if (status==='missing_record') line='The linked prescription record was not found';
        else line='Prescription link unavailable — retry or check the invoice details API';
        return line;
      }
      function invoiceTerms(extras, current) {
        if (!extras.invoiceSettingsAvailable) return 'Invoice settings unavailable';
        const settings=extras.invoiceSettings || {}, text=current.channel==='wholesale' ? settings.inv_ws_terms : settings.inv_retail_terms;
        return text && String(text).trim() ? MF.esc(text) + '<br><small>Current settings — not a historical invoice snapshot</small>' : 'No terms configured for this invoice type.';
      }

      let drawerRequest = 0;
      $('#siViewModal').addEventListener('hide.bs.modal', () => { drawerRequest++; state.current = null; });
      async function openView(row) {
        const request = ++drawerRequest;
        state.current = row;
        const body = $('#siViewBody');
        const heading = $('#siFixedHeading');
        heading.innerHTML = '<h2 id="siViewTitle" class="visually-hidden">Invoice details</h2>';
        body.scrollTop = 0;
        body.innerHTML = '<div class="si-drawer-loading"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading invoice…</div>';
        bootstrap.Modal.getOrCreateInstance($('#siViewModal')).show();
        let current;
        try { current = await withItems(row); }
        catch (e) {
          if (request !== drawerRequest) return;
          state.current = null;
          body.innerHTML = '<div class="si-drawer-loading">Could not load invoice details. Close and try again.</div>';
          MF.toast(e.message || 'Could not load invoice', 'err', 'Invoice');
          return;
        }
        if (request !== drawerRequest) return;
        state.current = current;
        let extras = { address:'', auditAvailable:false, events:[], rxLinkAvailable:false, rxLinkStatus:'unavailable', prescription:null, invoiceSettings:{}, invoiceSettingsAvailable:false };
        if (MF.Api.live && current.id) {
          try { const r = await MF.Api.get('invoice-extras.php?id=' + encodeURIComponent(current.id)); const data=r && r.data || {}; if (!data.invoice_no || String(data.invoice_no) !== String(current.invoice_no)) throw new Error('Invoice identity mismatch'); extras = Object.assign(extras, data); }
          catch (e) { console.warn('Invoice extra details unavailable:', e); }
        }
        if (request !== drawerRequest) return;
        current.customer_address = extras.address || '';
        const phone = formatPhone(current.customer_phone);
        const due = Number(current.balance_due) || 0;
        const items = current.items || [];
        const numRows = [['Subtotal', current.subtotal], ['Discount', current.discount]].concat(gstRows(current), [['Round off', current.round_off]]);
        heading.innerHTML = `<div class="si-drawer-heading"><div><h2 id="siViewTitle">Invoice ${MF.esc(current.invoice_no || '—')}</h2><div class="si-drawer-stamp">Issued: ${current.sale_date ? MF.esc(MF.fmtDate(current.sale_date)) : '—'}${current.sale_time ? ' · ' + MF.esc(current.sale_time) : ''}</div></div><div class="si-drawer-badges">${channelBadge(current.channel)}${statusBadge(current.status)}${paymentBadge(current.payment_mode)}</div></div>`;
        body.innerHTML = `
          <div class="si-drawer-total ${due > .009 ? 'is-unpaid' : ''}"><div><b>Grand total: ${MF.fmt(current.grand_total, 2)}</b><small>Payment method: ${MF.esc(payLabel(current.payment_mode))} · Recorded paid: ${MF.fmt(current.amount_paid, 2)}</small></div>${statusBadge(current.status)}</div>
          <section class="si-drawer-section"><div class="si-drawer-section-inner"><h3 class="si-drawer-kicker">Customer details</h3><div class="si-drawer-name">${MF.esc(current.customer_name || 'Walk-in')}${phone ? ' · ' + MF.esc(phone) : ''}</div>${extras.address ? `<div class="si-drawer-sub">${MF.esc(extras.address)} <span title="Current customer record">(current address)</span></div>` : ''}${(current.gstin || current.dl_no) ? `<div class="si-drawer-sub">${current.gstin ? 'GSTIN: ' + MF.esc(current.gstin) : ''}${current.gstin && current.dl_no ? ' · ' : ''}${current.dl_no ? 'DL No: ' + MF.esc(current.dl_no) : ''}</div>` : ''}<div class="si-drawer-sub">Place of supply: ${supplyState(extras.supply_state) ? MF.esc(supplyState(extras.supply_state)) + ' <span title="From the current customer profile, not the invoice snapshot">(current customer profile)</span>' : 'Not recorded'}</div></div></section>
          <section class="si-drawer-section"><div class="si-drawer-items-head"><h3 class="si-drawer-kicker mb-0">Items · ${MF.num(current.item_count)} item(s) · ${MF.num(current.qty)} qty</h3></div>
            <div class="table-responsive"><table class="table table-mf"><thead><tr><th>Medicine / Batch</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">GST</th><th class="text-end">Amount</th></tr></thead><tbody>${items.length ? items.map(l => `<tr><td><div class="fw-semibold">${MF.esc(l.medicine_name || '—')}</div><div class="si-drawer-sub">${l.batch_no ? 'Batch: ' + MF.esc(l.batch_no) : 'Batch unavailable'}${l.expiry_date ? ' · Exp: ' + MF.esc(MF.fmtDate(l.expiry_date)) : ''}</div></td><td class="text-end num">${itemQtyHtml(l)}${l.free_qty ? `<div class="si-drawer-sub">+${MF.num(l.free_qty)} free</div>` : ''}</td><td class="text-end num">${itemRateHtml(l)}${Number(l.disc_pct) ? `<div class="si-drawer-sub">Disc ${MF.esc(String(l.disc_pct))}%</div>` : ''}</td><td class="text-end num">${MF.esc(String(l.gst_pct || 0))}%</td><td class="text-end num fw-semibold">${MF.fmt(l.amount, 2)}</td></tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted py-3">No item details available.</td></tr>'}</tbody></table></div>
            <div class="si-drawer-totals"><div class="si-drawer-summary-align">${numRows.map(([label,value]) => `<div class="si-drawer-total-row"><span>${MF.esc(label)}</span><strong>${MF.fmt(value, 2)}</strong></div>`).join('')}<div class="si-drawer-total-row is-grand"><span>Total payable</span><strong>${MF.fmt(current.grand_total, 2)}</strong></div><div class="si-drawer-total-row"><span class="is-paid">Recorded paid: ${MF.fmt(current.amount_paid, 2)}</span><strong class="${due > .009 ? 'is-due' : ''}">Balance: ${MF.fmt(due, 2)}</strong></div></div>${taxCheck(extras, current)}</div>
          </section>
          ${current.channel === 'wholesale' ? `<section class="si-drawer-section"><div class="si-drawer-section-inner"><h3 class="si-drawer-kicker">Prescription &amp; doctor</h3><div class="si-drawer-sub">Not required for wholesale invoices.</div>${current.doctor_name ? `<div class="si-drawer-sub">Recorded doctor: ${MF.esc(current.doctor_name)}</div>` : ''}${extras.prescription ? `<div class="si-drawer-sub"><i class="bi bi-paperclip"></i> ${rxDetails(extras,current)}</div>` : ''}</div></section>` : `<section class="si-drawer-section"><div class="si-drawer-section-inner"><h3 class="si-drawer-kicker">Prescription &amp; doctor</h3><div class="si-reference-value">${current.doctor_name ? 'Attached doctor: ' + MF.esc(current.doctor_name) : 'No doctor attached'}</div>${current.doctor_specialty || current.doctor_reg_no ? `<div class="si-drawer-sub">${current.doctor_specialty ? MF.esc(current.doctor_specialty) : ''}${current.doctor_specialty && current.doctor_reg_no ? ' · ' : ''}${current.doctor_reg_no ? 'Reg. No: ' + MF.esc(current.doctor_reg_no) : ''}</div>` : ''}<div class="si-drawer-sub"><i class="bi bi-paperclip"></i> ${rxDetails(extras, current)}</div></div></section>`}
          <section class="si-drawer-section"><div class="si-drawer-section-inner">
            <div class="si-reference-block"><h3 class="si-drawer-kicker">Payment receipt</h3><div class="si-receipt-pill ${due > .009 ? 'is-pending' : ''}"><i class="bi ${due > .009 ? 'bi-clock' : 'bi-check-circle-fill'}"></i><span>${due > .009 ? 'PAYMENT RECORDED' : 'FULLY PAID'} — ${MF.fmt(current.amount_paid, 2)} · Balance due: ${MF.fmt(due, 2)}</span></div></div>
            <div class="si-reference-block"><h3 class="si-drawer-kicker">Invoice activity &amp; audit trail</h3><div class="si-drawer-kicker">Audit trail &amp; history</div><div class="si-audit-line"><span class="si-audit-dot"></span><span class="si-audit-time">${current.sale_date ? MF.esc(MF.fmtDate(current.sale_date)) : '—'}${current.sale_time ? ' · ' + MF.esc(current.sale_time) : ''}</span><span>Invoice recorded</span></div>${extras.events.length ? extras.events.map(e => `<div class="si-audit-line"><span class="si-audit-dot"></span><span class="si-audit-time">${MF.esc(auditStamp(e.created_at))}</span><span><b>${MF.esc(String(e.event || '').replace(/_/g,' '))}</b>${e.detail ? ' · ' + MF.esc(e.detail) : ''}</span></div>`).join('') : `<div class="si-drawer-sub">${extras.auditAvailable ? 'No additional recorded audit events.' : 'Additional audit history unavailable.'}</div>`}</div>
            <div class="si-reference-block"><h3 class="si-drawer-kicker">Terms &amp; conditions</h3><div class="si-drawer-sub" style="white-space:pre-wrap">${invoiceTerms(extras, current)}</div></div>
            <div class="si-reference-block"><h3 class="si-drawer-kicker">Authorized signature</h3><div class="si-reference-value">${extras.invoiceSettings.store_name ? 'For ' + MF.esc(extras.invoiceSettings.store_name) : 'Authorized signatory'}</div><div class="si-drawer-sub">${extras.invoiceSettings.inv_signatory ? MF.esc(extras.invoiceSettings.inv_signatory) + ' · Authorized signatory (current settings)' : 'Authorized signatory name not configured'}</div></div>
          </div></section>
          ${Number(current.refund_amount) > .009 ? `<section class="si-drawer-section"><div class="si-drawer-section-inner"><h3 class="si-drawer-kicker">Returns</h3><div class="si-drawer-name">${MF.fmt(current.refund_amount, 2)} returned</div><div class="si-drawer-sub">See the sales returns ledger for details.</div></div></section>` : ''}`;
      }

      async function printInvoice(row) {
        try {
          const current = await withItems(row);
          state.current = current;
          siSilentPrint(invoiceHtml(current));
        } catch (e) {
          MF.toast(e.message, 'err', 'Could not print invoice');
        }
      }

      // Self-contained basic PDF: avoids sending customer data to a third-party service.
      function downloadInvoicePdf(r) {
        const text = x => String(x == null ? '' : x).replace(/₹/g,'INR ').replace(/[–—−]/g,'-').replace(/[^\x20-\x7e]/g,'?');
        const money = n => 'INR ' + (Number(n) || 0).toFixed(2);
        const lines = [ 'SALES INVOICE', 'Invoice: ' + (r.invoice_no || '-'), 'Date: ' + (r.sale_date || '-') + (r.sale_time ? '  ' + r.sale_time : ''), 'Type: ' + r.channel + '    Payment: ' + payLabel(r.payment_mode), 'Customer: ' + (r.customer_name || 'Walk-in'), 'Phone: ' + (r.customer_phone || '-'), 'Current address: ' + (r.customer_address || 'Unavailable'), 'GSTIN: ' + (r.gstin || '-') + '    DL: ' + (r.dl_no || '-'), '', 'ITEMS', ];
        (r.items || []).forEach((item, i) => {
          lines.push((i+1) + '. ' + (item.medicine_name || '-') + ' | Batch: ' + (item.batch_no || '-') + ' | Exp: ' + (item.expiry_date || '-'));
          lines.push('    Qty: ' + (item.qty || 0) + (item.free_qty ? ' (+' + item.free_qty + ' free)' : '') + '  Rate: ' + money(item.rate) + '  Disc: ' + (item.disc_pct || 0) + '%  GST: ' + (item.gst_pct || 0) + '%  Amount: ' + money(item.amount));
        });
        if (!(r.items || []).length) lines.push('No item details available.');
        lines.push('', 'Subtotal: ' + money(r.subtotal), 'Discount: ' + money(r.discount));
        gstRows(r).forEach(([name, value]) => lines.push(name + ': ' + money(value)));
        lines.push('Round off: ' + money(r.round_off), 'GRAND TOTAL: ' + money(r.grand_total), 'Recorded paid: ' + money(r.amount_paid), 'Balance due: ' + money(r.balance_due));
        const wrapped = [];
        lines.forEach(line => { const value = text(line); if (!value) { wrapped.push(''); return; } for (let i=0; i<value.length; i+=94) wrapped.push(value.slice(i,i+94)); });
        const pages = []; for (let i=0; i<wrapped.length; i+=48) pages.push(wrapped.slice(i,i+48));
        const objects = []; const add = value => { objects.push(value); return objects.length; };
        const catalog = add(''), root = add(''), font = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
        const pageIds = [];
        pages.forEach((page, i) => {
          const escape = v => v.replace(/([\\()])/g, '\\$1');
          const stream = 'BT /F1 9 Tf 42 806 Td 15 TL ' + page.map(v => '(' + escape(v) + ') Tj T*').join(' ') + ' (Page ' + (i+1) + ' of ' + pages.length + ') Tj ET';
          const content = add('<< /Length ' + stream.length + ' >>\nstream\n' + stream + '\nendstream');
          pageIds.push(add('<< /Type /Page /Parent ' + root + ' 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ' + font + ' 0 R >> >> /Contents ' + content + ' 0 R >>'));
        });
        objects[catalog-1] = '<< /Type /Catalog /Pages ' + root + ' 0 R >>';
        objects[root-1] = '<< /Type /Pages /Kids [' + pageIds.map(id => id + ' 0 R').join(' ') + '] /Count ' + pageIds.length + ' >>';
        let doc = '%PDF-1.4\n', offsets = [0];
        objects.forEach((obj,i) => { offsets.push(doc.length); doc += (i+1) + ' 0 obj\n' + obj + '\nendobj\n'; });
        const xref = doc.length; doc += 'xref\n0 ' + (objects.length+1) + '\n0000000000 65535 f \n';
        offsets.slice(1).forEach(n => { doc += String(n).padStart(10,'0') + ' 00000 n \n'; });
        doc += 'trailer\n<< /Size ' + (objects.length+1) + ' /Root ' + catalog + ' 0 R >>\nstartxref\n' + xref + '\n%%EOF';
        const url = URL.createObjectURL(new Blob([doc], {type:'application/pdf'})); const a = document.createElement('a'); a.href = url; a.download = 'invoice-' + String(r.invoice_no || 'sale').replace(/[^a-z0-9_-]+/gi,'-') + '.pdf'; a.click(); setTimeout(() => URL.revokeObjectURL(url), 30000);
      }
      async function startPdf() {
        if (!state.current) return;
        try { const r = await withItems(state.current); downloadInvoicePdf(r); }
        catch (e) { MF.toast(e.message || 'Unable to create PDF', 'err', 'PDF'); }
      }

      function exportCsv() {
        const list = filtered();
        MF.exportCSV('sales-invoices.csv',
          ['Invoice', 'Date', 'Channel', 'Customer', 'Phone', 'Doctor', 'Items', 'Payment', 'Total', 'Paid', 'Due', 'Status'],
          list.map((r) => [r.invoice_no, r.sale_time ? r.sale_date + ' ' + r.sale_time : r.sale_date, r.channel, r.customer_name, formatPhone(r.customer_phone), r.doctor_name, r.item_count, payLabel(r.payment_mode), r.grand_total, r.amount_paid, r.balance_due, r.status]));
      }

      /* ------- Prescribing doctor — attach / change on posted invoices -------
         New bills carry the doctor from checkout (pos.js → sale-doctor.php);
         this dialog fixes the past ones by invoice number. */
      const siDocDlg = document.createElement('dialog');
      siDocDlg.id = 'siDocDialog';
      siDocDlg.setAttribute('aria-label', 'Change prescribing doctor');
      siDocDlg.innerHTML = `
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">
          <span style="width:30px;height:30px;border-radius:50%;background:#176B5B;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem">Rx</span>
          <div style="min-width:0"><div style="font-weight:700;color:#1B2430">Prescribing doctor</div><div id="siDocSub" style="font-size:.74rem;color:#8B9BB0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:290px"></div></div>
          <button type="button" data-x aria-label="Close" style="margin-left:auto;border:0;background:transparent;color:#8B9BB0;cursor:pointer;font-size:1.05rem;padding:4px;line-height:1">✕</button>
        </div>
        <div id="siDocList"></div>`;
      document.body.appendChild(siDocDlg);
      let siDocInv = '';

      function docRowHtml(d, curId) {
        const on = String(d.id) === String(curId || '');
        return `<label style="display:flex;align-items:center;gap:9px;padding:8px 9px;border-radius:9px;cursor:pointer;${on ? 'background:#E6F1EE;' : ''}">
          <input type="radio" name="si-doc" value="${MF.esc(d.id)}" ${on ? 'checked' : ''} style="accent-color:#176B5B">
          <span style="min-width:0"><span style="display:block;font-weight:650;font-size:.86rem;color:#1B2430;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${MF.esc(d.name)}</span>${d.specialty || d.clinic ? `<span style="display:block;font-size:.7rem;color:#8B9BB0">${MF.esc([d.specialty, d.clinic].filter(Boolean).join(' · '))}</span>` : ''}</span>
          ${on ? '<span style="margin-left:auto;font-size:.64rem;font-weight:800;letter-spacing:.05em;color:#176B5B;white-space:nowrap">CURRENT</span>' : ''}
        </label>`;
      }

      async function attachDoctor(row, inv) {
        if (row.channel === 'wholesale') { MF.toast('Doctor attachment is not required for wholesale invoices.', 'info'); return; }
        siDocInv = String(inv || row.invoice_no || '');
        $('#siDocSub').textContent = siDocInv + (row.customer_name ? ' · ' + row.customer_name : '');
        const list = $('#siDocList');
        list.innerHTML = '<div style="padding:14px;text-align:center;color:#8B9BB0;font-size:.85rem">Loading doctors…</div>';
        siDocDlg.showModal ? siDocDlg.showModal() : siDocDlg.setAttribute('open', '');
        try {
          let rows = Array.isArray(D.doctors) && D.doctors.length ? D.doctors : [];
          if (!rows.length && MF.Api.live) {
            const res = await MF.Api.get('doctors.php');
            rows = Array.isArray(res.data) ? res.data : ((res.data && res.data.doctors) || []);
            D.doctors = rows;
          }
          rows = rows.filter((d) => d && d.name && String(d.status || 'Active') !== 'Inactive').sort((a, b) => String(a.name).localeCompare(String(b.name)));
          list.innerHTML = rows.length ? rows.map((d) => docRowHtml(d, row.doctor_id)).join('') : '<div style="padding:14px;text-align:center;color:#8B9BB0;font-size:.85rem">No doctors yet — add them on the Doctors page.</div>';
        } catch (err) {
          list.innerHTML = '<div style="padding:14px;text-align:center;color:#B02A37;font-size:.85rem">Could not load doctors.</div>';
        }
      }

      siDocDlg.addEventListener('click', (e) => { if (e.target.closest('[data-x]')) siDocDlg.close(); });
      siDocDlg.addEventListener('change', async (e) => {
        const inp = e.target.closest('input[name="si-doc"]');
        if (!inp) return;
        const docId = inp.value;
        const row = (state.rows || []).find((r) => String(r.invoice_no) === siDocInv);
        try {
          if (MF.Api.live) {
            await MF.Api.post('sale-doctor.php', { invoiceNo: siDocInv, doctorId: docId });
            const res = await MF.Api.get('sales-invoices.php');
            const fresh = (res.data && (res.data.ledger || res.data.invoices)) || (Array.isArray(res.data) ? res.data : []);
            if (fresh.length) { state.rows = fresh.map((raw, i) => shape(raw, i)); }
          } else if (row) {
            const d = (D.doctors || []).find((x) => String(x.id) === String(docId));
            row.doctor_id = Number(docId);
            row.doctor_name = d ? d.name : '';
          }
          render();
          siDocDlg.close();
          MF.toast('Doctor saved on ' + siDocInv + '.', 'success', 'Invoice updated');
        } catch (err) {
          MF.toast(err.message || 'Could not save the doctor.', 'danger');
        }
      });

      document.addEventListener('DOMContentLoaded', async () => {
        await MF.boot();
        const params = new URLSearchParams(location.search);
        const deepInvoice = params.get('invoice') || params.get('no') || '';
        const deepId = params.get('id') || '';
        if (deepInvoice) {
          state.q = deepInvoice;
          $('#siSearch').value = deepInvoice;
        }
        if (MF.Api.live) {
          try {
            const res = await MF.Api.get('sales-invoices.php');
            state.rows = ((res.data || {}).ledger || []).map(shape);
          } catch (e) {
            MF.toast(e.message, 'err', 'Could not load sales invoices');
            state.rows = demoPayload();
          }
        } else {
          state.rows = demoPayload();
        }
        $('#siSearch').addEventListener('input', (e) => { state.q = e.target.value; state.page = 1; render(); });
        $('#siFrom').addEventListener('change', (e) => { state.from = e.target.value; state.page = 1; render(); });
        $('#siTo').addEventListener('change', (e) => { state.to = e.target.value; state.page = 1; render(); });
        $('#siExport').addEventListener('click', exportCsv);
        $('#siPrint').addEventListener('click', () => { if (state.current) printInvoice(state.current); });
        $('#siPrintTop').addEventListener('click', () => { if (state.current) printInvoice(state.current); });
        $('#siPdf').addEventListener('click', startPdf);
        $('#siPdfTop').addEventListener('click', startPdf);
        render();
        if (!state.opened && (deepInvoice || deepId)) {
          state.opened = true;
          const hit = state.rows.find((r) => (deepId && String(r.id) === String(deepId)) || (deepInvoice && String(r.invoice_no).toLowerCase() === deepInvoice.toLowerCase()));
          if (hit) openView(hit);
        }
      });
    })();
  </script>
</body>
</html>
