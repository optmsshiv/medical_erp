<?php
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php'; // redirects to /login.php if not logged in
if (empty($_SESSION['purchase_pdf_csrf'])) $_SESSION['purchase_pdf_csrf']=bin2hex(random_bytes(32));
if (is_file(__DIR__ . '/core/MenuGate.php')) { require_once __DIR__ . '/core/MenuGate.php'; MenuGate::enforce(); }  // roles matrix + platform kill-switch — typed URLs obey
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>New Purchase · MediFlow ERP</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .smart-head {display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}.smart-badge{background:#e4f6ed;color:#14745a;border:1px solid #c6ebdb;border-radius:999px;padding:4px 10px;font-size:.72rem;font-weight:700}.smart-card{max-width:920px;margin:50px auto;background:#fff;border:1px solid #dbe4ed;border-radius:14px;padding:34px;box-shadow:0 1px 4px #20345112;text-align:center}.smart-icon{width:100px;height:100px;border-radius:50%;display:grid;place-items:center;background:#e7f8ef;color:#138673;font-size:46px;margin:0 auto 18px}.smart-drop{border:2px dashed #9de0c5;background:#f8fbfa;border-radius:12px;padding:38px 16px;margin:28px 0}.smart-drop.is-drag{background:#e8faf2}.smart-steps{display:flex;justify-content:space-around;gap:12px;flex-wrap:wrap;padding-top:20px;border-top:1px solid #e8edf2;color:#536273;font-size:.82rem;font-weight:600}.smart-review{max-width:1300px;margin:16px auto}.smart-review table {min-width:1550px}.smart-review table input,.smart-review table select{min-width:108px}.smart-review .si-desc{min-width:210px}.smart-review .si-med{min-width:200px}.si-note{font-size:.72rem;line-height:1.35;color:#a65300;max-width:220px;margin-top:4px}.smart-review .table-responsive{overflow-x:auto}.smart-text{white-space:pre-wrap;max-height:300px;overflow:auto;background:#f6f8fa;padding:12px;font-size:.75rem;text-align:left}.smart-alert{text-align:left;color:#7b5011;background:#fff9e7;border:1px solid #f1dfa2;padding:12px;border-radius:8px}
    /* Reference-inspired invoice review. Scoped so the rest of Purchase remains unchanged. */
    .smart-review{max-width:none;margin:0 auto;padding-bottom:95px}.sr-top{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:15px 18px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}.sr-title h2{font-size:1.1rem;font-weight:750;margin:0 0 3px;color:#0f172a}.sr-title p{font-size:.78rem;margin:0;color:#64748b}.sr-chip{display:inline-flex;align-items:center;gap:5px;border:1px solid #f1d79a;background:#fffbeb;color:#92400e;border-radius:999px;font-size:.72rem;font-weight:700;padding:5px 9px}.sr-workspace{display:grid;grid-template-columns:minmax(0,1fr);gap:14px;align-items:start}.sr-workspace.with-pdf{grid-template-columns:minmax(300px,35%) minmax(0,1fr)}.sr-pdf{position:sticky;top:12px;border:1px solid #dfe7ee;border-radius:12px;background:#fff;overflow:hidden}.sr-pdf-head{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:10px 12px;font-weight:700;font-size:.78rem;border-bottom:1px solid #e2e8f0}.sr-pdf iframe{display:block;width:100%;height:72vh;border:0;background:#edf1f4}.sr-content{min-width:0;display:grid;gap:14px}.sr-cols{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.sr-card{border:1px solid #e2e8f0;border-radius:12px;background:#fff;box-shadow:0 1px 2px #0f172a0c;overflow:hidden}.sr-card-head{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:13px 16px;border-bottom:1px solid #edf2f6}.sr-card-head h3{font-size:.9rem;font-weight:750;margin:0;color:#0f172a}.sr-card-body{padding:14px 16px}.sr-card-body label{font-size:.76rem;color:#475569;font-weight:650}.sr-muted{font-size:.75rem;color:#64748b}.sr-steps{display:flex;gap:8px;flex-wrap:wrap}.sr-step{border-radius:999px;background:#f1f5f9;padding:4px 9px;color:#526174;font-size:.71rem;font-weight:700}.sr-step.current{background:#e1f6ec;color:#147457}.sr-review-table{margin:0;min-width:1680px!important}.sr-review-table thead th{background:#f8fafc;color:#64748b;font-size:.69rem;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap;vertical-align:middle}.sr-review-table td{padding:.45rem .35rem;vertical-align:top;border-color:#edf2f6}.sr-review-table tr[data-verified="false"] td{background:#fffdf5}.sr-review-table .si-verify{white-space:nowrap;font-size:.68rem;padding:4px 7px}.sr-review-table .si-state{display:block;font-size:.69rem;font-weight:700;margin-bottom:4px;color:#a25a05}.sr-review-table tr[data-verified="true"] .si-state{color:#087857}.sr-summary-row{display:flex;justify-content:space-between;gap:12px;padding:6px 0;font-size:.8rem;color:#475569}.sr-summary-row strong{color:#0f172a}.sr-summary-total{border-top:1px solid #e2e8f0;margin-top:6px;padding-top:11px;font-weight:750}.sr-actionbar{position:sticky;bottom:0;z-index:15;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 -4px 16px #0f172a12;padding:11px 14px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.sr-table-scroll{overflow:auto}.sr-original-link{font-size:.73rem;white-space:nowrap}.sr-stats{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:8px}.sr-stat{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:9px}.sr-stat span{display:block;color:#64748b;font-size:.7rem}.sr-stat strong{font-size:1rem}.sr-source{max-width:540px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}@media(max-width:1100px){.sr-workspace.with-pdf{grid-template-columns:1fr}.sr-pdf{position:static}.sr-pdf iframe{height:55vh}}@media(max-width:720px){.sr-cols{grid-template-columns:1fr}.sr-actionbar{position:static}.smart-review{padding-bottom:20px}}
    .sr-meta-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.sr-meta-card .sr-card-body{padding:11px 13px}.sr-meta-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px 9px}.sr-meta-fields .full{grid-column:1 / -1}.sr-meta-fields label{display:block;text-transform:uppercase;letter-spacing:.025em;font-size:.65rem;font-weight:700;color:#64748b;margin:0 0 3px}.sr-meta-fields input,.sr-meta-fields select{width:100%;min-width:0;height:31px;font-size:.76rem;padding:4px 7px}.sr-meta-fields input[readonly]{background:#f8fafc;color:#475569}.sr-caption{font-size:.7rem;color:#64748b;line-height:1.35}.sr-caption.warn{color:#9a570b}.sr-meta-badge{background:#f0fdfa;border:1px solid #c4ebe4;color:#0f766e;font-size:.65rem;border-radius:999px;padding:3px 7px;white-space:nowrap}.sr-count-alert{padding:9px 12px;border:1px solid #f1d08a;background:#fffbeb;color:#854d0e;border-radius:8px;font-size:.78rem}.sr-pdf iframe{height:72vh}.sr-review-table tr[data-verified="false"] td{background:#fffdf5}@media(max-width:1150px){.sr-meta-grid{grid-template-columns:1fr 1fr}}@media(max-width:720px){.sr-meta-grid{grid-template-columns:1fr}}
    /* Line-quality flags */
    .pu-flag-warn td { background:#FFF9EB; }
    .pu-flag-danger td { background:#FEF3F2; }
    .pu-hint { font-size:.66rem; color:#9AA3AF; margin-top:2px; white-space:nowrap; }
    .pu-hint b { color:#64748B; font-weight:600; }
    tr[data-row] input:focus, tr[data-row] select:focus { box-shadow:0 0 0 2px rgba(15,77,66,.12); }
    .pu-warn-item { display:flex; gap:7px; align-items:flex-start; font-size:.74rem; line-height:1.35; padding:.3rem 0; }
    .pu-warn-item i { margin-top:1px; }
    .pu-warn-item.w-amber { color:#92400E; }
    .pu-warn-item.w-red { color:#B42318; font-weight:600; }
    .warn-panel { border:1px dashed #EDF1F4; border-radius:10px; padding:.5rem .65rem; background:#FCFDFD; max-height:130px; overflow:auto; }
  </style>
</head>
<body data-page="purchase">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-bag-plus-fill me-2 text-success"></i>New Purchase Entry</h1>
            <p class="page-sub">Supplier invoice → GRN · batch &amp; expiry capture · stock posting</p>
          </div>
          <div class="ms-auto d-flex gap-2"><button type="button" class="btn btn-mf" id="smartOpen"><i class="bi bi-file-earmark-arrow-up me-1"></i>Smart PDF Import</button><button type="button" class="btn btn-light-mf" id="sheetOpen"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Excel / CSV Import</button><input type="file" id="sheetFile" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hidden><button type="button" class="btn btn-light-mf" id="sheetTemplate"><i class="bi bi-download me-1"></i>CSV Template</button><a class="btn btn-light-mf" href="reports.php?tab=purchase"><i class="bi bi-file-earmark-ruled me-1"></i>Purchase Invoices</a></div>
        </div>

        <section id="smartImport" hidden>
          <div class="smart-head"><button class="btn btn-light-mf" id="smartBack" type="button"><i class="bi bi-arrow-left me-1"></i>Back to Purchase Entry</button><h1 class="page-title m-0" id="smartModeTitle">New Purchase Invoice (Smart PDF Import)</h1><span class="smart-badge">AI-Powered OCR</span></div>
          <div id="smartStart" class="smart-card"><div class="smart-icon"><i class="bi bi-file-earmark-arrow-up"></i></div><h2 class="h5 fw-bold">Upload Supplier PDF Bill</h2><p class="text-secondary small">Upload a supplier invoice for Google Document AI extraction.<br>Check all extracted values before saving the purchase.</p>
            <div id="smartDrop" class="smart-drop"><button class="btn btn-mf" type="button" id="smartChoose"><i class="bi bi-upload me-1"></i>Upload PDF Bill</button><input type="file" id="smartFile" accept="application/pdf,.pdf" hidden><div class="small fw-semibold mt-3">or drag and drop your PDF file here</div><div class="small text-secondary mt-1">PDF only · Maximum 15 MB · Digital or scanned invoices</div></div>
            <p id="smartStatus" role="status" class="small text-secondary"></p><button type="button" class="btn btn-light-mf btn-sm mb-3" id="smartResume" hidden>Return to previous review</button><div class="smart-steps"><span>1. Upload PDF Bill</span><span>2. AI Extraction</span><span>3. Review &amp; Save to Stock</span></div><p class="small text-secondary mt-3 mb-0">Your PDF is sent to Google Cloud Document AI. No stock is posted automatically.</p>
          </div>
          <div id="smartReview" class="smart-review" hidden>
            <div class="sr-top"><div class="sr-title"><h2>Purchase Invoice Review</h2><p class="sr-source" id="smartSource">Review the imported invoice</p></div><div class="d-flex gap-2 align-items-center flex-wrap"><span class="sr-chip" id="smartReviewCount">Review required</span><button type="button" class="btn btn-light-mf btn-sm" id="smartPdfToggle" hidden><i class="bi bi-file-earmark-pdf me-1"></i>Show original PDF</button></div></div>
            <div class="sr-workspace" id="smartWorkspace"><aside class="sr-pdf" id="smartPdfPane" hidden><div class="sr-pdf-head"><span>Original supplier PDF</span><a id="smartPdfOpen" class="sr-original-link" target="_blank" rel="noopener noreferrer">Open in new tab</a></div><iframe id="smartPdfFrame" title="Original supplier PDF"></iframe></aside>
              <div class="sr-content"><div class="sr-steps"><span class="sr-step">1 · Import invoice</span><span class="sr-step current">2 · Review &amp; verify</span><span class="sr-step">3 · Purchase entry &amp; save</span></div>
                <div class="smart-alert small">Extracted and imported values are suggestions, not verified facts. Check every supplier, medicine, batch, expiry, quantity, price, discount, GST and MRP against the source invoice. No stock has been posted.</div>
                <div id="smartCountAlert" class="sr-count-alert" hidden></div>
                <div class="sr-meta-grid">
                  <section class="sr-card sr-meta-card"><div class="sr-card-head"><h3>Supplier Details</h3><span class="sr-meta-badge">Verify GSTIN</span></div><div class="sr-card-body"><div class="sr-meta-fields">
                    <div class="full"><label for="smartSupplier">Supplier name — select from master</label><select id="smartSupplier" class="form-select"></select></div>
                    <div class="full"><label>GSTIN · supplier master</label><input id="smartSupplierGstin" class="form-control" readonly placeholder="Not available"></div>
                    <div><label>DL no. · supplier master</label><input id="smartSupplierDl" class="form-control" readonly placeholder="Not available"></div><div><label>FL / FSSAI no.</label><input id="smartSupplierFssai" class="form-control" readonly placeholder="Not available"></div>
                    <div><label>Phone · supplier master</label><input id="smartSupplierPhone" class="form-control" readonly placeholder="Not available"></div><div><label>Current balance · ledger</label><input id="smartSupplierBalance" class="form-control" readonly placeholder="Not available"></div>
                    <div class="full sr-caption" id="smartOrigin"></div></div></div></section>
                  <section class="sr-card sr-meta-card"><div class="sr-card-head"><h3>Invoice &amp; Order Details</h3><span class="sr-meta-badge">Review</span></div><div class="sr-card-body"><div class="sr-meta-fields">
                    <div><label for="smartInvoice">Invoice no.</label><input class="form-control" id="smartInvoice"></div><div><label>PO / order no. · extracted</label><input class="form-control" id="smartPo" readonly placeholder="Not detected"></div>
                    <div><label for="smartDate">Invoice date</label><input class="form-control" type="date" id="smartDate"></div><div><label>Due date · extracted</label><input class="form-control" type="date" id="smartDueDate" readonly></div>
                    <div><label>Credit terms · extracted</label><input class="form-control" id="smartTerms" readonly placeholder="Not detected"></div><div><label for="smartExpected">Printed no. of items</label><input class="form-control" id="smartExpected" type="number" min="1" max="500" step="1" placeholder="Enter if shown"></div>
                    <div class="full"><label>Place of supply · extracted</label><input class="form-control" id="smartPlace" readonly placeholder="Not detected"></div><div class="full sr-caption">PO, due date, terms and place of supply are review-only; they are not saved with this purchase.</div>
                  </div></div></section>
                  <section class="sr-card sr-meta-card"><div class="sr-card-head"><h3>Buyer Details</h3><span class="sr-meta-badge">Store profile</span></div><div class="sr-card-body"><div class="sr-meta-fields">
                    <div class="full"><label>Store name</label><input id="smartBuyerName" class="form-control" readonly placeholder="Not available"></div>
                    <div class="full"><label>Buyer GSTIN</label><input id="smartBuyerGstin" class="form-control" readonly placeholder="Not available / unregistered"></div>
                    <div><label>PAN</label><input id="smartBuyerPan" class="form-control" readonly placeholder="Not available"></div><div><label>DL no.</label><input id="smartBuyerDl" class="form-control" readonly placeholder="Not available"></div>
                    <div class="full sr-caption">Buyer details come from Store Settings. Verify the invoice and tax type in Purchase Entry.</div>
                  </div></div></section>
                </div>
                <section class="sr-card"><div class="sr-card-head"><div><h3><i class="bi bi-box-seam me-2 text-success"></i>Line Items Verification</h3><span class="sr-muted">Match and verify each row against the invoice.</span></div><button type="button" class="btn btn-light-mf btn-sm" id="smartAdd"><i class="bi bi-plus-lg me-1"></i>Add line</button></div><div class="sr-table-scroll"><table class="table table-sm align-middle sr-review-table"><thead><tr><th>Review</th><th>Extracted medicine</th><th>Match medicine</th><th>Batch</th><th>Expiry</th><th>Qty</th><th>Free</th><th>Rate</th><th>Disc %</th><th>GST %</th><th>MRP</th><th></th></tr></thead><tbody id="smartLines"></tbody></table></div></section>
                <div class="sr-cols"><section class="sr-card"><div class="sr-card-head"><h3>HSN-wise Tax Summary</h3><span class="sr-muted">Based on selected medicines</span></div><div class="sr-card-body" id="smartHsnSummary"><p class="sr-muted mb-0">Complete the item details to calculate.</p></div></section>
                <section class="sr-card"><div class="sr-card-head"><h3>Totals &amp; Verification</h3><span class="sr-muted">Estimated, not yet posted</span></div><div class="sr-card-body"><div class="sr-stats"><div class="sr-stat"><span>Invoice lines</span><strong id="smartLineCount">0</strong></div><div class="sr-stat"><span>Quantity</span><strong id="smartQtyTotal">—</strong></div></div><div class="sr-summary-row"><span>Subtotal</span><strong id="smartSubtotal">—</strong></div><div class="sr-summary-row"><span>Line discounts</span><strong id="smartDiscount">—</strong></div><div class="sr-summary-row"><span>Taxable amount</span><strong id="smartTaxable">—</strong></div><div class="sr-summary-row"><span>Estimated GST</span><strong id="smartGstTotal">—</strong></div><div class="sr-summary-row sr-summary-total"><span>Estimated total before rounding</span><strong id="smartEstimated">—</strong></div><p class="sr-muted mt-2 mb-0">Check against the original invoice. Tax type, rounding and payment are confirmed in Purchase Entry.</p></div></section></div>
                <details class="sr-card"><summary class="sr-card-head">View extracted text for reference</summary><div class="sr-card-body"><pre id="smartText" class="smart-text mb-0"></pre></div></details>
                <label class="form-check"><input class="form-check-input" type="checkbox" id="smartVerified"><span class="form-check-label small">I checked every line, including quantities, prices and GST, against the source invoice.</span></label>
                <div class="sr-actionbar"><span class="sr-muted" id="smartFooterState">Review all lines before applying.</span><div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-light-mf" id="smartDiscard">Discard review</button><button type="button" class="btn btn-light-mf" id="smartAgain">Upload another PDF</button><button type="button" class="btn btn-light-mf" id="sheetAgain">Upload Excel / CSV</button><button type="button" class="btn btn-mf" id="smartApply">Apply reviewed invoice to purchase</button></div></div>
              </div></div>
          </div>
        </section>
        <div id="purchaseManual"><div class="row g-3">
          <div class="col-xxl-8">
            <!-- Supplier -->
            <div class="card-mf mb-3">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-truck"></i>Supplier &amp; Invoice Details</h2></div>
              <div class="p-3">
                <div class="row g-2">
                  <div class="col-md-4">
                    <label class="form-label">Supplier <span class="req">*</span></label>
                    <div class="d-flex gap-2">
                      <select class="form-select" id="puSupplier"></select>
                      <button class="btn btn-light-mf" type="button" id="puAddSupplier" title="Add new supplier"><i class="bi bi-plus-lg"></i></button>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Supplier Invoice No <span class="req">*</span></label>
                    <input class="form-control" id="puInvNo" placeholder="e.g. ML/2026-27/0462">
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Invoice Date</label>
                    <input type="date" class="form-control" id="puInvDate">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">GSTIN</label>
                    <input class="form-control" id="puGstin" readonly>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Drug License No.</label>
                    <input class="form-control" id="puDl" readonly>
                  </div>
                  <div class="col-12">
                    <label class="form-check" style="font-size:.78rem;color:#4B5563">
                      <input class="form-check-input" type="checkbox" id="puIgst">
                      <span class="form-check-label">Inter-state supply — bill as <strong>IGST</strong> (auto-detected from GSTIN; override here if the invoice says otherwise)</span>
                    </label>
                  </div>
                </div>
              </div>
            </div>

            <!-- Items -->
            <div class="card-mf">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-box-seam"></i>Items / Batches Received</h2>
                <div class="card-tools"><span class="badge badge-soft-secondary">Same med + batch + expiry auto-merge into one batch</span></div>
              </div>
              <div class="table-scroll" style="max-height:none">
                <table class="table table-mf">
                  <thead>
                    <tr>
                      <th style="min-width:210px">Medicine</th><th>Batch No</th><th>Expiry</th>
                      <th class="text-center">Qty</th><th class="text-center">Free</th>
                      <th class="text-end">Purchase Rate</th><th class="text-center">Disc%</th>
                      <th class="text-center">GST%</th><th class="text-end">MRP</th>
                      <th class="text-end">Amount</th><th></th>
                    </tr>
                  </thead>
                  <tbody id="puItemsBody"></tbody>
                </table>
              </div>
              <div class="p-3 border-top d-flex flex-wrap gap-2 align-items-center">
                <input class="form-control" id="puScan" placeholder="Scan barcode…" style="max-width:180px" inputmode="none">
                <input class="form-control" id="puQuick" list="puMedList" placeholder="Type medicine name to add a line…" style="max-width:340px">
                <datalist id="puMedList"></datalist>
                <button class="btn btn-mf-soft" id="puAddQuick"><i class="bi bi-plus-lg me-1"></i>Add Line</button>
                <button class="btn btn-light-mf ms-auto" id="puAddBlank"><i class="bi bi-plus-circle me-1"></i>Add Blank Row</button>
              </div>
              <div class="p-2 border-top text-2" style="font-size:.7rem">
                <i class="bi bi-keyboard me-1"></i>Enter moves: batch → expiry → qty → free → rate → disc → GST → MRP → next medicine. Scan a barcode to bump qty on the open line.
              </div>
            </div>
          </div>

          <!-- Right: totals + payment -->
          <div class="col-xxl-4">
            <div class="card-mf mb-3">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-calculator"></i>Totals</h2></div>
              <div class="p-3" id="puSummary"></div>
              <div class="px-3 pb-3" id="puWarn"></div>
            </div>
            <div class="card-mf">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-credit-card"></i>Payment</h2></div>
              <div class="p-3">
                <div class="row g-2 row-cols-4 mb-3">
                  <div class="col pay-opt"><input type="radio" name="puPay" id="puPayCash" value="Cash"><label for="puPayCash"><i class="bi bi-cash"></i>Cash</label></div>
                  <div class="col pay-opt"><input type="radio" name="puPay" id="puPayBank" value="Bank" checked><label for="puPayBank"><i class="bi bi-bank"></i>Bank</label></div>
                  <div class="col pay-opt"><input type="radio" name="puPay" id="puPayUpi" value="UPI"><label for="puPayUpi"><i class="bi bi-qr-code-scan"></i>UPI</label></div>
                  <div class="col pay-opt"><input type="radio" name="puPay" id="puPayCredit" value="Credit"><label for="puPayCredit"><i class="bi bi-journal-text"></i>Credit</label></div>
                </div>
                <div class="mb-3" id="puPaidWrap">
                  <label class="form-label">Amount Paid Now (₹)</label>
                  <input type="number" class="form-control" id="puPaid" min="0">
                  <div class="form-text">Balance will be posted to supplier dues.</div>
                </div>
                <label class="form-check mb-3" style="font-size:.78rem;color:#4B5563">
                  <input class="form-check-input" type="checkbox" id="puUpdateMaster" checked>
                  <span class="form-check-label">Update medicine master where the MRP on this invoice changed (price changes travel with stock)</span>
                </label>
                <div class="d-grid gap-2">
                  <button class="btn btn-mf" id="puSave"><i class="bi bi-check2-circle me-1"></i>Save Purchase (GRN)</button>
                  <button class="btn btn-light-mf" id="puReset"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset</button>
                </div>
              </div>
            </div>
          </div>
        </div></div>

      </main>
    </div>
  </div>

  <!-- Add Supplier modal -->
  <div class="modal fade" id="addSupplierModal" tabindex="-1" data-bs-focus="false">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Add Supplier</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-2">
            <label class="form-label">Name <span class="req">*</span></label>
            <input class="form-control" id="asName" placeholder="e.g. Milton Life Sciences">
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label">GSTIN</label>
              <input class="form-control" id="asGstin" placeholder="22AAAAA0000A1Z5">
            </div>
            <div class="col-6">
              <label class="form-label">Drug License No.</label>
              <input class="form-control" id="asDl" placeholder="BR-12345">
            </div>
          </div>
          <div class="mb-2 mt-2">
            <label class="form-label">Phone</label>
            <input class="form-control" id="asPhone">
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-mf" id="asSave">Save Supplier</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/vendor/exceljs-4.4.0.min.js"></script>
  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app-v11.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', async () => {
      await MF.boot();
    (function () {
      const MF = window.MF, D = window.MF_DATA;
      const $ = (s) => document.querySelector(s);
      let rows = [], seq = 0;
      const smartCsrf = <?= json_encode($_SESSION['purchase_pdf_csrf'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
      let paidTouched = false;      // once the cashier types paid, render() stops auto-filling it
      let igstTouched = false;      // manual IGST override beats the GSTIN auto-detection
      let shopGstin = null;         // lazy cache from settings

      $('#puSupplier').innerHTML = D.suppliers.map((s) => `<option value="${s.id}">${s.name}</option>`).join('');
      $('#puMedList').innerHTML = D.medicines.map((m) => `<option value="${m.name} — ${m.manufacturer}">`).join('');
      $('#puInvDate').value = MF.today();

      const FIELD_ORDER = ['pu-batch', 'pu-exp', 'pu-qty', 'pu-free', 'pu-rate', 'pu-disc', 'pu-gst', 'pu-mrp'];
      const GST_SLABS = [0, 3, 5, 12, 18, 28];
      const purchaseGst = m => m && m.gst !== null && m.gst !== undefined && m.gst !== '' && Number.isFinite(Number(m.gst)) ? Number(m.gst) : null;

      function monthsToExp(ym) {
        if (!ym || !/^\d{4}-\d{2}$/.test(ym)) return null;
        const [y, m] = ym.split('-').map(Number);
        const now = new Date();
        return (y - now.getFullYear()) * 12 + (m - 1 - now.getMonth());
      }

      async function fetchShopGstin() {
        if (shopGstin !== null) return shopGstin;
        try {
          const res = await MF.Api.get('settings.php');
          const data = (res && res.data) || res || {};
          shopGstin = String(data.store_gstin || '').trim().toUpperCase();
        } catch (e) { shopGstin = ''; }
        return shopGstin;
      }
      const gstState = (g) => (/^[0-9]{2}[A-Z0-9]{13}$/.test(g || '') ? String(g).slice(0, 2) : '');

      async function autoDetectIgst() {
        if (igstTouched) return;
        const s = MF.sup($('#puSupplier').value);
        const shopState = gstState(await fetchShopGstin());
        const supState = s ? gstState(String(s.gstin || '').toUpperCase()) : '';
        $('#puIgst').checked = !!(supState && shopState && supState !== shopState);
        render();
      }

      function fillSupplier() {
        const s = MF.sup($('#puSupplier').value);
        $('#puGstin').value = s ? s.gstin : '';
        $('#puDl').value = s ? s.dlNo : '';
        autoDetectIgst();
      }

      /* Last purchase hint: the most recent batch rate for that medicine.
         Rates drifting from it (and rates over MRP) surface as row flags. */
      function lastHint(medId) {
        const list = (Array.isArray(D.batches) ? D.batches : [])
          .filter((b) => String(b.medId) === String(medId) && Number(b.purchaseRate) > 0)
          .sort((a, b) => String(b.purchaseDate || '').localeCompare(String(a.purchaseDate || '')));
        if (!list.length) return '';
        const b = list[0];
        return `Last: <b>${MF.fmt(Number(b.purchaseRate), 2)}</b>${b.purchaseDate ? ' · ' + MF.fmtDate(b.purchaseDate) : ''}`;
      }

      function addRow(medId, focusToBatch) {
        const m = medId ? MF.med(medId) : null;
        const id = ++seq;
        rows.push({
          id, medId: medId || '', batch: '', expiry: '',
          qty: 1, freeQty: 0,
          rate: m ? Number(m.purchaseRate) || 0 : 0,
          discPct: 0,
          gst: purchaseGst(m),
          mrp: m ? Number(m.mrp) || 0 : 0,
        });
        render();
        if (focusToBatch !== false) {
          const tr = document.querySelector(`tr[data-row="${id}"]`);
          if (tr) (tr.querySelector('.pu-batch') || tr).focus();
        }
      }

      const lineAmount = (r) => r.qty * r.rate * (1 - r.discPct / 100);

      function totals() {
        const igstOn = $('#puIgst').checked;
        const subtotal = rows.reduce((s, r) => s + r.qty * r.rate, 0);
        const discount = rows.reduce((s, r) => s + r.qty * r.rate * (r.discPct / 100), 0);
        const taxable = subtotal - discount;
        const tax = rows.reduce((s, r) => s + lineAmount(r) * r.gst / 100, 0);
        const grand = Math.round(taxable + tax);
        return {
          subtotal, discount, taxable,
          cgst: igstOn ? 0 : tax / 2, sgst: igstOn ? 0 : tax / 2, igst: igstOn ? tax : 0,
          roundOff: grand - (taxable + tax), grand,
        };
      }

      /* Line-quality audit: loss sales, rate drift, and short-dated stock —
         surfaced before the GRN posts, never after. */
      function rowAudit() {
        const errs = [], warns = [];
        rows.forEach((r) => {
          const m = MF.med(r.medId);
          if (!m || !(r.qty > 0)) return;
          if (r.mrp > 0 && r.rate > 0 && r.rate * (1 - r.discPct / 100) > r.mrp) {
            errs.push(`${m.name}: landed cost ${MF.fmt(r.rate * (1 - r.discPct / 100), 2)} crosses the ${MF.fmt(r.mrp, 2)} MRP — every sale from this batch loses money.`);
          }
          const pr = Number(m.purchaseRate) || 0;
          if (pr > 0 && r.rate > 0 && Math.abs(r.rate - pr) / pr > 0.15) {
            const dir = r.rate > pr ? 'up' : 'down';
            warns.push(`${m.name}: rate ${MF.fmt(r.rate, 2)} is ${dir} ${(Math.abs(r.rate - pr) / pr * 100).toFixed(0)}% vs the master purchase rate ${MF.fmt(pr, 2)} — confirm it's not a typo.`);
          }
          const mo = monthsToExp(r.expiry);
          if (mo !== null && mo < 3) {
            warns.push(`${m.name}: batch expires ${r.expiry} — under 90 days; reorder depth and committed sales should cover it.`);
          }
        });
        return { errs, warns };
      }
      function rowFlags(r) {
        const m = MF.med(r.medId);
        if (!m) return '';
        if (r.mrp > 0 && r.rate > 0 && r.rate * (1 - r.discPct / 100) > r.mrp) return 'pu-flag-danger';
        const pr = Number(m.purchaseRate) || 0;
        if (drift(r, pr) || (monthsToExp(r.expiry) !== null && monthsToExp(r.expiry) < 3)) return 'pu-flag-warn';
        return '';
      }
      const drift = (r, pr) => pr > 0 && r.rate > 0 && Math.abs(r.rate - pr) / pr > 0.15;

      function gstSelect(r) {
        return `<select class="form-select form-select-sm pu-gst" style="width:74px;display:inline-block">
          <option value="" ${r.gst === null ? 'selected' : ''}>Select GST</option>${GST_SLABS.map((g) => `<option value="${g}" ${r.gst !== null && Number(r.gst) === g ? 'selected' : ''}>${g}%</option>`).join('')}
        </select>`;
      }

      function render() {
        $('#puItemsBody').innerHTML = rows.length ? rows.map((r) => `
          <tr data-row="${r.id}" class="${rowFlags(r)}">
            <td>
              <select class="form-select form-select-sm pu-med">
                <option value="">— Select medicine —</option>
                ${D.medicines.map((m) => `<option value="${m.id}" ${Number(r.medId) === Number(m.id) ? 'selected' : ''}>${MF.esc(m.name)}</option>`).join('')}
              </select>
              ${r.medId && lastHint(r.medId) ? `<div class="pu-hint"><i class="bi bi-clock-history me-1"></i>${lastHint(r.medId)}</div>` : ''}
            </td>
            <td><input class="form-control form-control-sm pu-batch num" style="width:96px" placeholder="BATCH" value="${MF.esc(r.batch)}"></td>
            <td><input type="month" class="form-control form-control-sm pu-exp" value="${r.expiry}"></td>
            <td class="text-center"><input type="number" class="form-control form-control-sm text-center pu-qty" style="width:64px;display:inline-block" value="${r.qty}" min="1"></td>
            <td class="text-center"><input type="number" class="form-control form-control-sm text-center pu-free" style="width:56px;display:inline-block" value="${r.freeQty}" min="0"></td>
            <td class="text-end"><input type="number" step="0.01" class="form-control form-control-sm text-end pu-rate" style="width:88px;display:inline-block" value="${r.rate}"></td>
            <td class="text-center"><input type="number" class="form-control form-control-sm text-center pu-disc" style="width:60px;display:inline-block" value="${r.discPct}" min="0" max="100"></td>
            <td class="text-center">${gstSelect(r)}</td>
            <td class="text-end"><input type="number" step="0.01" class="form-control form-control-sm text-end pu-mrp" style="width:78px;display:inline-block" value="${r.mrp}" min="0"></td>
            <td class="text-end num fw-semibold">${MF.fmt(lineAmount(r), 2)}</td>
            <td><button class="btn btn-icon btn-light-mf text-danger pu-del"><i class="bi bi-trash3"></i></button></td>
          </tr>`).join('')
          : `<tr><td colspan="11"><div class="empty-state py-4"><i class="bi bi-box-seam"></i>Scan a barcode or add medicines received in this supplier invoice.</div></td></tr>`;

        $('#puItemsBody').querySelectorAll('tr[data-row]').forEach((tr) => {
          const r = rows.find((x) => x.id === +tr.dataset.row);
          tr.querySelector('.pu-med').addEventListener('change', (e) => {
            r.medId = e.target.value;
            const m = MF.med(r.medId);
            if (m) { r.rate = Number(m.purchaseRate) || 0; r.gst = purchaseGst(m); r.mrp = Number(m.mrp) || 0; }
            render();
          });
          tr.querySelector('.pu-batch').addEventListener('change', (e) => r.batch = e.target.value.toUpperCase());
          tr.querySelector('.pu-exp').addEventListener('change', (e) => { r.expiry = e.target.value; render(); });
          tr.querySelector('.pu-qty').addEventListener('change', (e) => { r.qty = Math.max(1, parseInt(e.target.value) || 1); render(); });
          tr.querySelector('.pu-free').addEventListener('change', (e) => { r.freeQty = Math.max(0, parseInt(e.target.value) || 0); render(); });
          tr.querySelector('.pu-rate').addEventListener('change', (e) => { r.rate = Math.max(0, parseFloat(e.target.value) || 0); render(); });
          tr.querySelector('.pu-disc').addEventListener('change', (e) => { r.discPct = Math.min(100, Math.max(0, parseFloat(e.target.value) || 0)); render(); });
          tr.querySelector('.pu-gst').addEventListener('change', (e) => { r.gst = e.target.value === '' ? null : Number(e.target.value); render(); });
          tr.querySelector('.pu-mrp').addEventListener('change', (e) => { r.mrp = Math.max(0, parseFloat(e.target.value) || 0); render(); });
          tr.querySelector('.pu-del').addEventListener('click', () => { rows = rows.filter((x) => x.id !== r.id); render(); });
        });

        const t = totals();
        $('#puSummary').innerHTML = `
          <div class="sum-row"><span class="text-2">Subtotal</span><span class="num">${MF.fmt(t.subtotal, 2)}</span></div>
          <div class="sum-row"><span class="text-2">Discount</span><span class="num text-danger">− ${MF.fmt(t.discount, 2)}</span></div>
          <div class="sum-row"><span class="text-2">Taxable Amount</span><span class="num fw-semibold">${MF.fmt(t.taxable, 2)}</span></div>
          ${t.igst > 0
            ? `<div class="sum-row"><span class="text-2">IGST <span class="badge badge-soft-secondary ms-1" style="font-size:.6rem">inter-state</span></span><span class="num">${MF.fmt(t.igst, 2)}</span></div>`
            : `<div class="sum-row"><span class="text-2">CGST</span><span class="num">${MF.fmt(t.cgst, 2)}</span></div>
               <div class="sum-row"><span class="text-2">SGST</span><span class="num">${MF.fmt(t.sgst, 2)}</span></div>`}
          <div class="sum-row"><span class="text-2">Round Off</span><span class="num">${t.roundOff >= 0 ? '+' : '−'} ${MF.fmt(Math.abs(t.roundOff), 2)}</span></div>
          <div class="sum-row total"><span>Grand Total</span><span class="num text-primary">${MF.fmt(t.grand)}</span></div>`;

        const { errs, warns } = rowAudit();
        $('#puWarn').innerHTML = (errs.length || warns.length)
          ? `<div class="warn-panel mb-1">
              ${errs.map((e) => `<div class="pu-warn-item w-red"><i class="bi bi-x-octagon"></i><span>${MF.esc(e)}</span></div>`).join('')}
              ${warns.map((w) => `<div class="pu-warn-item w-amber"><i class="bi bi-exclamation-triangle"></i><span>${MF.esc(w)}</span></div>`).join('')}
            </div>` : '';

        // Don't overwrite the paid box while the cashier is typing into it.
        const paid = $('#puPaid');
        if (!paidTouched && paid.value === '' && !paid.disabled) paid.value = t.grand;
      }

      /* Enter walks the line left-to-right, then drops back to the medicine box. */
      $('#puItemsBody').addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        const cls = FIELD_ORDER.find((c) => e.target.classList.contains(c));
        if (!cls) return;
        e.preventDefault();
        const next = FIELD_ORDER[FIELD_ORDER.indexOf(cls) + 1];
        if (next) e.target.closest('tr').querySelector('.' + next)?.focus();
        else { $('#puQuick').focus(); }
      });

      document.addEventListener('change', (e) => {
        if (e.target.name === 'puPay') {
          const credit = e.target.value === 'Credit';
          $('#puPaidWrap').style.opacity = credit ? 0.4 : 1;
          $('#puPaid').disabled = credit;
          paidTouched = false;
          $('#puPaid').value = credit ? 0 : totals().grand;
        }
      });
      $('#puIgst').addEventListener('change', () => { igstTouched = true; render(); });
      $('#puPaid').addEventListener('input', () => { paidTouched = true; });

      $('#puAddBlank').addEventListener('click', () => addRow(null));
      $('#puAddQuick').addEventListener('click', () => {
        const q = $('#puQuick').value.toLowerCase();
        const m = D.medicines.find((x) => (x.name + ' — ' + x.manufacturer).toLowerCase() === q) ||
                  D.medicines.find((x) => x.name.toLowerCase().includes(q));
        if (!m) { MF.toast('Medicine not found. Add it in Medicine Master first.', 'warn', 'Not found'); return; }
        addRow(m.id); $('#puQuick').value = '';
      });
      $('#puQuick').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); $('#puAddQuick').click(); } });

      /* Barcode capture — increment qty on a still-open line, or add a fresh row. */
      $('#puScan').addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = $('#puScan').value.trim();
        if (!q) return;
        const m = D.medicines.find((x) => String(x.barcode || '') === q);
        $('#puScan').value = '';
        if (!m) { MF.toast('Barcode ' + q + ' is not in the medicine master.', 'warn', 'Scan'); return; }
        const open = rows.filter((r) => Number(r.medId) === Number(m.id) && !r.batch);
        if (open.length) { open[open.length - 1].qty += 1; render(); }
        else addRow(m.id);
      });

      $('#puSupplier').addEventListener('change', fillSupplier);

      $('#puAddSupplier').addEventListener('click', () => {
        ['asName', 'asGstin', 'asDl', 'asPhone'].forEach((id) => $('#' + id).value = '');
        new bootstrap.Modal('#addSupplierModal').show();
      });
      $('#asSave').addEventListener('click', async () => {
        const name = $('#asName').value.trim();
        if (!name) { MF.toast('Supplier name is required.', 'warn'); return; }
        try {
          const res = await MF.Api.post('suppliers.php', {
            name, gstin: $('#asGstin').value.trim(), dlNo: $('#asDl').value.trim(), phone: $('#asPhone').value.trim(),
          });
          await MF.rehydrate();
          $('#puSupplier').innerHTML = D.suppliers.map((s) => `<option value="${s.id}">${MF.esc(s.name)}</option>`).join('');
          $('#puSupplier').value = res.id;
          fillSupplier();
          bootstrap.Modal.getInstance(document.getElementById('addSupplierModal')).hide();
          MF.toast('Supplier added.', 'success');
        } catch (err) {
          MF.toast(err.message || 'Could not add supplier.', 'danger');
        }
      });

      $('#puReset').addEventListener('click', async () => {
        if (!rows.length) return;
        const ok = await MF.confirm({ title: 'Reset purchase entry?', message: 'All lines will be removed.', confirmText: 'Reset', tone: 'danger' });
        if (ok) { rows = []; $('#puInvNo').value = ''; paidTouched = false; render(); }
      });

      /* Clean paper GRN for the records file / supplier handover. */
      function printGrn(meta, valid, t, res) {
        const store = (D.store && D.store.name) ? D.store.name : 'MediFlow ERP';
        const rowsHtml = valid.map((r) => {
          const m = MF.med(r.medId) || {};
          return `<tr><td>${MF.esc(m.name || '')}</td><td>${MF.esc(r.batch || 'AUTO')}</td><td>${MF.esc(r.expiry || '—')}</td>
            <td style="text-align:right">${r.qty}${r.freeQty ? ' +' + r.freeQty + ' free' : ''}</td>
            <td style="text-align:right">${MF.fmt(r.rate, 2)}</td><td style="text-align:right">${r.discPct}%</td>
            <td style="text-align:center">${r.gst}%</td><td style="text-align:right">${MF.fmt(r.mrp, 2)}</td>
            <td style="text-align:right;font-weight:600">${MF.fmt(lineAmount(r), 2)}</td></tr>`;
        }).join('');
        MF.printHtml(`
          <div style="font-family:Inter,Arial,sans-serif;font-size:12.5px;color:#1f2937">
            <div style="text-align:center;margin-bottom:8px">
              <div style="font-size:16px;font-weight:800">${MF.esc(store)}</div>
              <div style="font-size:11px;letter-spacing:.14em;color:#6B7280;text-transform:uppercase">Goods Receipt Note · GRN #${res.id}</div>
            </div>
            <table style="width:100%;border-collapse:collapse;margin-bottom:8px;font-size:11.5px"><tr>
              <td>Supplier: <b>${MF.esc(meta.supplier)}</b></td><td style="text-align:right">Invoice: <b>${MF.esc(meta.invoiceNo)}</b></td>
              <td style="text-align:right">Date: ${MF.esc(meta.date)}</td></tr></table>
            <table style="width:100%;border-collapse:collapse;font-size:11px">
              <thead><tr style="border-bottom:1.5px solid #111827">
                <th style="text-align:left;padding:4px 2px">Medicine</th><th style="text-align:left">Batch</th><th>Expiry</th>
                <th style="text-align:right">Qty</th><th style="text-align:right">Rate</th><th style="text-align:right">Disc</th>
                <th>GST</th><th style="text-align:right">MRP</th><th style="text-align:right">Amount</th></tr></thead>
              <tbody>${rowsHtml}</tbody>
            </table>
            <div style="margin-left:auto;margin-top:10px;max-width:240px;font-size:11.5px">
              <div style="display:flex;justify-content:space-between"><span>Subtotal</span><span>${MF.fmt(t.subtotal, 2)}</span></div>
              <div style="display:flex;justify-content:space-between"><span>Discount</span><span>− ${MF.fmt(t.discount, 2)}</span></div>
              ${t.igst > 0
                ? `<div style="display:flex;justify-content:space-between"><span>IGST</span><span>${MF.fmt(t.igst, 2)}</span></div>`
                : `<div style="display:flex;justify-content:space-between"><span>CGST</span><span>${MF.fmt(t.cgst, 2)}</span></div>
                   <div style="display:flex;justify-content:space-between"><span>SGST</span><span>${MF.fmt(t.sgst, 2)}</span></div>`}
              <div style="display:flex;justify-content:space-between"><span>Round off</span><span>${MF.fmt(t.roundOff, 2)}</span></div>
              <div style="display:flex;justify-content:space-between;font-weight:800;border-top:1.5px solid #111827;margin-top:4px;padding-top:4px"><span>GRAND TOTAL</span><span>${MF.fmt(t.grand)}</span></div>
              <div style="display:flex;justify-content:space-between"><span>Paid (${MF.esc(meta.payMode)})</span><span>${MF.fmt(meta.paid, 2)}</span></div>
              ${res.balanceDue > 0 ? `<div style="display:flex;justify-content:space-between;color:#B42318;font-weight:700"><span>Balance to supplier</span><span>${MF.fmt(res.balanceDue, 2)}</span></div>` : ''}
            </div>
            <div style="display:flex;justify-content:space-between;margin-top:34px;font-size:11px;color:#6B7280">
              <span>${valid.length} batch line(s) posted to stock${meta.masterUpdated}</span><span>Checked &amp; received by: ______________</span>
            </div>
          </div>`);
      }

      $('#puSave').addEventListener('click', async () => {
        const valid = rows.filter((r) => r.medId && r.qty > 0);
        if (valid.some(r => r.gst === null || !Number.isFinite(r.gst))) { MF.toast('Select the GST rate from the supplier invoice for every line.', 'warn', 'GST'); return; }
        if (!$('#puSupplier').value) { MF.toast('Select a supplier.', 'warn'); return; }
        if (!$('#puInvNo').value.trim()) { MF.toast('Supplier invoice number is required.', 'warn', 'Validation'); return; }
        if (!valid.length) { MF.toast('Add at least one item line.', 'warn', 'Empty GRN'); return; }

        const { errs, warns } = rowAudit();
        const t = totals();
        const s = MF.sup($('#puSupplier').value);
        const flagsNote = errs.length
          ? `\n⚠ ${errs.length} LOSS line(s) — landed cost crosses MRP: ${errs.slice(0, 3).join(' ')}${errs.length > 3 ? ' +' + (errs.length - 3) + ' more' : ''}`
          : (warns.length ? `\n${warns.length} check(s): ${warns.slice(0, 2).join(' ')}${warns.length > 2 ? ' +' + (warns.length - 2) + ' more' : ''}` : '');
        const ok = await MF.confirm({
          title: `Post purchase of ${MF.fmt(t.grand)}?`,
          message: `${s.name} · Invoice ${$('#puInvNo').value} · ${valid.length} batch(es) will be added to stock${t.igst > 0 ? ' · billed as IGST' : ''}.${flagsNote}`,
          confirmText: errs.length ? 'Post anyway' : 'Post GRN',
          tone: errs.length ? 'danger' : 'success',
        });
        if (!ok) return;

        const payMode = document.querySelector('input[name="puPay"]:checked').value;
        const paid = parseFloat($('#puPaid').value) || 0;

        $('#puSave').disabled = true;
        try {
          const meta = {
            supplier: s.name,
            invoiceNo: $('#puInvNo').value.trim(),
            date: $('#puInvDate').value || MF.today(),
            payMode, paid,
            masterUpdated: $('#puUpdateMaster').checked ? ' · master MRP synced' : '',
          };
          const res = await MF.Api.post('purchases.php', {
            supplierId: s.id,
            invoiceNo: meta.invoiceNo,
            invoiceDate: meta.date,
            paymentMode: payMode,
            amountPaid: paid,
            taxType: $('#puIgst').checked ? 'IGST' : 'CGST',
            updateMaster: $('#puUpdateMaster').checked,
            items: valid.map((r) => ({
              medId: r.medId, batch: r.batch, expiry: r.expiry,
              qty: r.qty, freeQty: r.freeQty, rate: r.rate, discPct: r.discPct, gst: r.gst, mrp: r.mrp,
            })),
          });
          MF.toast(`Purchase #${res.id} posted · stock updated for ${res.batches} batch(es)`, 'success', 'Purchase saved');
          if (res.balanceDue > 0) MF.toast(`${MF.fmt(res.balanceDue)} added to ${s.name}'s payable dues`, 'info', 'Credit purchase');
          printGrn(meta, valid, t, res);
          rows = []; $('#puInvNo').value = ''; $('#puPaid').value = '';
          paidTouched = false;
          await MF.rehydrate();
          render();
        } catch (err) {
          MF.toast(err.message || 'Could not save the purchase.', 'danger', 'Save failed');
        } finally {
          $('#puSave').disabled = false;
        }
      });

      // Smart PDF: cloud extraction is advisory; only the user can map and apply rows.
      const smartEl = id => document.getElementById(id);
      let smartBusy=false, smartPdfUrl='';
      function smartShow(on) { smartEl('smartImport').hidden=!on; smartEl('purchaseManual').hidden=on; document.querySelector('.page-head').hidden=on; }
      smartEl('smartOpen').addEventListener('click',()=>{smartEl('smartModeTitle').textContent='New Purchase Invoice (Smart PDF Import)';smartShow(true);});
      smartEl('smartBack').addEventListener('click',()=>smartShow(false));
      smartEl('smartChoose').addEventListener('click',()=>smartEl('smartFile').click());
      const escAttr=s=>MF.esc(String(s ?? ''));
      function smartClearPdf() {
        smartEl('smartPdfFrame').removeAttribute('src'); smartEl('smartPdfOpen').removeAttribute('href');
        if(smartPdfUrl)URL.revokeObjectURL(smartPdfUrl); smartPdfUrl='';smartEl('smartPdfPane').hidden=true;smartEl('smartPdfToggle').hidden=true;smartEl('smartWorkspace').classList.remove('with-pdf');smartEl('smartPdfToggle').textContent='Show original PDF';
      }
      function smartSetPdf(file) { smartClearPdf();smartPdfUrl=URL.createObjectURL(file);smartEl('smartPdfFrame').src=smartPdfUrl;smartEl('smartPdfOpen').href=smartPdfUrl;smartEl('smartPdfToggle').hidden=false;smartEl('smartPdfPane').hidden=false;smartEl('smartWorkspace').classList.add('with-pdf');smartEl('smartPdfToggle').textContent='Hide original PDF'; }
      smartEl('smartPdfToggle').addEventListener('click',()=>{if(!smartPdfUrl)return;const show=smartEl('smartPdfPane').hidden;smartEl('smartPdfPane').hidden=!show;smartEl('smartWorkspace').classList.toggle('with-pdf',show);smartEl('smartPdfToggle').textContent=show?'Hide original PDF':'Show original PDF';});
      smartEl('smartDiscard').addEventListener('click',async()=>{const ok=await MF.confirm({title:'Discard this review?',message:'The imported invoice review will be removed. The purchase entry is unchanged.',confirmText:'Discard',tone:'warning'});if(!ok)return;smartClearPdf();smartEl('smartLines').innerHTML='';smartEl('smartVerified').checked=false;smartEl('smartReview').hidden=true;smartEl('smartStart').hidden=false;smartEl('smartResume').hidden=true;smartEl('smartModeTitle').textContent='New Purchase Invoice (Smart PDF Import)';smartUpdateReview();});
      function smartFillDetails(header={},sourceText='') {
        const store=D.store||{}, supplier=MF.sup(smartEl('smartSupplier').value);
        const assign=(id,value)=>{smartEl(id).value=value==null?'':String(value);};
        assign('smartSupplierGstin',supplier && supplier.gstin);assign('smartSupplierDl',supplier && supplier.dlNo);assign('smartSupplierPhone',supplier && supplier.phone);assign('smartSupplierFssai',supplier && (supplier.fssai||supplier.flNo));
        assign('smartSupplierBalance',supplier && supplier.due != null && Number.isFinite(Number(supplier.due)) ? MF.fmt(Number(supplier.due),2) : '');
        assign('smartBuyerName',store.name);assign('smartBuyerGstin',store.gstin);assign('smartBuyerPan',store.pan);assign('smartBuyerDl',[store.dl20b,store.dl21b].filter(Boolean).join(' / '));
        assign('smartPo',header.purchase_order || header.purchase_order_number || header.po_number || '');assign('smartDueDate',smartDateValue(header.due_date||''));assign('smartTerms',header.payment_terms||'');assign('smartPlace',header.place_of_supply||'');
        const counts=[...String(sourceText||'').matchAll(/(?:no\.?\s*of\s*items|number\s+of\s+items)\s*[:.\-]*\s*(\d{1,3})\b/gi)].map(x=>Number(x[1])).filter(x=>x>=1 && x<=500);
        smartEl('smartExpected').value=counts.length===1?String(counts[0]):'';
      }
      smartEl('smartSupplier').addEventListener('change',()=>{
        const supplier=MF.sup(smartEl('smartSupplier').value),set=(id,v)=>{smartEl(id).value=v==null?'':String(v);};
        set('smartSupplierGstin',supplier && supplier.gstin);set('smartSupplierDl',supplier && supplier.dlNo);set('smartSupplierPhone',supplier && supplier.phone);set('smartSupplierFssai',supplier && (supplier.fssai||supplier.flNo));set('smartSupplierBalance',supplier && supplier.due!=null && Number.isFinite(Number(supplier.due)) ? MF.fmt(Number(supplier.due),2) : '');
      });
      function smartRowValues(tr) {
        const val=k=>tr.querySelector('.si-'+k).value.trim();
        return {med:val('med'),batch:val('batch'),expiry:val('exp'),qty:val('qty'),free:val('free'),rate:val('rate'),disc:val('disc'),gst:val('gst'),mrp:val('mrp')};
      }
      function smartRowValid(v) {
        return !!(v.med && MF.med(v.med) && v.batch && /^\d{4}-(0[1-9]|1[0-2])$/.test(v.expiry) && /^\d+$/.test(v.qty) && +v.qty>=1 && +v.qty<=100000 && /^\d+$/.test(v.free) && +v.free<=100000 && v.rate!=='' && Number.isFinite(+v.rate) && +v.rate>=0 && v.disc!=='' && Number.isFinite(+v.disc) && +v.disc>=0 && +v.disc<=100 && v.gst!=='' && GST_SLABS.includes(+v.gst) && v.mrp!=='' && Number.isFinite(+v.mrp) && +v.mrp>=0);
      }
      function smartUpdateReview() {
        const lines=[...smartEl('smartLines').querySelectorAll('tr')];let verified=0,qty=0,subtotal=0,discount=0,gst=0,complete=lines.length>0;const groups=new Map();
        for(const tr of lines) {const checked=tr.dataset.verified==='true';if(checked)verified++;tr.querySelector('.si-state').textContent=checked?'Verified':'Needs review';tr.querySelector('.si-verify').textContent=checked?'Undo':'Mark verified';
          const get=k=>tr.querySelector('.si-'+k).value.trim();const q=get('qty'),r=get('rate'),d=get('disc'),g=get('gst'),med=MF.med(get('med'));
          if(!smartRowValid(smartRowValues(tr))) {complete=false;continue;}
          const gross=(+q)*(+r), off=gross*(+d)/100, base=gross-off, tax=base*(+g)/100;qty+=+q;subtotal+=gross;discount+=off;gst+=tax;
          const hsn=String(med.hsn||'').trim() || 'HSN not set',key=hsn+'|'+g,group=groups.get(key)||{hsn,rate:g,base:0,tax:0};group.base+=base;group.tax+=tax;groups.set(key,group);
        }
        const expected=smartEl('smartExpected').value.trim(), mismatch=expected!=='' && (!/^\d+$/.test(expected) || Number(expected)!==lines.length);
        const alert=smartEl('smartCountAlert');alert.hidden=!mismatch;if(mismatch)alert.textContent='Printed item count is '+expected+' but '+lines.length+' lines are in this review. Add or correct missing lines before applying.';
        smartEl('smartReviewCount').textContent=verified+' / '+lines.length+' rows verified';smartEl('smartFooterState').textContent=verified+' of '+lines.length+' rows verified · source data must be checked';smartEl('smartLineCount').textContent=String(lines.length);
        for(const id of ['smartQtyTotal','smartSubtotal','smartDiscount','smartTaxable','smartGstTotal','smartEstimated'])smartEl(id).textContent='—';
        if(!complete){smartEl('smartHsnSummary').innerHTML='<p class="sr-muted mb-0">Complete medicine, quantity, rate, discount and GST on every line to calculate totals.</p>';return;}
        smartEl('smartQtyTotal').textContent=String(qty);smartEl('smartSubtotal').textContent=MF.fmt(subtotal,2);smartEl('smartDiscount').textContent=MF.fmt(discount,2);smartEl('smartTaxable').textContent=MF.fmt(subtotal-discount,2);smartEl('smartGstTotal').textContent=MF.fmt(gst,2);smartEl('smartEstimated').textContent=MF.fmt(subtotal-discount+gst,2);
        smartEl('smartHsnSummary').innerHTML='<div class="sr-summary-row"><span>HSN · GST</span><span>Taxable · GST</span></div>'+[...groups.values()].map(x=>`<div class="sr-summary-row"><span>${MF.esc(x.hsn)} · ${MF.esc(x.rate)}%</span><strong>${MF.fmt(x.base,2)} · ${MF.fmt(x.tax,2)}</strong></div>`).join('');
      }
      function smartEntities(entities) {
        const header={},items=[];
        for(const e of (Array.isArray(entities)?entities:[])) {
          const type=String(e.type||'').toLowerCase(); const value=String(e.mentionText||'').trim();
          if(type==='line_item') {
            const obj={description:'',quantity:'',unit_price:'',batch:'',expiry:'',gst:'',mrp:'',free:''};
            for(const p of (Array.isArray(e.properties)?e.properties:[])) {
              let key=String(p.type||'').split('/').pop().toLowerCase();
              key=({batch_number:'batch',batch_no:'batch',expiry_date:'expiry',expiration_date:'expiry',gst_rate:'gst',tax_rate:'gst',maximum_retail_price:'mrp',free_quantity:'free'})[key]||key;
              if(Object.hasOwn(obj,key) && !obj[key]) obj[key]=String(p.mentionText||'').trim();
            }
            if(!obj.description) obj.description=value;
            items.push(obj);
          } else if(!header[type] && value) { const norm=e.normalizedValue || {}; header[type]=(['invoice_date','due_date'].includes(type) && /^\d{4}-\d{2}-\d{2}$/.test(String(norm.text||''))) ? norm.text : value; }
        }
        return {header,items};
      }
      function smartNumber(v) {const t=String(v||'').trim().replace(/,/g,'');return /^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(t)?t:'';}
      function smartDateValue(s) {const v=String(s||'').trim(); return /^\d{4}-\d{2}-\d{2}$/.test(v)?v:'';}
      const smartNormalize = value => String(value||'').toLowerCase().replace(/[^a-z0-9]/g,'');
      function smartUniqueId(list, name) {
        const normalizeExact=v=>String(v||'').trim().toLowerCase().replace(/\s+/g,' ');
        const key=normalizeExact(name); if(!key) return '';
        const found=list.filter(x=>normalizeExact(x.name)===key);
        return found.length===1 ? String(found[0].id) : '';
      }
      // This narrow parser only recognizes a numbered HSN/batch table when its header and
      // medicine anchors are unambiguous. All inferred values remain user-review suggestions.
      function smartTextSuggestions(text, items) {
        const output=items.map(()=>null), content=String(text||'');
        if (!/medicine\s+name/i.test(content) || !/batch\s*\/\s*exp/i.test(content) || !/mrp/i.test(content) || !/rate/i.test(content) || !/gst/i.test(content)) return output;
        const lines=content.split(/\r?\n/).map(x=>x.trim()), anchors=[];
        for(let i=0;i+2<lines.length;i++) {
          if(!/^\d{1,3}$/.test(lines[i]) || !/\d{8}/.test(lines[i+2]) || !/[a-z]/i.test(lines[i+1])) continue;
          const key=smartNormalize(lines[i+1]); if(key.length<4) continue;
          const matches=items.map((x,j)=>({j,key:smartNormalize(x.description)})).filter(x=>x.key && x.key.startsWith(key));
          if(matches.length===1) anchors.push({at:i,index:matches[0].j,name:lines[i+1]});
        }
        for(let a=0;a<anchors.length;a++) {
          const x=anchors[a]; if(anchors.filter(z=>z.index===x.index).length!==1) continue;
          let end=a+1<anchors.length?anchors[a+1].at:lines.length;
          const stop=lines.findIndex((line,i)=>i>x.at && i<end && /^(amount in words|bank details|taxable amount|terms and conditions|terms & conditions)/i.test(line)); if(stop>=0)end=stop;
          const part=lines.slice(x.at+3,end);
          const exp=part.map(l=>/\bexp(?:iry)?\s*[:.]?\s*(0[1-9]|1[0-2])[-/](20\d{2})\b/i.exec(l)).filter(Boolean);
          const batches=part.map((line,i)=>({line,i})).filter(z=>/^[A-Z0-9-]{4,30}$/.test(z.line) && /[A-Z]/.test(z.line) && /[0-9]/.test(z.line) && !/^(?:HSN|EXP)/.test(z.line));
          if(batches.length!==1)continue;
          const suggestion={description:x.name,batch:batches[0].line,expiry:exp.length===1 ? `${exp[0][2]}-${exp[0][1]}` : '',notes:[]};
          const tail=part.slice(batches[0].i+1).filter(l=>!/^exp(?:iry)?\s*[:.]/i.test(l) && !/\b(?:tablet|capsule|strip|pack|syrup|bottle)\b/i.test(l)).join(' ');
          const taxes=[...tail.matchAll(/(?:^|\s)(\d{1,2}(?:\.\d{1,2})?)\s*%/g)];
          if(taxes.length===1) {
            suggestion.gst=taxes[0][1];
            const before=tail.slice(0,taxes[0].index).trim();
            const tokens=before.split(/\s+/).filter(Boolean);
            const money=/^\d+(?:,\d{3})*\.\d{2}$/;
            if(tokens.length>=3 && money.test(tokens[tokens.length-2]) && money.test(tokens[tokens.length-1])) {
              suggestion.mrp=tokens[tokens.length-2].replace(/,/g,''); suggestion.unit_price=tokens[tokens.length-1].replace(/,/g,'');
              const qty=tokens.slice(0,-2);
              if(qty.length===1 && /^\d+$/.test(qty[0]) && Number(qty[0])>0) suggestion.quantity=qty[0];
              else suggestion.notes.push('Quantity is ambiguous in extracted text; enter it from the invoice.');
            }
          }
          output[x.index]=suggestion;
        }
        return output;
      }
      function smartMergeSuggestions(items, suggestions) {
        return items.map((item,i)=>{
          const out={...item,notes:[]}, found=suggestions[i]; if(!found)return out;
          out.description=found.description;
          for(const key of ['batch','expiry','gst','mrp','quantity','unit_price']) {
            const next=String(found[key]??'').trim(), old=String(item[key]??'').trim();
            if(!next) { if(key==='quantity' && found.notes.length) out.quantity=''; continue; }
            const comparable=v => ['quantity','unit_price','gst','mrp'].includes(key) ? smartNumber(v.replace(/%$/,'')) : v.toLowerCase();
            if(old && comparable(old)!=='' && comparable(next)!=='' && (['quantity','unit_price','gst','mrp'].includes(key) ? Number(comparable(old))!==Number(comparable(next)) : comparable(old)!==comparable(next))) {
              out[key]=''; out.notes.push(`Conflicting ${key.replace('_',' ')}: AI ${old}; text ${next}. Enter the invoice value.`);
            } else if(!old) out[key]=next;
          }
          out.notes.push(...found.notes); return out;
        });
      }
      // Only use an OCR table when it exposes the required labelled columns.
      // A cell is merely a suggestion, and the source PDF remains authoritative.
      function smartTableItems(tables) {
        if(!Array.isArray(tables))return [];
        const result=[];
        const norm=s=>String(s||'').toLowerCase().replace(/[^a-z0-9]/g,'');
        const val=(row,index)=>index<0?'':String(row[index]??'').trim();
        for(const table of tables){
          if(!table || !Array.isArray(table.headers)||!Array.isArray(table.rows))continue;
          for(const head of table.headers){
            if(!Array.isArray(head))continue;const labels=head.map(norm);
            const find=(...names)=>labels.findIndex(x=>names.includes(x));
            const h={name:find('product','productname','medicine','medicinename','description','itemdescription'),batch:find('batch','batchno','batchnumber'),gst:find('gst','gstpercent','gstrate'),qty:find('qty','quantity'),expiry:find('exp','expiry','expirydate'),mrp:find('mrp'),rate:find('rate','purchaserate','unitprice'),disc:find('disc','discount','discpercent','discountpercent'),secondary:find('sdis','sdisc','schemediscount'),free:find('free','freeqty','freequantity')};
            if([h.name,h.batch,h.gst,h.qty,h.expiry,h.mrp,h.rate].some(i=>i<0))continue;
            for(const row of table.rows){if(!Array.isArray(row)||!row.some(x=>String(x||'').trim()))continue;
              const description=val(row,h.name); if(norm(description)===labels[h.name])continue;
              if(/^actual\s*rate/i.test(description))continue;
              const notes=['Detected from labelled OCR columns; verify every value against the PDF.'];
              const item={description, batch:val(row,h.batch), quantity:'',free:'',expiry:'',mrp:'',unit_price:'',gst:'',discount:'',notes};
              let q=val(row,h.qty).replace(/\s/g,''); const both=/^(\d+)\+(\d+)$/.exec(q);
              if(both){item.quantity=both[1];item.free=both[2];} else if(/^\d+(?:\.0+)?$/.test(q))item.quantity=String(Number(q));
              const f=val(row,h.free);if(f && /^\d+(?:\.0+)?$/.test(f)){if(item.free && Number(item.free)!==Number(f)){item.free='';notes.push('Conflicting free quantities; enter from the invoice.');}else item.free=String(Number(f));}
              const exp=val(row,h.expiry),m=/^(0?[1-9]|1[0-2])[-/](\d{2}|20\d{2})$/.exec(exp);
              if(m)item.expiry=(m[2].length===2?'20'+m[2]:m[2])+'-'+m[1].padStart(2,'0');else if(/^20\d{2}-(0[1-9]|1[0-2])$/.test(exp))item.expiry=exp;
              item.mrp=smartNumber(val(row,h.mrp).replace(/^[₹\s]+/,''));item.unit_price=smartNumber(val(row,h.rate).replace(/^[₹\s]+/,''));
              item.gst=smartNumber(val(row,h.gst).replace(/\s*%$/,''));
              const disc=smartNumber(val(row,h.disc).replace(/\s*%$/,'')),secondary=smartNumber(val(row,h.secondary).replace(/\s*%$/,''));
              if(h.secondary>=0 && (secondary==='' || Number(secondary)!==0))notes.push('Additional discount column needs manual review; enter the correct discount.');else item.discount=disc;
              if(!description)notes.push('Medicine name was not detected; check this row against the PDF.');
              result.push(item);if(result.length>500)return [];
            }
            break;
          }
        }return result;
      }
      function smartLine(item={}) {
        const tr=document.createElement('tr'); tr.dataset.verified='false';
        const opts='<option value="">Select medicine</option>'+D.medicines.map(m=>`<option value="${escAttr(m.id)}">${escAttr(m.name)}</option>`).join('');
        tr.innerHTML=`<td><span class="si-state">Needs review</span><button type="button" class="btn btn-light-mf btn-sm si-verify">Mark verified</button></td><td><input class="form-control form-control-sm si-desc" value="${escAttr(item.description||'')}" placeholder="Description"><div class="si-note"></div></td><td><select class="form-select form-select-sm si-med">${opts}</select><div class="small text-secondary si-match"></div></td><td><input class="form-control form-control-sm si-batch" placeholder="Batch"></td><td><input type="month" class="form-control form-control-sm si-exp"></td><td><input type="number" min="1" step="1" class="form-control form-control-sm si-qty" value="${escAttr(smartNumber(item.quantity))}"></td><td><input type="number" min="0" step="1" class="form-control form-control-sm si-free" placeholder="Enter 0 if none"></td><td><input type="number" min="0" step="0.01" class="form-control form-control-sm si-rate" value="${escAttr(smartNumber(item.unit_price))}"></td><td><input type="number" min="0" max="100" step="0.01" class="form-control form-control-sm si-disc" placeholder="Enter 0 if none"></td><td><select class="form-select form-select-sm si-gst"><option value="">Select GST</option>${GST_SLABS.map(g=>`<option value="${g}">${g}%</option>`).join('')}</select></td><td><input type="number" min="0" step="0.01" class="form-control form-control-sm si-mrp"></td><td><button type="button" class="btn btn-light-mf si-del" aria-label="Remove line"><i class="bi bi-trash"></i></button></td>`;
        tr.querySelector('.si-note').textContent=(item.notes||[]).join(' ');
        const match=smartUniqueId(D.medicines,item.description); if(match){tr.querySelector('.si-med').value=match;tr.querySelector('.si-match').textContent='Exact-name suggestion · verify';}
        tr.querySelector('.si-batch').value=item.batch||'';
        if (/^\d{4}-\d{2}$/.test(String(item.expiry||''))) tr.querySelector('.si-exp').value=item.expiry;
        tr.querySelector('.si-free').value=smartNumber(item.free); tr.querySelector('.si-disc').value=smartNumber(item.discount); tr.querySelector('.si-mrp').value=smartNumber(item.mrp);
        const tax=smartNumber(String(item.gst||'').replace(/%$/,'')); if(tax!=='' && GST_SLABS.includes(Number(tax))) tr.querySelector('.si-gst').value=String(Number(tax));
        tr.querySelector('.si-verify').addEventListener('click',()=>{if(tr.dataset.verified!=='true' && !smartRowValid(smartRowValues(tr))){MF.toast('Complete and check all fields in this row before marking it verified.','warn','Review');return;}tr.dataset.verified=tr.dataset.verified==='true'?'false':'true';smartEl('smartVerified').checked=false;smartUpdateReview();});
        tr.querySelector('.si-del').addEventListener('click',()=>{smartEl('smartVerified').checked=false;tr.remove();smartUpdateReview();}); smartEl('smartLines').appendChild(tr);
      }
      function smartPresent(data) {
        const parsed=smartEntities(data.entities); smartEl('smartOrigin').textContent='Extracted supplier: '+(parsed.header.supplier_name || parsed.header.vendor_name || 'not detected')+' — verify against the original PDF.'; smartEl('smartInvoice').value=parsed.header.invoice_id || parsed.header.invoice_number || '';
        smartEl('smartDate').value=smartDateValue(parsed.header.invoice_date || '');
        smartEl('smartSupplier').innerHTML='<option value="">Select supplier</option>'+D.suppliers.map(s=>`<option value="${escAttr(s.id)}">${escAttr(s.name)}</option>`).join('');
        const supplierSuggestion=smartUniqueId(D.suppliers,parsed.header.supplier_name || parsed.header.vendor_name || ''); if(supplierSuggestion) smartEl('smartSupplier').value=supplierSuggestion;
        const suggestions=data.textTruncated ? parsed.items.map(()=>null) : smartTextSuggestions(data.text,parsed.items);
        const fallback=smartMergeSuggestions(parsed.items,suggestions).map((item,i)=>{
          if(suggestions[i])return item;
          return {...item,quantity:'',unit_price:'',notes:[...(item.notes||[]),'AI row values could not be independently matched to the invoice columns. Enter quantity and purchase rate from the PDF; check for missing items.']};
        });
        const tableItems=smartTableItems(data.tables),candidates=tableItems.length?tableItems:fallback;
        smartFillDetails(parsed.header,data.text);smartEl('smartVerified').checked=false; smartEl('smartLines').innerHTML=''; candidates.forEach(smartLine); if(!candidates.length)smartLine();
        smartEl('smartSource').textContent='Review extracted values against the original PDF.'; smartUpdateReview();
        smartEl('smartResume').hidden=true;smartEl('smartText').textContent=String(data.text||'')+(data.textTruncated?'\n\n[Text truncated. Refer to the original PDF.]':''); smartEl('smartStart').hidden=true;smartEl('smartReview').hidden=false;
      }
      // Spreadsheet files remain in this browser; unlike PDFs they are not sent to Google.
      const SHEET_HEADERS=['supplier','invoice_no','invoice_date','medicine','batch','expiry','qty','free','rate','discount_pct','gst_pct','mrp'];
      function sheetCsv(text) {
        const rows=[]; let row=[],field='',quoted=false,closed=false; text=String(text).replace(/^\uFEFF/,'');
        for(let i=0;i<text.length;i++) { const ch=text[i];
          if(quoted){if(ch==='"'){if(text[i+1]==='"'){field+='"';i++;} else{quoted=false;closed=true;}}else field+=ch;continue;}
          if(ch==='"'){if(field!=='' || closed)throw Error('Invalid CSV quotation.');quoted=true;continue;}
          if(ch===',' || ch==='\n' || ch==='\r'){row.push(field);field='';closed=false;if(ch!==','){if(ch==='\r' && text[i+1]==='\n')i++;if(row.some(x=>x.trim()!==''))rows.push(row);row=[];}continue;}
          if(closed)throw Error('Unexpected character after a quoted CSV field.');field+=ch;
        }
        if(quoted)throw Error('A quoted CSV field is not closed.');row.push(field);if(row.some(x=>x.trim()!==''))rows.push(row);return rows;
      }
      // Check XLSX ZIP directory before handing the file to the spreadsheet library.
      function sheetCheckZip(buffer) {
        const d=new DataView(buffer), n=d.byteLength; if(n<22)throw Error('Invalid XLSX file.');
        let e=-1;for(let i=n-22;i>=Math.max(0,n-65557);i--){if(d.getUint32(i,true)===0x06054b50 && i+22+d.getUint16(i+20,true)===n){e=i;break;}}if(e<0)throw Error('Invalid XLSX archive.');
        const count=d.getUint16(e+10,true),off=d.getUint32(e+16,true),size=d.getUint32(e+12,true);
        if(d.getUint16(e+4,true)!==0 || d.getUint16(e+6,true)!==0 || d.getUint16(e+8,true)!==count || count===65535 || count>512 || off===0xffffffff || size===0xffffffff || off+size>e)throw Error('Unsupported or oversized XLSX archive.');
        let p=off,total=0;const names=new Set(),decoder=new TextDecoder();
        for(let i=0;i<count;i++){if(p+46>e || d.getUint32(p,true)!==0x02014b50)throw Error('Invalid XLSX archive.');const flags=d.getUint16(p+8,true),packed=d.getUint32(p+20,true),raw=d.getUint32(p+24,true),nl=d.getUint16(p+28,true),xl=d.getUint16(p+30,true),cl=d.getUint16(p+32,true),end=p+46+nl+xl+cl;
          if((flags&1) || raw===0xffffffff || packed===0xffffffff || raw>16*1024*1024 || end>e)throw Error('Encrypted or oversized XLSX files are not supported.');
          total+=raw;if(total>40*1024*1024)throw Error('The XLSX expands beyond the allowed size.');const name=decoder.decode(new Uint8Array(buffer,p+46,nl));if(names.has(name))throw Error('Invalid XLSX archive: duplicate entries.');names.add(name);p=end;
        } if(p!==off+size)throw Error('Invalid XLSX directory.');
      }
      function sheetDate(value, monthOnly=false) {
        if(value instanceof Date && !isNaN(value.getTime()))return value.toISOString().slice(0,monthOnly?7:10);
        const v=String(value??'').trim();if(monthOnly)return /^\d{4}-(?:0[1-9]|1[0-2])$/.test(v)?v:'';
        if(!/^\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])$/.test(v))return '';
        const d=new Date(v+'T00:00:00Z');return !isNaN(d.getTime()) && d.toISOString().slice(0,10)===v?v:'';
      }
      function sheetCell(value) {
        if(value===null || value===undefined)return '';
        if(value instanceof Date)return value;
        if(typeof value==='string' || typeof value==='number')return String(value).trim();
        throw Error('Formula, error, rich-text or unsupported cell found. Paste plain values instead.');
      }
      function sheetToReview(rows) {
        if(!Array.isArray(rows)||rows.length<2)throw Error('The file has no invoice rows.');
        const headers=rows[0].map(v=>String(v??'').trim().toLowerCase().replace(/\s+/g,'_'));
        if(new Set(headers).size!==headers.length)throw Error('Duplicate column header. Use the supplied template.');
        const idx={}; for(const h of SHEET_HEADERS){idx[h]=headers.indexOf(h);if(idx[h]<0)throw Error('Missing column '+h+'. Use the supplied template.');}
        let supplier='',invoice='',date=''; const items=[];
        const get=(row,key)=>row[idx[key]]??'';
        for(let i=1;i<rows.length;i++){const row=rows[i];if(row.every(v=>String(v??'').trim()===''))continue;if(items.length>=500)throw Error('A file may contain at most 500 purchase lines.');
          const name=String(get(row,'medicine')).trim(); if(!name)throw Error('Row '+(i+1)+': medicine is required.');
          const sup=String(get(row,'supplier')).trim(),inv=String(get(row,'invoice_no')).trim(), rawDate=get(row,'invoice_date'), nextDate=rawDate!==''?sheetDate(rawDate):'';
          if(rawDate!==''&&!nextDate)throw Error('Row '+(i+1)+': invoice_date must be YYYY-MM-DD or an Excel date.');
          if((sup && supplier && sup.toLowerCase()!==supplier.toLowerCase()) || (inv && invoice && inv!==invoice) || (nextDate && date && nextDate!==date))throw Error('Rows contain different invoice or supplier details. Upload one invoice per file.');
          supplier=supplier||sup;invoice=invoice||inv;date=date||nextDate;
          const rawExp=get(row,'expiry'),expiry=rawExp!==''?sheetDate(rawExp,true):'';if(rawExp!==''&&!expiry)throw Error('Row '+(i+1)+': expiry must be YYYY-MM or an Excel date.');
          const num=(key,integer=false,max=99999999)=>{const v=String(get(row,key)).trim();if(!v)return '';if(!/^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(v) || +v>max || (integer && !/^\d+$/.test(v)))throw Error('Row '+(i+1)+': invalid '+key+'.');return v;};
          const quantity=num('qty',true,100000),free=num('free',true,100000),rate=num('rate'),discount=num('discount_pct',false,100),gst=num('gst_pct',false,100),mrp=num('mrp');
          if(quantity!=='' && +quantity<1)throw Error('Row '+(i+1)+': qty must be at least 1.');if(gst!==''&&!GST_SLABS.includes(Number(gst)))throw Error('Row '+(i+1)+': GST is not an available purchase slab.');
          items.push({description:name,batch:String(get(row,'batch')).trim(),expiry,quantity,free,unit_price:rate,discount,gst,mrp,notes:[]});
        }
        if(!items.length || !supplier || !invoice || !date)throw Error('Enter supplier, invoice_no and invoice_date, plus at least one medicine row.');
        return {supplier,invoice,date,items};
      }
      async function sheetRead(file) {
        if(!file || file.size<=0 || file.size>5*1024*1024)throw Error('Choose a CSV or XLSX file up to 5 MB.');
        const buffer=await file.arrayBuffer(); if(/\.csv$/i.test(file.name))return sheetCsv(new TextDecoder('utf-8',{fatal:true}).decode(buffer));
        if(!/\.xlsx$/i.test(file.name))throw Error('Only .xlsx and .csv files are supported.');
        if(!window.ExcelJS)throw Error('The Excel library did not load. Check that its files were uploaded.');
        sheetCheckZip(buffer);const book=new ExcelJS.Workbook();await book.xlsx.load(buffer);if(!book.worksheets.length)throw Error('The workbook is empty.');
        if(book.worksheets.length!==1)throw Error('Use a workbook with exactly one worksheet.');
        const ws=book.worksheets[0];if(ws.rowCount>502 || ws.columnCount>40)throw Error('The workbook exceeds 500 rows or 40 columns.');
        const header=[];for(let col=1;col<=ws.columnCount;col++)header.push(String(sheetCell(ws.getRow(1).getCell(col).value)).trim().toLowerCase().replace(/\s+/g,'_'));
        const identityCols=['invoice_no','batch'].map(x=>header.indexOf(x)+1).filter(x=>x>0);
        const rows=[];for(let r=1;r<=ws.rowCount;r++){const row=[];for(let col=1;col<=ws.columnCount;col++){const val=ws.getRow(r).getCell(col).value;if(r>1 && identityCols.includes(col) && typeof val==='number')throw Error('Row '+r+': format invoice_no and batch as text to preserve leading zeros.');row.push(sheetCell(val));}rows.push(row);}return rows;
      }
      async function sheetImport(file) {
        if(!file || smartBusy)return;smartBusy=true;smartEl('sheetOpen').disabled=true;
        try {const parsed=sheetToReview(await sheetRead(file));
          if(!smartEl('smartReview').hidden){const ok=await MF.confirm({title:'Replace the import review?',message:'The current, unapplied review will be replaced. The purchase entry itself will not change.',confirmText:'Replace review',tone:'warning'});if(!ok)return;}
          smartEl('smartSupplier').innerHTML='<option value="">Select supplier</option>'+D.suppliers.map(s=>`<option value="${escAttr(s.id)}">${escAttr(s.name)}</option>`).join('');const match=smartUniqueId(D.suppliers,parsed.supplier); if(match)smartEl('smartSupplier').value=match;
          smartClearPdf();smartEl('smartModeTitle').textContent='New Purchase Invoice (Excel / CSV Import)';smartEl('smartSource').textContent='Imported from '+file.name+' · verify against the source file.';smartEl('smartOrigin').textContent='Supplier in file: '+parsed.supplier+' — verify the selected supplier.';smartEl('smartInvoice').value=parsed.invoice;smartEl('smartDate').value=parsed.date;smartFillDetails({},'');smartEl('smartLines').innerHTML='';parsed.items.forEach(smartLine);smartEl('smartVerified').checked=false;
          smartEl('smartText').textContent='Imported locally from '+file.name+'; no PDF text available. Supplier in file: '+parsed.supplier;smartEl('smartStart').hidden=true;smartEl('smartReview').hidden=false;smartShow(true);smartUpdateReview();
          MF.toast('Spreadsheet loaded for review. Match medicines and verify every field.','success','Excel / CSV');
        }catch(e){MF.toast(e.message||'Could not read the spreadsheet.','err','Excel / CSV');}finally{smartBusy=false;smartEl('sheetOpen').disabled=false;smartEl('sheetFile').value='';}
      }
      smartEl('sheetOpen').addEventListener('click',()=>smartEl('sheetFile').click());smartEl('sheetAgain').addEventListener('click',()=>smartEl('sheetFile').click());smartEl('sheetFile').addEventListener('change',e=>sheetImport(e.target.files[0]));
      smartEl('sheetTemplate').addEventListener('click',()=>{const csv=SHEET_HEADERS.join(',')+'\r\n';const blob=new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8'});const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='purchase-invoice-template.csv';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);});

      async function smartUpload(file) {
        if(smartBusy)return; if(!file || !/\.pdf$/i.test(file.name) || file.size>15*1024*1024 || file.size===0) {smartEl('smartStatus').textContent='Choose a PDF up to 15 MB.';return;}
        const consent=await MF.confirm({title:'Send invoice to Google Cloud?',message:'The supplier PDF will be sent to Google Cloud Document AI for extraction. Review all values before saving. Continue?',confirmText:'Send and extract',tone:'primary'}); if(!consent || smartBusy)return;
        smartBusy=true;smartEl('smartChoose').disabled=true;smartEl('smartStatus').textContent='Uploading and extracting. Please wait…';
        try {const body=new FormData();body.append('csrf',smartCsrf);body.append('pdf',file);const res=await fetch(MF.Api.base+'/purchase-pdf-extract.php',{method:'POST',credentials:'same-origin',headers:{'X-Requested-With':'fetch'},body});const json=await res.json();if(!res.ok || !json.ok || !json.data)throw Error(json.error||'Extraction failed.');smartSetPdf(file);smartPresent(json.data);smartEl('smartSource').textContent='Extracted from '+file.name+' · verify against the original.';smartEl('smartStatus').textContent='';}
        catch(e){smartEl('smartStatus').textContent=e.message||'Could not extract this PDF.';}finally{smartBusy=false;smartEl('smartChoose').disabled=false;smartEl('smartFile').value='';}
      }
      smartEl('smartFile').addEventListener('change',e=>smartUpload(e.target.files[0]));
      const drop=smartEl('smartDrop'); ['dragenter','dragover'].forEach(n=>drop.addEventListener(n,e=>{e.preventDefault();drop.classList.add('is-drag')})); ['dragleave','drop'].forEach(n=>drop.addEventListener(n,e=>{e.preventDefault();drop.classList.remove('is-drag')})); drop.addEventListener('drop',e=>smartUpload(e.dataTransfer.files[0]));
      ['input','change'].forEach(ev=>smartEl('smartReview').addEventListener(ev,e=>{if(e.target.id!=='smartVerified'){smartEl('smartVerified').checked=false;const tr=e.target.closest('tr');if(tr)tr.dataset.verified='false';smartUpdateReview();}}));
      smartEl('smartAdd').addEventListener('click',()=>{smartEl('smartVerified').checked=false;smartLine();smartUpdateReview();}); smartEl('smartAgain').addEventListener('click',async()=>{const ok=await MF.confirm({title:'Upload another PDF?',message:'The current unapplied review will be replaced when a new PDF is processed.',confirmText:'Continue',tone:'warning'});if(ok){smartEl('smartReview').hidden=true;smartEl('smartStart').hidden=false;smartEl('smartResume').hidden=false;smartEl('smartModeTitle').textContent='New Purchase Invoice (Smart PDF Import)';}});
      smartEl('smartResume').addEventListener('click',()=>{smartEl('smartStart').hidden=true;smartEl('smartReview').hidden=false;smartEl('smartModeTitle').textContent=smartPdfUrl?'New Purchase Invoice (Smart PDF Import)':'New Purchase Invoice (Excel / CSV Import)';});
      smartEl('smartApply').addEventListener('click',async()=>{
        if(!smartEl('smartVerified').checked){MF.toast('Check all extracted values against the invoice and confirm before applying.','warn','Review');return;}
        const supplier=smartEl('smartSupplier').value, inv=smartEl('smartInvoice').value.trim(), date=smartEl('smartDate').value;
        const trs=[...smartEl('smartLines').querySelectorAll('tr')];if(!supplier||!inv||!date||!trs.length){MF.toast('Select supplier and enter invoice number, date and at least one line.','warn','Review');return;}
        const expected=smartEl('smartExpected').value.trim(); if(expected!=='' && (!/^\d+$/.test(expected) || +expected<1 || +expected>500 || +expected!==trs.length)){MF.toast('Printed item count must match the number of review lines. Check the invoice and add or correct missing lines.','warn','Review');return;}
        if(trs.some(tr=>tr.dataset.verified!=='true')) {MF.toast('Mark each line verified after checking it against the source invoice.','warn','Review');return;}
        const imported=[];
        for(const tr of trs){const v=smartRowValues(tr);
          if(!smartRowValid(v)){MF.toast('Complete every line: medicine, batch, expiry, quantity, free quantity, rate, discount, GST and MRP. Enter 0 only if shown on the invoice.','warn','Review');return;}
          imported.push({id:++seq,medId:v.med,batch:v.batch.toUpperCase(),expiry:v.expiry,qty:+v.qty,freeQty:+v.free,rate:+v.rate,discPct:+v.disc,gst:+v.gst,mrp:+v.mrp});
        }
        if(rows.length || $('#puInvNo').value.trim()) {const ok=await MF.confirm({title:'Replace current purchase?',message:'Applying this invoice replaces the current purchase lines and invoice details.',confirmText:'Replace',tone:'warning'});if(!ok)return;}
        rows=imported;$('#puSupplier').value=supplier;$('#puInvNo').value=inv;$('#puInvDate').value=date;$('#puUpdateMaster').checked=false;paidTouched=false;fillSupplier();render();smartShow(false);MF.toast('Reviewed lines loaded. Check discounts, tax type, payment and totals before posting.','warn','Purchase');
      });

      // Re-order pad handoff from Retail POS ("Order" on an out-of-stock card).
      try {
        const pad = JSON.parse(sessionStorage.getItem('mf-pos-order') || '[]');
        if (Array.isArray(pad) && pad.length) {
          let added = 0;
          pad.forEach((r) => {
            const m = MF.med(r.medId);
            if (!m) return;
            rows.push({ id: ++seq, medId: m.id, batch: '', expiry: '', qty: Math.max(1, parseInt(r.qty) || 1), freeQty: 0,
                        rate: Number(m.purchaseRate) || 0, discPct: 0, gst: purchaseGst(m), mrp: Number(m.mrp) || 0 });
            added += 1;
          });
          sessionStorage.removeItem('mf-pos-order');
          if (added) MF.toast(added + ' line(s) loaded from the POS order pad — select the supplier and post the GRN.', 'success', 'Order pad');
        }
      } catch (e) { /* no order pad pending */ }

      fillSupplier();
      render();
    })();
    });
  </script>
</body>
</html>
