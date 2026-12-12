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
  <title>Suppliers · OPTMS-RX</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body data-page="suppliers">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-truck me-2 text-success"></i>Suppliers</h1>
            <p class="page-sub" id="suCount"></p>
          </div>
          <div class="ms-auto d-flex gap-2">
            <button class="btn btn-mf" id="suAddBtn"><i class="bi bi-plus-lg me-1"></i>Add Supplier</button>
          </div>
        </div>

        <div class="row g-3 mb-3" id="suKpis"></div>

        <div class="card-mf p-3 mb-3">
          <div class="row g-2">
            <div class="col-md-6">
              <div class="input-group"><span class="input-group-text"><i class="bi bi-search"></i></span>
              <input class="form-control" id="suSearch" placeholder="Search supplier, phone, GSTIN…"></div>
            </div>
            <div class="col-md-4">
              <select class="form-select" id="suDue">
                <option value="">All Payables</option>
                <option value="due">Outstanding Payable</option>
                <option value="clear">Fully Paid</option>
              </select>
            </div>
          </div>
        </div>

        <div class="card-mf">
          <div class="table-scroll" style="max-height:none">
            <table class="table table-mf">
              <thead>
                <tr>
                  <th>Supplier Name</th><th>Phone</th><th>GSTIN</th><th>Drug License</th>
                  <th class="text-end">Total Purchase</th><th class="text-end">Paid</th><th class="text-end">Due</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody id="suBody"></tbody>
            </table>
          </div>
        </div>

      </main>
    </div>
  </div>

  <!-- Add supplier modal -->
  <div class="modal fade" id="suAddModal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Add Supplier</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Supplier Name <span class="req">*</span></label><input class="form-control" id="suName"></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">GSTIN</label><input class="form-control" id="suGstin"></div>
            <div class="col-6"><label class="form-label">Drug License No.</label><input class="form-control" id="suDl"></div>
          </div>
          <div class="mb-2"><label class="form-label">Phone</label><input class="form-control" id="suPhone"></div>
          <div><label class="form-label">Address</label><textarea class="form-control" id="suAddr" rows="2"></textarea></div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-mf" id="suAddSave"><i class="bi bi-check2 me-1"></i>Save Supplier</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Profile modal -->
  <div class="modal fade" id="suProfileModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="suProfileTitle"></h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <ul class="nav nav-pills-mf mb-3">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#suTabOverview">Overview</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#suTabPurchases">Purchase History</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#suTabPayments">Payments</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#suTabOutstanding">Outstanding</button></li>
          </ul>
          <div class="tab-content" id="suProfileBody"></div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Close</button>
          <button class="btn btn-mf" id="suPayBtn"><i class="bi bi-cash-coin me-1"></i>Make Payment</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Pay supplier modal -->
  <div class="modal fade" id="suPayModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-mf-sm">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Supplier Payment</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="alert alert-light border py-2 small" id="suPayDueInfo"></div>
          <div class="mb-2"><label class="form-label">Amount (₹) <span class="req">*</span></label><input type="number" class="form-control" id="suPayAmt" min="1"></div>
          <div><label class="form-label">Mode</label>
            <select class="form-select" id="suPayMode"><option value="Bank">Bank Transfer</option><option value="Cash">Cash</option><option value="UPI">UPI</option><option value="Cheque">Cheque</option></select></div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-mf" id="suPaySave">Record Payment</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app-v11.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', async () => {
      await MF.boot();
    (function () {
      const MF = window.MF, D = window.MF_DATA;
      const $ = (s) => document.querySelector(s);
      /* Only the id is held, plus the last ledger payload: D.suppliers rows
         are mutated in place by syncDues() and rebuilt by rehydrate(), so any
         supplier object captured while painting goes stale. */
      let currentId = null;
      let lastLedger = null;
      let ledgerId = null;   /* which supplier lastLedger belongs to */
      let ledgerError = '';  /* set when the ledger could not be read at all */

      function filtered() {
        const q = $('#suSearch').value.toLowerCase(), due = $('#suDue').value;
        return D.suppliers.filter((s) => {
          if (q && !(s.name + (s.phone || '') + (s.gstin || '')).toLowerCase().includes(q)) return false;
          if (due === 'due' && s.due <= 0) return false;
          if (due === 'clear' && s.due > 0) return false;
          return true;
        });
      }

      function renderKpis() {
        $('#suKpis').innerHTML = [
          ['Total Suppliers', D.suppliers.length, 'primary', 'truck'],
          ['Lifetime Purchases', MF.fmt(D.suppliers.reduce((s, x) => s + x.totalPurchases, 0)), 'info', 'bag-check'],
          ['Outstanding Payables', MF.fmt(D.suppliers.reduce((s, x) => s + x.due, 0)), 'warning', 'wallet2'],
          ['Suppliers with Due', D.suppliers.filter((x) => x.due > 0).length, 'danger', 'exclamation-triangle']
        ].map(([l, v, tone, icon]) => `
          <div class="col-6 col-xl-3"><div class="card-mf kpi-card h-100">
            <div class="kpi-icon tone-${tone}"><i class="bi bi-${icon}"></i></div>
            <div><div class="kpi-label">${l}</div><div class="kpi-value num">${v}</div></div>
          </div></div>`).join('');
      }

      function render() {
        const list = filtered();
        $('#suCount').textContent = `${D.suppliers.length} supplier(s)`;
        $('#suBody').innerHTML = list.map((s) => `
          <tr>
            <td><div class="td-title">${MF.esc(s.name)}</div><div class="td-sub">${MF.esc(s.address || '')}</div></td>
            <td class="num">${MF.esc(s.phone || '—')}</td>
            <td class="num text-2">${MF.esc(s.gstin || '—')}</td>
            <td class="num text-2">${MF.esc(s.dlNo || '—')}</td>
            <td class="text-end num">${MF.fmt(s.totalPurchases)}</td>
            <td class="text-end num text-success">${MF.fmt(s.paid)}</td>
            <td class="text-end num fw-semibold ${s.due ? 'text-danger' : ''}">${MF.fmt(s.due)}${!s.due && s.advance > 0 ? `<div class="text-2" style="font-size:.68rem;font-weight:600">ADV +₹${MF.fmt(s.advance)}</div>` : ''}</td>
            <td class="text-end row-actions"><button class="btn btn-sm btn-mf-soft" data-view="${s.id}">Profile</button></td>
          </tr>`).join('') || `<tr><td colspan="8"><div class="empty-state"><i class="bi bi-truck"></i>No suppliers match the filters.</div></td></tr>`;
        $('#suBody').querySelectorAll('[data-view]').forEach((b) => b.addEventListener('click', () => openProfile(b.dataset.view)));
      }

      async function openProfile(id) {
        currentId = Number(id);
        const s0 = MF.sup(currentId);
        $('#suProfileTitle').textContent = (s0 && s0.name) || 'Supplier';
        $('#suProfileBody').innerHTML = `<div class="text-center text-2 p-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>`;
        new bootstrap.Modal($('#suProfileModal')).show();

        /* Wait for the ledger-truth dues before painting. The page's first
           render carries bootstrap's cached payable, which can still show a
           bill the Dues endpoint has already cleared (823 billed - 726 paid
           = 97 cached, while every bill's balance_due is 0). Painting that
           number into the Outstanding tab is what made the modal claim a due
           the Make Payment button then correctly refused. */
        await loadProfile();
      }

      /* Ledger + dues always land together, and lastLedger is tagged with the
         id it was fetched for, so a refresh can never paint one supplier's
         bills under another's name. */
      async function loadProfile() {
        const want = currentId;
        try {
          /* ONE book for the whole profile: the Supplier Dues ledger is the same
             endpoint that decides the Due column behind this modal. party-ledger
             was a second, thinner source — no paid/due per bill, no time — which
             is exactly how this modal ended up disagreeing with the list.
             ?id= returns this supplier's row plus their bills and payments, with
             account payments already apportioned onto the bills (core/Ledger.php). */
          const [res] = await Promise.all([
            MF.Api.get('supplier-dues.php?id=' + want),
            syncDues(),
          ]);
          lastLedger = (res && res.data) ? res.data : res;
          ledgerError = '';
        } catch (e) {
          const msg = String((e && e.message) || '');
          if (/not found/i.test(msg)) {
            /* The dues ledger only lists suppliers who have bills or payments —
               a brand-new supplier legitimately has neither. Not an error. */
            lastLedger = { bills: [], payments: [] };
            ledgerError = '';
          } else {
            lastLedger = null;
            ledgerError = msg || 'Could not load the supplier ledger.';
            MF.toast(ledgerError, 'danger');
          }
        }
        if (currentId !== want) return;
        ledgerId = want;
        paintProfile();
      }

      /* Date plus the time the entry was actually made, 12-hour with seconds
         ("12 Dec 2026 / 4:35:12 PM"). A table whose column stores no time shows
         the date alone — never an invented 12:00:00 AM. */
      const fmtClock = (t) => MF.clock(t);
      function whenCell(datePart, timePart) {
        const clock = fmtClock(timePart);
        return `<div class="num">${datePart ? MF.fmtDate(datePart) : '—'}</div>${clock ? `<div class="text-2" style="font-size:.68rem">${clock}</div>` : ''}`;
      }
      const srcBadge = (t) => MF.tag(t);

      /* EVERY payment this supplier has received, in one table, each row labelled
         with the book it came from:
           "At purchase" — money settled on the bill itself (purchases.amount_paid),
                          which is never mirrored into the payments table
           "Account"    — money paid from this modal, the Supplier Dues ledger or
                          the Payments page (the payments table)
         Showing only the second group is what made a ₹197 counter settlement look
         like it had gone missing. */
      function allPayments(bills, payments) {
        const acct = payments.map((p) => ({
          date: p.payment_date, time: p.time, mode: p.mode, amount: Number(p.amount) || 0,
          src: 'Account', ref: p.note || 'Account payment',
        }));
        const atBill = bills
          .map((b) => ({ b, amt: Number(b.bill_amount_paid != null ? b.bill_amount_paid : b.amount_paid) || 0 }))
          .filter((x) => x.amt > 0.009)
          .map((x) => ({
            date: x.b.invoice_date, time: x.b.time, mode: x.b.payment_mode || 'Cash', amount: x.amt,
            src: 'At purchase', ref: x.b.invoice_no || '—',
          }));
        return acct.concat(atBill).sort((a, b) =>
          (`${b.date} ${b.time || ''}`).localeCompare(`${a.date} ${a.time || ''}`));
      }

      /* Which pill is showing. A repaint that always activates Overview is what
         made every tab look like it was still showing the Overview pane. */
      function activePane() {
        const on = document.querySelector('#suProfileModal .nav-link.active');
        const id = on && on.getAttribute('data-bs-target');
        return id && /^#suTab[A-Za-z]+$/.test(id) ? id : '#suTabOverview';
      }

      function paintProfile() {
        const s = MF.sup(currentId);
        if (!s) return;
        const bills = ((lastLedger && lastLedger.bills) || []).slice()
          .sort((a, b) => String(b.invoice_date || '').localeCompare(String(a.invoice_date || '')));
        const payments = (lastLedger && lastLedger.payments) || [];
        const pays = allPayments(bills, payments);
        /* Effective per-bill due: bill balance minus what account payments have
           settled, oldest bill first. A bill cleared from Profile is not listed. */
        const openBills = bills.filter((b) => Number(b.balance_due) > 0.009);
        const billPaid = bills.reduce((n, b) => n + (Number(b.bill_amount_paid != null ? b.bill_amount_paid : b.amount_paid) || 0), 0);
        const acctPaid = s.paidViaAccount != null ? Number(s.paidViaAccount) : payments.reduce((n, p) => n + (Number(p.amount) || 0), 0);
        const shown = activePane();
        const pane = (id) => `tab-pane fade${shown === '#' + id ? ' show active' : ''}`;

        $('#suProfileTitle').textContent = s.name;
        $('#suProfileBody').innerHTML = `
          <div class="${pane('suTabOverview')}" id="suTabOverview">
            <div class="row g-3 mb-3">
              ${[['Phone', s.phone || '—'], ['GSTIN', s.gstin || '—'], ['Drug License', s.dlNo || '—'], ['Address', s.address || '—'],
                 ['Total Purchases', MF.fmt(s.totalPurchases)],
                 ['Paid on bills', MF.fmt(s.paidOnBills != null ? s.paidOnBills : billPaid)],
                 ['Paid via account', MF.fmt(acctPaid)],
                 ['Payable Due', MF.fmt(s.due)],
                 ['Bills', String(bills.length || '—')],
                 ['Last Purchase', s.lastPurchase ? MF.fmtDate(s.lastPurchase) : '—']].map(([k, v]) =>
                `<div class="col-md-3 col-6"><div class="kpi-label">${k}</div><div class="fw-semibold num">${v}</div></div>`).join('')}
            </div>
            ${ledgerError ? `<div class="alert alert-light border small mb-0"><i class="bi bi-exclamation-triangle text-warning me-1"></i>${MF.esc(ledgerError)} The figures above are the cached ones; bills and payments could not be read.</div>` : ''}
          </div>
          <div class="${pane('suTabPurchases')}" id="suTabPurchases">
            ${bills.length ? `<table class="table table-mf border rounded"><thead><tr><th>Invoice</th><th>Date</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Due</th><th>Status</th></tr></thead><tbody>
              ${bills.map((b) => `<tr><td class="num td-title">${MF.esc(b.invoice_no || '—')}</td><td>${whenCell(b.invoice_date, b.time)}</td><td class="text-end num">${MF.fmt(b.grand_total)}</td><td class="text-end num">${MF.fmt(b.amount_paid)}${Number(b.paid_by_account) > 0.009 ? `<div class="text-2" style="font-size:.68rem">incl ${MF.fmt(b.paid_by_account)} from account</div>` : ''}</td><td class="text-end num ${Number(b.balance_due) > 0.009 ? 'text-danger' : ''}">${MF.fmt(b.balance_due)}</td><td>${MF.statusBadge(b.status || (Number(b.balance_due) > 0.009 ? 'Due' : 'Paid'))}</td></tr>`).join('')}
            </tbody></table>` : `<div class="empty-state"><i class="bi bi-bag"></i>${ledgerError ? 'Ledger unavailable — purchases could not be read.' : 'No purchases recorded yet.'}</div>`}
          </div>
          <div class="${pane('suTabPayments')}" id="suTabPayments">
            ${pays.length ? `<table class="table table-mf border rounded"><thead><tr><th>Date</th><th>Source</th><th>Against</th><th>Mode</th><th class="text-end">Amount</th></tr></thead><tbody>
              ${pays.map((x) => `<tr><td>${whenCell(x.date, x.time)}</td><td>${srcBadge(x.src)}</td><td class="text-2">${MF.esc(String(x.ref || '—'))}</td><td>${MF.esc(x.mode || '—')}</td><td class="text-end num fw-semibold">${MF.fmt(x.amount)}</td></tr>`).join('')}
            </tbody></table>
            <div class="text-2 small-xs mt-1">Total paid ${MF.fmt(billPaid + acctPaid)} — ${MF.fmt(billPaid)} settled on bills at the counter, ${MF.fmt(acctPaid)} paid against the account.</div>`
              : `<div class="empty-state"><i class="bi bi-cash-coin"></i>No payments recorded yet — neither at the counter nor against the account.</div>`}
          </div>
          <div class="${pane('suTabOutstanding')}" id="suTabOutstanding">
            ${s.due > 0 ? `<div class="alert alert-light border d-flex align-items-center gap-2 small">
              <i class="bi bi-wallet2 text-warning"></i>
              <span>Payable of <strong>${MF.fmt(s.due)}</strong> outstanding. Use "Make Payment" to settle.</span></div>` :
              `<div class="empty-state"><i class="bi bi-check-circle"></i>No outstanding payables. Account is settled.</div>`}
            ${openBills.length ? `<table class="table table-mf border rounded mb-0"><thead><tr><th>Invoice</th><th>Date</th><th class="text-end">Billed</th><th class="text-end">Settled</th><th class="text-end">Due</th></tr></thead><tbody>
              ${openBills.map((b) => `<tr><td class="num td-title">${MF.esc(b.invoice_no || '—')}</td><td>${whenCell(b.invoice_date, b.time)}</td><td class="text-end num">${MF.fmt(b.grand_total)}</td><td class="text-end num">${MF.fmt(b.amount_paid)}</td><td class="text-end num text-danger">${MF.fmt(b.balance_due)}</td></tr>`).join('')}
            </tbody></table>` : (bills.length ? `<div class="text-2 small mt-2"><i class="bi bi-check-circle text-success me-1"></i>Every bill on this account is settled.</div>` : '')}
          </div>`;
      }

      /* Switching a tab re-paints from the live objects, so a payment posted from
         the Dues page or the Payments page is on screen the moment you look. */
      $('#suProfileModal').addEventListener('shown.bs.tab', () => paintProfile());

      $('#suPayBtn').addEventListener('click', () => {
        const cur = MF.sup(currentId);
        if (!cur) return;
        if (cur.due <= 0) { MF.toast(cur.name + ' has no outstanding payables.', 'info', 'No dues'); return; }
        $('#suPayDueInfo').innerHTML = `<i class="bi bi-info-circle me-1"></i>Payable to <strong>${MF.esc(cur.name)}</strong>: ${MF.fmt(cur.due)}`;
        $('#suPayAmt').value = cur.due;
        new bootstrap.Modal($('#suPayModal')).show();
      });
      $('#suPaySave').addEventListener('click', async () => {
        const amt = parseFloat($('#suPayAmt').value) || 0;
        if (amt <= 0) { MF.toast('Enter a valid amount.', 'warn'); return; }
        try {
          await MF.Api.post('payments.php', { partyType: 'supplier', partyId: MF.sup(currentId).id, amount: amt, mode: $('#suPayMode').value });
          bootstrap.Modal.getInstance($('#suPayModal')).hide();
          MF.toast(`${MF.fmt(amt)} paid to ${MF.sup(currentId).name}.`, 'success', 'Payment recorded');
          await MF.rehydrate();
          /* Re-pull the ledger too: the profile stays open, so the new
             payment must appear in its Payments tab and the Outstanding tab
             must drop to zero in front of the user. */
          await loadProfile();
        } catch (err) {
          MF.toast(err.message || 'Could not record payment.', 'danger');
        }
      });

      /* Ledger truth: due/paid/advance recomputed by the dues endpoint from
         the very payments table the Supplier Dues ledger reads — keeps this
         master page and the Dues page in lock-step instead of drifting. */
      async function syncDues() {
        try {
          const res = await MF.Api.get('supplier-dues.php');
          const rows = (res && res.data && res.data.suppliers) || [];
          const byId = new Map(rows.map((r) => [String(r.supplier_id), r]));
          D.suppliers.forEach((s) => {
            const r = byId.get(String(s.id));
            if (!r) return;
            s.due = Math.round((+r.outstanding || 0) * 100) / 100;
            s.advance = Math.round((+r.advance || 0) * 100) / 100;
            if (r.billed != null) s.totalPurchases = Math.round((+r.billed || 0) * 100) / 100;
            /* The two books are DISJOINT: amount_paid is what the bill settled
               at the counter, payments is what the payments table recorded after
               the bill. A partial bill (956 billed / 500 at counter) later paid
               456 from Profile must read 956 paid — max() reported 500.
               Same addition customers.php already does. */
            s.paid = Math.round(((+r.amount_paid || 0) + (+r.payments || 0)) * 100) / 100;
            s.paidOnBills = Math.round((+r.amount_paid || 0) * 100) / 100;
            s.paidViaAccount = Math.round((+r.payments || 0) * 100) / 100;
          });
          renderKpis(); render();
          /* Dues can settle while a profile is open (payment made from the
             Dues page, or a refresh landing after the modal painted) — repaint
             the visible profile so it can never contradict the row behind it. */
          const prof = document.getElementById('suProfileModal');
          if (prof && prof.classList.contains('show') && ledgerId === currentId) paintProfile();
        } catch (e) { /* dues endpoint unreachable — local numbers remain */ }
      }

      $('#suAddBtn').addEventListener('click', () => {
        ['suName', 'suGstin', 'suDl', 'suPhone', 'suAddr'].forEach((id) => $('#' + id).value = '');
        new bootstrap.Modal($('#suAddModal')).show();
      });
      $('#suAddSave').addEventListener('click', async () => {
        const name = $('#suName').value.trim();
        if (!name) { MF.toast('Supplier name is required.', 'err', 'Validation'); return; }
        try {
          await MF.Api.post('suppliers.php', {
            name, gstin: $('#suGstin').value.trim(), dlNo: $('#suDl').value.trim(),
            phone: $('#suPhone').value.trim(), address: $('#suAddr').value.trim(),
          });
          bootstrap.Modal.getInstance($('#suAddModal')).hide();
          MF.toast(name + ' added to supplier master.', 'success', 'Supplier created');
          await MF.rehydrate();
          renderKpis(); render();
        } catch (err) {
          MF.toast(err.message || 'Could not add supplier.', 'danger');
        }
      });

      ['suSearch', 'suDue'].forEach((id) => $('#' + id).addEventListener('input', render));
      renderKpis(); render();
      syncDues();
    })();
    });
  </script>
</body>
</html>
