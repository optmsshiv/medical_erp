<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php';
if (is_file(__DIR__ . '/core/MenuGate.php')) { require_once __DIR__ . '/core/MenuGate.php'; MenuGate::enforce(); }  // roles matrix — typed URLs obey
/**
 * help-support.php — the Help & Support screen (R114).
 *
 * Written for a counter, not for a manual: every guide says which screen to open and what happens
 * when you press the button. Anything that is a policy of the platform (Owner / Admin, the financial
 * year, how support is reached) is stated as policy, with the number and the address, so a store can
 * act without guessing. No invented hours, no invented SLA, no feature that does not exist.
 */
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Help &amp; Support · Optms Rx</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .hs-wrap { max-width:1080px; margin:0 auto; }
    .hs-hero { display:grid; grid-template-columns:repeat(auto-fit,minmax(232px,1fr)); gap:.85rem; }
    .hs-card { position:relative; border:1px solid #e7eef6; border-radius:16px; background:#fff; padding:1rem 1.05rem;
      box-shadow:0 1px 2px rgba(22,50,92,.04), 0 10px 26px rgba(22,50,92,.04); text-decoration:none; color:inherit;
      transition:transform .16s, box-shadow .16s, border-color .16s, background .16s; overflow:hidden; }
    .hs-card:hover { transform:translateY(-2px); border-color:#cfe0da; box-shadow:0 14px 34px rgba(22,50,92,.11); }
    .hs-card.pastel-call:hover { background:#FDEBEC; border-color:#f5c6cb; }
    .hs-card.pastel-mail:hover { background:#E0F2FE; border-color:#bfe4f8; }
    .hs-card.pastel-tell:hover { background:#FEF3E2; border-color:#f6ddb3; }
    .hs-ico { width:40px; height:40px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center;
      font-size:1.1rem; background:var(--b,#F1F4F8); color:var(--c,#6B7280); margin-bottom:.55rem; }
    .hs-k { font-size:.68rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#8b9bb0; }
    .hs-v { font-size:1.05rem; font-weight:800; letter-spacing:-.01em; color:#172026; margin-top:2px; word-break:break-word; }
    .hs-s { font-size:.78rem; color:#6B7280; margin-top:4px; line-height:1.45; }
    .hs-search { display:flex; align-items:center; gap:.6rem; border:1px solid #e7eef6; border-radius:13px;
      background:#fff; padding:.6rem .85rem; }
    .hs-search i { color:#8b9bb0; }
    .hs-search input { border:0; outline:0; box-shadow:none !important; background:transparent; flex:1;
      font-size:.92rem; color:#1b2430; padding:0; }
    .hs-group { margin-top:1.15rem; }
    .hs-group-head { display:flex; align-items:center; gap:.55rem; padding:0 0 .5rem; }
    .hs-group-head h2 { font-size:.95rem; font-weight:800; letter-spacing:-.01em; margin:0; color:#172026; }
    .hs-group-head .hs-ico { width:30px; height:30px; font-size:.9rem; border-radius:9px; margin:0; }
    .hs-list { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:.7rem; }
    details.hs-item { border:1px solid #e9eff6; border-radius:14px; background:#fff; padding:0; overflow:hidden; }
    details.hs-item[open] { border-color:#cfe0da; box-shadow:0 8px 22px rgba(22,50,92,.07); }
    details.hs-item > summary { list-style:none; cursor:pointer; display:flex; align-items:center; gap:.6rem;
      padding:.72rem .9rem; font-weight:700; font-size:.86rem; color:#1b2430; }
    details.hs-item > summary::-webkit-details-marker { display:none; }
    details.hs-item > summary:hover { background:#F6FAF9; }
    details.hs-item > summary .hs-caret { margin-left:auto; color:#9aa8b8; transition:transform .18s; }
    details.hs-item[open] > summary .hs-caret { transform:rotate(90deg); }
    .hs-path { font-size:.68rem; font-weight:700; color:#0F4D42; background:#E6F1EE; border-radius:999px; padding:.14rem .5rem; }
    .hs-body { padding:0 .95rem .9rem; font-size:.83rem; color:#3d4a5c; line-height:1.6; }
    .hs-body ol { margin:0; padding-left:1.15rem; }
    .hs-body li { margin:.22rem 0; }
    .hs-body .hs-note { margin-top:.55rem; padding:.5rem .65rem; border-radius:10px; background:#F7F9FC;
      border:1px dashed #e0e8f1; font-size:.78rem; color:#5a6779; }
    .hs-body .hs-note.warn { background:#FEF3E2; border-color:#f6ddb3; color:#7c4a06; }
    .hs-body b { color:#172026; }
    .hs-empty { display:none; text-align:center; padding:2.4rem 1rem; color:#6B7280; }
    .hs-empty i { font-size:1.6rem; display:block; margin-bottom:.4rem; color:#c2cfdc; }
    .hs-foot { margin-top:1.6rem; padding-top:1rem; border-top:1px solid #eef2f7; font-size:.75rem; color:#8b9bb0; }
    mark.hs-hit { background:#FFF1B8; color:inherit; padding:0 1px; border-radius:3px; }
  </style>
</head>
<body data-page="help-support">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">
        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-life-preserver me-2" style="color:var(--mf-primary)"></i>Help &amp; Support</h1>
            <p class="page-sub" id="hsSub">How the screens work, and who to call when one of them is not behaving.</p>
          </div>
          <div class="ms-auto d-flex gap-2">
            <a class="btn btn-mf-outline" href="tel:+917282071620"><i class="bi bi-telephone-fill me-1" style="color:var(--mf-danger)"></i>Call support</a>
            <a class="btn btn-mf" href="mailto:support@optms.co.in?subject=Optms%20Rx%20help%20request"><i class="bi bi-envelope-fill me-1"></i>Email support</a>
          </div>
        </div>

        <div class="hs-wrap">
          <div class="hs-hero">
            <a class="hs-card pastel-call" href="tel:+917282071620">
              <span class="hs-ico" style="--c:#DC3545;--b:#FDEBEC"><i class="bi bi-telephone-fill"></i></span>
              <div class="hs-k">Talk to us</div>
              <div class="hs-v">7282071620</div>
              <div class="hs-s">Fastest for a billing problem at the counter — anything that stops you selling today.</div>
            </a>
            <a class="hs-card pastel-mail" href="mailto:support@optms.co.in?subject=Optms%20Rx%20help%20request">
              <span class="hs-ico" style="--c:#0E7490;--b:#E0F2FE"><i class="bi bi-envelope-fill"></i></span>
              <div class="hs-k">Write to us</div>
              <div class="hs-v">support@optms.co.in</div>
              <div class="hs-s">Best for screenshots, a list of bill numbers, or anything you want a record of.</div>
            </a>
            <div class="hs-card pastel-tell">
              <span class="hs-ico" style="--c:#B45309;--b:#FEF3E2"><i class="bi bi-clipboard2-check"></i></span>
              <div class="hs-k">Before you call</div>
              <div class="hs-v" style="font-size:.95rem">Four things that fix most calls</div>
              <div class="hs-s">Your <b>store code</b>, the <b>screen</b> you are on, roughly <b>when</b> it happened, and the <b>bill or product</b> involved.</div>
            </div>
          </div>

          <div class="hs-search mt-3">
            <i class="bi bi-search"></i>
            <input id="hsQuery" type="search" placeholder="Search the guide — try “expiry”, “role”, “GST”, “offline bill”…" autocomplete="off" spellcheck="false">
            <span class="small-xs text-2 d-none d-md-inline" id="hsCount"></span>
          </div>

          <div id="hsGroups"></div>

          <div class="hs-empty" id="hsEmpty">
            <i class="bi bi-search"></i>
            <div class="fw-semibold">Nothing in the guide matches that</div>
            <div class="small-xs mt-1">Write to <a href="mailto:support@optms.co.in">support@optms.co.in</a> and we will add it — and answer you.</div>
          </div>

          <div class="hs-foot">
            Optms Rx · by Optms Tech. This page is the same for every role except where a screen is switched
            off for you in <b>Settings › Roles &amp; Permissions</b> — a greyed-out link there means your role
            cannot open that screen, not that it is missing.
          </div>
        </div>
      </main>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app-v11.js"></script>
  <script>
    (function () {
      'use strict';
      /* Every entry below describes behaviour that exists in this build. Paths use the labels the
         sidebar really shows, so a store can follow them with their eyes on the screen. */
      var GUIDE = [
        {
          g: 'Selling at the counter', icon: 'cart-check', c: '#176B5B', b: '#E6F1EE', items: [
            {
              t: 'Make a retail sale', p: 'Sales › Retail POS', s: [
                'Scan or search the medicine, check the batch shown, and confirm the quantity.',
                'Loose strips: the product page decides whether loose sale is allowed, so if the button is missing it was never switched on for that product.',
                'Payment: cash, UPI, or credit against a customer account. Credit needs the customer to exist first.'
              ], n: 'The bill number (for example INV-26-0124) carries your financial year, not the calendar year — see “Financial year” below.'
            },
            {
              t: 'Give a discount without breaking the margin', p: 'Products › edit a medicine', s: [
                'A per-product default discount lives on the medicine itself, with its type (percent or rupees).',
                'You can still override it on the bill line by line.'
              ], n: 'Cashiers are capped by the platform, and the cap is enforced on the server, not by the form. If a discount is refused, that is why.'
            },
            {
              t: 'Undo a wrong bill', p: 'Sales › Sales Returns', s: [
                'Open the sale, pick what came back, and the stock goes back to the same batch it left from.',
                'Never delete a bill: a return keeps the audit trail, a delete leaves a hole in the day’s totals.'
              ], n: ''
            }
          ]
        },
        {
          g: 'Stock and expiry', icon: 'boxes', c: '#0E7490', b: '#E0F2FE', items: [
            {
              t: 'Know what is running out', p: 'Inventory › Stock Overview', s: [
                'A product is <b>Low</b> when its quantity is at or below the <b>Minimum stock</b> you set on the medicine.',
                'A product is <b>Out</b> when every batch is at zero — including products that have no batch entered yet.',
                'The Products page has the same filter, and it uses <b>Reorder level</b> when you have filled it in.'
              ], n: 'Fill in Minimum stock, and Reorder level too if you order on a different number. The two fields are not the same thing, and the two screens use them differently.', warn: true
            },
            {
              t: 'Work the expiry queue', p: 'Inventory › Expiry Management', s: [
                'Expired with stock on hand is the urgent band — it cannot be sold and it is money already spent.',
                'Inside 30 days: plan a sale, or return it to the supplier if your credit note allows it.',
                '31 to 90 days: this is the band most pharmacies lose money in, because returns are usually refused once a batch is inside 90 days.'
              ], n: 'The Expiry Center counts <b>batches</b>; the Stock Overview classifies a <b>product</b> by its earliest dated batch. Same data, two useful views.'
            },
            {
              t: 'Correct a stock count', p: 'Inventory › Stock Adjustment', s: [
                'Always adjust with a reason. “Damage”, “shortage”, “found” — the reason is what makes the number defensible later.',
                'Adjustments never rewrite a bill. If the bill is wrong, use a return.'
              ], n: ''
            },
            {
              t: 'Move stock between places', p: 'Inventory › Stock Transfer', s: [
                'Transfers record what left one location and what arrived at another.',
                'Until per-branch stock is switched on for your account, the quantity on hand is one shared pool for the whole store — a transfer documents movement, it does not create two separate stock numbers.'
              ], n: 'Need real branch-wise stock, bills and dues? Ask for it on 7282071620 or support@optms.co.in — it is a per-store setting, not something you can turn on yourself.', warn: true
            }
          ]
        },
        {
          g: 'Money: dues, payments, cash', icon: 'wallet2', c: '#B45309', b: '#FEF3E2', items: [
            {
              t: 'Chase what you are owed', p: 'Sales › Customer Dues', s: [
                'Each customer carries <b>credit days</b> and a <b>credit limit</b> on their account.',
                'A bill becomes overdue on its own date plus that customer’s credit days — not on a global rule.',
                'The bell tells you when accounts cross either line, and the report lists the same bills.'
              ], n: 'Setting credit days to 0 means “pay today”, which is the right value for most walk-in retail accounts.'
            },
            {
              t: 'Pay suppliers without losing track', p: 'Purchase › Supplier Dues', s: [
                'Open bills age from the invoice date. Anything sitting past 30 days is flagged, because suppliers shorten your credit before they refuse the order.',
                'A purchase return credits the account automatically — you do not need a manual adjustment.'
              ], n: ''
            },
            {
              t: 'Close the day at the counter', p: 'Accounts › Cash Book', s: [
                'Record the cash count at the end of each trading day, with the float you started with.',
                'Three days without a count and the bell says so — a shortage found a week later is impossible to explain.'
              ], n: ''
            }
          ]
        },
        {
          g: 'Prescriptions', icon: 'heart-pulse', c: '#5B21B6', b: '#F1EDFD', items: [
            {
              t: 'Take a prescription photo from a customer’s phone', p: 'Pharmacy › Prescriptions', s: [
                'Customers send a photo to your Scan &amp; Send link; it lands in the inbox at the counter.',
                'Anything unclaimed shows in the bell as urgent — a patient is waiting on that paper, not on you.',
                'Claim it to attach the prescription to a bill, or dismiss it if it was a duplicate.'
              ], n: ''
            },
            {
              t: 'Prescriptions still pending', p: 'Pharmacy › Prescriptions', s: [
                'A prescription that has not been dispensed is <b>Pending</b>. If it is a day old, the bell lists it.',
                'Schedule H / H1 items cannot be sold without a recorded prescription — that is the platform rule, not a setting.'
              ], n: ''
            }
          ]
        },
        {
          g: 'Settings, staff and roles', icon: 'gear', c: '#1D4ED8', b: '#E8EEFD', items: [
            {
              t: 'Add a person and give them the right access', p: 'Settings › Users, then Roles & Permissions', s: [
                'Create the user in <b>Users</b>, then decide what that role may open in <b>Roles &amp; Permissions</b>.',
                'A role change takes effect at that person\u2019s <b>next sign-in</b> — an already-open tab keeps its old menu until reload.',
                'Unticking a menu hides it from the sidebar <b>and</b> blocks the direct URL.'
              ], n: ''
            },
            {
              t: 'Change who is Owner / Admin', p: 'only Optms Rx support', s: [
                'Owner / Admin is the one role that bypasses the permissions matrix, so it is set by <b>Optms Rx support</b> and never from the store’s own Settings page — not even on your own row.',
                'Everything else on that user’s row (name, mobile, email, address, licence, photo) saves as normal.',
                'To hand the account to someone else, call <b>7282071620</b> or write to <b>support@optms.co.in</b>.'
              ], n: 'This protects you: if the last Owner account were editable from a store screen, one mistap could lock everybody out of Settings.', warn: true
            },
            {
              t: 'Set up the store once, correctly', p: 'Settings › Store Settings', s: [
                'Legal name, GSTIN, PAN, state, address, phone, licence numbers and logo — these print on your bills and receipts.',
                'Store Settings also holds the financial year start and the billing mode.',
                'Anything you change here shows on the next bill you generate, not on bills already saved.'
              ], n: 'Your GSTIN appears on the store page and on the platform’s own client profile; both are kept in step, so fixing it in either place fixes both.'
            },
            {
              t: 'Change the financial year your bills are numbered in', p: 'Settings › Store Settings › Financial year start', s: [
                'Default is April, which gives FY 2026-27 from 1 April 2026 to 31 March 2027.',
                'Pick another month and new bills use that year instead — the calendar chip in the top bar always shows the same year your invoices do.',
                'Already-saved bill numbers are never rewritten.'
              ], n: 'Only change this if your GST filing actually runs on a different year.'
            },
            {
              t: 'Find out who changed what', p: 'Settings › Audit Logs', s: [
                'Login, price edits, stock corrections, role changes and refused actions are all logged with the user and the time.',
                'A refused action is logged too — that is how you can see that a cashier tried to give themselves a role.'
              ], n: ''
            }
          ]
        },
        {
          g: 'When the internet goes', icon: 'wifi-off', c: '#DC3545', b: '#FDEBEC', items: [
            {
              t: 'Keep billing offline', p: 'Administration › Offline Billing', s: [
                'Sales made while the line is down are held on that device and sent when the network returns.',
                'Anything still waiting shows in the bell as a <b>sync</b> item, with the reason the server gave if it rejected one.',
                'Until those bills sync, the stock and GST figures on the server are behind by exactly those bills — check them before you file.'
              ], n: 'Do not close a day with unsynced bills. Call us if one is held and you cannot see why.', warn: true
            }
          ]
        },
        {
          g: 'Everyday speed', icon: 'lightning-charge', c: '#C2417A', b: '#FDEDF4', items: [
            {
              t: 'Search anything, anywhere', p: 'Ctrl K (Cmd K on a Mac)', s: [
                'Press <b>Ctrl K</b> on any screen — medicines, batches, invoice numbers, customers, suppliers.',
                'Type an invoice number straight from a slip to reach the bill.'
              ], n: ''
            },
            {
              t: 'Start the common jobs in two clicks', p: 'the lightning icon, top bar', s: [
                'Retail sale, wholesale bill, purchase entry, add medicine, add customer — plus direct jumps to stock, dues and expiry.',
                'The bell, the calendar chip and the branch chip live in the same bar; on a phone the chips fold away and the buttons stay.'
              ], n: ''
            }
          ]
        }
      ];

      var host = document.getElementById('hsGroups');
      function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]; }); }
      function render(q) {
        var needle = (q || '').trim().toLowerCase();
        var html = '';
        var hits = 0;
        GUIDE.forEach(function (sec, gi) {
          var shown = sec.items.filter(function (it) {
            if (!needle) return true;
            var hay = (sec.g + ' ' + it.t + ' ' + it.p + ' ' + it.s.join(' ') + ' ' + (it.n || '')).toLowerCase();
            return hay.indexOf(needle) !== -1;
          });
          if (!shown.length) return;
          hits += shown.length;
          html += '<div class="hs-group"><div class="hs-group-head">'
            + '<span class="hs-ico" style="--c:' + sec.c + ';--b:' + sec.b + '"><i class="bi bi-' + sec.icon + '"></i></span>'
            + '<h2>' + esc(sec.g) + '</h2></div><div class="hs-list">';
          shown.forEach(function (it) {
            var open = needle ? ' open' : '';
            html += '<details class="hs-item"' + open + '><summary><i class="bi bi-dot text-2"></i>'
              + '<span>' + esc(it.t) + '</span><span class="hs-path">' + esc(it.p) + '</span>'
              + '<i class="bi bi-chevron-right hs-caret"></i></summary><div class="hs-body">'
              + '<ol>' + it.s.map(function (l) { return '<li>' + l + '</li>'; }).join('') + '</ol>'
              + (it.n ? '<div class="hs-note' + (it.warn ? ' warn' : '') + '">' + it.n + '</div>' : '')
              + '</div></details>';
          });
          html += '</div></div>';
        });
        host.innerHTML = html;
        document.getElementById('hsEmpty').style.display = (needle && !hits) ? 'block' : 'none';
        document.getElementById('hsCount').textContent = needle ? (hits + (hits === 1 ? ' match' : ' matches')) : '';
      }
      var inp = document.getElementById('hsQuery');
      inp.addEventListener('input', function () { render(inp.value); });
      render('');

      /* prefill the email with the store code, so the first message is already actionable */
      var sub = document.getElementById('hsSub');
      /* bootstrap.php publishes name/gstin/pan but NOT the store code — the code arrives with the
         top-bar payload (api/v1/topbar.php), so personalise when it lands and never before. */
      function storeInfo() {
        var c = (window.MF && MF._chrome && MF._chrome.store) || {};
        var d = (window.MF_DATA && window.MF_DATA.store) || {};
        return { code: c.code || d.code || '', name: c.name || d.name || '' };
      }
      document.querySelectorAll('a[href^="mailto:"]').forEach(function (a) {
        a.addEventListener('click', function () {
          var code = storeInfo().code;
          if (code && a.href.indexOf('body=') === -1) {
            a.href = a.href + (a.href.indexOf('?') === -1 ? '?' : '&') + 'body=' + encodeURIComponent('Store code: ' + code + '\nScreen: \nWhat happened: ');
          }
        });
      });
      function personalise() {
        var s = storeInfo();
        if (sub && s.name) { sub.innerHTML = 'How the screens work for <b>' + esc(s.name) + '</b>, and who to call when one of them is not behaving.'; }
      }
      personalise();
      document.addEventListener('mf:chrome', personalise);
    })();
  </script>
</body>
</html>
