<?php
session_start();
if (empty($_SESSION['rx_compliance_csrf'])) $_SESSION['rx_compliance_csrf'] = bin2hex(random_bytes(32));
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php';
if (is_file(__DIR__ . '/core/MenuGate.php')) { require_once __DIR__ . '/core/MenuGate.php'; MenuGate::enforce(); }  // roles matrix + platform kill-switch — typed URLs obey
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Compliance Register · Optms Rx</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    /* ---------- Compliance register (pro pass) ---------- */
    .cr-stat { background:#F8FAFC; border:1px solid #E7EDF4; border-radius:14px; padding:12px 14px; }
    .cr-stat span { display:block; font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#6C757D; }
    .cr-stat strong { display:block; margin-top:3px; font-size:1.2rem; font-weight:750; letter-spacing:-.02em; color:#1B2430; }
    .cr-stat.accent { background:var(--mf-primary-soft); border-color:#D7EBE6; }
    .cr-stat.warn { background:#FEF9EF; border-color:#F5E3C2; }
    .cr-stat.warn strong { color:#B45309; }
    .cr-exp { display:inline-flex; align-items:center; gap:4px; border:1px solid #E2E8F0; background:#F8FAFC; color:#516278; border-radius:6px; padding:1px 7px; font-size:.66rem; font-weight:750; letter-spacing:.02em; }
    .cr-exp i { font-size:.7rem; }
    .cr-exp.warn { background:#FEF9EF; border-color:#F5E3C2; color:#B45309; }
    .cr-exp.danger { background:#FDEDEF; border-color:#F4C2CC; color:#B42318; }
    .cr-card { border:1px solid #E3EBF4; border-radius:16px; background:#fff; overflow:hidden; box-shadow:0 1px 2px rgba(22,50,92,.04), 0 10px 28px rgba(22,50,92,.04); }
    .cr-filter { display:flex; align-items:end; gap:12px; flex-wrap:wrap; padding:12px 16px; border-bottom:1px solid #E7EEF6; background:#FBFCFE; }
    .cr-field label { display:block; font-size:.68rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#8B9BB0; margin-bottom:4px; }
    .cr-field input[type="date"] { border:1px solid #E3EBF4; border-radius:10px; padding:6px 10px; font-size:.84rem; font-weight:650; color:#1B2430; outline:0; box-shadow:none !important; }
    .cr-chips { display:flex; gap:6px; flex-wrap:wrap; padding-bottom:1px; }
    .cr-chip { border:1px solid #E3EBF4; background:#fff; color:#516278; border-radius:999px; padding:5px 11px; font-size:.74rem; font-weight:700; transition:all .15s ease; cursor:pointer; }
    .cr-chip:hover { background:var(--mf-primary-soft); color:var(--mf-primary-dark); border-color:var(--mf-primary); }
    .cr-chip.active { background:var(--mf-primary); border-color:var(--mf-primary); color:#fff; }
    .cr-chip.x.active { background:#6D28D9; border-color:#6D28D9; }
    .cr-sep { width:1px; align-self:stretch; background:#E7EEF6; margin:0 2px; }
    .cr-table th { background:#F7F9FC; color:#7B8798; font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; border-bottom:1px solid #E7EEF6; padding:11px 12px; white-space:nowrap; }
    .cr-table td { border-bottom:1px solid #F0F4F8; padding:10px 12px; vertical-align:middle; font-size:.86rem; }
    .cr-table tr:last-child td { border-bottom:0; }
    .cr-table tr:hover td { background:#F4FAF8; }
    .cr-num { font-variant-numeric:tabular-nums; }
    .cr-mut { font-size:.72rem; color:#8B9BB0; font-weight:600; display:block; }
    .cr-name { font-weight:700; color:#1B2430; }
    .cr-sq { display:inline-block; background:#F4F7FB; border:1px solid #E4EBF4; border-radius:6px; padding:1px 7px; font-size:.7rem; font-weight:700; color:#51637B; white-space:nowrap; }
    .cr-sq.h1 { background:#F1EBFC; border-color:#DDD0F5; color:#6D28D9; }
    .cr-sq.x { background:#FDECEA; border-color:#F3C1C8; color:#B02A37; }
    .cr-gap { display:inline-flex; align-items:center; gap:4px; font-size:.66rem; font-weight:800; letter-spacing:.02em; padding:2px 8px; border-radius:999px; white-space:nowrap; }
    .cr-gap.ok { background:#E6F1EE; color:#176B5B; }
    .cr-gap.warn { background:#FEF3E2; color:#B45309; }
    .cr-ok i, .cr-gap i { font-size:.7rem; }
    .cr-note { color:#8B9BB0; font-size:.76rem; line-height:1.5; padding:10px 16px; margin:0; border-top:1px solid #EEF3F8; background:#FBFCFE; }
    .cr-note i { color:var(--mf-primary); }
    .cr-med-card { border:1px solid #e4eaf1; border-radius:9px; padding:9px 10px; min-width:190px; background:#f8fafc; }
    .cr-more { margin-top:6px; border:1px solid #81b9ac; color:#16715d; background:#f0faf7; border-radius:7px; padding:3px 9px; font-size:.72rem; font-weight:700; }
    .cr-details-dialog { max-width:720px; }
    .cr-details-dialog .modal-content { border:0; border-radius:16px; box-shadow:0 18px 65px #142a3a30; }
    .cr-detail-icon { width:46px; height:46px; display:grid; place-items:center; border-radius:12px; color:#7c3bc0; background:#f3e9fc; font-size:1.35rem; flex:none; }
    .cr-detail-table { border:1px solid #e4e9f0; border-radius:10px; overflow:hidden; }
    .cr-detail-table table { margin:0; width:100%; font-size:.82rem; }
    .cr-detail-table th { background:#f7f9fc; color:#758296; font-size:.65rem; text-transform:uppercase; white-space:nowrap; }
    .cr-detail-table th,.cr-detail-table td { padding:10px 12px; border-bottom:1px solid #e9edf3; vertical-align:middle; }
    .cr-detail-table tr:last-child td { border-bottom:0; }
    .cr-detail-summary { background:#eaf8f4; border:1px solid #c9e9dd; border-radius:9px; color:#11745d; padding:11px 13px; font-size:.78rem; }
    .cr-lock-row { display:flex; align-items:stretch; gap:8px; margin-bottom:10px; }
    .cr-lock-row input[readonly], .cr-lock-row select:disabled { background:#f6f8fb; color:#39485a; opacity:1; }
    .cr-lock-row .btn { white-space:nowrap; }
    #crDetails[hidden], #crRxDateWrap[hidden] { display:none !important; }
    .cr-table > :not(caption) > * > *, .cr-detail-table table > :not(caption) > * > * { border-left:0 !important; border-right:0 !important; }
    .cr-med-head { display:flex; align-items:center; flex-wrap:wrap; gap:5px; }
    @media print { .mf-sidebar, .mf-topbar { display:none !important; } }
  </style>
</head>
<body data-page="compliance-reports">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">
        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-clipboard2-pulse me-2 text-success"></i>Compliance Register</h1>
            <p class="page-sub">Schedule H1 &amp; X drugs register for Drug Inspector visits — Date, Patient, Prescriber, Medicine, Batch, Qty. One click to PDF or Excel.</p>
          </div>
          <div class="ms-auto d-flex gap-2 flex-wrap justify-content-end">
            <button class="btn btn-mf-outline" id="crExcel" type="button" disabled><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</button>
            <button class="btn btn-mf" id="crPdf" type="button" disabled><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</button>
            <button class="btn btn-light-mf" id="crRefresh" type="button"><i class="bi bi-arrow-repeat me-1"></i>Refresh</button>
          </div>
        </div>

        <div class="row g-3 mb-3" id="crStats"></div>

        <div class="cr-card mb-3">
          <div class="cr-filter">
            <div class="cr-field"><label for="crFrom">From</label><input type="date" id="crFrom"></div>
            <div class="cr-field"><label for="crTo">To</label><input type="date" id="crTo"></div>
            <div class="cr-chips" id="crRanges">
              <button type="button" class="cr-chip" data-r="today">Today</button>
              <button type="button" class="cr-chip" data-r="month">This month</button>
              <button type="button" class="cr-chip active" data-r="fy">This FY</button>
              <button type="button" class="cr-chip" data-r="all">All time</button>
            </div>
            <div class="cr-sep"></div>
            <div class="cr-chips" id="crClasses">
              <button type="button" class="cr-chip active" data-c="all">H1 &amp; X</button>
              <button type="button" class="cr-chip" data-c="h1">H1 only</button>
              <button type="button" class="cr-chip x" data-c="x">X only</button>
            </div>
            <span class="ms-auto cr-mut" id="crCount" style="align-self:center"></span>
          </div>
          <div class="table-responsive">
            <table class="table table-mf cr-table mb-0">
              <thead><tr>
                <th style="width:44px">Sr</th>
                <th>Patient Name</th>
                <th>Prescribing Doctor</th>
                <th>Medicines, batches &amp; quantities</th>
                <th>Bill Ref</th>
                <th>Prescription</th>
                <th>Check</th>
              </tr></thead>
              <tbody id="crBody"></tbody>
            </table>
          </div>
          <p class="cr-note"><i class="bi bi-shield-check me-1"></i>Each screen row groups one invoice; exports remain individual register entries. The check covers patient, prescriber and batch only, not legal compliance. Data is sales-ledger truth: billed units of medicines tagged H1 / X on the medicine master (tagging lives on the <a href="schedules.php">Schedule / Class</a> page). Patient = recorded billing customer; prescriber = doctor recorded at checkout. Gaps are flagged, never filled in — fix them at the source before an inspection, not on paper.</p>
        </div>
      </main>
    </div>
  </div>

  <div class="modal fade" id="crAttachModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form id="crAttachForm"><div class="modal-header"><h2 class="modal-title fs-5">Attach prescription</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" id="crCsrf" value="<?= htmlspecialchars($_SESSION['rx_compliance_csrf'], ENT_QUOTES, 'UTF-8') ?>"><div id="crAttachInvoice" class="mb-2 fw-bold"></div><div id="crDetails"><p class="small text-muted" id="crDetailsNote"></p><label class="form-label" for="crPatient">Patient name *</label><div class="cr-lock-row"><input id="crPatient" class="form-control" maxlength="150" readonly><button type="button" id="crPatientEdit" class="btn btn-outline-secondary btn-sm" aria-controls="crPatient"><i class="bi bi-pencil-square"></i> Edit</button></div><label class="form-label" for="crDoctor">Prescriber *</label><div class="cr-lock-row"><select id="crDoctor" class="form-select" disabled><option value="">Select doctor</option></select><button type="button" id="crDoctorEdit" class="btn btn-outline-secondary btn-sm" aria-controls="crDoctor"><i class="bi bi-pencil-square"></i> Edit</button></div><div id="crRxDateWrap"><label class="form-label" for="crRxDate">Prescription date *</label><input id="crRxDate" type="date" class="form-control mb-3"></div><div class="small text-muted mb-2">Verify the details against the prescription. Use Edit to change a field; changes save when you attach the photo.</div></div><div class="d-flex gap-3 mb-2"><label><input name="crSource" type="radio" value="upload" checked> Upload photo</label><label><input name="crSource" type="radio" value="qr"> QR inbox</label></div><div id="crUpload"><input id="crPhoto" type="file" class="form-control" accept="image/jpeg,image/png,image/webp"><small class="text-muted">JPEG, PNG or WebP; maximum 6 MB.</small></div><div id="crQr" hidden><div class="d-flex gap-2"><select id="crInbox" class="form-select"><option value="">Select a QR photo</option></select><button class="btn btn-light" type="button" id="crInboxRefresh">Refresh</button></div><small class="text-muted">Check that the image belongs to this patient.</small></div><img id="crPreview" alt="Prescription preview" hidden style="max-width:100%;max-height:220px;margin-top:12px;object-fit:contain"><div id="crAttachError" class="text-danger small mt-2" role="alert"></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" id="crAttachSave" class="btn btn-primary">Attach</button></div></form></div></div></div>
  <div class="modal fade" id="crMedicinesModal" tabindex="-1" aria-labelledby="crMedicinesTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered cr-details-dialog"><div class="modal-content"><div class="modal-header px-4 py-3"><div class="d-flex align-items-center gap-3"><div class="cr-detail-icon"><i class="bi bi-prescription2"></i></div><div><h2 class="modal-title fs-6 fw-bold mb-1" id="crMedicinesTitle">Register medicines <span class="cr-sq" id="crMedicinesInvoice"></span></h2><div class="cr-mut" id="crMedicinesMeta"></div></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body px-4 py-4"><div class="cr-detail-table table-responsive"><table><thead><tr><th>#</th><th>Medicine name</th><th>Schedule</th><th>Batch no.</th><th>Expiry</th><th>Qty sold</th><th>Returned</th></tr></thead><tbody id="crMedicinesRows"></tbody></table></div><div class="cr-detail-summary mt-3" id="crMedicinesSummary"></div></div><div class="modal-footer d-flex justify-content-between px-4"><span class="cr-mut">Quantities use saved sale units and pack sizes · labels use current medicine details · export remains line-level</span><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button></div></div></div></div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app-v11.js"></script>
  <script>
  document.addEventListener('DOMContentLoaded', () => {
    (function () {
      'use strict';
      const D = window.MF_DATA || {};
      const $ = (s, r) => (r || document).querySelector(s);
      const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
      const pad = (n) => String(n).padStart(2, '0');
      const isoDay = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
      const todayStr = () => isoDay(new Date());
      const fyStart = () => { const d = new Date(); const y = d.getMonth() >= 3 ? d.getFullYear() : d.getFullYear() - 1; return y + '-04-01'; };
      const hm = (r) => { const t = String(r.sale_time || '').slice(0, 5); return t && t !== '00:00' ? t : ''; };

      const state = { from: fyStart(), to: todayStr(), cls: 'all', rows: [], summary: {}, busy: false, me: '', truncated: false };
      try { MF.Api.get('whoami.php').then((r) => { const u = (r && r.data) || {}; state.me = u.name || ''; }).catch(() => {}); } catch (e) { }

      /* ---------------- data ---------------- */
      async function load() {
        if (state.busy) return;
        state.busy = true;
        renderBody();
        try {
          if (!MF.Api.live) throw new Error('demo');
          const res = await MF.Api.get(`compliance.php?from=${encodeURIComponent(state.from)}&to=${encodeURIComponent(state.to)}&cls=${encodeURIComponent(state.cls)}`);
          const data = res.data || {};
          state.rows = data.rows || [];
          state.summary = data.summary || {}; state.truncated = !!data.truncated;
        } catch (e) {
          if (e.message !== 'demo') MF.toast(e.message || 'Could not load the register.', 'danger');
          state.rows = []; state.summary = {}; state.truncated = false;
        } finally {
          state.busy = false;
          renderStats(); renderBody();
          $('#crExcel').disabled = $('#crPdf').disabled = !state.rows.length || state.truncated;
        }
      }

      /* ---------------- render ---------------- */
      function renderStats() {
        const s = state.summary || {};
        $('#crStats').innerHTML = `
          <div class="col-6 col-md"><div class="cr-stat accent"><span>H1 entries</span><strong>${MF.num(s.h1_entries || 0)}</strong></div></div>
          <div class="col-6 col-md"><div class="cr-stat"><span>X entries</span><strong>${MF.num(s.x_entries || 0)}</strong></div></div>
          <div class="col-6 col-md"><div class="cr-stat"><span>Units dispensed</span><strong>${MF.num(s.qty || 0)}</strong></div></div>
          <div class="col-6 col-md"><div class="cr-stat warn"><span>Missing prescriber</span><strong>${MF.num(s.missing_doctor || 0)}</strong></div></div>
          <div class="col-6 col-md"><div class="cr-stat warn"><span>Missing patient</span><strong>${MF.num(s.missing_patient || 0)}</strong></div></div>`;
      }

      function gapChip(r) {
        const gaps = [];
        if (!r.doctor_name) gaps.push('no prescriber');
        if (!r.patient_name) gaps.push('walk-in');
        if (!r.batch_no) gaps.push('no batch');
        if (!gaps.length) return '<span class="cr-gap ok"><i class="bi bi-check-circle-fill"></i>Ledger fields present</span>';
        return gaps.map((g) => `<span class="cr-gap warn"><i class="bi bi-exclamation-triangle-fill"></i>${g}</span>`).join(' ');
      }

      // Only convert using the quantity snapshot saved with the sale line.
      // Labels are current medicine-master labels, not historical snapshots.
      function qtyLabel(n, label) {
        let text=String(label || '').trim(); if (/^tabs?$/i.test(text)) text='Tablet';
        if (!text) return '';
        if (/^(g|mg|mcg|ml|l|iu|kg)$/i.test(text)) return text;
        if (Number(n) === 1) return text.replace(/s$/i,'');
        return /s$/i.test(text) ? text : text+'s';
      }
      function qtyText(r) {
        const n=Number(r.qty) || 0, unit=String(r.unit_sold || '').toLowerCase(), pack=Number(r.pack_qty_at_sale);
        const packName=qtyLabel(n,r.pack_label), pieceName=qtyLabel(n,r.piece_label);
        if (unit==='loose') return `Loose ${MF.num(n)} ${MF.esc(pieceName || qtyLabel(n,'piece'))}`;
        if (unit==='pack') {
          let txt=`${MF.num(n)} ${MF.esc(packName || qtyLabel(n,'pack'))}`;
          if (Number.isInteger(pack) && pack>1) { const pieces=n*pack; const piece=qtyLabel(pieces,r.piece_label) || 'pieces'; txt+=` · ${MF.num(pieces)} ${MF.esc(piece)}`; }
          return txt;
        }
        return `${MF.num(n)} <span class="cr-mut" style="display:inline">(unit not recorded)</span>`;
      }
      function renderBody() {
        const host = $('#crBody');
        if (state.busy && !state.rows.length) { host.innerHTML = '<tr><td colspan="7">Reading the sales ledger…</td></tr>'; return; }
        const groups = new Map(); state.rows.forEach(r => { if (!groups.has(r.sale_id)) groups.set(r.sale_id, []); groups.get(r.sale_id).push(r); });
        $('#crCount').textContent = state.truncated ? 'Partial: over 5,000 line items. Narrow the date range; exports disabled.' : `${groups.size} invoices · ${state.rows.length} register entries`;
        host.innerHTML = [...groups.values()].map((lines, i) => { const r = lines[0]; const g = {...r, batch_no:lines.every(x => x.batch_no) ? 'all' : ''};
          const image = r.prescription_image_url ? `<a href="${MF.esc(r.prescription_image_url)}" target="_blank" rel="noopener">View photo</a>` : r.prescription_image_recorded ? '<span class="cr-mut">Image recorded; unsupported format</span>' : `<button class="btn btn-sm btn-outline-primary" type="button" data-cr-attach="${r.sale_id}">Attach</button>`;
          return `<tr><td>${i+1}</td><td>${r.patient_name ? `<span class="cr-name">${MF.esc(r.patient_name)}</span>${r.patient_phone ? `<span class="cr-mut">${MF.esc(r.patient_phone)}</span>` : ''}` : '—'}</td><td>${r.doctor_name ? `<span class="cr-name">${MF.esc(r.doctor_name)}</span>${r.doctor_reg_no ? `<span class="cr-mut">Reg ${MF.esc(r.doctor_reg_no)}</span>` : ''}` : '—'}</td><td><div class="cr-med-card"><div class="cr-med-head"><span class="cr-name">${MF.esc(r.medicine_name)}</span><span class="cr-sq ${r.schedule_class === 'X' ? 'x' : 'h1'}">${MF.esc(r.schedule_class || '?')}</span>${expBadge(r)}</div><span class="cr-mut">Batch ${MF.esc(r.batch_no || '—')} · Sold ${qtyText(r)}${r.returned > 0 ? ` · Returned ${MF.num(r.returned)}` : ''}</span></div>${lines.length > 1 ? `<button type="button" class="cr-more" data-cr-more="${MF.esc(r.sale_id)}">View more (${lines.length - 1} ${lines.length === 2 ? 'item' : 'items'}) <i class="bi bi-arrow-up-right"></i></button>` : ''}</td><td><a href="sales-invoices.php?invoice=${encodeURIComponent(r.invoice_no)}">${MF.esc(r.invoice_no || '—')}</a></td><td>${image}${r.prescription_id ? `<span class="cr-mut">Rx #${MF.esc(r.prescription_id)}</span>` : ''}</td><td>${gapChip(g)}<span class="cr-mut">${r.sale_date ? MF.esc(MF.fmtDate(r.sale_date)) : '—'}${hm(r) ? ' · ' + MF.esc(hm(r)) : ''}</span></td></tr>`;
        }).join('') || '<tr><td colspan="7">No H1 / X sales recorded in this period.</td></tr>';
      }
      let crActive = null, crInboxRows = [], crPreviewUrl = '';
      const source = () => document.querySelector('input[name="crSource"]:checked').value;
      function preview() { if (crPreviewUrl) URL.revokeObjectURL(crPreviewUrl); crPreviewUrl=''; const img=$('#crPreview'); img.hidden=true; img.removeAttribute('src'); $('#crUpload').hidden=source()!=='upload'; $('#crQr').hidden=source()!=='qr'; if (source()==='upload') { const f=$('#crPhoto').files[0]; if (f && ['image/jpeg','image/png','image/webp'].includes(f.type) && f.size <= 6*1024*1024) { crPreviewUrl=URL.createObjectURL(f); img.src=crPreviewUrl; img.hidden=false; } } else { const r=crInboxRows.find(x=>String(x.id)===$('#crInbox').value); if(r && /^rx-inbox-store\/[A-Za-z0-9._-]+$/.test(r.image_path || '')) { img.src=r.image_path; img.hidden=false; } } }
      async function inbox() { $('#crInbox').innerHTML='<option value="">Loading…</option>'; try { const res=await MF.Api.get('rx-inbox.php?action=pending'); crInboxRows=(res.data && res.data.inbox)||[]; $('#crInbox').innerHTML='<option value="">Select a QR photo</option>'+crInboxRows.map(r=>`<option value="${MF.esc(r.id)}">${MF.esc(r.created_at || '')} · ${MF.esc(r.sender_phone || 'No phone')} · #${MF.esc(r.id)}</option>`).join(''); } catch(e) { $('#crInbox').innerHTML='<option value="">Inbox unavailable — refresh</option>'; } preview(); }
      let crOriginalPatient = '', crOriginalDoctor = 0;
      const walkIn = name => /^(walk[ -]?in(?: customer)?|cash customer)$/i.test(String(name || '').trim());
      function setFieldLocked(kind, locked) { const field = $(kind === 'patient' ? '#crPatient' : '#crDoctor'), btn = $(kind === 'patient' ? '#crPatientEdit' : '#crDoctorEdit'); if (kind === 'patient') field.readOnly = locked; else field.disabled = locked; btn.innerHTML = locked ? '<i class="bi bi-pencil-square"></i> Edit' : '<i class="bi bi-check2"></i> Done'; btn.setAttribute('aria-label', (locked ? 'Edit ' : 'Finish editing ') + kind); if (!locked) field.focus(); }
      $('#crPatientEdit').addEventListener('click', () => setFieldLocked('patient', !$('#crPatient').readOnly));
      $('#crDoctorEdit').addEventListener('click', () => setFieldLocked('doctor', !$('#crDoctor').disabled));
      $('#crBody').addEventListener('click', async e => {
        const more=e.target.closest('[data-cr-more]');
        if (more) {
          const lines=state.rows.filter(r=>String(r.sale_id)===more.dataset.crMore); if (!lines.length) return; const r=lines[0];
          $('#crMedicinesInvoice').textContent=r.invoice_no || '—';
          const classes=[...new Set(lines.map(x=>x.schedule_class).filter(Boolean))]; $('#crMedicinesTitle').firstChild.textContent=(classes.length===1 ? 'Schedule '+classes[0]+' medicines ' : 'Register medicines ');
          $('#crMedicinesMeta').textContent='Patient: '+(r.patient_name || '—')+' · Date: '+(r.sale_date ? MF.fmtDate(r.sale_date) : '—')+(hm(r) ? ', '+hm(r) : '')+' · '+lines.length+' register '+(lines.length===1 ? 'line' : 'lines');
          $('#crMedicinesRows').innerHTML=lines.map((x,i)=>`<tr><td>${i+1}</td><td class="fw-semibold">${MF.esc(x.medicine_name || '—')}</td><td><span class="cr-sq ${x.schedule_class==='X'?'x':'h1'}">${MF.esc(x.schedule_class || '?')}</span></td><td>${MF.esc(x.batch_no || '—')}</td><td>${MF.esc(expLabel(x).replace(/^Exp /, '') || '—')}</td><td>${qtyText(x)}</td><td>${MF.num(x.returned || 0)}</td></tr>`).join('');
          $('#crMedicinesSummary').textContent=lines.length+' individual register '+(lines.length===1 ? 'line' : 'lines')+' · Quantities and returns are shown per line';
          bootstrap.Modal.getOrCreateInstance($('#crMedicinesModal')).show(); return;
        }
        const b=e.target.closest('[data-cr-attach]'); if(!b) return;
        crActive=state.rows.find(r=>String(r.sale_id)===b.dataset.crAttach); if(!crActive) return;
        $('#crAttachForm').reset(); $('#crAttachError').textContent=''; $('#crAttachInvoice').textContent='Invoice '+crActive.invoice_no;
        const linked=!!crActive.prescription_id; $('#crDetails').hidden=false; $('#crRxDateWrap').hidden=linked;
        $('#crDetailsNote').textContent=linked ? 'These details belong to the linked prescription. Editing them updates that prescription, including wherever else it is linked; the original sales ledger is not changed.' : 'Prefilled from the sale where available. Confirm the patient and prescriber match the actual prescription; billing customer and patient may differ.';
        crOriginalPatient=linked ? (crActive.rx_patient_name || '') : (walkIn(crActive.patient_name) ? '' : (crActive.patient_name || ''));
        crOriginalDoctor=Number(linked ? crActive.rx_doctor_id : crActive.doctor_id) || 0;
        $('#crPatient').value=crOriginalPatient; $('#crDoctor').innerHTML='<option value="">Loading doctors…</option>'; $('#crRxDate').max=todayStr();
        setFieldLocked('patient',true); setFieldLocked('doctor',true); preview(); bootstrap.Modal.getOrCreateInstance($('#crAttachModal')).show();
        try {
          const res=await MF.Api.get('doctors.php'); const rows=Array.isArray(res.data) ? res.data : ((res.data && res.data.doctors)||[]);
          if (!crActive || String(crActive.sale_id)!==b.dataset.crAttach) return;
          $('#crDoctor').innerHTML='<option value="">Select doctor</option>'+rows.map(d=>`<option value="${MF.esc(d.id)}">${MF.esc(d.name)}</option>`).join('');
          const label=linked ? crActive.rx_doctor_name : crActive.doctor_name;
          if (crOriginalDoctor && !rows.some(d=>Number(d.id)===crOriginalDoctor) && label) { const opt=document.createElement('option'); opt.value=String(crOriginalDoctor); opt.textContent=label+' (recorded)'; $('#crDoctor').appendChild(opt); }
          $('#crDoctor').value=String(crOriginalDoctor || '');
        } catch(err) { $('#crDoctor').innerHTML='<option value="">Doctors unavailable</option>'; $('#crAttachError').textContent='Could not load doctors. Close and retry.'; }
      });
      document.querySelectorAll('input[name="crSource"]').forEach(el=>el.addEventListener('change',()=>{ preview(); if(source()==='qr') inbox(); })); $('#crInboxRefresh').addEventListener('click',inbox); $('#crInbox').addEventListener('change',preview); $('#crPhoto').addEventListener('change',preview);
      $('#crAttachForm').addEventListener('submit',async e=>{ e.preventDefault(); if(!crActive) return; const error=$('#crAttachError'); error.textContent=''; const form=new FormData(); form.append('csrf',$('#crCsrf').value); form.append('sale_id',crActive.sale_id); if(!crActive.prescription_id) { if(!$('#crPatient').value.trim() || !$('#crDoctor').value || !$('#crRxDate').value) {error.textContent='Enter patient, prescriber and the actual prescription date. Use Edit to unlock a field.'; return;} form.append('patient',$('#crPatient').value.trim()); form.append('doctor_id',$('#crDoctor').value); form.append('rx_date',$('#crRxDate').value); } else { const patientChanged=$('#crPatient').value.trim() !== crOriginalPatient, doctorChanged=String($('#crDoctor').value || '0') !== String(crOriginalDoctor); if (patientChanged || doctorChanged) { if (!$('#crPatient').value.trim() || !$('#crDoctor').value) {error.textContent='Enter a valid patient and prescriber before saving.';return;} if (!window.confirm('Save these changes to the linked prescription? They will apply wherever this prescription is linked. The original sale will not change.')) return; } form.append('patient_edited',patientChanged?'1':'0'); form.append('doctor_edited',doctorChanged?'1':'0'); form.append('original_patient',crOriginalPatient); form.append('original_doctor_id',crOriginalDoctor); form.append('patient',$('#crPatient').value.trim()); form.append('doctor_id',$('#crDoctor').value); } if(source()==='qr') {if(!$('#crInbox').value){error.textContent='Select a QR photo.'; return;} form.append('inbox_id',$('#crInbox').value);} else {const f=$('#crPhoto').files[0]; if(!f || !['image/jpeg','image/png','image/webp'].includes(f.type) || !f.size || f.size>6*1024*1024){error.textContent='Choose a JPEG, PNG or WebP photo up to 6 MB.';return;} form.append('photo',f);} $('#crAttachSave').disabled=true; try {const resp=await fetch(MF.Api.base+'/rx-sale-attach.php',{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body:form}); const data=await resp.json(); if(!resp.ok || !data.ok) throw new Error(data.error || 'Could not attach photo.'); bootstrap.Modal.getOrCreateInstance($('#crAttachModal')).hide(); await load(); } catch(err){error.textContent=err.message || 'Could not attach photo.';} finally {$('#crAttachSave').disabled=false;} });

      /* ---------------- range + class chips ---------------- */
      function applyRange(kind) {
        const now = new Date();
        if (kind === 'today') { state.from = state.to = todayStr(); }
        else if (kind === 'month') { state.from = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-01'; state.to = todayStr(); }
        else if (kind === 'fy') { state.from = fyStart(); state.to = todayStr(); }
        else { state.from = '1900-01-01'; state.to = todayStr(); }
        $('#crFrom').value = state.from === '1900-01-01' ? '' : state.from;
        $('#crTo').value = state.to;
        load();
      }
      $$('#crRanges .cr-chip').forEach((c) => c.addEventListener('click', () => {
        $$('#crRanges .cr-chip').forEach((x) => x.classList.remove('active'));
        c.classList.add('active'); applyRange(c.dataset.r);
      }));
      $$('#crClasses .cr-chip').forEach((c) => c.addEventListener('click', () => {
        $$('#crClasses .cr-chip').forEach((x) => x.classList.remove('active'));
        c.classList.add('active'); state.cls = c.dataset.c; load();
      }));
      $('#crFrom').addEventListener('change', (e) => { state.from = e.target.value || fyStart(); load(); });
      $('#crTo').addEventListener('change', (e) => { state.to = e.target.value || todayStr(); load(); });

      /* ---------------- print identity: expiry badge, numbers in words, AM/PM stamp ---------------- */
      const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      function expLabel(r) {
        const ym = r && r.expiry_date ? String(r.expiry_date).slice(0, 7) : '';
        return ym.length === 7 && MON[Number(ym.slice(5, 7)) - 1] ? 'Exp ' + MON[Number(ym.slice(5, 7)) - 1] + ' ' + ym.slice(0, 4) : '';
      }
      function expBadge(r) {
        const label = expLabel(r);
        if (!label) return '';
        const ym = String(r.expiry_date).slice(0, 7);
        const nowYm = todayStr().slice(0, 7);
        const w = new Date(); w.setMonth(w.getMonth() + 3);
        const warnYm = w.getFullYear() + '-' + String(w.getMonth() + 1).padStart(2, '0');
        const tone = ym < nowYm ? ' danger' : (ym <= warnYm ? ' warn' : '');
        return `<span class="cr-exp${tone}"><i class="bi bi-calendar2-x${tone ? '-fill' : ''}"></i>${MF.esc(label)}</span>`;
      }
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
      function nowStamp() {
        const d = new Date(), p2 = (x) => String(x).padStart(2, '0');
        let h = d.getHours(); const ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12;
        return p2(d.getDate()) + ' ' + MON[d.getMonth()] + ' ' + d.getFullYear() + ' · ' + p2(h) + ':' + p2(d.getMinutes()) + ' ' + ap;
      }

      /* ---------------- exports ---------------- */
      const schedWord = () => state.cls === 'h1' ? 'H1' : (state.cls === 'x' ? 'X' : 'H1 & X');
      const periodText = () => (state.from === '1900-01-01' ? 'All time' : `${MF.fmtDate(state.from)} to ${MF.fmtDate(state.to)}`);

      $('#crExcel').addEventListener('click', () => {
        const rows = state.rows.map((r, i) => [
          i + 1,
          r.sale_date || '',
          r.patient_name || '—',
          r.patient_phone || '',
          r.patient_address || '',
          r.doctor_name || '—',
          r.doctor_reg_no || '',
          r.medicine_name,
          r.schedule_class,
          r.batch_no || '—',
          r.expiry_date || '',
          r.qty,
          r.invoice_no || '—',
          ''
        ]);
        MF.exportCSV(`Schedule-${state.cls === 'all' ? 'H1-X' : state.cls.toUpperCase()}-register_${state.from}_to_${state.to}.csv`,
          ['Sr No', 'Date', 'Patient Name', 'Patient Phone', 'Patient Address', 'Prescribing Doctor', 'Doctor Reg No', 'Medicine', 'Schedule', 'Batch', 'Expiry', 'Quantity Sold', 'Bill Ref', 'Remarks'],
          rows);
        MF.toast('Excel file downloaded — opens in MS Excel / Google Sheets.', 'success', 'Export ready');
      });

      function printIframe(innerHtml) {
        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
        document.body.appendChild(frame);
        const doc = frame.contentWindow.document;
        doc.open();
        doc.write('<!doctype html><html><head><meta charset="utf-8"><title>H1 X register</title></head><body>' + innerHtml + '</body></html>');
        doc.close();
        const done = () => setTimeout(() => { try { frame.remove(); } catch (e) { } }, 500);
        try {
          frame.contentWindow.addEventListener('afterprint', done);
          frame.contentWindow.focus();
          setTimeout(() => { try { frame.contentWindow.print(); } finally { done(); } }, 90);
        } catch (e) { done(); }
      }

      $('#crPdf').addEventListener('click', () => {
        const store = D.store || {};
        const distinct = (fn) => new Set(state.rows.map(fn).filter((x) => x && String(x).trim())).size;
        const nPatients = distinct((r) => r.patient_name);
        const nDoctors = distinct((r) => r.doctor_name);
        const h1n = state.rows.filter((r) => r.schedule_class === 'H1').length;
        const xn = state.rows.filter((r) => r.schedule_class === 'X').length;
        const bodyRows = state.rows.map((r, i) => `
          <tr>
            <td class="c">${i + 1}</td>
            <td class="b">${r.sale_date ? MF.fmtDate(r.sale_date) : '—'}${hm(r) ? `<div class="s">${hm(r)}</div>` : ''}</td>
            <td><b>${MF.esc(r.patient_name || '—')}</b>${r.patient_phone ? `<div class="s">Ph: ${MF.esc(r.patient_phone)}</div>` : ''}${r.patient_address ? `<div class="s">${MF.esc(r.patient_address)}</div>` : ''}</td>
            <td><b>${MF.esc(r.doctor_name || '—')}</b>${r.doctor_reg_no ? `<div class="s">Reg. No. ${MF.esc(r.doctor_reg_no)}</div>` : ''}</td>
            <td><b>${MF.esc(r.medicine_name)}</b>&nbsp;<span class="sq">${MF.esc(r.schedule_class)}</span>${expLabel(r) ? `<div class="s">${expLabel(r)}</div>` : ''}</td>
            <td>${MF.esc(r.batch_no || '—')}</td>
            <td class="r b">${MF.num(r.qty)}</td>
            <td>${MF.esc(r.invoice_no || '—')}</td>
            <td></td>
          </tr>`).join('');
        printIframe(`<style>
          @page { size: A4 landscape; margin: 9mm 11mm 13mm;
            @bottom-center { content: "Schedule ${schedWord().replace(/&/g, '&amp;')} Register — Page " counter(page) " of " counter(pages); font-family: Arial; font-size: 7.5px; color: #6b7280; }
          }
          body { font-family: Arial, Helvetica, sans-serif; color:#111827; font-size:9px; line-height:1.45; }
          .band { border:1.6px solid #176B5B; border-radius:8px; padding:8px 10px; display:flex; gap:10px; align-items:center; page-break-inside:avoid; }
          .lg { width:42px; height:42px; border-radius:10px; background:#176B5B; color:#fff; display:flex; align-items:center; justify-content:center; font-size:18px; font-weight:800; }
          .nm { font-size:17px; font-weight:800; letter-spacing:.01em; }
          .sb { font-size:8px; color:#4b5563; margin-top:2px; line-height:1.5; }
          .rt { margin-left:auto; text-align:right; font-size:8px; color:#4b5563; line-height:1.6; }
          .tag { display:inline-block; border:1.6px solid #176B5B; color:#176B5B; font-size:8px; font-weight:800; letter-spacing:.14em; padding:2px 9px; border-radius:4px; text-transform:uppercase; }
          h1 { text-align:center; font-size:13px; font-weight:800; letter-spacing:.05em; margin:10px 0 3px; border-top:2.2px solid #111827; border-bottom:2.2px solid #111827; padding:6px; text-transform:uppercase; page-break-inside:avoid; }
          .rule { text-align:center; font-size:8px; color:#4b5563; margin:0 0 8px; }
          .meta { display:flex; border:1px solid #9ca3af; border-radius:6px; overflow:hidden; margin-bottom:8px; page-break-inside:avoid; }
          .meta > div { flex:1; padding:4px 8px; border-right:1px solid #d1d5db; font-size:7.8px; color:#4b5563; }
          .meta > div:last-child { border-right:0; }
          .meta b { display:block; font-size:10px; color:#111827; }
          table { width:100%; border-collapse:collapse; border:1px solid #B3C2CE; }
          th, td { border:0.5px solid #C9D4DF; padding:4.5px 6px; text-align:left; vertical-align:top; }
          th { background:#EAF3F0; font-size:7.2px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; color:#17524A; border-bottom:1.1px solid #176B5B; }
          tbody tr:nth-child(even) { background:#F7FAFC; }
          thead { display:table-header-group; }
          tr { page-break-inside:avoid; }
          tfoot td { background:#EAF3F0; border-top:1.1px solid #176B5B; font-weight:800; }
          .pft { margin-top:12px; border-top:0.5px dashed #9ca3af; padding-top:5px; font-size:7.6px; color:#4b5563; display:flex; justify-content:space-between; gap:10px; page-break-inside:avoid; }
          .r { text-align:right; } .c { text-align:center; } .b { font-weight:700; }
          .s { font-size:7.5px; color:#6b7280; }
          .sq { display:inline-block; border:1px solid #6b7280; border-radius:4px; padding:0 4px; font-size:7.5px; font-weight:800; }
          .note { margin-top:8px; border:1px dashed #9ca3af; border-radius:6px; padding:6px 8px; font-size:7.6px; color:#4b5563; line-height:1.55; page-break-inside:avoid; }
          .sg { margin-top:30px; display:flex; gap:18px; font-size:8.5px; page-break-inside:avoid; }
          .sg > div { flex:1; border-top:1.2px solid #111827; padding-top:4px; text-align:center; }
        </style>
        <div class="band">
          <div class="lg">Rx</div>
          <div>
            <div class="nm">${MF.esc(store.name || 'Optms Rx')}</div>
            <div class="sb">${MF.esc(store.address || '')}${store.phone ? ' &nbsp;·&nbsp; Ph: ' + MF.esc(store.phone) : ''}${store.email ? ' &nbsp;·&nbsp; ' + MF.esc(store.email) : ''}</div>
            <div class="sb">${store.gstin ? 'GSTIN: <b>' + MF.esc(store.gstin) + '</b>' : ''}${store.dl_no ? (store.gstin ? ' &nbsp;·&nbsp; ' : '') + 'Drug Licence: <b>' + MF.esc(store.dl_no) + '</b>' : ''}</div>
          </div>
          <div class="rt"><span class="tag">System Register</span><br>Generated: <b>${nowStamp()}</b><br>Period: <b>${MF.esc(periodText())}</b></div>
        </div>
        <h1>Schedule ${MF.esc(schedWord())} Drugs Register</h1>
        <p class="rule">Maintained under Rule 65 of the Drugs and Cosmetics Rules, 1945 · system-generated from the pharmacy sales ledger, produced for inspection</p>
        <div class="meta">
          <div>Period<b>${MF.esc(periodText())}</b></div>
          <div>Schedule covered<b>${MF.esc(schedWord())}</b></div>
          <div>Register entries<b>${MF.num(state.summary.entries || state.rows.length)}</b></div>
          <div>Units dispensed<b>${MF.num(state.summary.qty || 0)}</b></div>
          <div>Medicines<b>${MF.num(state.summary.medicines || 0)} (H1: ${h1n} · X: ${xn})</b></div>
          <div>Patients served<b>${MF.num(nPatients)}</b></div>
          <div>Prescribers<b>${MF.num(nDoctors)}</b></div>
        </div>
        <table>
          <thead><tr>
            <th style="width:24px">Sr</th><th style="width:64px">Date</th><th style="width:16%">Patient Name</th><th style="width:17%">Prescribing Doctor</th>
            <th>Medicine</th><th style="width:66px">Batch</th><th style="width:42px" class="r">Qty Sold</th>
            <th style="width:86px">Bill Ref</th><th style="width:64px">Remarks</th>
          </tr></thead>
          <tbody>${bodyRows || '<tr><td colspan="9" class="c" style="padding:14px">No entries in this period.</td></tr>'}</tbody>
          <tfoot><tr>
            <td colspan="4" class="c">TOTAL — ${MF.num(state.summary.entries || state.rows.length)} register entries</td>
            <td colspan="2" class="c">${MF.num(state.summary.medicines || 0)} distinct medicines</td>
            <td class="r">${MF.num(state.summary.qty || 0)}<div class="s">(${numWords(state.summary.qty || 0)} units)</div></td>
            <td colspan="2"></td>
          </tr></tfoot>
        </table>
        <div class="note"><b>Source &amp; integrity:</b> This register is generated directly from the Optms Rx sales ledger and is not manually editable. Figures are billed quantities to the recorded billing customer and prescriber; each row links to its bill reference for verification against the sale invoice. Sales returns, where applicable, are maintained separately in the Returns Register. Missing prescriber/patient fields reflect what was recorded at the time of sale and are to be regularised at source, not on paper.</div>
        <div class="sg">
          <div>Prepared by — Pharmacist<br>(Name, Signature &amp; Date)</div>
          <div>Store In-charge<br>(Name, Signature &amp; Date)</div>
          <div>Inspected by — Drugs Inspector<br>(Name, Designation, Seal &amp; Date)</div>
        </div>
        <div class="pft"><span>Printed by: <b>${MF.esc(state.me || 'System user')}</b></span><span>Printed on: <b>${nowStamp()}</b></span><span>Optms Rx · H1/X Compliance Register</span></div>`);
      });

      $('#crRefresh').addEventListener('click', load);

      /* ---------------- boot ---------------- */
      (async function init() {
        await MF.boot();
        $('#crFrom').value = state.from;
        $('#crTo').value = state.to;
        renderStats(); renderBody();
        if (MF.Api.live) load();
      })();
    })();
  });
  </script>
</body>
</html>
