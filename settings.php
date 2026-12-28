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
  <title>Settings · OPTMS-RX</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .mf-avatar { overflow:hidden; }
    .mf-avatar img { width:100%; height:100%; object-fit:cover; display:block; }
    .st-grp td { background:#F6F8FA; font-weight:700; font-size:.7rem; text-transform:uppercase; letter-spacing:.07em; color:#64748B; }
    .perm-check { transform:scale(1.15); cursor:pointer; accent-color:#176B5B; }
    .perm-check:disabled { cursor:not-allowed; opacity:.55; }
    .avatar-ring { position:relative; display:inline-block; }
    .avatar-cam { position:absolute; right:-2px; bottom:-2px; width:24px; height:24px; border-radius:50%; background:#fff; border:1px solid #E2E7EF; color:#176B5B; font-size:.62rem; display:flex; align-items:center; justify-content:center; cursor:pointer; }
    .avatar-cam:hover { background:#E9F5F1; }
    .set-sec { font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#64748B; margin:1.05rem 0 .15rem; }
    .set-sec:first-child { margin-top:0; }
    .mf-upper { text-transform:uppercase; letter-spacing:.05em; }
    .mf-upper::placeholder { text-transform:uppercase; }
    .mf-upper:invalid { border-color:#E5484D !important; box-shadow:0 0 0 3px rgba(229,72,77,.10) !important; }
    .pp-step { flex:1; text-align:center; font-size:.64rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#94A3B8; position:relative; padding-top:1.6rem; }
    .pp-step::before { content:attr(data-n); position:absolute; top:0; left:50%; transform:translateX(-50%); width:26px; height:26px; border-radius:50%; background:#EDF1F6; color:#64748B; display:flex; align-items:center; justify-content:center; font-size:.74rem; font-weight:800; }
    .pp-step.on { color:#176B5B; }
    .pp-step.on::before { background:#176B5B; color:#fff; }
    .pp-step.done { color:#0CA678; }
    .pp-step.done::before { content:'\2713'; background:#D9F0E7; color:#0CA678; }
    .pp-step + .pp-step::after { content:''; position:absolute; top:12px; left:calc(-50% + 17px); right:calc(50% + 17px); height:2px; background:#EDF1F6; }
    .pp-otp { flex:1; min-width:0; height:52px; padding:0; text-align:center; font-size:1.3rem; font-weight:700; border:1px solid #D9E1EC; border-radius:10px; color:#0F172A; }
    .pp-otp:focus { outline:none; border-color:#176B5B; box-shadow:0 0 0 3px rgba(23,107,91,.12); }
    .pw-bar { height:6px; border-radius:99px; background:#EDF1F6; overflow:hidden; }
    .pw-bar i { display:block; height:100%; width:0; border-radius:99px; background:#E5484D; transition:.25s; }
  /* R107b — two things the theme could not already give me.

     .mf-locked: a readonly field used to be painted bg-light + text-secondary, i.e. greyed ink on
     grey ground, which reads as "nothing here". These values ARE readable data (Store Code, FY span,
     GST State Code) — they are only un-typable. Normal ink, faint ground, and selectable so an owner
     can copy the code out with a drag instead of retyping it.

     .mf-role-*: the role badges were rendered with MF.badge(role, role.toLowerCase()), and
     'billing clerk' / 'staff' are not tones the stylesheet defines, so those badges came out with no
     background at all — which is why the table looked like it "was not showing the role" for anyone
     but the owner. The tones live here instead of in the app stylesheet, so a store whose CSS
     predates a class cannot render an invisible badge. */
  .mf-locked { background: #FBFCFE; color: inherit; opacity: 1; user-select: text; }
  .mf-locked::placeholder { color: #9AA1B0; }
  .mf-role { display: inline-block; padding: .24rem .58rem; border-radius: .6rem;
             font-size: .76rem; font-weight: 600; white-space: nowrap; line-height: 1.25; }
  .mf-role-owner     { background: var(--mf-primary-soft, #E7EDFF); color: var(--mf-primary-dark, #1E3A8A); }
  .mf-role-pharmacist{ background: #E7F5EE; color: #146C43; }
  .mf-role-billing   { background: #E0F2FE; color: #0369A1; }
  .mf-role-purchase  { background: #FEF3E2; color: #B45309; }
  .mf-role-staff     { background: #EEF1F3; color: #4B5563; }
  </style>
</head>
<body data-page="settings">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <div class="page-head">
          <div>
            <h1 class="page-title"><i class="bi bi-gear me-2 text-success"></i>Administration &amp; Settings</h1>
            <p class="page-sub">Store profile · invoice &amp; tax configuration · users, roles and audit trail</p>
          </div>
        </div>

        <ul class="nav nav-pills-mf mb-3" id="setTabs">
          <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#st-store" data-tab="store"><i class="bi bi-shop"></i>Store Settings</button></li>
          <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#st-invoice" data-tab="invoice"><i class="bi bi-file-earmark-sliders"></i>Invoice Settings</button></li>
          <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#st-tax" data-tab="tax"><i class="bi bi-calculator"></i>Tax Settings</button></li>
          <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#st-users" data-tab="users"><i class="bi bi-person-badge"></i>Users</button></li>
          <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#st-roles" data-tab="roles"><i class="bi bi-shield-lock"></i>Roles &amp; Permissions</button></li>
          <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#st-audit" data-tab="audit"><i class="bi bi-journal-check"></i>Audit Logs</button></li>
        </ul>

        <div class="tab-content">

          <!-- STORE -->
          <div class="tab-pane fade show active" id="st-store">
            <div class="card-mf" style="max-width:860px">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-shop"></i>Store Profile</h2></div>
              <div class="p-3">
                <div class="set-sec"><i class="bi bi-shop me-1"></i>Identity</div>
                <div class="row g-3">
                  <div class="col-12"><label class="form-label">Store Name</label><input class="form-control" id="setStoreName"></div>
                  <div class="col-12"><label class="form-label">Address</label><input class="form-control" id="setStoreAddress" placeholder="Shop / building, street, area"></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-geo-alt me-1 text-success"></i>City / District</label><input class="form-control" id="setStoreCity"></div>
                  <div class="col-md-5"><label class="form-label"><i class="bi bi-map me-1 text-success"></i>State</label><select class="form-select" id="setStoreState"></select></div>
                  <div class="col-md-3"><label class="form-label">PIN Code</label><input class="form-control" id="setStorePincode" maxlength="6" inputmode="numeric" placeholder="852113"></div>
                  <div class="col-md-6"><label class="form-label"><i class="bi bi-lock me-1 text-secondary"></i>Store Type</label>
                    <input class="form-control mf-locked" id="setStoreType" readonly tabindex="-1" aria-readonly="true"></div>
                  <div class="col-md-6"><label class="form-label"><i class="bi bi-lock me-1 text-secondary"></i>Store Code</label>
                    <input class="form-control mf-locked" id="setStoreCode" readonly tabindex="-1" aria-readonly="true"></div>
                </div>
                <div class="set-sec"><i class="bi bi-person-lines-fill me-1"></i>Contact</div>
                <div class="row g-3">
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-telephone me-1 text-success"></i>Counter Phone</label><input class="form-control" id="setStorePhone" inputmode="tel"></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-chat-dots me-1 text-success"></i>WhatsApp Number</label><input class="form-control" id="setStoreWa" inputmode="tel" placeholder="for bill PDFs"></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-envelope me-1 text-success"></i>Email</label><input type="email" class="form-control" id="setStoreEmail"></div>
                </div>
                <div class="set-sec"><i class="bi bi-patch-check me-1"></i>Tax &amp; Licences</div>
                <div class="row g-3">
                  <div class="col-md-6"><label class="form-label">GSTIN</label><input class="form-control mf-upper" id="setStoreGstin" maxlength="15" pattern="[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]{3}" placeholder="22AAAAA0000A1Z5" autocomplete="off"></div>
                  <div class="col-md-6"><label class="form-label">PAN</label><input class="form-control mf-upper" id="setStorePan" maxlength="10" pattern="[A-Z]{5}[0-9]{4}[A-Z]" placeholder="AAAAA0000A" autocomplete="off"></div>
                  <div class="col-md-6"><label class="form-label">Drug License (20B)</label><input class="form-control" id="setStoreDl20b"></div>
                  <div class="col-md-6"><label class="form-label">Drug License (21B)</label><input class="form-control" id="setStoreDl21b"></div>
                  <div class="col-md-4"><label class="form-label">Financial Year Starts</label>
                    <select class="form-select" id="setFyStart"></select>
                    <div class="form-text">Most Indian pharmacies: April.</div></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-lock me-1 text-secondary"></i>Financial Year Ends</label>
                    <input class="form-control mf-locked" id="setFyEnd" readonly tabindex="-1" aria-readonly="true">
                    <div class="form-text">Derived — the month before the start.</div></div>
                  <div class="col-md-12"><label class="form-label">Current Financial Year</label>
                    <input class="form-control mf-locked" id="setFyRange" readonly tabindex="-1" aria-readonly="true">
                    <div class="form-text"><i class="bi bi-info-circle me-1"></i>Invoice numbers follow this span, so changing it starts a new numbering year — do it between bills, not mid-day.</div></div>
                </div>
                <div class="set-sec"><i class="bi bi-image me-1"></i>Logo</div>
                <div class="row g-3 align-items-center">
                  <div class="col-md-2">
                    <div id="setLogoBox" class="border rounded bg-white d-flex align-items-center justify-content-center" style="height:76px;padding:6px">
                      <img id="setLogoImg" alt="Store logo" style="max-width:100%;max-height:100%;object-fit:contain">
                    </div>
                    <div id="setLogoEmpty" class="small text-secondary mt-1" style="display:none">No logo yet.</div>
                  </div>
                  <div class="col-md-10">
                    <input type="file" class="form-control" id="setLogoFile" accept="image/png,image/jpeg,image/webp">
                    <div class="form-text">PNG, JPG or WebP, 400 KB or smaller. It prints in the header of wholesale invoices beside the store name. Saving one here replaces any logo set from the super-admin side (Store Profile).</div>
                    <div id="setLogoMsg" class="small mt-1" style="display:none"></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="setLogoRemove"><i class="bi bi-trash me-1"></i>Remove logo</button>
                  </div>
                </div>
                <div class="set-sec"><i class="bi bi-bank me-1"></i>Bank A/C — for invoices</div>
                <div class="alert alert-light border small mb-2"><i class="bi bi-info-circle me-1"></i>Fill <b>Bank Name</b> + <b>A/C No.</b> and wholesale invoices print a <b>Payment — Bank A/C</b> block automatically (email also joins the Help line). Leave blank and invoices stay exactly as they are.</div>
                <div class="row g-3">
                  <div class="col-md-6"><label class="form-label">Bank Name</label><input class="form-control" id="setBankName" placeholder="e.g. HDFC Bank"></div>
                  <div class="col-md-6"><label class="form-label">Account Number</label><input class="form-control" id="setBankAccount" inputmode="numeric" autocomplete="off" maxlength="20"></div>
                  <div class="col-md-6"><label class="form-label">Confirm Account Number</label><input class="form-control" id="setBankAccountC" inputmode="numeric" autocomplete="off" maxlength="20"></div>
                  <div class="col-md-3"><label class="form-label">IFSC</label><input class="form-control mf-upper" id="setBankIfsc" maxlength="11" pattern="[A-Z]{4}0[A-Z0-9]{6}" placeholder="HDFC0001234" autocomplete="off"></div>
                  <div class="col-md-3"><label class="form-label">Branch</label><input class="form-control" id="setBankBranch"></div>
                </div>
                <div class="set-sec"><i class="bi bi-qr-code me-1"></i>UPI / VPA — the payment QR</div>
                <div class="row g-3">
                  <div class="col-md-6"><label class="form-label"><i class="bi bi-upc-scan me-1 text-success"></i>UPI ID</label>
                    <input class="form-control" id="setUpi" placeholder="shopname@bank" autocomplete="off">
                    <div class="form-text">Printed as the QR on POS bills. Saved on the server, so a new device has it too.</div></div>
                  <div class="col-md-6"><label class="form-label"><i class="bi bi-telephone me-1 text-success"></i>UPI Registered Phone</label>
                    <input class="form-control" id="setUpiPhone" inputmode="tel" placeholder="10 digits linked to that UPI ID">
                    <div class="form-text">Only used if a bank needs the phone number next to the VPA.</div></div>
                </div>
                <div class="alert alert-light border small mb-0 mt-3">
                  <div class="d-flex gap-2 align-items-start">
                    <i class="bi bi-info-circle mt-1 flex-shrink-0"></i>
                    <div><b>Locked by your administrator:</b> Store Type and Store Code — the server refuses writes to them.
                      They decide GST treatment and which billing screens this store gets.<br>
                      <b>Derived, not typed:</b> Financial Year Ends is the month before the start; GST State Code comes from
                      the first two digits of the GSTIN.<br>
                      <b>Shared between tabs:</b> GSTIN, PAN and Home State on the Tax tab read from here and cannot be edited
                      there — one store, one GSTIN. The licence number on a staff profile is that person's own registration,
                      not the shop's 20B/21B.</div>
                  </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                  <button class="btn btn-mf" data-save-group="store"><i class="bi bi-check2 me-1"></i>Save Changes</button>
                </div>
              </div>
            </div>
          </div>

          <!-- INVOICE -->
          <div class="tab-pane fade" id="st-invoice">
            <div class="card-mf" style="max-width:860px">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-file-earmark-sliders"></i>Invoice Configuration</h2><div class="card-tools"><span class="badge badge-soft-success">printing · billing · branding</span></div></div>
              <div class="p-3">
                <div class="alert alert-light border small mb-3"><i class="bi bi-info-circle me-1"></i><b>Default Print Type</b> is picked up by POS and wholesale billing on page load — set it once and every print uses it. <b>Auto-print</b> off means no print dialog after completing a sale (manual Print stays available). Invoice numbers are always system-generated (INV-/WS- + running number).</div>
                <div class="row g-3">
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-cash-stack me-1 text-success"></i>Default Payment Mode</label>
                    <select class="form-select" id="setDefaultPayment"><option>Cash</option><option>UPI</option><option>Card</option></select></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-scales me-1 text-success"></i>Rounding</label>
                    <select class="form-select" id="setRounding"><option>Nearest Rupee</option><option>Round Down</option><option>No Rounding</option></select></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-files me-1 text-success"></i>Copies on Print</label>
                    <select class="form-select" id="setCopies"><option>Original Only</option><option>Original + Duplicate</option><option>Triplicate</option></select></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-printer me-1 text-success"></i>Default Print Type</label>
                    <select class="form-select" id="setPrintType">
                      <option value="a4">A4 invoice (full page)</option>
                      <option value="thermal80">Thermal receipt — 80mm</option>
                      <option value="thermal58">Thermal receipt — 58mm</option>
                    </select></div>
                  <div class="col-12"><label class="form-label"><i class="bi bi-chat-square-text me-1 text-success"></i>Invoice Footer Note</label><textarea class="form-control" rows="2" id="setFooterNote"></textarea></div>
                  <div class="col-12"><label class="form-label" for="setRetailTerms"><i class="bi bi-file-earmark-text me-1 text-success"></i>Terms &amp; Conditions (retail)</label><textarea class="form-control" rows="2" maxlength="4000" id="setRetailTerms"></textarea><div class="form-text">Current settings appear in invoice details; they are not saved as historical invoice terms.</div></div>
                  <div class="col-12"><label class="form-label"><i class="bi bi-file-earmark-text me-1 text-success"></i>Terms &amp; Conditions (wholesale)</label><textarea class="form-control" rows="2" id="setWsTerms"></textarea></div>
                  <div class="col-12"><div class="set-sec"><i class="bi bi-file-medical me-1"></i>Prescription settings</div><div class="form-text mb-2">Manage dropdown choices used when recording a prescription. Enter one option per line. These are labels only; select instructions according to the prescriber's directions.</div></div>
                  <div class="col-md-4"><label class="form-label" for="setRxFreq">Frequency options</label><textarea class="form-control" id="setRxFreq" rows="5" maxlength="4000" placeholder="One option per line"></textarea></div>
                  <div class="col-md-4"><label class="form-label" for="setRxDuration">Duration options</label><textarea class="form-control" id="setRxDuration" rows="5" maxlength="4000" placeholder="One option per line"></textarea></div>
                  <div class="col-md-4"><label class="form-label" for="setRxInstructions">Instruction options</label><textarea class="form-control" id="setRxInstructions" rows="5" maxlength="4000" placeholder="One option per line"></textarea></div>
                  <div class="col-12"><label class="form-label" for="setInvSignatory"><i class="bi bi-person-check me-1 text-success"></i>Authorized signatory name (invoice details)</label><input class="form-control" id="setInvSignatory" maxlength="150" placeholder="Optional"><div class="small text-muted">Text only; does not add or verify a digital signature.</div></div>
                </div>
                <div class="form-check form-switch mt-3">
                  <input class="form-check-input" type="checkbox" id="setAutoPrint">
                  <label class="form-check-label small" for="setAutoPrint">Auto-print invoice after completing sale</label>
                </div>
                <div class="d-flex gap-2 mt-4">
                  <button class="btn btn-mf" data-save-group="invoice"><i class="bi bi-check2 me-1"></i>Save Changes</button>
                </div>
              </div>
            </div>
          </div>

          <!-- TAX -->
          <div class="tab-pane fade" id="st-tax">
            <div class="card-mf" style="max-width:860px">
              <div class="card-head"><h2 class="card-title"><i class="bi bi-calculator"></i>Tax / GST Configuration</h2></div>
              <div class="p-3">
                <div class="alert alert-light border small mb-3"><i class="bi bi-info-circle me-1"></i>An individual medicine GST rate takes priority, including 0%. When enabled, the default applies only to medicines with no individual rate. Past invoices are unchanged. <b>GSTIN and PAN type in any case — they are capitalised as you enter and saved in capitals</b>; a red ring means the format does not match the official 15-digit GSTIN / 10-character PAN pattern.</div>
                <div class="row g-3 mb-3">
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-lock me-1 text-secondary"></i>GSTIN</label>
                    <input class="form-control mf-locked" id="setTaxGstin" readonly tabindex="-1" aria-readonly="true" maxlength="15"></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-lock me-1 text-secondary"></i>PAN</label>
                    <input class="form-control mf-locked" id="setTaxPan" readonly tabindex="-1" aria-readonly="true" maxlength="10"></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-lock me-1 text-secondary"></i>Home State</label>
                    <input class="form-control mf-locked" id="setHomeState" readonly tabindex="-1" aria-readonly="true"></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-hash me-1 text-success"></i>GST State Code</label>
                    <input class="form-control mf-locked" id="setStateCode" readonly tabindex="-1" aria-readonly="true" placeholder="10">
                    <div class="form-text">From the GSTIN. It is what decides CGST+SGST against IGST on every bill.</div></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-percent me-1 text-success"></i>Default GST Slab (medicines)</label>
                    <select class="form-select" id="setGstSlab"><option>0%</option><option>3%</option><option>5%</option><option>12%</option><option>18%</option><option>28%</option></select><div class="form-check mt-2"><input type="checkbox" id="setGstEnabled" class="form-check-input"><label class="form-check-label small" for="setGstEnabled">Apply default to medicines without a rate</label></div></div>
                  <div class="col-md-4"><label class="form-label"><i class="bi bi-upc me-1 text-success"></i>HSN — Medicaments</label><input class="form-control" id="setHsn"></div>
                </div>
                <div class="form-check form-switch mb-2">
                  <input class="form-check-input" type="checkbox" id="setIntra">
                  <label class="form-check-label small" for="setIntra">Default to intra-state (CGST + SGST) billing</label>
                </div>
                <div class="form-check form-switch mb-3">
                  <input class="form-check-input" type="checkbox" id="setMrpInclusive">
                  <label class="form-check-label small" for="setMrpInclusive">Retail bills are tax-inclusive (MRP billing)</label>
                </div>
                <div class="d-flex gap-2">
                  <button class="btn btn-mf" data-save-group="tax"><i class="bi bi-check2 me-1"></i>Save Changes</button>
                </div>
              </div>
            </div>
          </div>

          <!-- USERS -->
          <div class="tab-pane fade" id="st-users">
            <div class="card-mf">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-person-badge"></i>System Users</h2>
                <div class="card-tools d-flex align-items-center gap-2"><button class="btn btn-sm btn-light-mf" id="stMyPass" title="OTP-verified self-service change"><i class="bi bi-key me-1"></i>Change Password</button><button class="btn btn-sm btn-mf" id="stAddUser"><i class="bi bi-person-plus me-1"></i>Add User</button></div>
              </div>
              <div class="table-scroll" style="max-height:none">
                <table class="table table-mf">
                  <thead><tr><th>Name</th><th>Role</th><th>Mobile</th><th>Email</th><th>Status</th><th>Last Login</th><th class="text-end">Actions</th></tr></thead>
                  <tbody id="stUsersBody"></tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- ROLES -->
          <div class="tab-pane fade" id="st-roles">
            <div class="card-mf">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-shield-lock"></i>Role Permissions Matrix</h2>
                <div class="card-tools d-flex align-items-center gap-2">
                  <select class="form-select form-select-sm" id="stRolesFilter" style="min-width:215px" title="View one section at a time — saving always covers every section"></select>
                  <span class="badge badge-soft-success" id="stRolesCount"></span>
                </div>
              </div>
              <div class="table-scroll" style="max-height:none">
                <table class="table table-mf">
                  <thead id="stRolesHead"></thead>
                  <tbody id="stRolesBody"></tbody>
                </table>
              </div>
              <div class="p-3 border-top"><button class="btn btn-mf" id="stRolesSave"><i class="bi bi-check2 me-1"></i>Save Permissions</button></div>
            </div>
          </div>

          <!-- AUDIT -->
          <div class="tab-pane fade" id="st-audit">
            <div class="card-mf">
              <div class="card-head">
                <h2 class="card-title"><i class="bi bi-journal-check"></i>Audit Trail</h2>
                <div class="card-tools">
                  <input class="form-control form-control-sm" id="stAuditSearch" placeholder="Filter actions…" style="width:220px">
                </div>
              </div>
              <div class="table-scroll" style="max-height:none">
                <table class="table table-mf">
                  <thead><tr><th>Timestamp</th><th>User</th><th>Action</th><th>Detail</th></tr></thead>
                  <tbody id="stAuditBody"></tbody>
                </table>
              </div>
              <div id="stAuditFoot" style="display:flex;align-items:center;gap:8px;padding:8px 4px 2px;border-top:1px solid #eef2f6">
                <span class="text-2 small" id="stAuditInfo"></span>
                <button class="btn btn-sm btn-light-mf ms-auto" id="stAuditMore" type="button" hidden><i class="bi bi-arrow-down-short me-1"></i>Load more</button>
              </div>
            </div>
          </div>

        </div>
      </main>
    </div>
  </div>

  <!-- Add user modal -->
  <div class="modal fade" id="stUserModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Add User</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Full Name <span class="req">*</span></label><input class="form-control" id="stUserName"></div>
          <div class="row g-2 mb-2">
            <div class="col-7"><label class="form-label">Mobile</label><input class="form-control" id="stUserMobile"></div>
            <div class="col-5"><label class="form-label">Role<i class="bi bi-lock-fill ms-1 text-warning d-none" id="stUserRoleLockIco" title="A new account is never created as Owner / Admin"></i></label>
              <select class="form-select" id="stUserRole"><option>Staff</option><option>Owner / Admin</option><option>Pharmacist</option><option>Billing Clerk</option><option>Purchase Manager</option></select></div>
          </div>
          <div><label class="form-label">Email <span class="req">*</span></label><input type="email" class="form-control" id="stUserEmail"></div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-mf" id="stUserSave">Create User</button>
        </div>
      </div>
    </div>
  </div>

  <!-- New user credentials (shown once) -->
  <div class="modal fade" id="stUserCredModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="stCredTitle">User Created</h5></div>
        <div class="modal-body">
          <div class="alert alert-warning small mb-3" id="stCredNote"><i class="bi bi-exclamation-triangle me-1"></i>This password is shown once and cannot be retrieved again — share it with the user now.</div>
          <div class="mb-2"><label class="form-label">Email</label><input class="form-control" id="stCredEmail" readonly></div>
          <div><label class="form-label">Temporary Password</label><input class="form-control" id="stCredPass" readonly></div>
        </div>
        <div class="modal-footer"><button class="btn btn-mf" data-bs-dismiss="modal">Done</button></div>
      </div>
    </div>
  </div>

  <!-- User profile — view -->
  <div class="modal fade" id="stUserViewModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:400px">
      <div class="modal-content">
        <div class="modal-header border-0 pb-1"><h5 class="modal-title"><i class="bi bi-person-circle me-1 text-success"></i>User Profile</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body text-center pt-1 pb-2">
          <div class="avatar-ring mb-2">
            <div class="mf-avatar d-inline-flex align-items-center justify-content-center" id="stViewAvatar" style="width:64px;height:64px;font-size:1.15rem"></div>
            <button type="button" class="avatar-cam" id="stAvatarBtn" title="Change profile photo"><i class="bi bi-camera-fill"></i></button>
            <input type="file" id="stAvatarFile" accept="image/png,image/jpeg,image/webp" hidden>
          </div>
          <div class="fw-bold" id="stViewName" style="font-size:1.03rem"></div>
          <div class="mb-1 mt-1" id="stViewRole"></div>
        </div>
        <div class="small px-4 pb-2" id="stViewRows"></div>
        <div class="modal-footer border-0 pt-1">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Close</button>
          <button class="btn btn-mf" id="stViewEdit"><i class="bi bi-pencil me-1"></i>Edit Profile</button>
        </div>
      </div>
    </div>
  </div>

  <!-- User profile — edit -->
  <div class="modal fade" id="stUserEditModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="bi bi-pencil-square me-1 text-success"></i>Edit User</h5><button class="btn btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label"><i class="bi bi-person me-1 text-success"></i>Full Name <span class="req">*</span></label><input class="form-control" id="stEditName"></div>
          <div class="row g-2 mb-2">
            <div class="col-7"><label class="form-label"><i class="bi bi-phone me-1 text-success"></i>Mobile</label><input class="form-control" id="stEditMobile"></div>
            <div class="col-5"><label class="form-label"><i class="bi bi-person-badge me-1 text-success"></i>Role<i class="bi bi-lock-fill ms-1 text-warning d-none" id="stEditRoleLockIco" title="This account holds Owner / Admin — the field is read-only here"></i></label>
              <select class="form-select" id="stEditRole"><option>Staff</option><option>Owner / Admin</option><option>Pharmacist</option><option>Billing Clerk</option><option>Purchase Manager</option></select>
            </div>
          </div>
          <div><label class="form-label"><i class="bi bi-envelope me-1 text-success"></i>Email <span class="req">*</span></label><input type="email" class="form-control" id="stEditEmail"></div>
          <div class="mt-2"><label class="form-label"><i class="bi bi-geo me-1 text-success"></i>Address</label>
            <input class="form-control" id="stEditAddress" maxlength="190" placeholder="Street, town, PIN — kept for the dispensing record"></div>
          <div class="row g-2 mt-2">
            <div class="col-7"><label class="form-label"><i class="bi bi-patch-check me-1 text-success"></i>Pharmacist / D.Pharm Reg. No.</label>
              <input class="form-control mf-upper" id="stEditLicense" maxlength="40" placeholder="PBA/PH/2016/12345" autocomplete="off">
              <div class="form-text">This person's own registration — the shop's 20B/21B is on Store Settings.</div></div>
            <div class="col-5"><label class="form-label"><i class="bi bi-patch-check-fill me-1 text-success"></i>Verified</label>
              <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="stEditVerified">
                <label class="form-check-label small" for="stEditVerified">Documents seen</label></div></div>
          </div>
          <div class="border rounded-3 p-3 mt-3" id="stPharmSection" hidden>
            <div class="fw-semibold">Authorised pharmacist</div>
            <div class="small text-muted mb-2">Separate from the user's role. Grant only after verifying their own registration documents. Save their registration number and Documents seen first; both must remain present for the flag to work. A Pharmacist role already has substitute access even without this flag.</div>
            <div class="small mb-2" id="stPharmCurrent"></div>
            <div id="stPharmManage" hidden>
              <label class="form-label" for="stPharmAction">Change authorisation</label><select id="stPharmAction" class="form-select mb-2"><option value="">Choose action</option><option value="grant">Grant authorisation</option><option value="revoke">Revoke authorisation</option></select>
              <div class="form-check mb-2"><input type="checkbox" class="form-check-input" id="stPharmDocs"><label for="stPharmDocs" class="form-check-label small">I have checked this person's registration documents</label></div>
              <label class="form-label" for="stPharmPassword">Your administrator password</label><input class="form-control mb-2" type="password" id="stPharmPassword" autocomplete="current-password">
              <button type="button" class="btn btn-sm btn-outline-success" id="stPharmSave">Save authorisation separately</button>
            </div>
          </div>
          <div class="alert alert-light border small mt-3 mb-0 d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <span id="stEditPassHint" class="me-2"><i class="bi bi-shield-lock me-1"></i>Password changes are OTP-verified for security.</span>
            <button class="btn btn-sm btn-outline-success text-nowrap" id="stEditPassBtn" type="button"><i class="bi bi-key me-1"></i><span id="stEditPassLbl">Change via OTP</span></button>
          </div>
        </div>
        <div class="modal-footer flex-column align-items-stretch gap-2">
          <div class="small text-2 text-start"><i class="bi bi-arrow-repeat me-1"></i>A role you change here applies when that user signs in again — name, mobile, email, address, licence and photo save immediately.</div>
          <div class="small text-2 text-start"><i class="bi bi-lock-fill me-1 text-warning"></i><b>Owner / Admin</b> is set by Optms Rx support, never from this page: it is the one role that bypasses the permission matrix, so it cannot be granted, revoked or moved here, not even on your own row — every other field on that row still saves.</div>
          <div class="d-flex justify-content-end gap-2">
          <button class="btn btn-light-mf" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-mf" id="stEditSave"><i class="bi bi-check2 me-1"></i>Save Changes</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Change password — OTP-protected self-service wizard -->
  <div class="modal fade" id="stPassModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width:470px">
      <div class="modal-content" style="border:0;box-shadow:0 24px 64px rgba(15,23,42,.20)">
        <div class="modal-header border-0 pb-0">
          <div>
            <h5 class="modal-title mb-0" id="stPassTitle">Change password</h5>
            <div class="small text-2 mt-1" id="stPassSub">Step 1 — prove it is you with the current password.</div>
          </div>
          <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body pt-3">
          <div class="d-flex mb-4">
            <div class="pp-step on" id="ppChip1" data-n="1">Verify</div>
            <div class="pp-step" id="ppChip2" data-n="2">OTP code</div>
            <div class="pp-step" id="ppChip3" data-n="3">New password</div>
          </div>
          <div id="ppStep1">
            <label class="form-label">Current password <span class="req">*</span></label>
            <div class="input-group mb-2">
              <input type="password" class="form-control" id="ppCurrent" autocomplete="current-password" placeholder="Your existing sign-in password">
              <button class="btn btn-outline-secondary" type="button" id="ppEye1" title="Show / hide"><i class="bi bi-eye"></i></button>
            </div>
            <div class="small text-2 mb-3"><i class="bi bi-envelope-check me-1 text-success"></i>We email a one-time 6-digit code to your registered address. Nothing changes until the final step is confirmed.</div>
            <button class="btn btn-mf w-100" type="button" id="ppSendOtp"><i class="bi bi-send me-1"></i>Verify &amp; send OTP</button>
          </div>
          <div id="ppStep2" hidden>
            <div class="small text-2 mb-2">Code sent to <b id="ppEmail">—</b> · valid 10 minutes · 5 tries before it self-destructs.</div>
            <div class="d-flex gap-2 mb-2">
              <input class="form-control pp-otp" id="ppOtp0" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
              <input class="form-control pp-otp" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
              <input class="form-control pp-otp" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
              <input class="form-control pp-otp" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
              <input class="form-control pp-otp" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
              <input class="form-control pp-otp" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
            </div>
            <div class="small mb-2" id="ppOtpMsg" style="min-height:1.25rem;color:#E5484D"></div>
            <div class="d-flex gap-2">
              <button class="btn btn-mf flex-fill" type="button" id="ppVerifyOtp"><i class="bi bi-shield-check me-1"></i>Verify code</button>
              <button class="btn btn-light-mf" type="button" id="ppResend" disabled>Resend in 45s</button>
            </div>
          </div>
          <div id="ppStep3" hidden>
            <label class="form-label">New password <span class="req">*</span></label>
            <div class="input-group mb-2">
              <input type="password" class="form-control" id="ppNew1" autocomplete="new-password" placeholder="8+ characters — letters and numbers">
              <button class="btn btn-outline-secondary" type="button" id="ppEye2" title="Show / hide"><i class="bi bi-eye"></i></button>
            </div>
            <div class="d-flex align-items-center gap-2 mb-2">
              <div class="pw-bar flex-grow-1"><i id="pwBar"></i></div>
              <span class="small text-2 text-nowrap" id="pwLbl"></span>
            </div>
            <div class="small text-2 mb-3"><span id="pwOk1" class="me-3">8+ characters</span><span id="pwOk2">letters + numbers</span></div>
            <label class="form-label">Confirm new password <span class="req">*</span></label>
            <input type="password" class="form-control mb-3" id="ppNew2" autocomplete="new-password">
            <button class="btn btn-mf w-100" type="button" id="ppSave"><i class="bi bi-check2-circle me-1"></i>Update password</button>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <span class="small text-2 me-auto"><i class="bi bi-lock-fill me-1 text-success"></i>Codes are stored hashed and expire in 10 minutes.</span>
          <button class="btn btn-light-mf btn-sm" data-bs-dismiss="modal">Cancel</button>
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
      await window.MF.boot();
      const MF = window.MF, D = window.MF_DATA;
      const $ = (s) => document.querySelector(s);
      let settings = {}, users = [], rolePerms = [];

      /* ---- WHAT THIS PAGE MAY DECIDE ABOUT ITSELF (R106) ----
         Store Type is no longer editable here. The super-admin chooses it at provisioning
         because it drives GST treatment and which billing screens exist; a select here meant
         a Billing Clerk holding the Store Settings label could relabel a retail pharmacy as
         a distributor. api/v1/settings.php refuses the key outright — that is the
         enforcement; this map only renders the stored value in words instead of a slug. */
      const STORE_TYPES = {
        retail: 'Retail pharmacy (counter)', wholesale: 'Wholesale / distributor',
        hybrid: 'Retail + wholesale (hybrid)', hospital: 'Hospital / institutional',
        echain: 'E-pharmacy / chain outlet',
      };
      /* GST state codes, two sources in order of authority: the GSTIN itself (digits 1-2 ARE the
         registered state) and, while no GSTIN is saved yet, the state NAME the store picked. The
         name map is the inverse of sp_gst_codes() in super-admin/actions/_profile.php, keyed on the
         exact spellings IN_STATES uses below; api/v1/settings.php
         computes the same value server-side, so what is shown here never has to be trusted. */
      function gstStateCode(gstin) {
        const g = String(gstin || '').trim().toUpperCase();
        return /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(g) ? g.slice(0, 2) : '';
      }
      const STATE_CODES = {
        'Jammu and Kashmir': '01', 'Himachal Pradesh': '02', 'Punjab': '03', 'Chandigarh': '04', 'Uttarakhand': '05',
        'Haryana': '06', 'Delhi': '07', 'Rajasthan': '08', 'Uttar Pradesh': '09', 'Bihar': '10', 'Sikkim': '11',
        'Arunachal Pradesh': '12', 'Nagaland': '13', 'Manipur': '14', 'Mizoram': '15', 'Tripura': '16',
        'Meghalaya': '17', 'Assam': '18', 'West Bengal': '19', 'Jharkhand': '20', 'Odisha': '21',
        'Chhattisgarh': '22', 'Madhya Pradesh': '23', 'Gujarat': '24', 'Maharashtra': '27', 'Karnataka': '29',
        'Goa': '30', 'Lakshadweep': '31', 'Kerala': '32', 'Tamil Nadu': '33', 'Puducherry': '34',
        'Telangana': '36', 'Andhra Pradesh': '37', 'Ladakh': '38',
      };
      function stateCodeFor(name) { return STATE_CODES[String(name || '').trim()] || ''; }

      const FY_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
                         'July', 'August', 'September', 'October', 'November', 'December'];

      /* A financial year is a pair. Only its start was ever offered, so the end existed
         nowhere — and the setting was read by nothing. api/v1/settings.php derives fy_end
         from fy_start, api/v1/wholesale.php now uses it for invoice numbers, and this page
         shows the whole span so the choice can be checked before it is saved. */
      function fyEndOf(startName) {
        const i = FY_MONTHS.indexOf(startName);
        return i < 0 ? 'March' : FY_MONTHS[(i + 11) % 12];      // the month before the start
      }
      function fySpan(startName) {
        let s = FY_MONTHS.indexOf(startName); if (s < 0) { s = 3; }
        const now = new Date(), y = now.getFullYear();
        const sy = (now.getMonth() + 1) >= (s + 1) ? y : y - 1;
        const end = new Date(sy + 1, s, 0);                      // last day before the next start
        const p2 = (n) => String(n).padStart(2, '0');
        return { tag: String(sy).slice(-2) + '-' + String(end.getFullYear()).slice(-2),
                 from: '1 ' + FY_MONTHS[s].slice(0, 3) + ' ' + sy,
                 to: p2(end.getDate()) + ' ' + FY_MONTHS[end.getMonth()].slice(0, 3) + ' ' + end.getFullYear() };
      }
      function renderFy() {
        const el = $('#setFyStart');
        if (!el.options.length) {
          el.innerHTML = FY_MONTHS.map((m) => '<option>' + m + '</option>').join('');
          el.value = settings.fy_start && FY_MONTHS.includes(settings.fy_start) ? settings.fy_start : 'April';
        }
        const sp = fySpan(el.value || 'April');
        $('#setFyEnd').value = fyEndOf(el.value || 'April');
        $('#setFyRange').value = sp.from + '  to  ' + sp.to + '    (FY ' + sp.tag + ')';
      }
      const IN_STATES = ['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jammu and Kashmir','Jharkhand','Karnataka','Kerala','Ladakh','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Puducherry','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal'];
      function fillStates(sel, val) {
        const el = $(sel); if (!el) return;
        el.innerHTML = '<option value="">— select —</option>' + IN_STATES.map((x) => `<option${x === val ? ' selected' : ''}>${x}</option>`).join('');
      }
      const fmt12 = (v) => {
        const d = MF.parseDate ? MF.parseDate(v) : new Date(String(v).replace(' ', 'T'));
        if (!d) return 'Never';
        return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) + ' · ' +
               d.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true }).toUpperCase();
      };

      async function loadSettings() {
        const res = await MF.Api.get('settings.php');
        settings = res.data ?? res;
        $('#setStoreName').value = settings.store_name || D.store.name || '';
        $('#setStoreCode').value = settings.store_code || 'MAIN';
        $('#setStoreAddress').value = settings.store_address || '';
        $('#setStorePhone').value = settings.store_phone || '';
        $('#setStoreCity').value = settings.store_city || '';
        fillStates('#setStoreState', settings.store_state || '');
        $('#setStoreGstin').value = (settings.store_gstin || '').toUpperCase();
        $('#setStorePan').value = (settings.store_pan || '').toUpperCase();
        $('#setStoreDl20b').value = settings.store_dl20b || '';
        $('#setStoreDl21b').value = settings.store_dl21b || '';
        $('#setStoreEmail').value = settings.store_email || '';
        /* Read-only: show the words, never the slug, and never post it back. A tenant with no
           store_type yet says so — blank used to render as 'retail', advertising a store type
           the platform had never chosen. */
        const stKey = String(settings.store_type || '');
        $('#setStoreType').value = STORE_TYPES[stKey] || 'Not set — ask Optms Rx support';
        $('#setStoreType').title = STORE_TYPES[stKey] ? 'Platform key: ' + stKey : 'This store has no store_type saved yet.';
        $('#setBankName').value = settings.store_bank_name || '';
        $('#setBankAccount').value = settings.store_bank_account || '';
        $('#setBankAccountC').value = settings.store_bank_account || '';
        $('#setBankIfsc').value = (settings.store_bank_ifsc || '').toUpperCase();
        $('#setBankBranch').value = settings.store_bank_branch || '';
        $('#setFyStart').value = FY_MONTHS.includes(settings.fy_start) ? settings.fy_start : 'April';
        renderFy();
        $('#setFyStart').onchange = renderFy;
        renderLogo(settings.store_logo || '');

        $('#setDefaultPayment').value = settings.inv_default_payment || 'Cash';
        $('#setRounding').value = settings.inv_rounding || 'Nearest Rupee';
        $('#setCopies').value = settings.inv_copies || 'Original Only';
        $('#setPrintType').value = settings.inv_print_type || 'a4';
        $('#setFooterNote').value = settings.inv_footer || '';
        $('#setWsTerms').value = settings.inv_ws_terms || '';
        $('#setRetailTerms').value = settings.inv_retail_terms || '';
        $('#setInvSignatory').value = settings.inv_signatory || '';
        $('#setRxFreq').value = settings.rx_frequency_options || '';
        $('#setRxDuration').value = settings.rx_duration_options || '';
        $('#setRxInstructions').value = settings.rx_instruction_options || '';
        $('#setAutoPrint').checked = settings.inv_auto_print === '1';

        /* ONE GSTIN PER STORE. tax_gstin / tax_pan / tax_home_state used to be separate editable
           boxes and NOTHING read them — the invoice header takes store_gstin from bootstrap.php.
           A shop could therefore hold two different GSTINs on the server and only find out on its
           GST return. They are mirrors now, and api/v1/settings.php re-derives them from the store
           keys on every write, so the pair cannot drift even from a cached page. */
        $('#setTaxGstin').value = (settings.store_gstin || '').toUpperCase();
        $('#setTaxPan').value = (settings.store_pan || '').toUpperCase();
        $('#setHomeState').value = settings.store_state || '';
        $('#setStateCode').value = gstStateCode(settings.store_gstin || '') || stateCodeFor(settings.store_state || '');
        $('#setTaxGstin').title = 'Read from Store Profile — change it there.';
        $('#setTaxPan').title = 'Read from Store Profile — change it there.';
        $('#setStorePincode').value = settings.store_pincode || '';
        $('#setStoreWa').value = settings.whatsapp || settings.store_whatsapp || '';
        $('#setUpi').value = settings.store_upi || '';
        $('#setUpiPhone').value = settings.store_upi_phone || '';
        $('#setGstSlab').value = settings.tax_default_slab || '12%';
        $('#setGstEnabled').checked = settings.tax_default_enabled === '1';
        $('#setHsn').value = settings.tax_hsn || '3004';
        $('#setIntra').checked = settings.tax_intra_state !== '0';
        $('#setMrpInclusive').checked = settings.tax_mrp_inclusive !== '0';
      }

      /* ---- logo upload: base64 through the same JSON API the avatar already uses ---- */
      function logoMsg(text, kind) {
        const el = $('#setLogoMsg');
        if (!text) { el.style.display = 'none'; el.textContent = ''; return; }
        el.style.display = '';
        el.className = 'small mt-1 text-' + (kind === 'err' ? 'danger' : 'success');
        el.textContent = text;
      }
      function renderLogo(rel) {
        const box = $('#setLogoBox'), img = $('#setLogoImg'), empty = $('#setLogoEmpty');
        if (!rel) {
          img.removeAttribute('src'); box.style.display = 'none'; empty.style.display = '';
          $('#setLogoRemove').disabled = true; return;
        }
        img.src = '/' + String(rel).replace(/^\/+/, '');
        img.onerror = () => {
          box.style.display = 'none'; empty.style.display = '';
          logoMsg(rel + ' is listed in settings but the file is not on the server. Upload the logo again.', 'err');
        };
        empty.style.display = 'none'; box.style.display = ''; $('#setLogoRemove').disabled = false;
      }
      $('#setLogoFile').addEventListener('change', () => {
        const f = $('#setLogoFile').files && $('#setLogoFile').files[0];
        if (!f) { return; }
        /* These two checks mirror the server's, and the server still runs its own: a client
           limit is courtesy, not protection. */
        if (!/^image\/(png|jpeg|webp)$/.test(f.type)) {
          logoMsg('Choose a PNG, JPG or WebP image.', 'err'); $('#setLogoFile').value = ''; return;
        }
        if (f.size > 400 * 1024) {
          logoMsg('That image is ' + Math.round(f.size / 1024) + ' KB. 400 KB maximum, so invoices stay light.', 'err');
          $('#setLogoFile').value = ''; return;
        }
        const rd = new FileReader();
        rd.onerror = () => logoMsg('The browser could not read that file.', 'err');
        rd.onload = async () => {
          logoMsg('Uploading...', 'ok');
          try {
            const r = await MF.Api.post('settings.php', { group: 'store', action: 'logo', logo: String(rd.result) });
            const rel = (r && (r.store_logo || (r.data && r.data.store_logo))) || '';
            settings.store_logo = rel; renderLogo(rel);
            await MF.rehydrate();   // D.store.logo is what the invoice header reads
            logoMsg('Logo saved — it prints on wholesale invoices now.', 'ok');
            $('#setLogoFile').value = '';
          } catch (err) { logoMsg((err && err.message) || 'Upload failed — nothing was changed.', 'err'); }
        };
        rd.readAsDataURL(f);
      });
      $('#setLogoRemove').addEventListener('click', async () => {
        if (!confirm('Remove the store logo? Invoices print the store name alone until you add one back.')) { return; }
        try {
          await MF.Api.post('settings.php', { group: 'store', action: 'logo-remove' });
          settings.store_logo = ''; renderLogo('');
          await MF.rehydrate();
          logoMsg('Logo removed.', 'ok');
        } catch (err) { logoMsg((err && err.message) || 'Could not remove the logo.', 'err'); }
      });

      document.querySelectorAll('[data-save-group]').forEach((b) => b.addEventListener('click', async () => {
        const group = b.dataset.saveGroup;
        let payload = { group };
        if (group === 'store') {
          const acct = $('#setBankAccount').value.replace(/[\s-]/g, ''), acctC = $('#setBankAccountC').value.replace(/[\s-]/g, '');
          const ifscV = $('#setBankIfsc').value.trim().toUpperCase();
          const mailV = $('#setStoreEmail').value.trim();
          if (mailV && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(mailV)) { MF.toast('Store email address does not look valid.', 'err', 'Validation'); return; }
          if (acct && !/^\d{6,20}$/.test(acct)) { MF.toast('Account number should be 6–20 digits (spaces and dashes are ignored).', 'err', 'Validation'); return; }
          if (acct && acctC !== acct) { MF.toast('Account number and confirmation do not match — typos here cost NEFTs.', 'err', 'Validation'); return; }
          const upiV = $('#setUpi').value.trim().toLowerCase().replace(/\s+/g, '');
          const pinV = $('#setStorePincode').value.trim();
          if (upiV && !/^[\w.\-]{2,}@[A-Za-z0-9]{2,64}$/.test(upiV)) { MF.toast('That UPI ID looks wrong — it should be like shopname@bank.', 'err', 'Validation'); }
          if (pinV && !/^[1-9][0-9]{5}$/.test(pinV)) { MF.toast('PIN code is 6 digits and cannot start with 0.', 'err', 'Validation'); }
          if (ifscV && !/^[A-Z]{4}0[A-Z0-9]{6}$/.test(ifscV)) { MF.toast('IFSC format is 4 letters, a 0, then 6 characters — e.g. HDFC0001234.', 'err', 'Validation'); return; }
          payload = { ...payload,
            store_name: $('#setStoreName').value, store_address: $('#setStoreAddress').value,
            store_phone: $('#setStorePhone').value, store_city: $('#setStoreCity').value,
            store_state: $('#setStoreState').value, store_gstin: $('#setStoreGstin').value.trim().toUpperCase(),
            store_pincode: $('#setStorePincode').value.trim(),
            store_whatsapp: $('#setStoreWa').value.trim(),
            store_upi: $('#setUpi').value.trim().toLowerCase().replace(/\s+/g, ''),
            store_upi_phone: $('#setUpiPhone').value.trim(),
            store_pan: $('#setStorePan').value.trim().toUpperCase(), store_dl20b: $('#setStoreDl20b').value,
            store_dl21b: $('#setStoreDl21b').value, store_email: mailV,
            /* store_type is deliberately NOT sent any more: the platform owns it, and
               api/v1/settings.php refuses it now that the field is locked (ST_LOCKED_KEYS). */
            store_bank_name: $('#setBankName').value.trim(), store_bank_account: acct,
            store_bank_ifsc: ifscV, store_bank_branch: $('#setBankBranch').value.trim(),
            fy_start: $('#setFyStart').value,
          };
        } else if (group === 'invoice') {
          for (const [id, max] of [['setRxFreq',80],['setRxDuration',80],['setRxInstructions',255]]) { const options = $('#' + id).value.split(/\r?\n/).map(x => x.trim()).filter(Boolean); if (options.length > 100 || options.some(x => Array.from(x).length > max)) { MF.toast('Each prescription option must fit its field, with at most 100 options per list.', 'err', 'Validation'); $('#' + id).focus(); return; } }
          payload = { ...payload,
            inv_default_payment: $('#setDefaultPayment').value, inv_rounding: $('#setRounding').value,
            inv_copies: $('#setCopies').value, inv_print_type: $('#setPrintType').value, inv_footer: $('#setFooterNote').value,
            rx_frequency_options: $('#setRxFreq').value, rx_duration_options: $('#setRxDuration').value, rx_instruction_options: $('#setRxInstructions').value,
            inv_ws_terms: $('#setWsTerms').value, inv_retail_terms: $('#setRetailTerms').value, inv_signatory: $('#setInvSignatory').value.trim(), inv_auto_print: $('#setAutoPrint').checked ? '1' : '0',
          };
        } else if (group === 'tax') {
          payload = { ...payload,
            /* tax_gstin / tax_pan / tax_home_state are NOT posted: they mirror the store identity
               and the server rewrites them (ST_MIRROR_KEYS in api/v1/settings.php). A mismatched
               write from any older tab is refused rather than obeyed. */
            tax_default_slab: $('#setGstSlab').value, tax_default_enabled: $('#setGstEnabled').checked ? '1' : '0', tax_hsn: $('#setHsn').value,
            tax_intra_state: $('#setIntra').checked ? '1' : '0', tax_mrp_inclusive: $('#setMrpInclusive').checked ? '1' : '0',
          };
        }
        try {
          if(group==='tax') {
            const result=await MF.Api.get('gst-default-preview.php'), impact=result && result.data;
            if(!impact || typeof impact.enabled!=='boolean' || !Number.isInteger(impact.affected)) throw Error('Could not verify how many medicines would be affected.');
            const next=$('#setGstEnabled').checked, rate=Number($('#setGstSlab').value.replace('%',''));
            if(impact.enabled!==next || impact.rate===null || Number(impact.rate)!==rate) {
              const ok=await MF.confirm({title:'Change default GST?',message:`There are ${impact.affected} medicine(s) with no individual GST rate. The selected default applies to them on future bills only when enabled. Explicit rates, including 0%, and past invoices are unchanged. Confirm that the default is appropriate before saving.`,confirmText:'Confirm and save',tone:'warning'});
              if(!ok)return;
              payload.gst_default_review={confirmed:true,affected:impact.affected,enabled:impact.enabled,rate:impact.rate};
            }
          }
          await MF.Api.post('settings.php', payload);
          MF.toast(group.charAt(0).toUpperCase() + group.slice(1) + ' settings saved.', 'success', 'Settings saved');
          if (group === 'store') await MF.rehydrate(); // refresh D.store for receipts app-wide
          /* Wholesale invoices and the dues page read the UPI from localStorage['mf-store-upi']
             (their own code, an older path than D.store.upi). Writing the saved value here means
             the QR on THIS browser is correct the moment you save; other devices pick it up from
             the server next time POS loads, or from their own UPI dialog. */
          if (group === 'store') {
            try {
              const up = $('#setUpi').value.trim().toLowerCase().replace(/\s+/g, '');
              if (up) { localStorage.setItem('mf-store-upi', up); } else { localStorage.removeItem('mf-store-upi'); }
            } catch (e) {}
          }
        } catch (err) {
          MF.toast(err.message || 'Could not save settings.', 'danger');
        }
      }));

      /* Users */
      let pharmAccess = null;
      async function loadUsers() {
        const res = await MF.Api.get('users.php');
        users = res.data ?? res;
        pharmAccess = null;
        try { const r=await MF.Api.get('pharmacist-authorisation.php'); pharmAccess=r.data || null; }
        catch(e) { MF.toast('Pharmacist authorisation is unavailable; check the migration.', 'warn', 'Users'); }
        renderUsers();
      }
      function pharmacistFlag(id) { const row=pharmAccess && (pharmAccess.users || []).find(x=>String(x.id)===String(id)); return row ? Number(row.is_authorised_pharmacist)===1 : false; }
      function paintPharmacist(u) {
        $('#stPharmSection').hidden=!pharmAccess; $('#stPharmManage').hidden=!(pharmAccess && pharmAccess.can_manage);
        $('#stPharmCurrent').textContent='Separate authorisation flag: '+(pharmacistFlag(u.id) ? 'Granted' : 'Not granted')+'.';
        $('#stPharmAction').value=''; $('#stPharmDocs').checked=false; $('#stPharmPassword').value='';
      }
      $('#stPharmSave').addEventListener('click',async()=>{
        const u=userById(editingId), action=$('#stPharmAction').value, pw=$('#stPharmPassword').value;
        if(!u || !pharmAccess || !pharmAccess.can_manage || !['grant','revoke'].includes(action) || !pw) { MF.toast('Choose an action and enter your administrator password.', 'warn', 'Users'); return; }
        const desired=action==='grant', current=pharmacistFlag(u.id);
        if(desired===current) { MF.toast('That flag is already '+(desired?'granted.':'not granted.'), 'warn', 'Users'); return; }
        if(desired && !$('#stPharmDocs').checked) { MF.toast('Confirm that you checked the registration documents.', 'warn', 'Users'); return; }
        const ok=await MF.confirm({title:desired?'Grant pharmacist authorisation?':'Revoke pharmacist authorisation?',message:desired?`Confirm you have verified ${u.name}'s professional registration. This will allow substitute approvals subject to page permissions.`:`Remove the separate flag for ${u.name}? A user with the Pharmacist role still has access under that role.`,confirmText:desired?'Grant':'Revoke',tone:desired?'warning':'danger'});
        if(!ok) { $('#stPharmPassword').value=''; return; }
        const btn=$('#stPharmSave'); btn.disabled=true;
        try { await MF.Api.post('pharmacist-authorisation.php',{csrf:pharmAccess.csrf,user_id:Number(u.id),authorised:desired,expected:current,verified_documents:$('#stPharmDocs').checked,password:pw}); $('#stPharmPassword').value=''; await loadUsers(); const fresh=userById(u.id); if(fresh) paintPharmacist(fresh); MF.toast('Pharmacist authorisation updated.', 'success', 'Users'); }
        catch(e) { $('#stPharmPassword').value=''; MF.toast(e.message||'Could not update authorisation.', 'danger', 'Users'); }
        finally { btn.disabled=false; }
      });
      function renderUsers() {
        $('#stUsersBody').innerHTML = users.map((u) => `
          <tr>
            <td><div class="d-flex align-items-center gap-2"><span class="mf-avatar">${u.avatar ? `<img src="${MF.esc(u.avatar)}" alt="">` : u.name.split(' ').map((x) => x[0]).join('').slice(0, 2)}</span><span class="td-title">${MF.esc(u.name)}</span></div></td>
            <td>${roleBadge(u.role)}${isVerified(u) ? ' <i class="bi bi-patch-check-fill text-success small" title="Documents verified"></i>' : ''}</td>
            <td class="num">${u.mobile || '—'}</td>
            <td class="text-2">${MF.esc(u.email)}</td>
            <td>${MF.statusBadge(u.status === 'active' ? 'Active' : 'Inactive')}</td>
            <td class="num text-2" style="white-space:nowrap">${u.last_login ? fmt12(u.last_login) : 'Never'}</td>
            <td class="text-end row-actions">
              <button class="btn btn-icon btn-light-mf text-primary" data-view="${u.id}" title="View profile"><i class="bi bi-eye"></i></button>
              <button class="btn btn-icon btn-light-mf text-success" data-edit="${u.id}" title="Edit profile"><i class="bi bi-pencil"></i></button>
              <button class="btn btn-icon btn-light-mf ${u.status === 'active' ? 'text-warning' : 'text-success'}" data-toggle="${u.id}" data-status="${u.status}" title="Toggle status"><i class="bi bi-power"></i></button>
            </td>
          </tr>`).join('');
        $('#stUsersBody').querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
          const newStatus = b.dataset.status === 'active' ? 'disabled' : 'active';
          try {
            await MF.Api.put('users.php', { id: b.dataset.toggle, status: newStatus });
            MF.toast(`User is now ${newStatus}.`, newStatus === 'active' ? 'success' : 'warn', 'User status');
            loadUsers();
          } catch (err) {
            MF.toast(err.message || 'Could not update user.', 'danger');
          }
        }));
      }

      /* ---- user profile: view + edit ---- */
      let viewingId = null, editingId = null;
      const userById = (id) => users.find((x) => String(x.id) === String(id)) || null;
      const initialsOf = (nm) => String(nm || '').trim().split(/\s+/).map((x) => x[0] || '').join('').slice(0, 2).toUpperCase() || 'U';

      $('#stUsersBody').addEventListener('click', (e) => {
        const vb = e.target.closest('[data-view]');
        if (vb) { openUserView(userById(vb.dataset.view)); return; }
        const eb = e.target.closest('[data-edit]');
        if (eb) { openUserEdit(userById(eb.dataset.edit)); }
      });

      /* Five roles, five distinguishable tones. Matched on keywords rather than the whole string
         because the column holds display labels written by two different eras of this app
         ('Billing Clerk', 'billing_clerk', '' — MenuGate::canonicalRole() maps them, the badge must
         not be stricter than the API that accepted them). */
      function roleBadge(role) {
        const r = String(role || '').trim() || 'Staff';
        const k = r.toLowerCase();
        const tone = /owner|admin/.test(k) ? 'owner' : /pharm/.test(k) ? 'pharmacist'
          : /billing/.test(k) ? 'billing' : /purchase/.test(k) ? 'purchase' : 'staff';
        return '<span class="mf-role mf-role-' + tone + '">' + MF.esc(r) + '</span>';
      }
      /* users.verified is TINYINT but arrives as the STRING '0'/'1' over PDO, and rows created
         before this round have no key at all — a bare truthiness test would call '0' verified. */
      function isVerified(u) { const v = u && u.verified; return v === 1 || v === true || String(v) === '1'; }
      function monthYear(v) {
        const d = new Date(String(v).replace(' ', 'T'));
        return isNaN(d.getTime()) ? String(v).slice(0, 10) : d.toLocaleDateString('en-IN', { month: 'short', year: 'numeric' });
      }
      const isOwnerRole = (r) => /owner|admin/i.test(String(r || ''));
      /* R107c — Owner / Admin is not editable from this page in EITHER direction, and the API now
         refuses it too (403 + USER_ROLE_LOCKED in audit). So instead of hiding an option that would
         fail on Save, the whole select is locked for a row that holds the role: the value stays
         readable in normal ink (a locked field is not a blank field), and the hint under it says who
         can change it. Every other role keeps its full dropdown. */
      function applyRolePolicy(sel, u, icoSel) {
        const el = $(sel); if (!el) { return; }
        const locked = !!u && isOwnerRole(u.role);
        Array.prototype.slice.call(el.options).forEach((o) => {
          if (String(o.value) !== 'Owner / Admin') { return; }
          o.hidden = !locked;
          o.disabled = !locked;
          o.title = locked ? 'Set by Optms Rx support — this page cannot change it' : 'Owner / Admin is set by Optms Rx support, not here';
        });
        if (!locked && el.value === 'Owner / Admin') { el.value = 'Staff'; }
        el.disabled = locked;
        el.classList.toggle('mf-locked', locked);
        /* R107d: the lock is shown on the LABEL, not as a paragraph under the field. The field
           itself is already greyed by .mf-locked; the icon is the "why", and its tooltip carries
           the sentence that used to eat a row of modal height. */
        const ico = $(icoSel || (sel === '#stEditRole' ? '#stEditRoleLockIco' : '#stUserRoleLockIco'));
        if (ico) { ico.classList.toggle('d-none', !locked); }
      }
      function openUserView(u) {
        if (!u) return;
        viewingId = u.id;
        $('#stViewAvatar').innerHTML = u.avatar ? `<img src="${MF.esc(u.avatar)}" alt="">` : initialsOf(u.name);
        $('#stViewName').innerHTML = MF.esc(u.name || '—')
          + (isVerified(u) ? ' <i class="bi bi-patch-check-fill text-success" title="Documents verified"></i>' : '');
        $('#stViewRole').innerHTML = roleBadge(u.role);
        const row = (ic, lbl, val) => `<div class="d-flex align-items-center justify-content-between py-2" style="border-top:1px solid #EEF0F4">
          <span class="text-2"><i class="bi bi-${ic} me-2"></i>${lbl}</span><b class="fw-semibold">${val}</b></div>`;
        $('#stViewRows').innerHTML =
          row('phone', 'Mobile', u.mobile ? MF.esc(u.mobile) : '—') +
          row('envelope', 'Email', MF.esc(u.email || '—')) +
          row('patch-check', 'Verified', isVerified(u) ? 'Yes — documents seen' : 'Not yet') +
          row('shield-check', 'Separate pharmacist authorisation', pharmAccess ? (pharmacistFlag(u.id) ? 'Granted' : 'Not granted') : 'Unavailable') +
          row('hash', 'Licence / Reg. No.', u.license_no ? MF.esc(u.license_no) : '—') +
          row('geo', 'Address', u.address ? MF.esc(u.address) : '—') +
          row('toggle2-on', 'Status', u.status === 'active' ? 'Active' : 'Disabled') +
          row('calendar3', 'Member since', u.created_at ? monthYear(u.created_at) : '—') +
          row('clock-history', 'Last login', u.last_login ? fmt12(u.last_login) : 'Never');
        new bootstrap.Modal($('#stUserViewModal')).show();
      }
      function openUserEdit(u) {
        if (!u) return;
        editingId = u.id;
        $('#stEditName').value = u.name || '';
        $('#stEditMobile').value = u.mobile || '';
        $('#stEditEmail').value = u.email || '';
        $('#stEditAddress').value = u.address || '';
        $('#stEditLicense').value = u.license_no || '';
        $('#stEditVerified').checked = isVerified(u);
        paintPharmacist(u);
        /* Two bugs in the old one-liner. (1) It defaulted to 'Pharmacist': a user whose role was
           blank/unknown was SHOWN as Pharmacist, and saving the form wrote Pharmacist back — a silent
           role change made while editing a phone number. (2) There was no 'staff' option, so editing a
           Staff user (the schema default, schema.sql:18) set .value to a non-existent option, which
           browsers resolve to '', and api/v1/users.php:254 then rejected the whole save with
           "Unknown role: " — the tab could not save those users at all. Now: match case-insensitively,
           and if the stored role is genuinely unknown, add it to the list rather than change it. */
        /* R107c — WHO CAN CHANGE THE OWNER / ADMIN ROLE: the super-admin, and nobody else. The role
           select above is LOCKED on any row that holds it (readable, not editable, your own row
           included) because api/v1/users.php now answers 403 for a change in either direction — a
           dropdown that offered what the server refuses is just a Save button that errors. Hiding the
           option (R107b) would also have been wrong twice over: on an Owner row it preselects Staff,
           so saving an unrelated field would have DEMOTED that person.
           The R106 rule is still in the file on the status route (a store never loses its last Owner),
           but with the role route closed a tenant can now only reach it by disabling, not demoting.
           Everything else on the row — name, email, mobile, address, licence, photo — still saves. */
        applyRolePolicy('#stEditRole', u, '#stEditRoleLockIco');
        const erEl = $('#stEditRole');
        const wantRole = String(u.role || 'Staff');
        let roleOpt = Array.prototype.slice.call(erEl.options)
          .filter((o) => o.value.toLowerCase() === wantRole.toLowerCase())[0];
        if (!roleOpt) {
          roleOpt = document.createElement('option');
          roleOpt.value = u.role; roleOpt.textContent = u.role + ' (not a listed role)';
          erEl.appendChild(roleOpt);
        }
        erEl.value = roleOpt.value;
        const selfEdit = !!(MF._me && String(MF._me.id) === String(u.id));
        $('#stEditPassLbl').textContent = selfEdit ? 'Change via OTP' : 'Force temp password';
        $('#stEditPassHint').innerHTML = selfEdit
          ? '<i class="bi bi-shield-lock me-1"></i>This is your own account — current password → emailed OTP → new password.'
          : '<i class="bi bi-shield-lock me-1"></i>You cannot know their password, so a one-time temp password will be issued (shown once' + (u.email ? ', emailed too if mail is set up' : '') + ').';
        new bootstrap.Modal($('#stUserEditModal')).show();
      }
      $('#stViewEdit').addEventListener('click', () => {
        bootstrap.Modal.getInstance($('#stUserViewModal'))?.hide();
        openUserEdit(userById(viewingId));
      });
      $('#stAvatarBtn').addEventListener('click', () => $('#stAvatarFile').click());
      $('#stAvatarFile').addEventListener('change', function () {
        const f = this.files && this.files[0]; const u = userById(viewingId);
        if (!f || !u) return;
        const rd = new FileReader();
        rd.onload = () => {
          const img = new Image();
          img.onload = () => {
            const sc = Math.min(1, 256 / Math.max(img.width, img.height));
            const cv = document.createElement('canvas');
            cv.width = Math.max(1, Math.round(img.width * sc)); cv.height = Math.max(1, Math.round(img.height * sc));
            cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height);
            cv.toBlob((blob) => {
              if (!blob) { MF.toast('Could not process that image.', 'danger'); return; }
              const fr = new FileReader();
              fr.onload = async () => {
                try {
                  await MF.Api.put('users.php', { id: u.id, avatar: fr.result });
                  await loadUsers();
                  bootstrap.Modal.getInstance($('#stUserViewModal'))?.hide();
                  openUserView(userById(u.id));
                  MF.toast('Profile photo updated.', 'success', 'User');
                } catch (e2) { MF.toast(e2.message || 'Could not save photo.', 'danger'); }
              };
              fr.readAsDataURL(blob);
            }, 'image/jpeg', 0.85);
          };
          img.onerror = () => MF.toast('That file is not a readable image.', 'danger');
          img.src = rd.result;
        };
        rd.readAsDataURL(f);
        this.value = '';
      });

      $('#stEditSave').addEventListener('click', async () => {
        const u = userById(editingId); if (!u) return;
        const name = $('#stEditName').value.trim(), email = $('#stEditEmail').value.trim();
        if (!name || !email) { MF.toast('Name and email are required.', 'err', 'Validation'); return; }
        const payload = { id: editingId, name, email, mobile: $('#stEditMobile').value.trim(), role: $('#stEditRole').value,
          address: $('#stEditAddress').value.trim(), license_no: $('#stEditLicense').value.trim().toUpperCase(),
          verified: $('#stEditVerified').checked ? 1 : 0 };
        try {
          const r = await MF.Api.put('users.php', payload);
          const note = r && (r.notice || (r.data && r.data.notice));   // R106: when the new role applies
          await loadUsers();
          const after = userById(editingId);
          const took = after && after.name === name && after.email === email;
          bootstrap.Modal.getInstance($('#stUserEditModal')).hide();
          if (took) { MF.toast('Profile updated.' + (note ? ' ' + note : ''), 'success', 'User'); }
          else { MF.toast('Server acknowledged but kept old values — the users API needs its update handler extended for profile fields.', 'warn', 'Verify'); }
        } catch (err) { MF.toast(err.message || 'Could not update user.', 'danger'); }
      });

      $('#stAddUser').addEventListener('click', () => {
        applyRolePolicy('#stUserRole', null, '#stUserRoleLockIco');   // R107c: a new account is never the Owner
        new bootstrap.Modal($('#stUserModal')).show();
      });
      $('#stUserSave').addEventListener('click', async () => {
        const name = $('#stUserName').value.trim(), email = $('#stUserEmail').value.trim();
        if (!name || !email) { MF.toast('Name and email are required.', 'err', 'Validation'); return; }
        try {
          const res = await MF.Api.post('users.php', { name, email, mobile: $('#stUserMobile').value.trim(), role: $('#stUserRole').value });
          bootstrap.Modal.getInstance($('#stUserModal')).hide();
          $('#stUserName').value = ''; $('#stUserMobile').value = ''; $('#stUserEmail').value = '';
          $('#stCredTitle').textContent = 'User Created';
          $('#stCredNote').innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i>This password is shown once and cannot be retrieved again — share it with the user now.';
          $('#stCredEmail').value = email; $('#stCredPass').value = res.tempPassword;
          new bootstrap.Modal($('#stUserCredModal')).show();
          loadUsers();
        } catch (err) {
          MF.toast(err.message || 'Could not create user.', 'danger');
        }
      });

      /* GSTIN / PAN / IFSC: capitalised AS TYPED (the stored value, not just the
         rendering). Paste and autofill pass through the same input event. */
      document.addEventListener('input', (e) => {
        const t = e.target;
        if (t && t.classList && t.classList.contains('mf-upper')) {
          const v = t.value.toUpperCase().replace(/\s/g, '');
          if (v !== t.value) t.value = v;
        }
      });

      /* ---- Password security ----
         Self: 3-step wizard — current password → emailed 6-digit OTP → new
         password, token-gated server-side. Admin on someone else: one-time
         temp password (shown once, emailed when mail works). */
      const PP = { busy: false, cd: null, modal: null, token: null };
      const ppEl = (sel) => document.querySelector(sel);
      function ppStep(n) {
        [1, 2, 3].forEach((i) => {
          ppEl('#ppStep' + i).hidden = i !== n;
          const chip = ppEl('#ppChip' + i);
          chip.classList.toggle('on', i === n);
          chip.classList.toggle('done', i < n);
        });
        ppEl('#stPassTitle').textContent = n === 1 ? 'Change password' : n === 2 ? 'Enter the 6-digit code' : 'Set a new password';
        ppEl('#stPassSub').textContent = n === 1 ? 'Step 1 — prove it is you with the current password.'
          : n === 2 ? 'Step 2 — open your inbox and type the code.'
          : 'Step 3 — verified. Now pick a password you will actually remember.';
      }
      function ppPwMeter() {
        const v = ppEl('#ppNew1').value;
        const mix = /[A-Za-z]/.test(v) && /\d/.test(v);
        const score = (v.length >= 8 ? 1 : 0) + (mix ? 1 : 0) + (v.length >= 12 ? 1 : 0) + ((/[^A-Za-z0-9]/.test(v) || (/[a-z]/.test(v) && /[A-Z]/.test(v))) ? 1 : 0);
        const W = [0, 30, 55, 80, 100], COL = ['#E5484D', '#E5484D', '#F5A524', '#0CA678', '#176B5B'], TXT = ['Too short', 'Weak', 'Fair', 'Good', 'Strong'];
        ppEl('#pwBar').style.width = W[score] + '%';
        ppEl('#pwBar').style.background = COL[score];
        ppEl('#pwLbl').textContent = v ? TXT[score] : '8+ chars, letters + numbers';
        const ok1 = v.length >= 8, ok2 = mix;
        ppEl('#pwOk1').innerHTML = (ok1 ? '\u2713 ' : '\u2715 ') + '8+ characters';
        ppEl('#pwOk2').innerHTML = (ok2 ? '\u2713 ' : '\u2715 ') + 'letters + numbers';
        ppEl('#pwOk1').style.color = ok1 ? '#0CA678' : '#94A3B8';
        ppEl('#pwOk2').style.color = ok2 ? '#0CA678' : '#94A3B8';
      }
      function ppReset() {
        ppEl('#ppCurrent').value = ''; ppEl('#ppNew1').value = ''; ppEl('#ppNew2').value = '';
        document.querySelectorAll('.pp-otp').forEach((x) => { x.value = ''; });
        ppEl('#ppOtpMsg').textContent = '';
        PP.token = null;
        ppPwMeter();
      }
      function ppOpen() {
        ppReset(); ppStep(1);
        PP.modal = PP.modal || new bootstrap.Modal(ppEl('#stPassModal'));
        PP.modal.show();
        setTimeout(() => ppEl('#ppCurrent').focus(), 250);
      }
      function ppCountdown(sec) {
        clearInterval(PP.cd);
        const btn = ppEl('#ppResend');
        let left = sec;
        btn.disabled = true; btn.textContent = 'Resend in ' + left + 's';
        PP.cd = setInterval(() => {
          left -= 1;
          if (left <= 0) { clearInterval(PP.cd); btn.disabled = false; btn.textContent = 'Resend code'; }
          else btn.textContent = 'Resend in ' + left + 's';
        }, 1000);
      }
      async function ppSendOtp() {
        if (PP.busy) return;
        const cur = ppEl('#ppCurrent').value;
        if (!cur) { MF.toast('Enter your current password first.', 'err', 'Verify'); ppEl('#ppCurrent').focus(); return; }
        PP.busy = true;
        const b = ppEl('#ppSendOtp');
        b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Verifying\u2026';
        try {
          const r = await MF.Api.post('users.php', { action: 'password-otp', current_password: cur });
          const d = (r && r.data) || {};
          ppEl('#ppEmail').textContent = d.masked || 'your registered email';
          document.querySelectorAll('.pp-otp').forEach((x) => { x.value = ''; });
          ppStep(2); ppCountdown(d.cooldownSec || 45);
          setTimeout(() => ppEl('#ppOtp0').focus(), 250);
        } catch (e) {
          MF.toast(e.message || 'Could not send the code.', 'danger', 'OTP');
        } finally {
          PP.busy = false; b.disabled = false; b.innerHTML = '<i class="bi bi-send me-1"></i>Verify &amp; send OTP';
        }
      }
      async function ppVerify() {
        const boxes = [...document.querySelectorAll('.pp-otp')];
        const otp = boxes.map((x) => x.value).join('');
        if (otp.length !== 6 || PP.busy) return;
        PP.busy = true;
        const m = ppEl('#ppOtpMsg');
        m.style.color = '#64748B'; m.textContent = 'Verifying\u2026';
        try {
          const r = await MF.Api.post('users.php', { action: 'otp-verify', otp });
          PP.token = ((r && r.data) || {}).token || null;
          if (!PP.token) throw new Error('Server did not return a verification token — try again.');
          m.textContent = '';
          ppStep(3);
          setTimeout(() => ppEl('#ppNew1').focus(), 250);
        } catch (e) {
          m.style.color = '#E5484D';
          m.textContent = e.message || 'Wrong code.';
          boxes.forEach((x) => { x.value = ''; });
          ppEl('#ppOtp0').focus();
        } finally { PP.busy = false; }
      }
      async function ppSave() {
        if (PP.busy) return;
        const p1 = ppEl('#ppNew1').value, p2 = ppEl('#ppNew2').value;
        if (p1.length < 8 || !(/[A-Za-z]/.test(p1) && /\d/.test(p1))) { MF.toast('At least 8 characters, mixing letters and numbers.', 'err', 'Weak password'); return; }
        if (p1 !== p2) { MF.toast('The two passwords do not match.', 'err', 'Confirm'); return; }
        PP.busy = true;
        const b = ppEl('#ppSave');
        b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Updating\u2026';
        try {
          await MF.Api.post('users.php', { action: 'password-set', token: PP.token, new_password: p1 });
          clearInterval(PP.cd);
          PP.modal.hide();
          MF.toast('Password updated — use it at your next sign-in.', 'success', 'Done');
        } catch (e) {
          MF.toast(e.message || 'Could not update the password.', 'danger');
        } finally {
          PP.busy = false; b.disabled = false; b.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Update password';
        }
      }
      ppEl('#ppSendOtp').addEventListener('click', ppSendOtp);
      ppEl('#ppVerifyOtp').addEventListener('click', ppVerify);
      ppEl('#ppSave').addEventListener('click', ppSave);
      ppEl('#ppNew1').addEventListener('input', ppPwMeter);
      ppEl('#ppResend').addEventListener('click', ppSendOtp);
      [['#ppEye1', '#ppCurrent'], ['#ppEye2', '#ppNew1']].forEach(([b, f]) => ppEl(b).addEventListener('click', () => {
        const el = ppEl(f);
        el.type = el.type === 'password' ? 'text' : 'password';
        ppEl(b).innerHTML = el.type === 'password' ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
      }));
      document.querySelectorAll('.pp-otp').forEach((inp, i, all) => {
        inp.addEventListener('input', () => {
          inp.value = inp.value.replace(/\D/g, '').slice(-1);
          if (inp.value && i < all.length - 1) all[i + 1].focus();
          if (all.every((x) => x.value)) ppVerify();
        });
        inp.addEventListener('keydown', (e) => { if (e.key === 'Backspace' && !inp.value && i > 0) all[i - 1].focus(); });
        inp.addEventListener('paste', (e) => {
          e.preventDefault();
          const ds = (((e.clipboardData || {}).getData && e.clipboardData.getData('text')) || '').replace(/\D/g, '').slice(0, 6).split('');
          ds.forEach((ch, j) => { if (all[j]) all[j].value = ch; });
          if (ds.length === 6) ppVerify();
          else if (all[Math.min(5, ds.length)]) all[Math.min(5, ds.length)].focus();
        });
      });
      ppEl('#stMyPass').addEventListener('click', ppOpen);
      ppEl('#stEditPassBtn').addEventListener('click', async () => {
        const u = userById(editingId); if (!u) return;
        const self = !!(MF._me && String(MF._me.id) === String(u.id));
        if (self) { bootstrap.Modal.getInstance(ppEl('#stUserEditModal'))?.hide(); ppOpen(); return; }
        const ok = await MF.confirm({
          title: 'Force password reset',
          message: `${u.name} gets a brand-new temporary password — shown once${u.email ? ' and emailed too if mail is configured' : ''}. The old password stops working immediately.`,
          confirmText: 'Issue temp password', tone: 'danger',
        });
        if (!ok) return;
        try {
          const r = await MF.Api.post('users.php', { action: 'reset-password', id: u.id });
          const d = (r && r.data) || {};
          bootstrap.Modal.getInstance(ppEl('#stUserEditModal'))?.hide();
          ppEl('#stCredTitle').textContent = 'Temporary Password Issued';
          ppEl('#stCredNote').innerHTML = d.emailed
            ? `<i class="bi bi-envelope-check me-1"></i>Emailed to ${MF.esc(d.email || u.email || '')} as well — the copy shown here is the authoritative one.`
            : `<i class="bi bi-exclamation-triangle me-1"></i>Shown once — share it with ${MF.esc(u.name)} now. (Could not email from this server.)`;
          ppEl('#stCredEmail').value = d.email || u.email || '';
          ppEl('#stCredPass').value = d.tempPassword || '(none returned)';
          new bootstrap.Modal(ppEl('#stUserCredModal')).show();
          MF.toast(`Fresh temp password issued for ${u.name}.`, 'success', 'User');
        } catch (e) { MF.toast(e.message || 'Reset failed.', 'danger', 'User'); }
      });

      /* Roles matrix — every sidebar menu & submenu, per role.
         Semantics: ticked = allowed. A menu is hidden from a role's sidebar
         only after you save it unticked here; unconfigured menus stay open. */
      const MATRIX_ROLES = ['Owner / Admin', 'Pharmacist', 'Billing Clerk', 'Purchase Manager', 'Staff'];
      /* 'Staff' was missing while api/v1/users.php:18 USER_ROLES and the schema default both have it,
         so the one role the app hands out automatically could not be configured at all. Capitalised to
         match what the endpoint now returns (MenuGate::roleLabel turns the stored slug 'staff' into
         'Staff'); the checkbox compare at :857 is strict, so the casing is load-bearing. */
      const MATRIX_MENUS = [
        { group: 'Core',           items: ['Dashboard'] },
        { group: 'Sales',          items: ['Retail POS', 'Wholesale Billing', 'Sales Invoices', 'Sales Returns', 'Customers', 'Customer Dues'] },
        { group: 'Purchases',      items: ['New Purchase', 'Purchase Invoices', 'Purchase Returns', 'Suppliers', 'Supplier Dues'] },
        { group: 'Inventory',      items: ['Products / Medicines', 'Stock Overview', 'Medicine Ledger', 'Batch Management', 'Expiry Management', 'Low Stock', 'Stock Adjustment', 'Stock Transfer'] },
        { group: 'Pharmacy',       items: ['Prescriptions', 'Doctors', 'Manufacturers', 'Medicine Categories', 'Schedule / Class', 'Compliance Register'] },
        { group: 'Accounts',       items: ['Payments', 'Expenses', 'Cash Book', 'GST'] },
        { group: 'Reports',        items: ['Sales Reports', 'Purchase Reports', 'Stock Reports', 'Expiry Reports', 'Profit Reports', 'GST Reports', 'Due Reports'] },
        { group: 'Administration', items: ['Branches', 'Users', 'Roles & Permissions', 'WhatsApp', 'Offline Billing', 'Store Settings', 'Invoice Settings', 'Tax Settings', 'Audit Logs', 'My Subscription'] },
        /* R114: two new sidebar items. A role with these unticked loses the menu entry AND the page
           (core/MenuGate.php has the matching rows); the top-bar bell still counts, it just cannot open
           the full centre — the dropdown says so rather than failing. */
        { group: 'Support',        items: ['Notifications', 'Help & Support'] },
      ];
      async function loadRoles() {
        try { const res = await MF.Api.get('role-permissions.php'); rolePerms = res.data ?? res ?? []; }
        catch (_) { rolePerms = []; }
        renderRoles();
      }
      const roleTotal = () => MATRIX_MENUS.reduce((s, g) => s + g.items.length, 0);
      function renderRoles() {
        $('#stRolesHead').innerHTML = `<tr><th style="min-width:210px">Menu · Item</th>${MATRIX_ROLES.map((r) => `<th class="text-center" style="min-width:88px">${r.replace(' / ', '/')}</th>`).join('')}</tr>`;
        let html = '';
        MATRIX_MENUS.forEach((g, gi) => {
          html += `<tr class="st-grp" data-g="${gi}"><td colspan="${MATRIX_ROLES.length + 1}"><i class="bi bi-layout-sidebar me-1"></i>${g.group} <span class="fw-normal text-2" style="text-transform:none;letter-spacing:0">· ${g.items.length} menu(s)</span></td></tr>`;
          g.items.forEach((mod) => {
            html += `<tr data-g="${gi}"><td class="td-title">${mod}</td>` + MATRIX_ROLES.map((role) => {
              if (role === MATRIX_ROLES[0]) { return `<td class="text-center"><input type="checkbox" class="perm-check" checked disabled title="Owners always have full access"></td>`; }
              const entry = rolePerms.find((r) => String(r.role) === role && String(r.module) === mod);
              const on = entry === undefined ? (mod === 'Branches' ? !rolePerms.some(r => String(r.role) === role) : true) : !!Number(entry.allowed);
              return `<td class="text-center"><input type="checkbox" class="perm-check" data-role="${role}" data-module="${mod}" ${on ? 'checked' : ''}></td>`;
            }).join('') + '</tr>';
          });
        });
        $('#stRolesBody').innerHTML = html;
        $('#stRolesFilter').innerHTML = `<option value="all">All sections (${roleTotal()} menus — long view)</option>` +
          MATRIX_MENUS.map((g, i) => `<option value="${i}"${i === 0 ? ' selected' : ''}>${g.group} — ${g.items.length} menu(s)</option>`).join('');
        applyRoleFilter();
      }
      function applyRoleFilter() {
        const f = $('#stRolesFilter').value;
        let vis = 0;
        $('#stRolesBody').querySelectorAll('tr').forEach((tr) => {
          const show = f === 'all' || tr.dataset.g === f;
          tr.hidden = !show;
          if (show && !tr.classList.contains('st-grp')) vis++;
        });
        const label = f === 'all' ? 'all sections' : (MATRIX_MENUS[+f] ? MATRIX_MENUS[+f].group : '');
        $('#stRolesCount').textContent = `${vis} of ${roleTotal()} menus · ${label}`;
      }
      $('#stRolesFilter').addEventListener('change', applyRoleFilter);
      $('#stRolesSave').addEventListener('click', async () => {
        /* The Owner column is rendered as a permanently-checked DISABLED box with no
           data-role/data-module, because owners can never be locked out. This selector
           used to grab those boxes too, producing rows shaped {"allowed":true} with no
           role and no module. The API bound NULL into role_permissions.role, which is
           NOT NULL, so MySQL threw and EVERY SAVE returned 500 having written nothing.
           Skipping them is also correct semantically: an owner row should never be
           stored. Anything left malformed is reported rather than silently dropped. */
        const boxes = [...document.querySelectorAll('.perm-check')];
        const rows = boxes.filter((c) => c.dataset.role && c.dataset.module)
          .map((c) => ({ role: c.dataset.role, module: c.dataset.module, allowed: c.checked }));
        const skipped = boxes.length - rows.length;
        if (rows.length === 0 && boxes.length > 0) {
          MF.toast('The permission list has no assignable roles, so nothing was saved.', 'warn', 'Settings');
          return;
        }
        try {
          await MF.Api.post('role-permissions.php', { rows });
          MF.toast('Role permissions saved.', 'success', 'Settings saved');
        } catch (err) {
          MF.toast(err.message || 'Could not save permissions.', 'danger');
        }
      });

      /* Audit — default 10 rows, "Load more" reveals 10 more at a time */
      const AUDIT_PAGE = 10;
      let auditRows = [];
      let auditShown = AUDIT_PAGE;
      let auditQuery = '';
      async function loadAudit() {
        const res = await MF.Api.get('audit-logs.php');
        auditRows = res.data ?? res;
        auditShown = AUDIT_PAGE;
        renderAudit();
      }
      function renderAudit(q = auditQuery) {
        const rows = auditRows.filter((l) => (l.user + l.action + l.detail).toLowerCase().includes(q.toLowerCase()));
        const shown = rows.slice(0, auditShown);
        $('#stAuditBody').innerHTML = shown.map((l) => `
          <tr>
            <td class="num text-2">${MF.fmtDateTime(l.ts)}</td>
            <td>${MF.esc(l.user)}</td>
            <td>${MF.badge(l.action, { LOGIN: 'secondary', SALE_CREATE: 'success', WHOLESALE_SALE: 'warning', PURCHASE_CREATE: 'info', STOCK_ADJUST: 'warning', SALES_RETURN: 'danger', PURCHASE_RETURN: 'danger', PAYMENT_RECORDED: 'success', USER_CREATE: 'primary', USER_STATUS: 'secondary', USER_PASSWORD_CHANGE: 'danger', USER_PWD_RESET: 'danger', USER_PWD_OTP: 'secondary', USER_PWD_DENY: 'danger', SETTINGS_UPDATE: 'secondary', PERMISSIONS_UPDATE: 'secondary', SEED_DEFAULTS: 'info' }[l.action] || 'secondary')}</td>
            <td class="text-2">${MF.esc(l.detail)}</td>
          </tr>`).join('') || `<tr><td colspan="4"><div class="empty-state"><i class="bi bi-journal"></i>No matching log entries.</div></td></tr>`;
        const info = $('#stAuditInfo'), more = $('#stAuditMore');
        if (info) info.textContent = rows.length ? `Showing ${shown.length} of ${rows.length} log(s)` : 'No log entries';
        if (more) more.hidden = rows.length <= shown.length;
      }
      $('#stAuditSearch').addEventListener('input', (e) => { auditQuery = e.target.value; auditShown = AUDIT_PAGE; renderAudit(auditQuery); });
      const auditMoreBtn = $('#stAuditMore');
      if (auditMoreBtn) auditMoreBtn.addEventListener('click', () => { auditShown += AUDIT_PAGE; renderAudit(); });

      await loadSettings();
      await loadUsers();
      await loadRoles();
      await loadAudit();

      /* R74 TAB PERMISSIONS. MenuGate::PAGES lists settings.php as __ANY__ over its tabs, which is
         correct for the PAGE (a clerk allowed only Store Settings must still be able to open it) and
         wrong for the TABS: every button was rendered for every role, so a Billing Clerk could just
         click "Roles & Permissions" and edit the matrix. Hiding is cosmetic on its own — the real
         closure is core/MenuGate.php::requireLabel(), now called by api/v1/role-permissions.php,
         api/v1/settings.php and api/v1/users.php. This block only makes the page agree with the
         server, using the same single rule app.js already uses to paint the sidebar. */
      const ST_TAB_LABEL = { store: 'Store Settings', invoice: 'Invoice Settings', tax: 'Tax Settings',
                             users: 'Users', roles: 'Roles & Permissions', audit: 'Audit Logs' };
      const stAllowed = (t) => (typeof MF.menuAllowed !== 'function') ? true : MF.menuAllowed(ST_TAB_LABEL[t] || 'Store Settings');
      document.querySelectorAll('#setTabs [data-tab]').forEach((btn) => {
        if (stAllowed(btn.getAttribute('data-tab'))) { return; }
        const li = btn.closest('li');
        if (li) { li.hidden = true; }        // out of the tab strip entirely
        btn.disabled = true;                 // unusable even if something re-renders it visible
        btn.classList.add('disabled');
      });
      const stActive = document.querySelector('#setTabs .nav-link.active');
      if (stActive && !stAllowed(stActive.getAttribute('data-tab'))) {
        const stFirst = Array.prototype.slice.call(document.querySelectorAll('#setTabs [data-tab]'))
          .filter((b) => stAllowed(b.getAttribute('data-tab')))[0];
        if (stFirst) { bootstrap.Tab.getOrCreateInstance(stFirst).show(); }   // never sit on a denied panel
      }

      const tab = new URLSearchParams(location.search).get('tab');
      if (tab && stAllowed(tab)) {           // ?tab=roles is not a way past the matrix
        const btn = document.querySelector(`#setTabs [data-tab="${tab}"]`);
        if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
      }
    });
  </script></body>
</html>
