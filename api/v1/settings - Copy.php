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

/** Keys the MedFra super-admin decides. The tenant UI shows them and never posts them. */
const ST_LOCKED_KEYS = ['store_type' => 'Store Type', 'store_code' => 'Store Code'];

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
        Json::error($label . ' is set by your MedFra administrator and cannot be changed from Settings. '
            . ($stored === '' ? 'It has not been set for this store yet — ask them to set it.'
                              : 'Current value: ' . $cur[$key] . '.'), 422);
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

    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = :v2'
    );
    foreach ($input as $key => $value) {
        $stmt->execute(['k' => $key, 'v' => (string) $value, 'v2' => (string) $value]);
    }

    Audit::log('SETTINGS_UPDATE', ucfirst($group) . ' settings saved');
    Json::ok();
}

Json::error('Method not allowed.', 405);
