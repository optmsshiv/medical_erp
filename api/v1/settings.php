<?php
/* ---------------------------------------------------------------------------
 * api/v1/settings.php — FINAL settings API (deploy snapshot).
 * Adds on top of the stock settings API:
 *   GET  ?seed=preview                → default taxonomy presence (no writes)
 *   POST { "action": "seed-defaults" } → CoreSeeds::run() + SEED_DEFAULTS audit
 * Plain settings GET/POST behavior is unchanged. The seed library is loaded
 * only if uploaded; everything keeps working even before it lands on the server.
 * ------------------------------------------------------------------------- */
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__,2).'/core/GstDefault.php';
require dirname(__DIR__, 2) . '/core/Audit.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';   // requireLabel(): one rule, shared with the pages

$seedsLib = dirname(__DIR__, 2) . '/core/CoreSeeds.php';
if (is_file($seedsLib)) { require $seedsLib; }        // tolerate the seed library not being uploaded yet

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

$pdo = Tenant::db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Preview of the default taxonomy (nothing is written) — api/v1/settings.php?seed=preview
    if (($_GET['seed'] ?? '') === 'preview') {
        if (!class_exists('CoreSeeds')) {
            Json::error('Seed library missing on the server. Upload core/CoreSeeds.php and core/seeds/taxonomy.php.', 500);
        }
        $t = CoreSeeds::taxonomy();
        $catPresent = 0;
        foreach ($t['categories'] as $n) {
            if (Category::first('name', '=', (string) $n)) { $catPresent++; }
        }
        $mfgPresent = 0;
        foreach ($t['manufacturers'] as $n) {
            if (Manufacturer::first('name', '=', (string) $n)) { $mfgPresent++; }
        }
        Json::ok(['data' => [
            'categories_total'      => count($t['categories']),
            'categories_present'    => $catPresent,
            'manufacturers_total'   => count($t['manufacturers']),
            'manufacturers_present' => $mfgPresent,
        ]]);
    }

    $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
    $flat = [];
    foreach ($rows as $r) {
        $flat[$r['setting_key']] = $r['setting_value'];
    }
    Json::ok(['data' => $flat]);
}

/* ---------------------------------------------------------------------------
   R106 — RULES THE SERVER OWNS.
   Everything below used to live only in settings.php, which is not a defence: this
   endpoint upserted EVERY key the POST body carried (the loop at the bottom is a
   blind foreach), and it asks only for the 'Store Settings' matrix label. So any
   role that could open the Store tab — a Billing Clerk included — could rewrite
   store_type with one curl request and change this store's GST treatment and which
   billing screens it shows. `readonly` on an input stops a mouse, not a request.
   Three rules moved here:
     1. store_type / store_code are platform-owned: refused unless unchanged.
     2. fy_end is DERIVED from fy_start, never accepted. A year is a pair; only the
        start was ever asked for, so the end could drift from it in the database.
     3. the logo may be replaced or removed by the tenant — that is presentation,
        not identity — through an explicit action, using the super-admin's validator.
   ------------------------------------------------------------------------- */

/** Month names -> number. These are what the `settings` table stores, not integers. */
const ST_FY_MONTHS = ['January' => 1, 'February' => 2, 'March' => 3, 'April' => 4, 'May' => 5,
    'June' => 6, 'July' => 7, 'August' => 8, 'September' => 9, 'October' => 10,
    'November' => 11, 'December' => 12];

/** Keys the super-admin panel decides. The tenant UI shows them and never posts them. */
const ST_LOCKED_KEYS = ['store_type' => 'Store Type', 'store_code' => 'Store Code'];

/* R107 — ONE IDENTITY, SEVERAL TABS.
   tax_gstin / tax_pan / tax_home_state existed as their own editable settings, and nothing in the
   application ever read them: the invoice header takes store_gstin from bootstrap.php:200-208. So
   the Tax tab could hold a different GSTIN from the Store tab indefinitely. They are DERIVED from
   the store keys now, and the GST state code is stored next to them so every consumer reads the
   number the GSTIN implies. If a business ever genuinely needs a second GSTIN, that is a branch —
   a different store row — not a second copy of the same identity in one store's settings. */
const ST_MIRROR_KEYS = [
    'tax_gstin'      => 'store_gstin',
    'tax_pan'        => 'store_pan',
    'tax_home_state' => 'store_state',
];

/* Inverse of sp_gst_codes() in super-admin/actions/_profile.php, keyed on the exact spellings the
   state dropdown uses (IN_STATES in settings.php). Only states that dropdown offers are listed; the
   GSTIN itself always wins, this map is the fallback while no GSTIN is saved yet. */
$ST_STATE_CODES = [
    'Jammu and Kashmir' => '01', 'Himachal Pradesh' => '02', 'Punjab' => '03', 'Chandigarh' => '04',
    'Uttarakhand' => '05', 'Haryana' => '06', 'Delhi' => '07', 'Rajasthan' => '08',
    'Uttar Pradesh' => '09', 'Bihar' => '10', 'Sikkim' => '11', 'Arunachal Pradesh' => '12',
    'Nagaland' => '13', 'Manipur' => '14', 'Mizoram' => '15', 'Tripura' => '16', 'Meghalaya' => '17',
    'Assam' => '18', 'West Bengal' => '19', 'Jharkhand' => '20', 'Odisha' => '21',
    'Chhattisgarh' => '22', 'Madhya Pradesh' => '23', 'Gujarat' => '24', 'Maharashtra' => '27',
    'Karnataka' => '29', 'Goa' => '30', 'Lakshadweep' => '31', 'Kerala' => '32', 'Tamil Nadu' => '33',
    'Puducherry' => '34', 'Telangana' => '36', 'Andhra Pradesh' => '37', 'Ladakh' => '38',
];

/** Contact numbers arrive as '+91 6242231234', '0624-2231234' or '6242231234' depending on who
    typed them, and two tabs store the same WhatsApp number. Normalising to 10 digits here is what
    stops the Store tab and the POS tab disagreeing about one number. */
function st_norm_phone($v)
{
    $d = preg_replace('/\D+/', '', (string) $v);
    if (strlen($d) === 12 && strpos($d, '91') === 0) { $d = substr($d, 2); }
    if (strlen($d) === 11 && $d[0] === '0')          { $d = substr($d, 1); }
    return strlen($d) === 10 ? $d : trim((string) $v);
}

/** All settings of this tenant: one query, cached for the request. */
function st_flat(PDO $pdo): array
{
    static $flat = null;
    if ($flat === null) {
        $flat = [];
        try {
            foreach ($pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $r) {
                $flat[(string) $r['setting_key']] = (string) $r['setting_value'];
            }
        } catch (Throwable $e) {           /* no settings table: same answer as "empty tenant" */
            error_log('[settings-api] st_flat: ' . $e->getMessage());
        }
    }
    return $flat;
}

/** Write one key. Same upsert as the bulk loop, so no second dialect of SQL appears. */
function st_put(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
                   ON DUPLICATE KEY UPDATE setting_value = :v2')
        ->execute(['k' => $key, 'v' => $value, 'v2' => $value]);
}

/**
 * Name for this store's logo file: unique, and never edited by anyone.
 * NOT the subdomain — the app resolves tenants through middleware/tenant.php, which is not in
 * this workspace, so its subdomain spelling is something I cannot verify from here. DATABASE()
 * is the one identifier a tenant app always has. What the setting stores is the relative PATH,
 * so the file name never has to agree with whatever the super-admin chose for theirs.
 */
function st_logo_slug(PDO $pdo): string
{
    $db = '';
    try { $db = strtolower(trim((string) $pdo->query('SELECT DATABASE()')->fetchColumn())); } catch (Throwable $e) { }
    return preg_replace('/[^a-z0-9]/', '', $db);
}

/** The logo writer lives with provisioning so both layers apply one set of checks. */
function st_write_logo(string $root, string $slug, string $dataUrl, ?string &$err): ?string
{
    $lib = rtrim($root, '/') . '/super-admin/actions/_profile.php';
    if (!function_exists('sp_write_logo') && is_file($lib)) { require_once $lib; }
    if (function_exists('sp_write_logo')) { return sp_write_logo($root, $slug, $dataUrl, $err); }
    /* That file ships with the super-admin side. If a tenant was ever installed without it,
       this copy of the SAME checks keeps the tab working — a fallback for the validation only,
       never for the key names or the folder, which are agreed above and in _profile.php. */
    $err = null;
    $dataUrl = trim($dataUrl);
    if ($dataUrl === '') { $err = 'No image was received.'; return null; }
    if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#', $dataUrl, $m)) {
        $err = 'Logo must be a PNG, JPG or WebP image.'; return null;
    }
    $bin = base64_decode($m[2], true);
    if ($bin === false) { $err = 'Logo could not be decoded.'; return null; }
    if (strlen($bin) > 400000) {
        $err = 'Logo is larger than 400 KB (' . number_format(strlen($bin) / 1024) . ' KB).'; return null;
    }
    $isPng  = strncmp($bin, "\x89PNG\r\n\x1a\n", 8) === 0;
    $isJpg  = strncmp($bin, "\xFF\xD8\xFF", 3) === 0;
    $isWebp = strncmp($bin, 'RIFF', 4) === 0 && strncmp(substr($bin, 8, 4), 'WEBP', 4) === 0;
    if (!$isPng && !$isJpg && !$isWebp) {
        $err = 'That file is not actually an image, even though it claims to be.'; return null;
    }
    $ext = $isPng ? 'png' : ($isWebp ? 'webp' : 'jpg');
    $dir = rtrim($root, '/') . '/assets/uploads/logos';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        $err = 'The uploads/logos folder could not be created — check permissions on assets/uploads.'; return null;
    }
    if (file_put_contents($dir . '/' . $slug . '.' . $ext, $bin) === false) {
        $err = 'Could not write the logo file.'; return null;
    }
    foreach (['png', 'jpg', 'webp'] as $other) {          /* same rule as sp_write_logo: keep the new one */
        if ($other === $ext) { continue; }
        $stale = $dir . '/' . $slug . '.' . $other;
        if (is_file($stale)) { @unlink($stale); }
    }
    return 'assets/uploads/logos/' . $slug . '.' . $ext;
}

/**
 * Delete a logo file. $twins additionally removes every other extension of the same stem.
 *
 * A first draft swept twins unconditionally and the harness caught it: after a WebP replaced a
 * PNG, st_drop_logo($root, 'assets/uploads/logos/seedtest.png') deleted seedtest.webp too —
 * because the stem is the same — so the response pointed at a file that no longer existed and
 * the invoice printed no logo. Twin cleanup therefore belongs to the WRITER (which knows the
 * extension it just created and must not remove it) and to the explicit remove action, not to
 * a generic delete.
 */
function st_drop_logo(string $root, ?string $rel, bool $twins = false): void
{
    if ($rel === null || $rel === '' || strpos($rel, 'assets/uploads/logos/') !== 0) { return; }
    if (is_file(rtrim($root, '/') . '/' . $rel)) { @unlink(rtrim($root, '/') . '/' . $rel); }
    if (!$twins) { return; }
    $stem = preg_replace('/\.\w+$/', '', basename($rel));
    foreach (['png', 'jpg', 'webp'] as $ext) {
        $p = rtrim($root, '/') . '/assets/uploads/logos/' . $stem . '.' . $ext;
        if (is_file($p)) { @unlink($p); }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $group = $input['group'] ?? 'settings'; // just for the audit log label

    /* Each Settings tab is its own permission in the matrix (MenuGate::PAGES bundles them under
       settings.php with __ANY__, which opens the PAGE if any one is allowed). Writing must be
       gated per tab, not per page: being allowed Store Settings must not let a clerk save the
       invoice or tax sections. GET is deliberately NOT gated — purchase.php:227 and
       wholesale-billing.php:262 read store settings to print receipts. */
    $groupLabel = [
        'store'   => 'Store Settings',
        'invoice' => 'Invoice Settings',
        'tax'     => 'Tax Settings',
    ][$group] ?? 'Store Settings';
    MenuGate::requireLabel($groupLabel);
    if (array_key_exists('inv_retail_terms', $input)) {
        if ($group !== 'invoice' || !is_string($input['inv_retail_terms'])) Json::error('Retail terms must be saved through Invoice Settings.', 422);
        $n = function_exists('mb_strlen') ? mb_strlen($input['inv_retail_terms']) : strlen($input['inv_retail_terms']);
        if ($n > 4000) Json::error('Retail terms must not exceed 4,000 characters.', 422);
    }
    $gstReview=$input['gst_default_review']??null; unset($input['gst_default_review']);
    if ($group!=='tax' && (array_key_exists('tax_default_slab',$input) || array_key_exists('tax_default_enabled',$input))) Json::error('Default GST can only be changed through Tax Settings.',403);
    $action = $input['action'] ?? '';       // request an action instead of plain key-value saves
    unset($input['group'], $input['action']);

    /* ---- 1. platform-owned keys: refused out loud, so the failure is visible ---- */
    $cur = st_flat($pdo);
    foreach (ST_LOCKED_KEYS as $key => $label) {
        if (!array_key_exists($key, $input)) { continue; }
        $posted   = (string) $input[$key];
        $incoming = strtolower(trim($posted));
        $stored   = strtolower(trim((string) ($cur[$key] ?? '')));
        unset($input[$key]);
        /* A byte-equal echo of the stored value is not an attempt to change it: a browser still
           running the previous settings.php posts store_type on every save, and saving a note
           then must keep working. Anything else is a request to change a field no form offers. */
        if ($incoming === $stored) { continue; }
        Audit::log('SETTINGS_REFUSED', "{$label} write refused from the tenant app: posted '{$posted}', stored '{$stored}'");
        Json::error($label . ' is set by Optms Rx support and cannot be changed from Settings. '
            . ($stored === '' ? 'It has not been set for this store yet — ask them to set it.'
                              : 'Current value: ' . $cur[$key] . '.'), 422);
    }

    /* ---- 1b. mirrors: the identity lives once, in the store keys ---- */
    foreach (ST_MIRROR_KEYS as $dk => $src) {
        $incoming = trim((string) (isset($input[$dk]) ? $input[$dk] : (isset($cur[$src]) ? $cur[$src] : '')));
        $canon    = trim(isset($cur[$src]) ? $cur[$src] : '');
        unset($input[$dk]);
        if ($incoming !== '' && $canon !== '' && strcasecmp($incoming, $canon) !== 0) {
            Audit::log('SETTINGS_REFUSED', "$dk write refused: it mirrors $src ('" . $canon . "'), posted '" . $incoming . "'");
            Json::error(ucfirst(str_replace('_', ' ', $dk)) . ' always matches the Store Profile value (' . $canon
                . '). Change it on the Store Settings tab — one store, one GSTIN.', 422);
        }
    }
    $gstin = strtoupper(trim((string) (isset($input['store_gstin']) ? $input['store_gstin'] : (isset($cur['store_gstin']) ? $cur['store_gstin'] : ''))));
    $st    = trim((string) (isset($input['store_state']) ? $input['store_state'] : (isset($cur['store_state']) ? $cur['store_state'] : '')));
    $input['tax_gstin']      = $gstin;
    $input['tax_pan']        = strtoupper(trim((string) (isset($input['store_pan']) ? $input['store_pan'] : (isset($cur['store_pan']) ? $cur['store_pan'] : ''))));
    $input['tax_home_state'] = $st;
    $input['tax_state_code'] = (preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)
        ? substr($gstin, 0, 2) : (isset($ST_STATE_CODES[$st]) ? $ST_STATE_CODES[$st] : ''));

    /* ---- 1c. the new store fields, checked where they are read ---- */
    /* The page upper-cases GSTIN and PAN before posting, but a POST is not a browser: an import, a
       script or an older cached tab could store 'aaapb5050a'. A PAN printed in lower case on a GST
       acknowledgement is a real problem, so it is normalised here too. Only characters that can
       never belong are refused — a half-typed value must stay saveable. */
    foreach (['store_gstin' => 'GSTIN', 'store_pan' => 'PAN'] as $nk => $nn) {
        if (array_key_exists($nk, $input)) {
            $nv = strtoupper(preg_replace('/\s+/', '', (string) $input[$nk]));
            if ($nv !== '' && !preg_match('/^[A-Z0-9]+$/', $nv)) { Json::error($nn . ' uses letters and digits only — no spaces or punctuation.', 422); }
            $input[$nk] = $nv;
        }
    }
    if (array_key_exists('store_pincode', $input)) {
        $pin = preg_replace('/\s+/', '', (string) $input['store_pincode']);
        if ($pin !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pin)) { Json::error('PIN code is 6 digits and cannot start with 0.', 422); }
        $input['store_pincode'] = $pin;
    }
    if (array_key_exists('store_upi', $input)) {
        $upi = strtolower(preg_replace('/\s+/', '', (string) $input['store_upi']));
        if ($upi !== '' && !preg_match('/^[\w.\-]{2,}@[a-z0-9]{2,64}$/', $upi)) {
            Json::error('That UPI ID is not a valid VPA — it should look like shopname@bank.', 422);
        }
        $input['store_upi'] = $upi;
    }
    if (array_key_exists('store_upi_phone', $input)) { $input['store_upi_phone'] = st_norm_phone($input['store_upi_phone']); }
    if (array_key_exists('whatsapp', $input))       { $input['whatsapp'] = st_norm_phone($input['whatsapp']); }
    if (array_key_exists('store_whatsapp', $input)) { $input['store_whatsapp'] = st_norm_phone($input['store_whatsapp']); }
    /* 'whatsapp' (POS tab) and 'store_whatsapp' (Store tab) are the same fact; last write wins. */
    if (array_key_exists('store_whatsapp', $input) && !array_key_exists('whatsapp', $input)) {
        $input['whatsapp'] = $input['store_whatsapp'];
    } elseif (array_key_exists('whatsapp', $input) && !array_key_exists('store_whatsapp', $input)) {
        $input['store_whatsapp'] = $input['whatsapp'];
    }

    /* ---- 2. the financial year is a pair: start chosen here, end derived here ---- */
    if (array_key_exists('fy_start', $input)) {
        $startName = ucwords(strtolower(trim((string) $input['fy_start'])));
        if (!isset(ST_FY_MONTHS[$startName])) {
            Json::error('Financial year start must be a month name (e.g. April).', 422);
        }
        $endName = array_search((ST_FY_MONTHS[$startName] + 10) % 12 + 1, ST_FY_MONTHS, true);
        if (array_key_exists('fy_end', $input)
            && strtolower(trim((string) $input['fy_end'])) !== strtolower($endName)) {
            Json::error('A year that starts in ' . $startName . ' ends in ' . $endName
                . '. Only the start month is stored as a choice; the end is derived.', 422);
            }
        unset($input['fy_end']);
        $input['fy_start'] = $startName;
        $input['fy_end']   = $endName;   // stored, so no consumer recomputes it
    } elseif (array_key_exists('fy_end', $input)) {
        unset($input['fy_end']);
        Json::error('The financial year end is derived from its start — send the start month instead.', 422);
    }

    /* ---- 3. logo: presentation, which the tenant does own ---- */
    if ($action === 'logo' || $action === 'logo-remove') {
        $root = dirname(__DIR__, 2);
        $old  = (string) (st_flat($pdo)['store_logo'] ?? '');
        if ($action === 'logo-remove') {
            st_drop_logo($root, $old, true);
            st_put($pdo, 'store_logo', '');       // key stays, value clears: same rule as the admin page
            Audit::log('STORE_LOGO', 'Store logo removed (was ' . ($old ?: 'none') . ')');
            Json::ok(['store_logo' => '']);
        }
        $data = trim((string) ($input['logo'] ?? ''));
        unset($input['logo']);                    // never a settings row: the file is the value
        if ($data === '') { Json::error('No image was received — choose a file first.', 422); }
        $slug = st_logo_slug($pdo);
        if ($slug === '') {
            Json::error('Could not name the logo file: this store reports no database name.', 500);
        }
        $rel = st_write_logo($root, $slug, $data, $lerr);
        if ($rel === null) { Json::error($lerr, 422); }
        if ($old !== '' && $old !== $rel) { st_drop_logo($root, $old); }
        st_put($pdo, 'store_logo', $rel);
        Audit::log('STORE_LOGO', 'Store logo saved as ' . $rel);
        Json::ok(['store_logo' => $rel]);
    }

    // Load the default categories & manufacturers taxonomy into this tenant.
    // Idempotent: existing names are skipped, so it is safe to run any time.
    // Load the default categories & manufacturers taxonomy into this tenant.
    // Idempotent: existing names are skipped, so it is safe to run any time.
    if ($action === 'seed-defaults') {
        if (!class_exists('CoreSeeds')) {
            Json::error('Seed library missing on the server. Upload core/CoreSeeds.php and core/seeds/taxonomy.php.', 500);
        }
        $result = CoreSeeds::run();
        $c = $result['categories']; $m = $result['manufacturers'];
        Audit::log('SEED_DEFAULTS', "Default taxonomy loaded · categories +{$c['inserted']} ({$c['skipped']} present) · manufacturers +{$m['inserted']} ({$m['skipped']} present)");
        Json::ok(['data' => $result]);
    }

    $gstTransaction=false;
    if ($group==='tax' && (array_key_exists('tax_default_slab',$input) || array_key_exists('tax_default_enabled',$input))) {
        $proposed=(string)($input['tax_default_enabled']??'');
        if (!in_array($proposed,['0','1'],true)) Json::error('Refresh Tax Settings before saving the GST default.',422);
        $raw=trim((string)($input['tax_default_slab']??''));
        if (!preg_match('/^(0|3|5|12|18|28)%$/',$raw)) Json::error('Choose a valid default GST slab.',422);
        try {
            $pdo->beginTransaction(); $gstTransaction=true;
            $current=GstDefault::config($pdo,true);
            $changed=$current['enabled']!==($proposed==='1') || (($proposed==='1') && ($current['rate']===null || abs($current['rate']-(float)$raw)>0.000001));
            if ($changed) {
                // Lock the rows used for the impact review, preserving zero-percent overrides.
                $locked=$pdo->query('SELECT id FROM medicines WHERE gst_rate IS NULL FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
                $count=count($locked);
                if (!is_array($gstReview) || empty($gstReview['confirmed']) || !isset($gstReview['affected']) || (int)$gstReview['affected']!==$count || (bool)($gstReview['enabled']??false)!==$current['enabled'] || (($gstReview['rate']??null)===null ? $current['rate']!==null : ($current['rate']===null || abs((float)$gstReview['rate']-$current['rate'])>0.000001))) throw new DomainException('Default GST impact changed. Review the affected medicine count and confirm again.');
            }
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); Json::error($e instanceof DomainException ? $e->getMessage() : 'Unable to verify default GST impact.',422); }
    }
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = :v2'
    );
    try {
        foreach ($input as $key => $value) $stmt->execute(['k' => $key, 'v' => (string) $value, 'v2' => (string) $value]);
        if ($gstTransaction) $pdo->commit();
    } catch(Throwable $e) { if ($gstTransaction && $pdo->inTransaction()) $pdo->rollBack(); Json::error('Settings could not be saved.',503); }

    try { Audit::log('SETTINGS_UPDATE', ucfirst($group) . ' settings saved'); } catch(Throwable $e) { error_log('[settings audit] '.$e->getMessage()); }
    Json::ok();
}

Json::error('Method not allowed.', 405);
