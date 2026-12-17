<?php
/**
 * super-admin/client-store.php — one client's Store Profile.
 *
 * Why this page exists: provisioning never wrote a single `settings` row, so every
 * tenant created before the create-client form grew a Store Profile section opens
 * Store Settings blank. This is the backfill for those clients, and the edit screen
 * for the ones that have them.
 *
 *   GET  ?client_id=N          form, prefilled from the tenant's own database
 *   POST client_id=N + fields  validates, then writes
 *
 * Writing rules come from super-admin/actions/_profile.php — the same file the
 * provisioning hook uses, so the two paths cannot drift. The one deliberate
 * difference: this page passes $overwrite = true, because saving here is an explicit
 * authenticated action, whereas provisioning must never step on a store owner's own
 * values. Keys are only ever written, never deleted — except store_logo when you
 * tick "remove", which also unlinks the file.
 */
require __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once __DIR__ . '/actions/_lib.php';
require_once __DIR__ . '/actions/_profile.php';
require_once __DIR__ . '/actions/_profile-hook.php';

$id     = (int) ($_REQUEST['client_id'] ?? 0);
$client = findClient($id);
if (!$client) { http_response_code(404); echo 'Client not found. <a href="/super-admin/clients.php">Back to clients</a>'; exit; }

$subdomain = (string) ($client['subdomain'] ?? '');
$appDomain = function_exists('env') ? env('APP_DOMAIN', 'optms.co.in') : 'optms.co.in';
$appRoot   = dirname(__DIR__);
$flash     = ''; $flashCls = 'ok'; $errors = []; $cur = []; $dbErr = '';
$expected  = ['store_name', 'store_code', 'store_address', 'store_city', 'store_state', 'store_type',
              'store_gstin', 'store_pan', 'store_dl20b', 'store_dl21b', 'store_phone', 'store_email', 'whatsapp', 'store_logo'];

try {
    $pdo = tenantDb($client);
    $cur = sp_read($pdo);
} catch (Throwable $e) {
    $pdo = null;
    $dbErr = 'Could not open this client&rsquo;s database: ' . htmlspecialchars($e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    $r = sp_validate($_POST);
    $errors = $r['e'];
    if (!$errors) {
        $vals = $r['v'];
        /* store_code is generated, not typed: it must stay tied to subdomain + id or
           it stops being a stable identifier for support and multi-branch work. */
        $vals['store_code'] = sp_store_code($subdomain, $id);
        if (isset($_POST['wa_same']) && !empty($vals['store_phone']) && empty($_POST['whatsapp'])) {
            $vals['whatsapp'] = $vals['store_phone'];
        }
        $oldLogo = (string) ($cur['store_logo'] ?? '');
        if (!empty($_POST['logo_data'])) {
            $lerr = null;
            $rel = sp_write_logo($appRoot, $subdomain, trim((string) $_POST['logo_data']), $lerr);
            if ($rel !== null) { $vals['store_logo'] = $rel; } else { $errors['store_logo'] = $lerr; }
        } elseif (!empty($_POST['logo_clear'])) {
            $vals['store_logo'] = '';
        }
        if (!$errors) {
            $seeded = sp_seed($pdo, $vals, true);
            if (!empty($_POST['logo_clear']) && $oldLogo !== '' && $oldLogo !== ($vals['store_logo'] ?? '')) {
                sp_drop_logo($appRoot, $oldLogo);
            }
            $flash = 'Saved ' . $seeded['written'] . ' field(s) to ' . htmlspecialchars($subdomain)
                . '. The client sees them on their next Store Settings load; open receipts keep the data they were printed with.';
            if ($r['w']) {
                $names = sp_labels(); $wn = [];
                foreach ($r['w'] as $f => $why) { $wn[] = ($names[$f] ?? $f) . ' ' . $why; }
                $flash .= ' Check: ' . implode('; ', $wn) . '.';
                $flashCls = 'warn';
            }
            $cur = sp_read($pdo);
        }
    } else {
        $flash = 'Nothing was saved — ' . count($errors) . ' field(s) need attention.'; $flashCls = 'bad';
    }
}

$val = function (string $k) use ($cur, $client): string {
    if ($k === 'whatsapp' && empty($cur['whatsapp'])) { return (string) ($client['whatsapp'] ?? ''); }
    if ($k === 'store_name' && empty($cur['store_name'])) { return (string) ($client['name'] ?? ''); }
    return (string) ($cur[$k] ?? '');
};
$errFor = function (string $k) use ($errors): string { return isset($errors[$k]) ? '<div class="bad-txt">' . htmlspecialchars($errors[$k]) . '</div>' : ''; };
$blank = array_values(array_filter($expected, function ($k) use ($cur) { return trim((string) ($cur[$k] ?? '')) === ''; }));
$nav = 'clients';
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Store profile · <?= htmlspecialchars($subdomain) ?></title>
<style>
    :root {
        --ink:#1A1D27; --ink-2:#5B6270; --ink-3:#8A8F9A; --line:#E5E7F0; --bg:#F4F5F9;
        --brand:#4338CA; --brand-strong:#3730A3; --brand-soft:#EEF0FE; --ring:rgba(67,56,202,.14);
        --ok:#1B6B3C; --ok-soft:#E8F7EE; --warn:#93650A; --warn-soft:#FFF3DC; --bad:#9A2E24; --bad-soft:#FDECEC;
    }
    * { box-sizing:border-box; }
    body { margin:0; background:var(--bg); color:var(--ink); font-family:-apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif; font-size:14px; }
    .wrap { max-width:1120px; margin:0 auto; padding:22px 18px 60px; }
    h1 { font-size:20px; margin:0 0 4px; }
    .sub { margin:0; color:var(--ink-2); font-size:13px; }
    .panel { background:#fff; border:1px solid var(--line); border-radius:14px; padding:18px; margin-top:16px; box-shadow:0 1px 2px rgba(20,22,40,.04); }
    .grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px 18px; }
    .field { display:flex; flex-direction:column; min-width:0; }
    .field.w2 { grid-column:span 2; }
    .field.full { grid-column:1 / -1; }
    .g-head { grid-column:1 / -1; margin:12px 0 -4px; padding-top:16px; border-top:1px solid var(--line);
        font-size:11px; font-weight:800; letter-spacing:.09em; text-transform:uppercase; color:var(--brand-strong);
        display:flex; align-items:baseline; gap:10px; flex-wrap:wrap; }
    .g-head:first-child { margin-top:0; padding-top:0; border-top:0; }
    .g-head span { font-weight:600; letter-spacing:0; text-transform:none; font-size:11.5px; color:var(--ink-3); }
    .sp-live { font-size:11.5px; margin-top:5px; font-weight:600; min-height:0; }
    .sp-live.bad { color:var(--bad); }
    .sp-live.warn { color:var(--warn); }
    .field.sp-bad > input, .field.sp-bad > select, .field.sp-bad .ctl input { border-color:var(--bad); background:#FFFCFC; }
    .field.sp-bad > input:focus, .field.sp-bad > select:focus { box-shadow:0 0 0 4px rgba(154,46,36,.13); }
    .sp-note { font-size:11.5px; margin-top:5px; color:var(--ink-3); }
    .sp-note.ok { color:var(--ok); }
    .sp-note.warn { color:var(--warn); font-weight:600; }
    .sp-code { font-size:12px; margin-top:7px; color:var(--ink-3);
        font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; }
    .sp-code.hit { color:var(--brand-strong); font-weight:700; }
    .sp-code.miss { color:var(--warn); font-weight:700; }
    .mon { font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; letter-spacing:.05em; }
    #sp-stop { margin-top:14px; }
    @media (max-width:1020px) { .grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media (max-width:660px)  { .grid { grid-template-columns:1fr; } .field.w2 { grid-column:span 1; } }
    label { font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--ink-3); margin-bottom:6px; }
    input, select { width:100%; padding:10.5px 12px; border:1px solid #D8DBE6; border-radius:10px; font-size:14px; color:var(--ink); background:#FCFCFE; font-family:inherit; }
    input:focus, select:focus { outline:none; border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px var(--ring); }
    .hint { font-size:11.5px; color:var(--ink-3); margin-top:5px; }
    .bad-txt { font-size:11.5px; color:var(--bad); margin-top:5px; font-weight:600; }
    .chip { display:inline-block; font-size:11px; font-weight:800; letter-spacing:.06em; background:var(--brand-soft); color:var(--brand-strong); border-radius:6px; padding:3px 8px; }
    .bar-msg { border-radius:12px; padding:12px 14px; font-size:13px; margin-top:14px; border:1px solid; }
    .bar-msg.ok { background:var(--ok-soft); color:var(--ok); border-color:#C6E8D3; }
    .bar-msg.warn { background:var(--warn-soft); color:var(--warn); border-color:#F0DDB8; }
    .bar-msg.bad { background:var(--bad-soft); color:var(--bad); border-color:#F2CFCF; }
    .btn { display:inline-flex; align-items:center; gap:8px; border:0; background:var(--brand); color:#fff; font-weight:700; font-size:13.5px; padding:11px 16px; border-radius:10px; cursor:pointer; font-family:inherit; }
    .btn:hover { background:var(--brand-strong); }
    .back { font-size:13px; color:var(--brand-strong); text-decoration:none; }
    .back:hover { text-decoration:underline; }
    .logo-row { display:flex; align-items:center; gap:14px; }
    .logo-row img { width:60px; height:60px; object-fit:contain; border:1px solid var(--line); border-radius:10px; background:#fff; padding:4px; }
    .tick { display:flex; align-items:center; gap:8px; font-size:12.5px; text-transform:none; letter-spacing:0; color:var(--ink); font-weight:600; cursor:pointer; }
    .tick input { width:auto; }
    .todo { font-size:12.5px; color:var(--ink-2); }
    .todo b { color:var(--warn); }
</style></head><body>
<?php include __DIR__ . '/_nav.php'; ?>
<div class="wrap">
    <a class="back" href="/super-admin/clients.php">&larr; All clients</a>
    <div class="panel">
        <h1><?= htmlspecialchars((string) $client['name']) ?></h1>
        <p class="sub"><?= htmlspecialchars($subdomain) ?>.<?= htmlspecialchars($appDomain) ?>
            &nbsp;·&nbsp; status <?= htmlspecialchars((string) ($client['status'] ?? '?')) ?>
            &nbsp;·&nbsp; <span class="chip"><?= htmlspecialchars($val('store_code') ?: sp_store_code($subdomain, $id)) ?></span>
        </p>
        <?php if ($dbErr !== ''): ?><div class="bar-msg bad"><?= $dbErr ?></div>
        <?php elseif ($blank): ?><p class="todo">Not filled yet: <b><?= htmlspecialchars(implode(', ', $blank)) ?></b> — leaving any of these empty here writes nothing for it.</p><?php endif; ?>
        <?php if ($flash !== ''): ?><div class="bar-msg <?= $flashCls ?>"><?= $flash ?></div><?php endif; ?>
    </div>

    <?php if ($pdo !== null): ?>
    <form method="POST" class="panel" enctype="application/x-www-form-urlencoded">
        <input type="hidden" name="client_id" value="<?= $id ?>">
        <div class="grid" data-sproot>
            <div class="g-head">On the invoice<span>what the customer&rsquo;s bill header and GST printout use</span></div>
            <div class="field w2"><label for="f_name">Store name (on invoices)</label>
                <input id="f_name" name="store_name" maxlength="120" value="<?= htmlspecialchars($val('store_name')) ?>"><?= $errFor('store_name') ?></div>
            <div class="field"><label for="f_type">Store type</label>
                <select id="f_type" name="store_type"><option value="">— not set —</option>
                    <?php foreach (sp_types() as $t): $lab = ['retail' => 'Retail pharmacy (counter)', 'wholesale' => 'Wholesale / distributor',
                        'hybrid' => 'Retail + wholesale (hybrid)', 'hospital' => 'Hospital / institutional', 'echain' => 'E-pharmacy / chain outlet'][$t]; ?>
                    <option value="<?= $t ?>" <?= $val('store_type') === $t ? 'selected' : '' ?>><?= $lab ?></option>
                    <?php endforeach; ?></select><?= $errFor('store_type') ?></div>

            <div class="g-head">Where it is<span>address takes the full row; GST state code is read off the GSTIN below</span></div>
            <div class="field full"><label for="f_addr">Address</label>
                <input id="f_addr" name="address" maxlength="250" value="<?= htmlspecialchars($val('store_address')) ?>"><?= $errFor('store_address') ?></div>
            <div class="field"><label for="f_city">City</label>
                <input id="f_city" name="city" maxlength="60" value="<?= htmlspecialchars($val('store_city')) ?>"><?= $errFor('store_city') ?></div>
            <div class="field w2"><label for="f_state">State</label>
                <select id="f_state" name="state" data-sp="state"><option value="">— not set —</option>
                    <?php foreach (sp_state_names() as $sn): ?>
                    <option value="<?= htmlspecialchars($sn) ?>" <?= $val('store_state') === $sn ? 'selected' : '' ?>><?= htmlspecialchars($sn) ?></option>
                    <?php endforeach; ?></select>
                    <div class="sp-note" data-idle="Fills itself from a valid GSTIN."><?= $errFor('store_state') ?></div></div>

            <div class="g-head">Tax &amp; licensing<span>typed the way the certificate prints it — we store it in capitals</span></div>
            <div class="field w2"><label for="f_gstin">GSTIN</label>
                <input id="f_gstin" class="mon" name="gstin" maxlength="15" data-sp="gstin" autocapitalize="characters" value="<?= htmlspecialchars($val('store_gstin')) ?>" placeholder="10ABCDE1234F1Z5"><?= $errFor('store_gstin') ?></div>
            <div class="field"><label for="f_pan">PAN</label>
                <input id="f_pan" class="mon" name="pan" maxlength="10" data-sp="pan" autocapitalize="characters" value="<?= htmlspecialchars($val('store_pan')) ?>" placeholder="ABCDE1234F"><?= $errFor('store_pan') ?></div>
            <div class="field"><label for="f_dl20b">Drug licence 20B</label>
                <input id="f_dl20b" class="mon" name="dl20b" maxlength="20" data-sp="dl20b" autocapitalize="characters" value="<?= htmlspecialchars($val('store_dl20b')) ?>" placeholder="BR/20B/2024/1122"><?= $errFor('store_dl20b') ?></div>
            <div class="field"><label for="f_dl21b">Drug licence 21B</label>
                <input id="f_dl21b" class="mon" name="dl21b" maxlength="20" data-sp="dl21b" autocapitalize="characters" value="<?= htmlspecialchars($val('store_dl21b')) ?>" placeholder="wholesale licence"><?= $errFor('store_dl21b') ?></div>
            <div class="field"><label>GST state code</label>
                <div class="sp-code">GST state code appears here</div>
                <div class="hint">the first two digits of the GSTIN</div></div>

            <div class="g-head">Contact &amp; alerts<span>WhatsApp gets the stock alerts, so a working mobile number matters here</span></div>
            <div class="field"><label for="f_phone">Contact number</label>
                <input id="f_phone" name="contact_phone" maxlength="20" data-sp="phone" inputmode="tel" value="<?= htmlspecialchars($val('store_phone')) ?>" placeholder="0624-223XXXX"><?= $errFor('store_phone') ?></div>
            <div class="field"><label for="f_wa">WhatsApp number</label>
                <input id="f_wa" name="whatsapp" maxlength="20" data-sp="whatsapp" inputmode="tel" value="<?= htmlspecialchars($val('whatsapp')) ?>"><?= $errFor('whatsapp') ?></div>
            <div class="field"><label for="f_email">E-mail</label>
                <input id="f_email" name="email" type="email" maxlength="90" data-sp="email" value="<?= htmlspecialchars($val('store_email')) ?>" placeholder="store@example.in"><?= $errFor('store_email') ?></div>
            <div class="field full"><label>&nbsp;</label>
                <label class="tick"><input type="checkbox" id="f_same" name="wa_same" value="1"> Same number for WhatsApp</label>
                <div class="hint">Ticks itself when both already match.</div></div>

            <div class="g-head">Branding<span>this logo replaces the Optms Rx mark in that client&rsquo;s sidebar</span></div>
            <div class="field full">
                <label for="f_logo">Store logo</label>
                <div class="logo-row">
                    <?php $lg = $val('store_logo'); if ($lg !== ''): ?>
                    <img src="/<?= ltrim($lg, '/') ?>?v=<?= substr(md5($lg), 0, 8) ?>" alt="current logo">
                    <label class="tick"><input type="checkbox" name="logo_clear" value="1"> Remove this logo</label>
                    <?php else: ?><span class="hint">No logo yet.</span><?php endif; ?>
                </div>
                <div style="height:10px"></div>
                <input id="f_logo" type="file" accept="image/png,image/jpeg,image/webp">
                <input type="hidden" name="logo_data" id="f_logo_data" value="">
                <div class="hint" id="f_logo_hint">PNG, JPG or WebP · up to 400 KB. Replaces the Optms Rx mark in this client&rsquo;s sidebar.</div>
                <?= $errFor('store_logo') ?>
            </div>
        </div>
        <div class="bar-msg bad" id="sp-stop" hidden></div>
        <div style="margin-top:18px"><button class="btn" type="submit">Save store profile</button></div>
        <p class="hint">Saving here overwrites what the store owner typed, because you asked for it. Provisioning never does that.</p>
    </form>
    <?= function_exists('sp_form_js') ? sp_form_js() : '' ?>
    <script>
    (function () {
        var ph = document.getElementById('f_phone'), wa = document.getElementById('f_wa'), same = document.getElementById('f_same');
        if (ph && wa && ph.value && ph.value === wa.value) { same.checked = true; }
        same.addEventListener('change', function () { if (same.checked && wa.value) { ph.value = wa.value; } });
        wa.addEventListener('input', function () { if (same.checked) { ph.value = wa.value; } });
        var f = document.getElementById('f_logo'), data = document.getElementById('f_logo_data'), hint = document.getElementById('f_logo_hint');
        f.addEventListener('change', function () {
            var file = f.files && f.files[0]; data.value = '';
            if (!file) { hint.textContent = 'PNG, JPG or WebP · up to 400 KB.'; return; }
            if (!/^image\/(png|jpeg|webp)$/.test(file.type)) { hint.textContent = 'Not a PNG, JPG or WebP file.'; f.value = ''; return; }
            if (file.size > 400000) { hint.textContent = (file.size / 1024).toFixed(0) + ' KB — the limit is 400 KB.'; f.value = ''; return; }
            var rd = new FileReader();
            rd.onload = function () { data.value = String(rd.result || ''); hint.textContent = 'Will replace the current logo · ' + (file.size / 1024).toFixed(0) + ' KB'; };
            rd.readAsDataURL(file);
        });
    })();
    </script>
    <?php endif; ?>
</div>
</body></html>
