<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php';
if (is_file(__DIR__ . '/core/MenuGate.php')) { require_once __DIR__ . '/core/MenuGate.php'; MenuGate::enforce(); }  // roles matrix — typed URLs obey
/**
 * notifications.php — the activity centre (R114).
 *
 * Same endpoint, same read state as the top-bar bell (api/v1/topbar.php + localStorage), so marking
 * something done here marks it done there. Nothing is written to the database: "read" is a device
 * preference, not a record. The "what we check" block at the bottom exists so a store can tell the
 * difference between "nothing is wrong" and "this store's database has no such table" — the two look
 * identical from the top and are very different to fix.
 */
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Activity · Optms Rx</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .ac-wrap { max-width:1120px; margin:0 auto; }
    .ac-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:.8rem; }
    .ac-kpi { text-align:left; border:1px solid #e7eef6; border-radius:16px; background:#fff; padding:.9rem 1rem;
      cursor:pointer; transition:transform .16s, box-shadow .16s, border-color .16s, background .16s; }
    .ac-kpi:hover { transform:translateY(-2px); box-shadow:0 12px 28px rgba(22,50,92,.09); }
    .ac-kpi.is-on { border-color:var(--c); box-shadow:0 0 0 3px var(--b); }
    .ac-kpi .hs-ico { width:34px; height:34px; border-radius:10px; display:inline-flex; align-items:center;
      justify-content:center; font-size:.95rem; background:var(--b); color:var(--c); }
    .ac-kpi .ac-n { font-size:1.5rem; font-weight:800; letter-spacing:-.03em; color:#172026; line-height:1.1; }
    .ac-kpi .ac-l { font-size:.72rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#6B7280; }
    .ac-kpi .ac-s { font-size:.74rem; color:#8b9bb0; margin-top:.15rem; }
    .ac-bar { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; margin:1.1rem 0 .8rem; }
    .ac-chip { border:1px solid #e7eef6; background:#fff; color:#6B7280; border-radius:999px; font-size:.73rem;
      font-weight:700; padding:.28rem .7rem; }
    .ac-chip:hover { background:#F4F8F7; border-color:#cfe0da; }
    .ac-chip.is-on { background:#176B5B; border-color:#176B5B; color:#fff; }
    .ac-chip span { opacity:.75; margin-left:.25rem; }
    .ac-card { border:1px solid #e7eef6; border-radius:16px; background:#fff; overflow:hidden;
      box-shadow:0 1px 2px rgba(22,50,92,.04), 0 10px 26px rgba(22,50,92,.05); }
    .ac-row { display:flex; gap:.8rem; padding:.95rem 1.05rem; border-bottom:1px solid #F1F4F8; align-items:flex-start; }
    .ac-row:last-child { border-bottom:0; }
    .ac-row:hover { background:#F6FAF9; }
    .ac-row.is-unread { border-left:3px solid var(--mf-accent); }
    .ac-ico { width:38px; height:38px; flex:0 0 38px; border-radius:12px; display:inline-flex; align-items:center;
      justify-content:center; font-size:1.05rem; background:var(--b); color:var(--c); }
    .ac-t { font-size:.9rem; font-weight:750; color:#172026; }
    .ac-b { font-size:.79rem; color:#5a6779; margin-top:2px; line-height:1.5; }
    .ac-m { display:flex; align-items:center; gap:.45rem; margin-top:.4rem; flex-wrap:wrap; }
    .ac-tag { font-size:.62rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; padding:.12rem .45rem;
      border-radius:999px; background:var(--b); color:var(--c); }
    .ac-p { font-size:.62rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#9aa8b8; }
    .ac-go { font-size:.74rem; font-weight:700; color:var(--mf-primary); text-decoration:none; white-space:nowrap; }
    .ac-go:hover { text-decoration:underline; }
    .ac-done { border:1px solid #e7eef6; background:#fff; color:#6B7280; border-radius:9px; font-size:.72rem;
      font-weight:700; padding:.22rem .55rem; }
    .ac-done:hover { background:#FEF3E2; border-color:#f6ddb3; color:#7c4a06; }
    .ac-actions { margin-left:auto; display:flex; align-items:center; gap:.55rem; flex-wrap:wrap; justify-content:flex-end; }
    .ac-empty { text-align:center; padding:3rem 1rem; color:#6B7280; }
    .ac-empty .ring { width:56px; height:56px; margin:0 auto .7rem; border-radius:50%; background:#E7F5EE; color:#198754;
      display:flex; align-items:center; justify-content:center; font-size:1.6rem; }
    .ac-checks { margin-top:1.2rem; border:1px dashed #e0e8f1; border-radius:14px; background:#FBFCFE; padding:.9rem 1rem; }
    .ac-checks h3 { font-size:.75rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#8b9bb0; margin:0 0 .5rem; }
    .ac-src { display:flex; gap:.5rem; align-items:baseline; font-size:.76rem; color:#5a6779; padding:.14rem 0; }
    .ac-src i { font-style:normal; font-size:.7rem; font-weight:800; }
    .ac-src.ok i { color:#198754; }
    .ac-src.bad i { color:#DC3545; }
    .ac-src.bad { color:#7c4a06; }
    .ac-stamp { font-size:.72rem; color:#8b9bb0; }
    @media (max-width:575.98px) { .ac-actions { width:100%; } }
  </style>
</head>
<body data-page="notifications">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">
        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-bell me-2" style="color:var(--mf-primary)"></i>Activity centre</h1>
            <p class="page-sub" id="acSub">Everything the app thinks needs your attention, in one place.</p>
          </div>
          <div class="ms-auto d-flex gap-2">
            <button class="btn btn-light-mf" id="acRefresh" type="button"><i class="bi bi-arrow-clockwise me-1"></i>Check again</button>
            <button class="btn btn-mf-outline" id="acReadAll" type="button"><i class="bi bi-check2-all me-1"></i>Mark all read</button>
          </div>
        </div>

        <div class="ac-wrap">
          <div class="ac-kpis" id="acKpis"></div>

          <div class="ac-bar">
            <div id="acChips" class="d-flex gap-2 flex-wrap"></div>
            <button class="ac-chip ms-auto" id="acUnreadOnly" type="button"><i class="bi bi-circle-fill me-1" style="font-size:.5rem"></i>Unread only</button>
            <span class="ac-stamp" id="acStamp"></span>
          </div>

          <div class="ac-card"><div id="acList"></div></div>

          <div class="ac-checks">
            <h3><i class="bi bi-clipboard2-check me-1"></i>What this page checks</h3>
            <div id="acSources" class="small-xs text-2">Loading…</div>
            <div class="small-xs text-2 mt-2" style="padding-top:.5rem;border-top:1px dashed #e0e8f1">
              “Unread” is remembered on this device only — a phone and a laptop each keep their own.
              Nothing here is stored in your database, and no item ever changes your data by itself.
            </div>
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
      var MF = window.MF;
      var D = window.MF_DATA || {};
      var GROUPS = [
        { id: 'compliance', label: 'Compliance', icon: 'shield-check', c: '#DC3545', b: '#FDEBEC',
          sub: 'Expiry and stock levels' },
        { id: 'money', label: 'Money', icon: 'cash-stack', c: '#B45309', b: '#FEF3E2',
          sub: 'Dues, credit, cash counter' },
        { id: 'rx', label: 'Prescriptions', icon: 'file-medical', c: '#5B21B6', b: '#F1EDFD',
          sub: 'Photos and pending scripts' },
        { id: 'system', label: 'Sync', icon: 'cloud-arrow-up', c: '#0E7490', b: '#E0F2FE',
          sub: 'Offline bills still on a device' }
      ];
      var READ_KEY = 'mf.notif.read.v1';   // the same key the top-bar bell uses
      var feed = { items: [], counts: {}, generatedAt: null };
      var filter = 'all';
      var unreadOnly = false;

      function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]; }); }
      function readMap() {
        try { var m = JSON.parse(localStorage.getItem(READ_KEY) || '{}'); return (m && typeof m === 'object') ? m : {}; }
        catch (e) { return {}; }
      }
      function markRead(keys) {
        try {
          var m = readMap(); var now = Date.now();
          keys.forEach(function (k) { if (k) m[k] = now; });
          var keep = Object.keys(m).slice(-500); var out = {};
          keep.forEach(function (k) { out[k] = m[k]; });
          localStorage.setItem(READ_KEY, JSON.stringify(out));
        } catch (e) { /* private mode: the list still works, it just forgets */ }
      }
      function gmeta(id) {
        for (var i = 0; i < GROUPS.length; i++) { if (GROUPS[i].id === id) return GROUPS[i]; }
        return { label: id, icon: 'bell', c: '#6B7280', b: '#F1F3F5', sub: '' };
      }

      function renderKpis() {
        var rd = readMap();
        document.getElementById('acKpis').innerHTML = GROUPS.map(function (g) {
          var items = feed.items.filter(function (i) { return i.group === g.id; });
          var unread = items.filter(function (i) { return !rd[i.key]; }).length;
          var urgent = items.filter(function (i) { return String(i.priority) === '1'; }).length;
          return '<button type="button" class="ac-kpi' + (filter === g.id ? ' is-on' : '') + '" data-g="' + g.id + '"'
            + ' style="--c:' + g.c + ';--b:' + g.b + '">'
            + '<span class="hs-ico"><i class="bi bi-' + g.icon + '"></i></span>'
            + '<div class="ac-l mt-2">' + g.label + '</div>'
            + '<div class="ac-n">' + items.length + '</div>'
            + '<div class="ac-s">' + (items.length
                ? (urgent ? urgent + ' urgent · ' : '') + (unread ? unread + ' unread' : 'all read')
                : g.sub) + '</div>'
            + '</button>';
        }).join('');
        document.querySelectorAll('.ac-kpi').forEach(function (b) {
          b.addEventListener('click', function () {
            filter = (filter === b.getAttribute('data-g')) ? 'all' : b.getAttribute('data-g');
            renderAll();
          });
        });
      }

      function renderChips() {
        var total = feed.items.length;
        var html = '<button type="button" class="ac-chip' + (filter === 'all' ? ' is-on' : '') + '" data-g="all">All <span>' + total + '</span></button>';
        GROUPS.forEach(function (g) {
          var n = feed.items.filter(function (i) { return i.group === g.id; }).length;
          if (!n) return;
          html += '<button type="button" class="ac-chip' + (filter === g.id ? ' is-on' : '') + '" data-g="' + g.id + '">'
            + '<i class="bi bi-' + g.icon + ' me-1"></i>' + g.label + ' <span>' + n + '</span></button>';
        });
        document.getElementById('acChips').innerHTML = html;
        document.querySelectorAll('#acChips .ac-chip').forEach(function (b) {
          b.addEventListener('click', function () { filter = b.getAttribute('data-g'); renderAll(); });
        });
        document.getElementById('acUnreadOnly').classList.toggle('is-on', unreadOnly);
      }

      function renderList() {
        var rd = readMap();
        var rows = feed.items.filter(function (i) {
          if (filter !== 'all' && i.group !== filter) return false;
          if (unreadOnly && rd[i.key]) return false;
          return true;
        });
        var box = document.getElementById('acList');
        if (!rows.length) {
          box.innerHTML = '<div class="ac-empty"><div class="ring"><i class="bi bi-'
            + (feed.items.length ? 'funnel' : 'check2-circle') + '"></i></div>'
            + '<div class="fw-semibold" style="font-size:1rem">'
            + (feed.items.length ? 'Nothing matches this filter' : 'Nothing needs you right now') + '</div>'
            + '<div class="small-xs mt-1">' + (feed.items.length
              ? 'Clear the filter to see the rest of the ' + feed.items.length + ' items.'
              : 'The app watches expiry, minimum stock, overdue dues, credit limits, the cash counter, pending prescriptions, the Rx photo inbox and unsynced offline bills.') + '</div>'
            + '</div>';
          return;
        }
        box.innerHTML = rows.map(function (it) {
          var g = gmeta(it.group);
          var unread = !rd[it.key];
          var href = /^[a-z0-9-]+\.php(\?.*)?$/i.test(String(it.href || '')) ? it.href : 'notifications.php';
          return '<div class="ac-row' + (unread ? ' is-unread' : '') + '" data-key="' + esc(it.key) + '">'
            + '<span class="ac-ico" style="--c:' + g.c + ';--b:' + g.b + '"><i class="bi bi-' + esc(it.icon || g.icon) + '"></i></span>'
            + '<div class="flex-grow-1" style="min-width:0">'
            + '<div class="ac-t">' + esc(it.title) + '</div>'
            + '<div class="ac-b">' + esc(it.body) + '</div>'
            + '<div class="ac-m"><span class="ac-tag" style="--c:' + g.c + ';--b:' + g.b + '">' + esc(g.label) + '</span>'
            + '<span class="ac-p">' + (String(it.priority) === '1' ? 'urgent' : String(it.priority) === '2' ? 'needs attention' : 'for information') + '</span>'
            + (unread ? '<span class="ac-p" style="color:#DC3545">unread</span>' : '') + '</div>'
            + '</div>'
            + '<div class="ac-actions">'
            + '<a class="ac-go" href="' + esc(href) + '">' + esc(it.meta || 'Open') + ' <i class="bi bi-box-arrow-up-right"></i></a>'
            + '<button type="button" class="ac-done" title="Hide until this changes again"><i class="bi bi-check2 me-1"></i>Done</button>'
            + '</div></div>';
        }).join('');
        box.querySelectorAll('.ac-row').forEach(function (row) {
          row.querySelector('.ac-done').addEventListener('click', function (e) {
            e.preventDefault(); e.stopPropagation();
            markRead([row.getAttribute('data-key')]);
            MF.toast('Marked done — it returns if the number changes', 'success', 'Activity');
            renderAll();
            if (MF.refreshChrome) { MF.refreshChrome(); }
          });
        });
      }

      function renderStamp() {
        var el = document.getElementById('acStamp');
        if (!el) return;
        el.textContent = feed.generatedAt
          ? 'Checked ' + new Date(feed.generatedAt).toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
          : 'Not checked yet';
      }

      function renderSources() {
        var host = document.getElementById('acSources');
        var s = feed.sources || {};
        var keys = Object.keys(s);
        if (!keys.length) { host.innerHTML = 'Nothing ran yet — press <b>Check again</b>.'; return; }
        host.innerHTML = keys.map(function (k) {
          var okv = String(s[k]).indexOf('unavailable') !== 0;
          return '<div class="ac-src ' + (okv ? 'ok' : 'bad') + '"><i>' + (okv ? '✓' : '!') + '</i>'
            + '<span><b>' + esc(k) + '</b> — ' + esc(String(s[k])) + '</span></div>';
        }).join('');
      }

      function renderAll() { renderKpis(); renderChips(); renderList(); renderStamp(); }

      async function load() {
        var btn = document.getElementById('acRefresh');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="bi bi-arrow-clockwise me-1"></i>Checking…'; }
        try {
          if (MF && MF.Api && MF.Api.live) {
            var r = await MF.Api.get('topbar.php');
            var d = (r && r.data) || {};
            var n = d.notifications || {};
            feed = { items: n.items || [], counts: n.counts || {}, generatedAt: n.generatedAt || null, sources: d.sources || {} };
          } else {
            feed = { items: [], counts: {}, generatedAt: null,
              sources: { mode: 'unavailable: this copy of the app is running on demo data, so there is nothing to check' } };
          }
        } catch (e) {
          feed = { items: [], counts: {}, generatedAt: null,
            sources: { topbar: 'unavailable: ' + ((e && e.message) || String(e)) } };
        }
        renderAll(); renderSources();
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-clockwise me-1"></i>Check again'; }
      }

      document.addEventListener('DOMContentLoaded', async function () {
        if (MF && MF.boot) { try { await MF.boot(); } catch (e) { /* the shell still renders */ } }
        document.getElementById('acRefresh').addEventListener('click', load);
        document.getElementById('acReadAll').addEventListener('click', function () {
          markRead(feed.items.map(function (i) { return i.key; }));
          MF.toast('All ' + feed.items.length + ' marked read on this device', 'success', 'Activity');
          renderAll();
          if (MF.refreshChrome) { MF.refreshChrome(); }
        });
        document.getElementById('acUnreadOnly').addEventListener('click', function () {
          unreadOnly = !unreadOnly; renderAll();
        });
        await load();
        /* keep the bell and this page honest with each other */
        document.addEventListener('mf:chrome', function () {
          var f = MF._feed;
          if (f && f.items) { feed = { items: f.items, counts: f.counts || {}, generatedAt: f.generatedAt || null, sources: (MF._chromeSources || {}) }; renderAll(); }
        });
      });
    })();
  </script>
</body>
</html>
