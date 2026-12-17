<?php
/**
 * optms-selfcheck.php — browser-based deployment check, for hosts with no terminal.
 *
 * HOW TO USE
 *   1. upload this file NEXT TO settings.php (same folder as core/),
 *   2. open  https://YOURSUBDOMAIN.optms.co.in/optms-selfcheck.php   in your browser,
 *   3. read the table, then **delete the file** (step below) — it exposes your schema to
 *      anyone who finds the URL.
 *
 * It never writes anything: file reads, plus SELECT COUNT(*) queries. No login, no POST.
 * Every line prints what it actually found, and a check it could not run says so loudly
 * rather than looking like a pass.
 */
error_reporting(E_ALL & ~E_DEPRECATED);
header('Content-Type: text/html; charset=utf-8');

$root = __DIR__;
$pass = 0; $fail = 0; $warn = 0;

function row($ok, $label, $detail) {
    global $pass, $fail, $warn;                     /* global, not static: static made a function-local
                                                       copy, so the totals line always read 0 */
    if ($ok === true) { $pass++; $cls = 'ok'; $mark = 'PASS'; }
    elseif ($ok === false) { $fail++; $cls = 'bad'; $mark = 'FAIL'; }
    else { $warn++; $cls = 'warn'; $mark = 'CHECK'; }
    printf('<tr class="%s"><td class="m">%s</td><td>%s</td><td class="d">%s</td></tr>' . "\n",
        $cls, $mark, htmlspecialchars($label), htmlspecialchars((string) $detail));
}

/** read a file defensively: this is the whole point of the script */
function read_file_at($p) { return is_file($p) ? (string) file_get_contents($p) : null; }

/** find .env wherever the app keeps it (name/location differ between installs) */
function find_env($root) {
    foreach ([$root . '/.env', $root . '/../.env', dirname($root) . '/.env'] as $p) {
        if (is_file($p)) { return $p; }
    }
    return null;
}
function parse_env($path) {
    $out = [];
    foreach (preg_split('/\r?\n/', read_file_at($path)) as $l) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/i', $l, $m)) {
            $out[$m[1]] = trim(trim($m[2]), "\"'");
        }
    }
    return $out;
}
?>
<!doctype html><html><head><meta charset="utf-8"><title>OPTMS deployment check</title>
<style>
 body{font:14px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;background:#F6F7FB;color:#1A1D27;margin:24px}
 h1{font-size:19px;margin:0 0 4px} h2{font-size:14px;margin:22px 0 6px;color:#5B6270;text-transform:uppercase;letter-spacing:.04em}
 .sub{color:#5B6270;margin:0 0 14px} table{border-collapse:collapse;width:100%;background:#fff;box-shadow:0 1px 3px rgba(20,24,40,.08)}
 td{padding:7px 10px;border-bottom:1px solid #E5E7F0;vertical-align:top}
 .m{font-weight:700;width:64px} .d{color:#41465B;font-family:ui-monospace,Menlo,monospace;font-size:12px;word-break:break-all}
 tr.ok .m{color:#0F7A44} tr.bad .m{color:#B3261E} tr.warn .m{color:#8A6100}
 tr.ok{background:#F3FBF6} tr.bad{background:#FDF4F3} tr.warn{background:#FFFBF0}
 .sum{margin:14px 0;font-weight:600} code{background:#EEF0F7;padding:1px 5px;border-radius:4px}
 .note{background:#fff;border-left:3px solid #4A5BF7;padding:10px 14px;margin:14px 0;max-width:960px}
</style></head><body>
<h1>OPTMS deployment check</h1>
<p class="sub">File <code><?= htmlspecialchars($_SERVER['SCRIPT_NAME']) ?></code> · folder <code><?= htmlspecialchars($root) ?></code> · <?= htmlspecialchars(date('Y-m-d H:i T')) ?></p>

<h2>1 · Role matrix in settings.php (the 46-item change)</h2>
<table><tr><td class="m">Mark</td><td>What it checks</td><td class="d">What it found</td></tr>
<?php
$settings = read_file_at($root . '/settings.php');
if ($settings === null) {
    row(null, 'settings.php readable', 'NOT FOUND next to this file — upload this script into the app root, not a subfolder.');
} else {
    row(md5($settings) === '1aee4a90f6f59b2310ac914eac9cbfb3', 'settings.php md5', 'md5 ' . md5($settings) . ' (the copy built in this workspace was 1aee4a90…)');
    $m = [];
    $n = preg_match("/group:\s*'Administration',\s*items:\s*\[([^\]]*)\]/", $settings, $m)
        ? preg_match_all("/'([^']+)'/", $m[1], $t) : 0;   /* preg_match_all returns the count itself */
    row($n === 9, 'Administration group item count', $n . ' items (want 9)');
    $hasNew = strpos($settings, "'WhatsApp', 'Offline Billing'") !== false;
    row($hasNew, 'the two new labels present', $hasNew ? 'found in the Administration group' : 'NOT found - this is the pre-R84 file');
    row(strpos($settings, 'Saving applies the matrix to each role') === false, 'info paragraph removed', strpos($settings, 'Saving applies the matrix') === false ? 'gone, as requested' : 'still present');
}
$gate = read_file_at($root . '/core/MenuGate.php');
if ($gate === null) {
    row(null, 'core/MenuGate.php readable', 'NOT FOUND — this file is what every page loads (settings.php-adjacent pages require ./core/MenuGate.php).');
} else {
    row(md5($gate) === 'dabfc3f49400729469dfd4f2f42bcd53', 'core/MenuGate.php md5', 'md5 ' . md5($gate) . ' (built copy: dabfc3f4…)');
    row((bool) preg_match("/'whatsapp\.php'\s*=>\s*\[\s*'WhatsApp'/", $gate), 'whatsapp.php gated on its OWN label',
        preg_match("/'whatsapp\.php'\s*=>\s*\[[^\n]*/", $gate, $g) ? trim($g[0]) : 'line not found at all');
    row((bool) preg_match("/'offline-admin\.php'\s*=>\s*\[\s*'Offline Billing'/", $gate), 'offline-admin.php gated on its OWN label',
        preg_match("/'offline-admin\.php'\s*=>\s*\[[^\n]*/", $gate, $g) ? trim($g[0]) : 'line not found at all');
    row(strpos($gate, "=> ['Store Settings', ['menu_whatsapp']]") === false, 'no stale Store Settings mapping left',
        strpos($gate, "['Store Settings', ['menu_whatsapp']]") === false ? 'clean' : 'OLD LINE STILL DEPLOYED — the two checkboxes will do nothing');
}
?>
</table>

<h2>2 · The matrix as stored in THIS tenant's database</h2>
<table><tr><td class="m">Mark</td><td>What it checks</td><td class="d">What it found</td></tr>
<?php
$envPath = find_env($root);
$env = $envPath ? parse_env($envPath) : [];
$cred = [
    'dbname' => $env['DB_NAME'] ?? $env['DATABASE_NAME'] ?? getenv('DB_NAME') ?: '',
    'user'   => $env['DB_USER'] ?? getenv('DB_USER') ?: '',
    'pass'   => $env['DB_PASS'] ?? getenv('DB_PASS') ?: '',
    'host'   => $env['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost',
];
row($envPath !== null, '.env located', $envPath ?: 'not at ./../. or ./../.env — DB checks below may be skipped');
if ($cred['dbname'] === '' || $cred['user'] === '') {
    row(null, 'database reachable', 'could not determine DB_NAME/DB_USER from .env or getenv(). Set them, or run these queries in phpMyAdmin instead — the SQL is in new-client-check.sql.');
} else {
    try {
        $dsn = strpos($cred['host'], ':') === 0
             ? 'mysql:unix_socket=' . $cred['host'] . ';dbname=' . $cred['dbname']
             : 'mysql:host=' . $cred['host'] . ';dbname=' . $cred['dbname'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $cred['user'], $cred['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        row(true, 'connected', $cred['host'] . ' / ' . $cred['dbname']);
        $rp = (int) $pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn();
        $md = (int) $pdo->query('SELECT COUNT(DISTINCT module) FROM role_permissions')->fetchColumn();
        row($rp === 230, 'role_permissions rows', $rp . ' (want 230 = 5 roles x 46 modules)');
        row($md === 46, 'distinct modules', $md . ' (want 46)');
        foreach (['WhatsApp', 'Offline Billing'] as $mod) {
            $c = (int) $pdo->query('SELECT COUNT(*) FROM role_permissions WHERE module=' . $pdo->quote($mod))->fetchColumn();
            row($c === 5, $mod . ' rows', $c . ' (want 5 — one per role; 0 means the old template is still applied here)');
        }
        $nl = (int) $pdo->query('SELECT COUNT(*) FROM role_permissions WHERE role_id IS NULL')->fetchColumn();
        row($nl === 0, 'rows missing role_id', $nl . ' (want 0)');
        $tb = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
        $vw = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn();
        row($tb === 40, 'base tables', $tb . ' (want 40)');
        row($vw === 10, 'views', $vw . ' (want 10)');
        $orph = (int) $pdo->query('SELECT COUNT(*) FROM role_permissions WHERE role NOT IN (SELECT slug FROM roles)')->fetchColumn();
        row($orph === 0, 'matrix rows for unknown roles', $orph . ' (want 0 — anything above 0 is a stale/renamed role)');
        $bare = $pdo->query("SELECT id, role, IF(TRIM(role)='', '(empty)', role) shown FROM users WHERE role IS NULL OR TRIM(role)='' OR LOWER(TRIM(role)) NOT IN ('owner / admin','owner_admin','admin','pharmacist','billing clerk','billing_clerk','purchase manager','purchase_manager','staff') LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
        row(count($bare) === 0, 'users with blank/unknown role', count($bare) === 0 ? 'none' : implode(', ', array_map(fn($r) => '#' . $r['id'] . ' "' . $r['shown'] . '"', $bare)) . '  <- a role outside the five has NO matrix rows, and MenuGate lets an unconfigured role through; tick it in Settings or set role=staff');
        $adm = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE LOWER(role) LIKE '%owner%' OR LOWER(role) LIKE '%admin%'")->fetchColumn();
        row($adm >= 1, 'an owner exists', $adm . ' owner-shaped user row(s) — with 0, any blank role is treated as privileged by design');
    } catch (Throwable $e) {
        row(false, 'database reachable', $e->getMessage());
    }
}
?>
</table>

<h2>3 · .env values that changed behaviour recently</h2>
<table><tr><td class="m">Mark</td><td>What it checks</td><td class="d">What it found</td></tr>
<?php
$cp = $env['CPANEL_HOST'] ?? '';
row($cp === '' ? null : (stripos($cp, 'rx.') === false), 'CPANEL_HOST', $cp === '' ? 'not in .env' : $cp . (stripos($cp, 'rx.') !== false ? '  <- a store code, not a panel host: provisioning will fail to resolve it' : ''));
row(($env['APP_DOMAIN'] ?? '') !== '', 'APP_DOMAIN', $env['APP_DOMAIN'] ?? 'missing (provisioning falls back to optms.co.in)');
$k = $env['SUPER_ADMIN_KEY'] ?? '';
row(strlen($k) >= 24, 'SUPER_ADMIN_KEY length', $k === '' ? 'not set (login fails closed, portal unusable)' : strlen($k) . ' chars' . (strlen($k) < 24 ? '  <- short and guessable; the login page has no rate limit' : ''));
row(strlen($k) >= 24, 'SUPER_ADMIN_KEY not trivial', $k === '' ? '—' : (preg_match('/^[0-9]{1,8}$/', $k) ? 'ALL DIGITS — brute-forceable' : 'mixed enough'));
row(!isset($env['LOCAL_DEV_SUBDOMAIN']) || $env['LOCAL_DEV_SUBDOMAIN'] === '', 'LOCAL_DEV_SUBDOMAIN', ($env['LOCAL_DEV_SUBDOMAIN'] ?? '') === '' ? 'empty, correct for live' : 'SET TO "' . $env['LOCAL_DEV_SUBDOMAIN'] . '" — on live every unresolved host inherits that tenant');
?>
</table>

<div class="note">
  <b>Then delete this file.</b> cPanel &gt; File Manager &gt; right-click <code>optms-selfcheck.php</code> &gt; Delete.
  Anything that reports your schema and env key lengths to a browser must not stay public.
  <br><br><b>When there is no terminal:</b> cPanel &gt; File Manager has a search box (top bar) and
  Code Editor (right-click &gt; Edit or Code Edit) — that replaces <code>grep</code> for reading a file.
  Namecheap shared plans usually <i>do</i> include a Terminal icon; if yours is missing it was never
  enabled for the plan rather than unavailable.
</div>
<p class="sum">Totals: <?= $pass ?> pass · <?= $fail ?> fail · <?= $warn ?> need-your-eyes</p>
</body></html>
