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
  <title>Stock Overview · Optms Rx</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .so-batch { display:inline-flex; align-items:center; gap:4px; margin-top:4px; background:#f4f7fb; color:#16325c; border:1px solid #e4ebf4; border-radius:4px; padding:2px 6px; font-size:11px; font-weight:700; letter-spacing:.01em; }
    .so-batch i { font-size:12px; }
    .so-ledger th,.so-ledger td { border-left:0!important; border-right:0!important; vertical-align:middle; }
    .so-ledger { min-width:1130px; }
    .so-main { display:flex; flex-wrap:wrap; align-items:center; gap:6px; }
    .so-schedule { display:inline-flex; align-items:center; padding:2px 7px; border-radius:999px; font-size:.64rem; font-weight:750; color:#684296; background:#eee6fa; }
    .so-schedule.otc { color:#176b5b; background:#dff5e9; }
    .so-schedule.h { color:#075985; background:#e0f2fe; }
    .so-schedule.x,.so-schedule.ndps { color:#a21c1c; background:#fee2e2; }
    .so-cat { display:inline-block; margin-top:3px; color:#476b67; background:#edf6f3; border-radius:5px; padding:1px 6px; font-size:.68rem; }
    .so-muted { color:#75859a; font-size:.72rem; line-height:1.45; }
    .so-layers { line-height:1.6; white-space:nowrap; }
    .so-action { width:31px; height:31px; display:inline-flex; align-items:center; justify-content:center; border:1px solid #d9e4e8; border-radius:7px; background:#fff; color:#287767; }
    .so-action:hover { background:#edf8f4; }
    .so-action:disabled { opacity:.45; cursor:not-allowed; }
    .so-pager { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:13px 16px; border-top:1px solid #edf0f4; }
    .so-mfg-row { padding:9px 16px; border-bottom:1px solid #edf0f4; }
    .so-mfg-track { height:7px; border-radius:999px; background:#edf4f2; overflow:hidden; margin-top:5px; }
    .so-mfg-bar { height:100%; background:#2e9a7c; border-radius:999px; }
    .so-medicine-detail { max-width:275px; white-space:normal; overflow-wrap:anywhere; }
    .so-page-btn { min-width:34px; height:34px; border:1px solid #dce7e3; border-radius:8px; background:#fff; color:#49615a; font-size:12px; font-weight:650; }
    .so-page-btn:hover:not(:disabled) { background:#eef8f4; color:#087e68; }
    .so-page-btn[aria-current="page"] { background:#118b73; color:#fff; border-color:#118b73; }
    .so-page-btn:disabled { opacity:.45; cursor:not-allowed; }
    .so-page-ellipsis { color:#85928e; padding:0 3px; }
    .so-size { width:auto; min-width:75px; border-color:#dce7e3; font-size:12px; }
    .so-analytics { padding:18px; height:100%; }
    .so-analytics-head { display:flex; justify-content:space-between; align-items:start; gap:8px; margin-bottom:16px; }
    .so-analytics h3 { margin:0; font-size:.9rem; font-weight:750; color:#182535; }
    .so-analytics .hint { font-size:.69rem; color:#7c8999; }
    .so-stack { display:flex; height:23px; border-radius:5px; overflow:hidden; margin:0 0 13px; background:#edf0f3; }
    .so-segment { display:flex; align-items:center; justify-content:center; overflow:hidden; color:white; font-size:10px; font-weight:700; border-right:1px solid #ffffff80; }
    .so-cat-row { display:grid; grid-template-columns:minmax(165px, 28%) 1fr; align-items:center; gap:16px; padding:7px 0; }
    .so-cat-name { display:flex; align-items:center; gap:9px; min-width:0; }
    .so-icon { flex:0 0 31px; width:31px; height:31px; border-radius:7px; display:grid; place-items:center; font-size:14px; }
    .so-title { font-size:.73rem; font-weight:700; color:#1d2939; overflow-wrap:anywhere; }
    .so-share { display:inline-block; border-radius:5px; padding:2px 5px; font-size:.6rem; margin-left:3px; vertical-align:middle; }
    .so-stat { color:#8491a0; font-size:.63rem; }
    .so-chart-right { text-align:right; font-size:.72rem; font-weight:700; color:#202e3c; }
    .so-track { height:8px; border-radius:10px; background:#e8ebef; overflow:hidden; margin-top:5px; }
    .so-fill { height:100%; border-radius:10px; }
    .so-donut-wrap { display:flex; justify-content:center; padding:2px 0 15px; }
    .so-donut { width:166px; height:166px; border-radius:50%; display:grid; place-items:center; }
    .so-donut-inner { width:112px; height:112px; border-radius:50%; background:white; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; }
    .so-mfg-list .so-cat-row { grid-template-columns:minmax(145px, 58%) 1fr; gap:8px; padding:6px 0; }
    .so-insight { margin-top:10px; padding:10px 14px; background:#edf9f6; border:1px solid #ccece3; border-radius:7px; color:#41766d; font-size:.7rem; }
    @media(max-width:600px) { .so-cat-row { grid-template-columns:minmax(120px, 42%) 1fr; gap:8px; } .so-pager { justify-content:center; } }
    #soAdjustModal .modal-dialog { max-width:530px; }
    #soBatchModal .modal-dialog { max-width:900px; }
    #soAdjustError[hidden] { display:none; }
  </style>
</head>
<body data-page="stock-overview">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">
        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-box-seam me-2 text-success"></i>Stock Overview</h1>
            <p class="page-sub">Live position from the batch ledger. This is not the stock report.</p>
          </div>
          <div class="ms-auto d-flex gap-2">
            <a class="btn btn-mf-outline" href="reports.php?tab=stock"><i class="bi bi-file-earmark-bar-graph me-1"></i>Open stock report</a>
            <a class="btn btn-mf" href="medicine-master.php?stock=low"><i class="bi bi-exclamation-triangle me-1"></i>Low stock</a>
          </div>
        </div>

        <div id="soPendingBanner" class="alert alert-warning" role="alert" hidden>There is an unresolved stock adjustment in this browser tab. <button type="button" id="soPendingOpen" class="btn btn-sm btn-outline-dark ms-2">Review and retry</button></div>
        <div class="row g-3 mb-3" id="soKpis"></div>

        <div class="row g-3">
          <div class="col-12">
            <div class="card-mf">
              <div class="card-head">
                <strong>Stock ledger</strong>
                <span class="text-2 small">Tenant-wide, all locations · available excludes expired stock · damaged is recorded write-off.</span>
                <a class="btn btn-mf-soft btn-sm ms-auto" href="reports.php?tab=stock">Stock report</a>
              </div>
              <div class="table-responsive">
                <table class="table table-mf so-ledger">
                  <thead>
                    <tr>
                      <th>Medicine</th>
                      <th>Location</th>
                      <th>Expiry</th>
                      <th class="text-end">Available</th>
                      <th class="text-end">Reserved</th>
                      <th class="text-end">Damaged</th>
                      <th class="text-end">Purchase rate</th>
                      <th class="text-end">Stock value</th>
                      <th>Position</th>
                    </tr>
                  </thead>
                  <tbody id="soLedger"></tbody>
                </table>
              </div>
              <div class="so-pager"><span class="small text-2" id="soPageInfo">0 of 0</span><div class="d-flex align-items-center gap-2 flex-wrap"><label class="small text-2" for="soPerPage">Rows per page</label><select class="form-select form-select-sm so-size" id="soPerPage"><option value="15">15</option><option value="30">30</option><option value="50">50</option><option value="100">100</option></select><nav class="d-flex align-items-center gap-1" aria-label="Stock ledger pages"><button type="button" class="so-page-btn" id="soPrev" aria-label="Previous page"><i class="bi bi-chevron-left"></i></button><span id="soPages" class="d-flex align-items-center gap-1"></span><button type="button" class="so-page-btn" id="soNext" aria-label="Next page"><i class="bi bi-chevron-right"></i></button></nav></div></div>
              <div class="small text-2 px-3 pb-3">Available is unexpired, unreserved stock; tablet/capsule totals use current pack settings. Summary counts use existing on-hand rules and can include expired stock or omit loose stock; the position badge also considers current available quantities. Cost / MRP values cover recorded sealed packs on hand, including expired batches, but exclude loose stock. Actual sealed boxes are not tracked.</div>
            </div>
          </div>
          <div class="col-lg-8"><section class="card-mf so-analytics"><div class="so-analytics-head"><div><h3>Stock Value by Category</h3><div class="hint">Purchase rate × on-hand qty · <span id="soCategoryTotal">Total: —</span></div></div><span class="hint">Value breakdown</span></div><div id="soCats"></div></section><div class="so-insight" id="soInsight" hidden></div></div>
          <div class="col-lg-4"><section class="card-mf so-analytics"><div class="so-analytics-head"><div><h3>By Manufacturer</h3><div class="hint">Top contributors by inventory value</div></div><span class="hint">Top 6 Manufacturers</span></div><div id="soMfgs"></div></section></div>
        </div>
      </main>
    </div>
  </div>

  <div class="modal fade" id="soBatchModal" tabindex="-1" aria-labelledby="soBatchTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="soBatchTitle">Batches</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body"><div class="small text-2 mb-2">All locations, including unassigned. Quantities are as recorded when loaded.</div><div id="soBatchContent">Loading…</div></div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button></div>
    </div></div>
  </div>
  <div class="modal fade" id="soAdjustModal" tabindex="-1" aria-labelledby="soAdjustTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="soAdjustTitle">Adjust stock</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <div class="small text-2 mb-3">Adjust a selected batch in whole sale packs. Loose quantities cannot be changed here. The original batch location is retained.</div>
        <fieldset id="soAdjustFields">
          <label class="form-label" for="soAdjustBatch">Batch</label><select id="soAdjustBatch" class="form-select mb-2"></select>
          <div class="row g-2"><div class="col-5"><label class="form-label" for="soAdjustDirection">Action</label><select id="soAdjustDirection" class="form-select"><option value="remove">Remove</option><option value="add">Add</option></select></div><div class="col-7"><label class="form-label" for="soAdjustQty">Quantity (whole packs)</label><input type="number" id="soAdjustQty" class="form-control" min="1" step="1" max="2147483647" inputmode="numeric"></div></div>
          <label class="form-label mt-2" for="soAdjustReason">Reason</label><select id="soAdjustReason" class="form-select"><option value="">Select reason</option><option>Damage</option><option>Expired Write-off</option><option>Theft / Loss</option><option>Stock Recount</option><option>Other</option></select>
          <label class="form-label mt-2" for="soAdjustNotes">Notes (optional)</label><input id="soAdjustNotes" class="form-control" maxlength="255">
        </fieldset>
        <div class="small text-danger mt-2" id="soAdjustError" role="alert" hidden></div><div class="small text-2 mt-2" id="soAdjustInfo"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-warning" id="soCheckHistory" hidden>Close &amp; check history</button><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-mf" id="soAdjustSave">Save adjustment</button></div>
    </div></div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app-v11.js"></script>
  <script>
    (function () {
      const MF=window.MF, $=s=>document.querySelector(s);
      const S={data:null,page:1,per:15,batchRows:[],medicine:null,pending:null,busy:false,viewSeq:0,adjustSeq:0};
      const esc=x=>MF.esc(String(x??''));
      const fmt=(x,d=2)=>MF.fmt(Number(x)||0,d);
      const count=(n,label)=>{const value=Number(n)||0,unit=String(label||'unit');return `${MF.num(value)} ${esc(value===1?unit:(/s$/i.test(unit)?unit:unit+'s'))}`;};
      function schedule(v){const code=String(v||'').trim().toUpperCase().replace(/^SCHEDULE\s+/,'');if(!code)return '';const cls=['H','H1','X','NDPS','OTC'].includes(code)?code.toLowerCase():'other';return `<span class="so-schedule ${cls}">${esc(code)}</span>`;}
      const tone=v=>({'Out of stock':'danger','Unavailable':'danger','Expired':'danger','Expired batch':'danger','Loose stock only':'warning','Low stock':'warning','Near expiry':'warning','In stock':'success'}[v]||'secondary');
      function positionLabel(r){const n=(Number(r.sellable_packs)||0)+(Number(r.sellable_loose)||0);if(String(r.medicine_status||'').toLowerCase()==='inactive')return 'Inactive';if(n<=0)return Number(r.qty)>0?'Unavailable':'Out of stock';if((Number(r.sellable_packs)||0)===0 && Number(r.sellable_loose)>0)return 'Loose stock only';if(r.position==='Expired')return 'Expired batch';return r.position||'Unknown';}
      function remain(iso,today){
        if(!/^\d{4}-\d{2}-\d{2}$/.test(String(iso||'')) || !/^\d{4}-\d{2}-\d{2}$/.test(String(today||'')))return '';
        const e=iso.split('-').map(Number),t=today.split('-').map(Number);if(iso<today)return 'Expired';
        let months=(e[0]-t[0])*12+(e[1]-t[1])-(e[2]<t[2]?1:0); if(months<=0)return '< 1 month'; return months+' '+(months===1?'month':'months');
      }
      function expiryCell(r){const iso=String(r.next_expiry||'').slice(0,10);if(!iso && !r.next_batch_no)return '—';const left=remain(iso,S.data.today);return `${iso?`<div class="num">${esc(MF.fmtDate(iso))} ${left?`<span class="so-muted">· ${esc(left)}</span>`:''}</div>`:''}${r.next_batch_no?`<span class="so-batch"><i class="bi bi-upc"></i>${esc(r.next_batch_no)}</span>`:''}`;}
      function available(r){
        const packs=Math.max(0,Number(r.sellable_packs)||0),loose=Math.max(0,Number(r.sellable_loose)||0),sub=String(r.sub_unit||'').trim(),qty=Number(r.pack_qty);
        let second=''; if(/^strip$/i.test(String(r.unit||'').trim()) && /^(tablet|tablets|tab|tabs|capsule|capsules|cap|caps)$/i.test(sub) && Number.isInteger(qty) && qty>0){ const total=packs*qty+loose; if(Number.isSafeInteger(total))second=` (${count(total,sub)})`; }
        else if(loose>0) second=` + ${count(loose,sub||'loose units')} loose`;
        return `<div class="fw-semibold num">${count(packs,r.unit)}${second}</div><div class="so-muted">Packs: Not tracked${String(r.medicine_status||'').toLowerCase()==='inactive'?' · Inactive medicine':''}</div>`;
      }
      const palette=['#138b74','#269aa3','#2aab8d','#65cba2','#6057dc','#efbb36','#fa8b43','#e86b71','#9e56cc','#448fda','#a0a9b6'];
      const chartValue=x=>Math.max(0,Number(x.stock_value)||0);
      const share=(v,total)=>total>0?(v/total*100).toFixed(1)+'%':'0.0%';
      function cards(data){const a=data.summary||{},rows=[['Medicines',a.medicines,'capsule','primary'],['On hand',a.qty,'box-seam','info'],['Stock value',fmt(a.stock_value),'currency-rupee','success'],['MRP value',fmt(a.mrp_value),'tag','primary'],['Low',a.low,'exclamation-triangle','warning'],['Out',a.out,'x-circle','danger'],['Near expiry',a.near_expiry,'calendar2-x','warning'],['Expired',a.expired,'calendar-x','danger']];
        $('#soKpis').innerHTML=rows.map(([name,value,icon,color])=>`<div class="col-6 col-md-3"><div class="card-mf kpi-card"><div class="kpi-icon tone-${color}"><i class="bi bi-${color==='warning'?'exclamation-triangle':icon}"></i></div><div><div class="kpi-label">${name}</div><div class="kpi-value num">${typeof value==='number'?MF.num(value):value??'—'}</div></div></div></div>`).join('');
        const categories=data.by_category||[],manufacturers=data.by_manufacturer||[];
        const total=categories.reduce((n,x)=>n+chartValue(x),0), max=Math.max(0,...categories.map(chartValue));
        $('#soCategoryTotal').textContent='Total: '+fmt(total);
        const catRows=categories.map((x,i)=>{const v=chartValue(x),c=palette[i%palette.length];return `<div class="so-cat-row"><div class="so-cat-name"><span class="so-icon" style="background:${c}20;color:${c}"><i class="bi bi-capsule"></i></span><div><div class="so-title">${esc(x.name)} <span class="so-share" style="background:${c}20;color:${c}">${share(v,total)} share</span></div><div class="so-stat">${MF.num(x.medicines)} medicines · ${MF.num(x.qty)} on hand</div></div></div><div class="so-chart-right">${fmt(v)}<div class="so-track"><div class="so-fill" style="width:${max?v/max*100:0}%;background:${c}"></div></div></div></div>`;}).join('');
        const stack=total>0?`<div class="so-stack" aria-label="Category shares">${categories.map((x,i)=>{const pct=chartValue(x)/total*100;return `<div class="so-segment" title="${esc(x.name)}: ${share(chartValue(x),total)}" style="width:${pct}%;background:${palette[i%palette.length]}">${pct>=5?share(chartValue(x),total):''}</div>`;}).join('')}</div>`:'';
        $('#soCats').innerHTML=categories.length?stack+catRows:'<div class="empty-state">No category stock yet.</div>';
        const allTotal=manufacturers.reduce((n,x)=>n+chartValue(x),0), top=manufacturers.slice(0,6), other=manufacturers.slice(6), list=top.map((x,i)=>({...x,color:palette[i]}));
        if(other.length)list.push({name:'Other Manufacturers ('+other.length+')',medicines:other.reduce((n,x)=>n+(Number(x.medicines)||0),0),stock_value:other.reduce((n,x)=>n+chartValue(x),0),color:'#a0a9b6'});
        let progress=0;const stops=list.map(x=>{const start=progress;progress+=allTotal?chartValue(x)/allTotal*100:0;return `${x.color} ${start}% ${progress}%`;}).join(',');
        const topTotal=top.reduce((n,x)=>n+chartValue(x),0), maxM=Math.max(0,...list.map(chartValue));
        const donut=`<div class="so-donut-wrap"><div class="so-donut" role="img" aria-label="Manufacturer shares by stock value" style="background:${allTotal?'conic-gradient('+stops+')':'#e8ebef'}"><div class="so-donut-inner"><strong>${fmt(topTotal)}</strong><span class="so-stat">Top 6 total</span>${top.length?`<span class="so-stat mt-2">Top: ${esc(top[0].name)}<br>(${share(chartValue(top[0]),allTotal)})</span>`:''}</div></div></div>`;
        const mrows=list.map((x,i)=>{const v=chartValue(x);return `<div class="so-cat-row"><div class="so-cat-name"><span class="so-icon" style="background:${x.color}20;color:${x.color}">${i<6?'#'+(i+1):'•'}</span><div><div class="so-title">${esc(x.name)}</div><div class="so-stat">${MF.num(x.medicines)} medicines · ${share(v,allTotal)} share</div></div></div><div class="so-chart-right">${fmt(v)}<div class="so-track"><div class="so-fill" style="width:${maxM?v/maxM*100:0}%;background:${x.color}"></div></div></div></div>`;}).join('');
        $('#soMfgs').innerHTML=manufacturers.length?donut+`<div class="so-mfg-list">${mrows}</div>`:'<div class="empty-state">No manufacturer stock yet.</div>';
        if(total>0 && categories.length && allTotal>0 && top.length){$('#soInsight').hidden=false;$('#soInsight').innerHTML=`<i class="bi bi-lightbulb me-1"></i> <strong>Capital insights:</strong> ${esc(categories[0].name)} (${share(chartValue(categories[0]),total)}) and ${esc(top[0].name)} (${share(chartValue(top[0]),allTotal)}) have the highest recorded stock values in their groups.`;}else $('#soInsight').hidden=true;
      }
      function pageItems(page,pages){const set=new Set([1,2,pages,page-1,page,page+1].filter(n=>n>=1&&n<=pages));const a=[...set].sort((x,y)=>x-y),result=[];a.forEach((n,i)=>{if(i && n-a[i-1]>1)result.push(null);result.push(n);});return result;}
      function renderRows(){
        if(!S.data)return;const all=S.data.ledger||[], pages=Math.max(1,Math.ceil(all.length/S.per));S.page=Math.min(Math.max(S.page,1),pages);const start=(S.page-1)*S.per,rows=all.slice(start,start+S.per);
        $('#soLedger').innerHTML=rows.length?rows.map(r=>{const id=Number(r.medicine_id),detail=String(r.composition||'').trim()||String(r.generic_name||'').trim();return `<tr>
          <td><div class="so-main"><strong>${esc(r.medicine_name)}</strong>${schedule(r.schedule)}</div><div class="so-muted so-medicine-detail">${detail?esc(detail):'Salt / composition not recorded'}</div><div class="so-cat">${esc(r.category_name||'Unassigned')}</div></td>
          <td>${r.rack?esc(r.rack):'<span class="so-muted">Not recorded</span>'}</td><td>${expiryCell(r)}</td><td class="text-end">${available(r)}</td>
          <td class="text-end num">${MF.num(r.reserved)}</td><td class="text-end num">${MF.num(r.damaged)}</td>
          <td class="text-end so-layers"><div>Cost: <strong>${fmt(r.purchase_rate)}</strong></div><div class="so-muted">MRP: ${fmt(r.mrp)}</div></td>
          <td class="text-end so-layers"><div>Cost: <strong>${fmt(r.stock_value)}</strong></div><div class="so-muted">MRP: ${fmt(r.mrp_value)}</div></td>
          <td><div class="d-flex align-items-center gap-1 flex-wrap">${MF.badge(esc(positionLabel(r)),tone(positionLabel(r)))}<button type="button" class="so-action" data-view="${id}" title="View batches" aria-label="View batches for ${esc(r.medicine_name)}"><i class="bi bi-eye"></i></button><button type="button" class="so-action" data-adjust="${id}" title="Adjust stock" aria-label="Adjust stock for ${esc(r.medicine_name)}" ${S.data.can_adjust?'':'disabled'}><i class="bi bi-sliders"></i></button></div></td></tr>`;}).join(''):'<tr><td colspan="9"><div class="empty-state">No stock records.</div></td></tr>';
        $('#soPageInfo').textContent=all.length?`${start+1}–${Math.min(start+S.per,all.length)} of ${all.length} medicines`:'0 of 0 medicines';$('#soPages').innerHTML=pageItems(S.page,pages).map(n=>n===null?'<span class="so-page-ellipsis">…</span>':`<button type="button" class="so-page-btn" data-page-number="${n}" aria-label="Page ${n}" ${n===S.page?'aria-current="page"':''}>${n}</button>`).join('');$('#soPrev').disabled=S.page===1;$('#soNext').disabled=S.page===pages;
      }
      async function load(){const r=await MF.Api.get('stock-overview.php');if(!r.data || !Array.isArray(r.data.ledger))throw Error('Invalid stock response.');S.data=r.data;cards(S.data);renderRows();}
      $('#soPrev').addEventListener('click',()=>{S.page--;renderRows();});$('#soNext').addEventListener('click',()=>{S.page++;renderRows();});
      $('#soPages').addEventListener('click',e=>{const b=e.target.closest('[data-page-number]');if(b){S.page=Number(b.dataset.pageNumber);renderRows();}});$('#soPerPage').addEventListener('change',e=>{S.per=Number(e.target.value)||15;S.page=1;renderRows();});
      async function getBatches(id){const r=await MF.Api.get('stock-overview.php?action=batches&medicine_id='+encodeURIComponent(id));if(!Array.isArray(r.data))throw Error('Invalid batch response.');return r.data;}
      async function openBatches(row){const seq=++S.viewSeq;$('#soBatchTitle').textContent='Batches · '+row.medicine_name;$('#soBatchContent').textContent='Loading…';bootstrap.Modal.getOrCreateInstance($('#soBatchModal')).show();try {const rows=await getBatches(row.medicine_id);if(seq!==S.viewSeq)return;$('#soBatchContent').innerHTML=rows.length?`<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Batch</th><th>Expiry</th><th>On hand</th><th>Reserved</th><th>Loose</th><th>Cost</th><th>MRP</th><th>Location ID</th></tr></thead><tbody>${rows.map(b=>`<tr><td>${esc(b.batch_no)}</td><td>${esc(b.expiry||'—')}</td><td>${MF.num(b.quantity)}</td><td>${MF.num(b.reserved)}</td><td>${MF.num(b.loose)}</td><td>${fmt(b.purchase_rate)}</td><td>${fmt(b.mrp)}</td><td>${b.location_id===null?'Unassigned':esc(b.location_id)}</td></tr>`).join('')}</tbody></table></div>`:'No batches found.';}catch(e){if(seq===S.viewSeq)$('#soBatchContent').textContent=e.message||'Could not load batches.';}}
      function lockAdjust(on){$('#soAdjustFields').disabled=on;$('#soAdjustModal').querySelectorAll('[data-bs-dismiss="modal"]').forEach(x=>x.disabled=on);}
      const pendingKey='optms-stock-overview-pending-v1';
      function clearPending(){S.pending=null;try{sessionStorage.removeItem(pendingKey);}catch(_){} $('#soPendingBanner').hidden=true;$('#soCheckHistory').hidden=true;}
      function showPending(){
        if(!S.pending || !S.data || !S.data.can_adjust){$('#soPendingBanner').hidden=false;return;}
        const p=S.pending, found=S.data.ledger.find(x=>Number(x.medicine_id)===Number(p.medicine_id));
        S.medicine=found||{medicine_id:Number(p.medicine_id),medicine_name:'Medicine #'+Number(p.medicine_id)};
        $('#soAdjustTitle').textContent='Pending adjustment · '+S.medicine.medicine_name;
        $('#soAdjustBatch').innerHTML=`<option value="${Number(p.batch_id)}">Batch #${Number(p.batch_id)}</option>`;
        $('#soAdjustDirection').value=p.qty_change<0?'remove':'add';$('#soAdjustQty').value=String(Math.abs(p.qty_change));$('#soAdjustReason').value=p.reason;$('#soAdjustNotes').value=p.notes;
        $('#soAdjustError').hidden=false;$('#soAdjustError').textContent='The previous result is uncertain. Retry the same request before making another adjustment.';
        $('#soAdjustInfo').textContent='This request retains the same identifier. A completed adjustment will not be repeated.';
        $('#soAdjustSave').textContent='Retry same request';$('#soAdjustSave').disabled=p.csrf!==S.data.adjust_csrf;if(p.csrf!==S.data.adjust_csrf)$('#soAdjustError').textContent='The original session has changed. Do not retry here; check the original account’s adjustment history.';$('#soCheckHistory').hidden=false;lockAdjust(true);bootstrap.Modal.getOrCreateInstance($('#soAdjustModal')).show();
      }
      $('#soPendingOpen').addEventListener('click',showPending);
      $('#soCheckHistory').addEventListener('click',()=>{if(S.busy || !S.pending)return;const ok=window.confirm('This adjustment may already have been saved. Check adjustment history before making another. Clear this pending retry and open the history page?');if(!ok)return;clearPending();window.location.href='stock-adjustment.php';});
      function restorePending(){
        let p=null;try{p=JSON.parse(sessionStorage.getItem(pendingKey)||'null');}catch(_){return;}
        if(!p || typeof p!=='object' || !/^[a-f0-9]{64}$/.test(String(p.request_key||'')) || !Number.isInteger(p.medicine_id) || !Number.isInteger(p.batch_id) || !Number.isInteger(p.qty_change) || !p.qty_change)return;
        S.pending=p;$('#soPendingBanner').hidden=false;
        if(S.data && S.data.can_adjust)showPending();
      }
      async function openAdjust(row){if(!S.data.can_adjust || S.pending)return; const seq=++S.adjustSeq; S.medicine=row; S.batchRows=[];$('#soAdjustTitle').textContent='Adjust stock · '+row.medicine_name;$('#soAdjustBatch').innerHTML='<option>Loading…</option>';$('#soAdjustQty').value='';$('#soAdjustNotes').value='';$('#soAdjustReason').value='';$('#soAdjustDirection').value='remove';$('#soAdjustError').hidden=true;$('#soAdjustInfo').textContent='';$('#soAdjustSave').disabled=true;lockAdjust(false);bootstrap.Modal.getOrCreateInstance($('#soAdjustModal')).show();try{const batches=await getBatches(row.medicine_id);if(seq!==S.adjustSeq)return;S.batchRows=batches;$('#soAdjustBatch').innerHTML=S.batchRows.length?S.batchRows.map(b=>`<option value="${Number(b.id)}">${esc(b.batch_no)} · ${esc(b.expiry)} · ${MF.num(b.quantity)} on hand · ${MF.num(b.reserved)} reserved</option>`).join(''):'<option value="">No batches available</option>';$('#soAdjustSave').disabled=!S.batchRows.length;}catch(e){if(seq!==S.adjustSeq)return;$('#soAdjustBatch').innerHTML='<option value="">Unavailable</option>';$('#soAdjustError').textContent=e.message||'Could not load batches.';$('#soAdjustError').hidden=false;}}
      $('#soLedger').addEventListener('click',e=>{const v=e.target.closest('[data-view]'),a=e.target.closest('[data-adjust]'),id=v?v.dataset.view:a?a.dataset.adjust:null;if(!id || !S.data)return;const row=S.data.ledger.find(x=>String(x.medicine_id)===String(id));if(row){if(v)openBatches(row);else if(a && !a.disabled)openAdjust(row);}});
      $('#soAdjustModal').addEventListener('hide.bs.modal',e=>{if(S.busy||S.pending)e.preventDefault();});
      window.addEventListener('beforeunload',e=>{if(S.pending){e.preventDefault();e.returnValue='';}});
      async function saveAdjust(){
        if(S.busy || !S.medicine || !S.data.can_adjust)return;const error=$('#soAdjustError'), wasRetry=!!S.pending;error.hidden=true;
        if(!S.pending){const b=S.batchRows.find(x=>String(x.id)===$('#soAdjustBatch').value),raw=$('#soAdjustQty').value.trim(),direction=$('#soAdjustDirection').value,reason=$('#soAdjustReason').value,notes=$('#soAdjustNotes').value.trim();
          if(!b || !/^\d+$/.test(raw) || Number(raw)<1 || Number(raw)>2147483647 || !reason){error.textContent='Choose a batch, a positive whole quantity and a reason.';error.hidden=false;return;}
          if(direction==='add' && ['Damage','Expired Write-off','Theft / Loss'].includes(reason)){error.textContent='This reason is only valid for removing stock.';error.hidden=false;return;}
          if(direction==='remove' && Number(raw)>Math.max(0,b.quantity-b.reserved)){error.textContent='This exceeds the unreserved quantity shown. Refresh batches before trying again.';error.hidden=false;return;}
          if(!window.crypto || !crypto.getRandomValues){error.textContent='Secure request creation is unavailable.';error.hidden=false;return;}
          const key=Array.from(crypto.getRandomValues(new Uint8Array(32)),n=>n.toString(16).padStart(2,'0')).join('');
          S.pending={csrf:S.data.adjust_csrf,medicine_id:Number(S.medicine.medicine_id),batch_id:Number(b.id),qty_change:(direction==='add'?1:-1)*Number(raw),reason,notes,request_key:key};
          try{sessionStorage.setItem(pendingKey,JSON.stringify(S.pending));}catch(_){S.pending=null;error.textContent='This browser cannot retain a safe retry key. Enable session storage before adjusting stock.';error.hidden=false;return;}
        }
        S.busy=true;lockAdjust(true);$('#soAdjustSave').disabled=true;$('#soAdjustInfo').textContent='Saving…';
        try {const res=await fetch(MF.Api.base+'/stock-overview-adjust.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'fetch'},body:JSON.stringify(S.pending)});let body=null;try{body=await res.json();}catch(_){}
          if(res.ok && body && body.ok){clearPending();S.busy=false;lockAdjust(false);bootstrap.Modal.getInstance($('#soAdjustModal')).hide();MF.toast('Stock adjustment saved.','success','Stock');try{await load();}catch(_){S.data=null;$('#soLedger').innerHTML='<tr><td colspan="9"><div class="empty-state">Saved, but stock could not refresh. Reload the page.</div></td></tr>';$('#soPrev').disabled=true;$('#soNext').disabled=true;$('#soPageInfo').textContent='Refresh required';MF.toast('Saved, but stock could not refresh. Reload the page.','warn','Stock');}return;}
          if([400,401,403,405,422].includes(res.status) && body && body.ok===false){if(!wasRetry){clearPending();lockAdjust(false);error.textContent=body.error||'Adjustment rejected.';$('#soAdjustInfo').textContent='';}else{error.textContent=(body.error||'Retry rejected.')+' The previous result remains uncertain; check adjustment history before making a new request.';$('#soPendingBanner').hidden=false;$('#soCheckHistory').hidden=false;}error.hidden=false;return;}
          throw Error('Save result is uncertain. Retry the same request to check safely.');
        } catch(e){$('#soPendingBanner').hidden=false;$('#soCheckHistory').hidden=false;error.textContent=e.message||'Save result is uncertain. Retry the same request.';error.hidden=false;$('#soAdjustInfo').textContent='Do not make a new adjustment. Retry this same request; duplicate submissions are prevented.';}
        finally {S.busy=false;$('#soAdjustSave').disabled=false;$('#soAdjustSave').textContent=S.pending?'Retry same request':'Save adjustment';}
      }
      $('#soAdjustSave').addEventListener('click',saveAdjust);
      document.addEventListener('DOMContentLoaded',async()=>{try{await MF.boot();if(!MF.Api.live)throw Error('Connect to the server to view stock.');await load();restorePending();}catch(e){$('#soLedger').innerHTML='<tr><td colspan="9"><div class="empty-state">Stock is unavailable. Refresh or contact the administrator.</div></td></tr>';$('#soPageInfo').textContent='Unavailable';$('#soPrev').disabled=true;$('#soNext').disabled=true;MF.toast(e.message||'Could not load stock overview.','err','Stock');}});
    })();
  </script>
</body>
</html>
