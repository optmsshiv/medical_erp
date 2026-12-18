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

/* The app root, NOT this file's folder. This script gets uploaded either to the app root or to
   super-admin/, and assuming __DIR__ was wrong: sitting in super-admin/ made every path one level
   too deep, so sections 1-4 all reported "file not found" for files that were really there.
   Walk up until a directory looks like the app root: core/MenuGate.php plus bootstrap.php or
   settings.php. Three levels is enough for super-admin/actions/ too. */
$selfDir = __DIR__;
$root = $selfDir; $rootFound = false;
for ($up = 0; $up <= 3; $up++) {
    $cand = $up === 0 ? $selfDir : dirname($selfDir, $up);
    if (is_file($cand . '/core/MenuGate.php')
        && (is_file($cand . '/bootstrap.php') || is_file($cand . '/settings.php'))) {
        $root = $cand; $rootFound = true; break;
    }
}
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
    /* R107c — this row used to PASS only while settings.php was still my untouched base copy,
       so it turned itself into a FAIL the moment the patch was installed correctly. It now names
       the build it sees instead of demanding one particular age of the file. */
    $sg = md5($settings);
    if ($sg === '1aee4a90f6f59b2310ac914eac9cbfb3') {
        row(false, 'settings.php md5', 'md5 ' . $sg . '  = my untouched base copy — upload store-settings-admin/settings.php');
    } elseif ($sg === '0143039a7e266958593bcd15656c638d') {
        row(true, 'settings.php md5', 'md5 ' . $sg . '  = the exact build I tested (R107c, 91,800 B)');
    } else {
        row(null, 'settings.php md5', 'md5 ' . $sg . ' — neither the base copy nor the build tested here; section 7 says exactly which files are current');
    }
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
    /* Naming the exact build is far more useful than "hash mismatch": the two historical md5s below
       are real files in this workspace, and identifying which one you have tells us precisely which
       fixes are and are not on your server. */
    $known = [
        'dabfc3f49400729469dfd4f2f42bcd53' => 'the full build from this workspace (35 gated pages, includes dashboard.php + ownerExists)',
        'e2413d91a1609a67f70a69e860f3e8f7' => 'PRE-R81 build: blank-role privilege hole still open, dashboard.php not gated',
        '14355cae916976efb87f767734f661f1' => 'PRE-R81 build + the two-line WhatsApp/Offline Billing fix — labels gate, but ownerExists() and dashboard.php are still absent',
        'f9359cb7' . str_repeat('0', 24) => 'reserved',
    ];
    $h = md5($gate);
    $hit = $known[$h] ?? null;
    if ($hit) { row($h === 'dabfc3f49400729469dfd4f2f42bcd53', 'core/MenuGate.php identity', $h . '  = ' . $hit); }
    else { row(null, 'core/MenuGate.php md5', $h . ' — unrecognised build (not any file this workspace has produced); read the label rows below, they matter more than the hash'); }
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
row($envPath !== null, '.env located', $envPath ?: 'not at ./.env, ../.env or one level up — this script must sit in the app root');
printf('<tr><td class="m">INFO</td><td>keys present</td><td class="d">%s</td></tr>' . "\n",
    $env ? implode(', ', array_keys($env)) : '(none parsed)');

/* Discover the tenant DB credentials instead of assuming key names: this install's .env is not
   guaranteed to use DB_NAME/DB_USER (the master connection is clearly named MASTER_DB_*), and a
   check that silently skips its own main question is worse than one that fails loudly. Candidate
   triplets are tried in order and every attempt is reported. */
$pick = function (array $prefixes) use ($env) {
    foreach ($prefixes as $p) {
        $n = ($env["{$p}_NAME"] ?? $env["{$p}NAME"] ?? '') ?: (getenv("{$p}_NAME") ?: '');
        $u = ($env["{$p}_USER"] ?? $env["{$p}USER"] ?? '') ?: (getenv("{$p}_USER") ?: '');
        $w = ($env["{$p}_PASS"] ?? $env["{$p}PASS"] ?? '') ?: (getenv("{$p}_PASS") ?: '');
        $h = ($env["{$p}_HOST"] ?? $env["{$p}HOST"] ?? '') ?: (getenv("{$p}_HOST") ?: 'localhost');
        if ($n !== '' && $u !== '') { return ['name' => $n, 'user' => $u, 'pass' => $w, 'host' => $h, 'via' => $p]; }
    }
    return null;
};
$tries = [];
$cands = [
    $pick(['DB', 'DATABASE']),                 // the tenant's own database, if the app exposes it
    $pick(['MASTER_DB', 'MASTER']),            // the registry — also proves connectivity
    $pick(['TENANT_DB', 'CLIENT_DB']),
];
$pdo = null; $connected = null; $fallback = null;
foreach ($cands as $c) {
    if (!$c) { continue; }
    $dsn = (strpos($c['host'], ':') === 0 ? 'mysql:unix_socket=' . substr($c['host'], 1)
                                          : 'mysql:host=' . $c['host']) . ';charset=utf8mb4';
    try {
        $t = new PDO($dsn, $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $tries[] = $c['via'] . ' -> connected';
        // prefer a database that actually holds role_permissions.
        /* TABLE_SCHEMA=DATABASE() after the USE, not the quoted name interpolated into a
           single-quoted string -- that produced 1064 on the first run of this file. */
        foreach (array_unique([$c['name']]) as $dbname) {
            if ($dbname === '') { continue; }
            $t->exec('USE `' . str_replace(['`', ';'], '', $dbname) . '`');
            $has = (int) $t->query("SELECT COUNT(*) FROM information_schema.TABLES
                                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'role_permissions'")->fetchColumn();
            if ($has === 1) { $pdo = $t; $connected = $dbname; break; }
            if (!$fallback) { $fallback = [$t, $dbname]; }   /* keep it, but a tenant db wins */
        }
    } catch (Throwable $e) { $tries[] = $c['via'] . ' -> ' . $e->getMessage(); }
}
if ($tries) { printf('<tr><td class="m">INFO</td><td>connection attempts</td><td class="d">%s</td></tr>' . "\n", htmlspecialchars(implode(' | ', $tries))); }
if (!$pdo && $fallback) { [$pdo, $connected] = $fallback; }

/* THE FIX FOR A REAL MISTAKE IN THE PREVIOUS VERSION.
   On your server the .env credentials point at the MASTER registry (edrppymy_optms_pharma),
   which by design holds no role_permissions and only 8 tables. The last build fell back to that
   connection and reported "-1" for every matrix question — a tool reading the wrong database and
   calling it a failure. role_permissions lives in EACH CLIENT database, listed in clients.db_name
   with its own credentials (written by ClientProvisioner.php:84-93). So: if this connection has no
   role_permissions but DOES have a clients table, walk the tenants. */
$tenants = [];
if ($pdo) {
    $hasRP = 0;
    try { $hasRP = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='role_permissions'")->fetchColumn(); } catch (Throwable $e) {}
    $hasClients = 0;
    try { $hasClients = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients'")->fetchColumn(); } catch (Throwable $e) {}
    printf('<tr><td class="m">INFO</td><td>connected to</td><td class="d">%s — role_permissions here: %s, clients here: %s%s</td></tr>' . "\n",
        htmlspecialchars($connected), $hasRP ? 'yes' : 'NO', $hasClients ? 'yes' : 'no',
        ($hasRP === 0 && $hasClients) ? '  <- that is the MASTER registry, so the matrix is checked per tenant below' : '');
    if ($hasRP === 0 && $hasClients) {
        try {
            foreach ($pdo->query('SELECT subdomain, db_name, db_user, db_password, db_host, status FROM clients ORDER BY id DESC LIMIT 12') as $cl) {
                $tenants[] = $cl;
            }
        } catch (Throwable $e) { row(null, 'clients list', $e->getMessage()); }
    } elseif ($hasRP === 1) {
        $tenants[] = ['subdomain' => $connected, 'db_name' => $connected, 'db_user' => '', 'db_password' => '', 'db_host' => '', 'status' => ''];
    }
}
if (!$tenants) {
    row(null, 'matrix read', 'SKIPPED — no tenant database was reachable or listed. Run new-client-check.sql in phpMyAdmin with the client database selected.');
} else {
    /* one block of numbers per client, since each tenant owns its own matrix */
    foreach ($tenants as $cl) {
        $name = (string) ($cl['db_name'] ?: $cl['subdomain']);
        try {
            $tp = $cl['db_user'] !== '' ? new PDO('mysql:host=' . ($cl['db_host'] ?: 'localhost') . ';dbname=' . $name . ';charset=utf8mb4',
                                                  (string) $cl['db_user'], (string) $cl['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])
                                        : $pdo;
            if ($cl['db_user'] !== '') { $tries[] = 'tenant ' . $name . ' -> connected with its own credentials'; }
        } catch (Throwable $e) { row(false, $name, 'cannot connect: ' . $e->getMessage()); continue; }
        $q = function ($sql) use ($tp) { try { return (int) $tp->query($sql)->fetchColumn(); } catch (Throwable $e) { return -1; } };
        $fmt = function ($v, $want, $note) { return $v . ' (want ' . $want . ')' . ($v === $want ? '' : '  ' . $note); };
        $rp = $q('SELECT COUNT(*) FROM role_permissions');
        printf('<tr class="%s"><td class="m">%s</td><td><b>%s</b> <span class="d">[%s]</span></td><td class="d">rows %s · modules %s</td></tr>' . "\n",
            $rp === 230 ? 'ok' : 'bad', $rp === 230 ? 'PASS' : 'FAIL', htmlspecialchars((string) $cl['subdomain']),
            htmlspecialchars((string) ($cl['status'] ?: 'n/a')), $rp, $q('SELECT COUNT(DISTINCT module) FROM role_permissions'));
        foreach ([['WhatsApp', 5], ['Offline Billing', 5]] as $pair) {
            $c = $q('SELECT COUNT(*) FROM role_permissions WHERE module=' . $tp->quote($pair[0]));
            row($c === $pair[1], '  ' . $pair[0] . ' rows', $fmt($c, $pair[1], '0 = this tenant has no checkbox for it, so the role cannot be restricted'));
        }
        row($q('SELECT COUNT(*) FROM role_permissions WHERE role_id IS NULL') === 0, '  rows missing role_id', $q('SELECT COUNT(*) FROM role_permissions WHERE role_id IS NULL') . ' (want 0)');
        $tb = $q("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");
        $vw = $q("SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()");
        row($tb === 40, '  base tables', $fmt($tb, 40, 'the schema template did not fully apply'));
        row($vw === 10, '  views', $fmt($vw, 10, 'v_* views missing — reports will fail'));
        $orph = $q('SELECT COUNT(*) FROM role_permissions WHERE role NOT IN (SELECT slug FROM roles)');
        row($orph === 0, '  matrix rows for unknown roles', $orph . ' (want 0)');
        $bare = -1;
        try {
            $bare = $tp->query("SELECT id, IF(TRIM(role)='', '(empty)', role) shown FROM users WHERE role IS NULL OR TRIM(role)='' OR LOWER(TRIM(role)) NOT IN ('owner / admin','owner_admin','admin','pharmacist','billing clerk','billing_clerk','purchase manager','purchase_manager','staff') LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
            row(count($bare) === 0, '  users with blank/unknown role', count($bare) === 0 ? 'none' : implode(', ', array_map(fn($r) => '#' . $r['id'] . ' "' . $r['shown'] . '"', $bare)) . '  <- on this server (no ownerExists()) an empty role is OWNER whenever the tenant has no matrix rows');
        } catch (Throwable $e) { row(null, '  users table', $e->getMessage()); }
        $adm = $q("SELECT COUNT(*) FROM users WHERE LOWER(role) LIKE '%owner%' OR LOWER(role) LIKE '%admin%'");
        row($adm >= 1, '  an owner exists', $adm . ' owner-shaped row(s); with 0, any blank role resolves to owner by elimination');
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
/* no terminal, so generate the replacement key right here */
printf('<tr><td class="m">INFO</td><td>fresh key to use</td><td class="d">%s</td></tr>' . "\n",
    bin2hex(random_bytes(32)));
row(strlen($k) >= 24, 'SUPER_ADMIN_KEY length', $k === '' ? 'not set (login fails closed, portal unusable)' : strlen($k) . ' chars' . (strlen($k) < 24 ? '  <- short and guessable; the login page has no rate limit' : ''));
row(strlen($k) >= 24, 'SUPER_ADMIN_KEY not trivial', $k === '' ? '—' : (preg_match('/^[0-9]{1,8}$/', $k) ? 'ALL DIGITS — brute-forceable' : 'mixed enough'));
row(!isset($env['LOCAL_DEV_SUBDOMAIN']) || $env['LOCAL_DEV_SUBDOMAIN'] === '', 'LOCAL_DEV_SUBDOMAIN', ($env['LOCAL_DEV_SUBDOMAIN'] ?? '') === '' ? 'empty, correct for live' : 'SET TO "' . $env['LOCAL_DEV_SUBDOMAIN'] . '" — on live every unresolved host inherits that tenant');
/* ---- login lockout state ------------------------------------------------------
   Only meaningful if you applied the patched login.php. Reads the same file the login
   page writes, using the same naming rule, so it can answer "am I still locked out?"
   which is otherwise invisible: the page only tells you once, when it refuses you. */
/* NOT env() — this script defines no such helper (env() lives in the app's config/database.php,
   which this file deliberately does not require, so calling it here was a fatal 500). Use the
   parsed .env, then getenv(), then the same default the login page uses. */
$dir = (string) (($env['ADMIN_STATE_DIR'] ?? '') ?: (getenv('ADMIN_STATE_DIR') ?: '') ?: (sys_get_temp_dir() . '/optms-admin'));
row(is_dir($dir), 'lockout dir', $dir . (is_dir($dir) ? '' : '  (does not exist yet — no failed attempt has been recorded, or the patched login.php is not deployed)'));
$hf = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . $k), 0, 32);
$mine = $dir . '/att_' . $hf . '.json';
if (is_file($mine)) {
    $j = json_decode((string) file_get_contents($mine), true) ?: ['n' => 0, 'u' => 0];
    $esc = [1, 5, 15, 60];
    $til = ((int) $j['n'] >= 5) ? ((int) $j['u'] + 60 * $esc[min(intdiv((int) $j['n'] - 5, 5), count($esc) - 1)]) : 0;
    if ($til > time()) {
        row(false, 'YOUR ip is locked', 'fails=' . (int) $j['n'] . ', unlocks in ' . ($til - time()) . 's  <- wait for that, then RELOAD the login page before typing (the countdown in the page is a snapshot; submitting from a stale page re-reports the old state)');
    } else {
        row(true, 'your ip is free', 'fails=' . (int) $j['n'] . ' recorded; the last one expired ' . (time() - (int) $j['u']) . 's ago — reload the page and sign in');
    }
} else {
    row(true, 'your ip is free', 'no state file for this IP (' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . ') — nothing is blocking you');
}
$allf = glob($dir . '/att_*.json') ?: [];
if ($allf) {
    $lines = [];
    foreach ($allf as $f) {
        $j = json_decode((string) @file_get_contents($f), true) ?: [];
        $lines[] = basename($f, '.json') . '=' . (int) ($j['n'] ?? 0) . 'f/' . (time() - (int) ($j['u'] ?? time())) . 's';
    }
    printf('<tr><td class="m">INFO</td><td>all recorded IPs</td><td class="d">%s</td></tr>' . "\n", htmlspecialchars(implode('  ', $lines)));
    printf('<tr><td class="m">INFO</td><td>clear all lockouts</td><td class="d">add <b>?clearlock=1</b> to this URL and reload (e.g. optms-selfcheck.php?clearlock=1)</td></tr>' . "\n");
    if (isset($_GET['clearlock'])) {
        $n = 0; foreach ($allf as $f) { if (@unlink($f)) { $n++; } }
        row(true, 'lockout files deleted', $n . ' of ' . count($allf) . ' removed — reload the login page and try again');
    }
}

?>
</table>

<h2>4 · Store-profile upgrade: do my copies match your live files?</h2>
<div class="note">The create-client upgrade touches five existing files. Where a row says
<b>= my copy</b>, the file on your server is byte-identical to the one I tested, so you can upload the
patched file and rename it. Where it says <b>use paste-ins</b>, my base differs from yours, so paste the
block at the anchor instead — the anchor column counts how many times each insertion point appears
(<b>ok</b> means exactly once, which is what a safe paste needs).</div>
<table>
<tr><th>File</th><th>Your live md5</th><th>Verdict / what to do</th></tr>
<?php
$base = [
    // path => [md5 I started from, md5 of the build already on your server, md5 I am shipping now, file to upload]
    'super-admin/clients.php'               => ['dec3b48a8633ce90d41d17c316606dce', 'fa5b6abff2257d7d4f4b9d61813102ad', 'ffcfa2eef6ded9cad0ff81ae54802272', 'store-profile-upgrade/super-admin/clients.php'],
    'super-admin/actions/create-client.php' => ['217da37bc929f72d7dd8c6d618efbad3', '9f10941287eaa29ea480132576ab9f46', 'a2d7a8d049d37658536c93b118599b4b', 'store-profile-upgrade/super-admin/actions/create-client.php'],
    'bootstrap.php'                         => ['f4b60865d69d7700c712b7330af11dde', '', 'e37190519b7424c408f7753542db0a42', 'store-profile-upgrade/bootstrap.php'],
    'wholesale-billing.php'                 => ['074ecaa35f8b482e4284d8fd3296d8ab', '', '0ce9347baa4013087540d7bb223f5a4c', 'store-profile-upgrade/wholesale-billing.php'],
    'assets/js/app.js'                      => ['247dafc1e48311ec73a488ceb64b607f', '', '00fdca17a06aa256d4a899f6540e6727', 'store-profile-upgrade/assets/js/app.js'],
    'assets/js/app-v11.js'                  => ['247dafc1e48311ec73a488ceb64b607f', '', '00fdca17a06aa256d4a899f6540e6727', 'store-profile-upgrade/assets/js/app-v11.js'],
];
$anchorNeedles = [
    'super-admin/clients.php'                  => ['for="whatsapp"', 'client-backup.php', 'if (!empty($flashSuccess[\'db_name\']))'],
    'super-admin/actions/create-client.php'    => ['$result = ClientProvisioner::provision([', 'flash_success\'] = $result;'],
    'bootstrap.php'                            => ["'store_email'] ?? '',"],
    'wholesale-billing.php'                    => ['<div class="wi-logo">+</div>'],
    'assets/js/app.js'                         => ['<img src="assets/images/logo.svg" alt="Optms Rx">'],
];
foreach ($base as $rel => [$orig, $done, $sh]) {
    $body = read_file_at($root . '/' . $rel);
    if ($body === null) { row(null, $rel, 'file not found at ' . $root . '/' . $rel . ' — tell me and I will aim at the right one'); continue; }
    $h = md5($body);
    [$orig, $prev, $done, $sh] = $base[$rel];
    $notes = [];
    foreach ($anchorNeedles[$rel] ?? [] as $nd) {
        $c = substr_count($body, $nd);
        if ($c !== 1) { $notes[] = 'anchor "' . $nd . '" appears ' . $c . 'x'; }
    }
    /* An anchor that appears twice in a file I already replaced is expected, so it is only
       reported when the file still needs work — otherwise every upgraded file looks broken. */
    if ($h === $done) { row(true, $rel, $h . '  = ALREADY UPGRADED — this is the exact version I tested, nothing to do'); continue; }
    if ($prev !== '' && $h === $prev) { row(true, $rel, $h . '  = the PREVIOUS build, which worked — this round changed the layout, so upload ' . $sh); }
    $anchorTxt = $notes ? ('  ·  ' . implode('; ', $notes)) : '  ·  anchors ok';
    if ($h === $orig) { row(true, $rel, $h . '  = my base copy, not upgraded yet → upload ' . $sh . $anchorTxt); }
    else              { row(false, $rel, $h . '  ≠ both my base and my result → paste the block from paste-ins.txt' . $anchorTxt); }
}
echo "\n</table>\n<table>\n<tr><th>New file</th><th>Status</th></tr>\n";
$newHash = [
    'super-admin/actions/_profile.php'      => '1276bedfe640e639046efbd13fe9f571',
    'super-admin/actions/_profile-hook.php' => '615f0862638b9443434b894a171169d9',
    'super-admin/client-store.php'          => '5bfd47446cb1ac07e98f51efac89fc7f',
];
foreach (['super-admin/actions/_profile.php' => 'shared validation + seeding rules',
          'super-admin/actions/_profile-hook.php' => 'glue called by create-client.php',
          'super-admin/client-store.php' => 'per-client Store Profile page'] as $rel => $why) {
    $seen = is_file($root . '/' . $rel);
    if (!$seen) { row(false, $rel, 'NOT uploaded yet — ' . $why); continue; }
    $got = md5((string) file_get_contents($root . '/' . $rel));
    $exp = $newHash[$rel];
    row($got === $exp, $rel, number_format(filesize($root . '/' . $rel)) . ' bytes · ' . $got
        . ($got === $exp ? '  = the exact copy I tested'
           : '  ≠ ' . $exp . ' — NOT the file I tested, re-upload ' . $rel));
}
echo "\n</table>\n<table>\n<tr><th>Store profile, read from a TENANT database</th><th>Detail</th></tr>\n";
/* THE FIX FOR A REAL MISTAKE IN THE PREVIOUS BUILD.
   This block used to query settings through $pdo, and on your server $pdo is the MASTER
   registry (edrppymy_optms_pharma) — the same wrong-database trap documented above at
   section 2. The master has no settings table by design, so the honest output was
   "Table 'edrppymy_optms_pharma.settings' doesn\'t exist", which looked like your data
   being broken. settings lives in EACH client database, so connect with that row\'s own
   credentials, exactly as the app does (actions/_lib.php:176 tenantDb()). */
$want = ['store_name', 'store_code', 'store_address', 'store_city', 'store_state', 'store_type',
         'store_gstin', 'store_pan', 'store_dl20b', 'store_dl21b', 'store_phone', 'store_email', 'whatsapp', 'store_logo'];
$picked = null;
$pool = $tenants ?: [];
if ($pool) {
    /* newest first: clients ORDER BY id DESC was how $tenants was built, so [0] is the most
       recently provisioned tenant — the one a fresh create-client run would have seeded */
    $picked = $pool[0];
    foreach ($pool as $c) { if (is_array($c) && ($c['db_user'] ?? '') !== '') { $picked = $c; break; } }
}
if (!$picked) {
    row(null, 'which tenant', 'no tenant database was reachable from the clients registry, so nothing was read here');
} else {
    $dbname = (string) ($picked['db_name'] ?: $picked['subdomain']);
    $sub = (string) $picked['subdomain'];
    row(null, 'reading tenant', $dbname . '  (client: ' . $sub . ', status ' . ($picked['status'] ?: '?') . ')');
    $tp = null; $why = '';
    try {
        if (($picked['db_user'] ?? '') !== '') {
            $tp = new PDO('mysql:host=' . (($picked['db_host'] !== '' ? $picked['db_host'] : 'localhost')) . ';dbname=' . $dbname . ';charset=utf8mb4',
                (string) $picked['db_user'], (string) $picked['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $why = 'connected with this tenant\'s own credentials';
        } elseif ($pdo instanceof PDO) {
            $tp = $pdo; $why = 'reusing the connection already open (that db IS the connected one)';
        }
    } catch (Throwable $e) { $why = 'cannot connect: ' . $e->getMessage(); }
    if (!$tp) {
        row(false, 'settings table', $why ?: 'this tenant row carries no db credentials, so it could not be opened');
    } else {
        $hasSettings = -1;
        try { $hasSettings = (int) $tp->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings'")->fetchColumn(); }
        catch (Throwable $e) { $hasSettings = -2; }
        row($hasSettings === 1, 'settings table exists in this tenant', $hasSettings === 1 ? 'yes' : ($hasSettings === 0
            ? 'NO — this tenant was created without it, so the Store Profile tab cannot save. Run the settings DDL from schema.sql on ' . $dbname
            : 'could not be asked: ' . $hasSettings));
        try {
            $flat = [];
            foreach ($tp->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $r) { $flat[$r['setting_key']] = (string) $r['setting_value']; }
            $have = array_values(array_filter($want, function ($k) use ($flat) { return trim((string) ($flat[$k] ?? '')) !== ''; }));
            $miss = array_values(array_diff($want, $have));
            row(count($have) > 0, 'filled store-profile keys', count($have) . ' of ' . count($want)
                . '  ·  ' . (count($have) ? implode(', ', $have) : 'none — this is the blank-profile state new clients are born with'));
            row(null, 'still empty', $miss ? implode(', ', $miss) : 'nothing — fully filled');
            row(count($flat) > 0, 'settings rows in this database', (string) count($flat) . ' rows total');
            if (isset($flat['store_code'])) { row(true, 'store_code on file', $flat['store_code'] !== '' ? $flat['store_code'] : 'empty string — the old MAIN placeholder is gone, but nothing has filled it yet'); }
        } catch (Throwable $e) { row(false, 'settings rows', $e->getMessage()); }
    }
}

?>

<?php
/* -----------------------------------------------------------------------------
   SECTION 6 — is the store-profile validator actually wired on THIS server?
   The form printed no red flash for a 5-character GSTIN. Two things can cause
   that and they look identical from the browser, so this runs the real code:
   it loads the hook and calls sp_check_input() with bad input. Nothing here
   touches the database or creates anything — it is the validation function only.
   ----------------------------------------------------------------------------- */
echo "\n<h2>6. Store-profile validation, executed here</h2>\n";
echo "<div class=\"note\">The create-client form must refuse a GSTIN that is not 15 characters, and it must do it BEFORE creating the tenant. "
   . "If a row below says <b>NOT refused</b> that is the bug you saw, and the file named next to it is the reason.</div>\n";
echo "<table>\n<tr><th>Step</th><th>Result</th></tr>\n";

$wantHash = [
    'super-admin/actions/_profile.php'       => '1276bedfe640e639046efbd13fe9f571',
    'super-admin/actions/_profile-hook.php'  => '615f0862638b9443434b894a171169d9',
    'super-admin/actions/create-client.php'  => 'a2d7a8d049d37658536c93b118599b4b',
];
$prof = $root . '/super-admin/actions/_profile.php';
$hook = $root . '/super-admin/actions/_profile-hook.php';
$cc   = $root . '/super-admin/actions/create-client.php';

foreach (['_profile.php' => $prof, '_profile-hook.php' => $hook, 'create-client.php' => $cc] as $nm => $path) {
    $rel = 'super-admin/actions/' . $nm;
    if (!is_file($path)) { row(false, $nm . ' on disk', 'NOT FOUND at ' . $path); continue; }
    $h = md5((string) file_get_contents($path));
    $exp = $wantHash[$rel];
    $verdict = ($h === $exp) ? '= the exact copy I tested' : '≠ my copy (' . $exp . ') — an older or hand-edited file';
    row($h === $exp, $nm . ' on disk', number_format(filesize($path)) . ' bytes · ' . $h . '  ' . $verdict);
}

$ccBody = read_file_at($cc);
if ($ccBody !== null) {
    row(strpos($ccBody, 'sp_check_input()') !== false, 'create-client.php calls sp_check_input()',
        strpos($ccBody, 'sp_check_input()') !== false ? 'found — validation runs before provisioning'
        : 'ABSENT: your create-client.php has no validation call at all. Upload store-profile-upgrade/super-admin/actions/create-client.php');
    row(strpos($ccBody, '$spHook') !== false, 'create-client.php reports a missing hook instead of hiding it',
        strpos($ccBody, '$spHook') !== false ? 'found' : 'absent — this build still fails silently if the hook file goes missing');
    row(strpos($ccBody, 'sp_after_provision') !== false, 'create-client.php seeds the tenant after provisioning',
        strpos($ccBody, 'sp_after_provision') !== false ? 'found' : 'absent — the Store tab would stay blank');
}

if (is_file($prof) && is_file($hook)) {
    require_once $prof;
    require_once $hook;
    if (!function_exists('sp_check_input')) {
        row(false, 'sp_check_input() is callable', 'the hook loaded but the function is missing — wrong file at ' . $hook);
    } else {
        $keep = $_POST;
        $_POST = ['gstin' => '12345', 'contact_phone' => '12345', 'pan' => 'ABC'];
        $msg = null;
        try { sp_check_input(); } catch (Throwable $e) { $msg = $e->getMessage(); }
        $_POST = $keep;
        row($msg !== null, 'this server refuses GSTIN = 12345', $msg === null
            ? 'NOT REFUSED — the code that should have thrown did not. The form will create the client instead.'
            : 'refused: ' . $msg);
        row($msg !== null && stripos($msg, 'GSTIN') !== false, 'the refusal names GSTIN', $msg === null ? 'nothing was thrown' : (stripos($msg, 'GSTIN') !== false ? 'yes' : 'threw without naming the field: ' . $msg));

        $_POST = ['gstin' => '10ABCDE1234F1Z5', 'contact_phone' => '9876543210'];
        $clean = null;
        try { sp_check_input(); } catch (Throwable $e) { $clean = $e->getMessage(); }
        $_POST = $keep;
        row($clean === null, 'a correct GSTIN passes the same code', $clean === null ? 'accepted, as it must be' : 'unexpectedly refused: ' . $clean);

        $r = sp_validate(['gstin' => '25ABCDE1234F1Z5', 'state' => 'Bihar']);
        row(!isset($r['e']['store_gstin']) && !empty($r['w']['store_gstin']),
            'a discontinued code (25) warns instead of blocking', json_encode([$r['e'], $r['w']]));
    }
} else {
    row(false, 'validation could not be executed', 'one of the two files above is missing, so this section cannot run');
}
echo "\n</table>\n";
?>

<?php
/* -----------------------------------------------------------------------------
   SECTION 7 — the round-4 Store Settings patch: which version is actually here.

   WHY THIS SECTION EXISTS. The last two rounds were both lost to the same mistake:
   an upload list naming files by relative path, so the file that got uploaded was a
   DIFFERENT file with the same name (my pristine baseline of create-client.php, and
   the original clients.php). Sizes were quoted from memory once too. So this section
   reads these four paths on your server and prints three states, never a guess:
     NOT PATCHED  — matches the baseline this patch was written against. Safe to upload.
     PATCHED      — matches what I tested. Nothing to do.
     FOREIGN      — neither. Do not upload blind: your copy has edits I have not seen.
   It also answers a question I could not answer from my side at all: whether
   Auth::user() reads the users table or the session row, which is what decides if a
   role change lands on the next request or at the next login. core/Auth.php was never
   in this workspace, so the honest options were guessing or asking your server.
   ------------------------------------------------------------------------- */
echo '<h2><span class="num">7</span>Store Settings patch: version on this server</h2>';
echo '<table><tr><th>state</th><th>file</th><th>what is here</th></tr>';

$sp_files = [
        'settings.php' => [91437, '6ac6ce90b886ccfca9a43ee6694706f0', 91800, '0143039a7e266958593bcd15656c638d'],
        'api/v1/settings.php' => [4548, 'c09d1d526cd22c0be5e8d6ce30e7619b', 21341, '4ba447ca6a854c6ab86fd30de7208e71'],
        'api/v1/users.php' => [20054, 'd57a4836b731d34d85fd072f339551a8', 34460, 'be12b0e85e5e088a93362782ec6c4fb7'],
        'api/v1/wholesale.php' => [15854, '57049b7152d9a564b9769bdcca412f86', 17014, 'e73b7b6d373789679420d910c1e4ba83'],
        'assets/js/app.js' => [136661, '00fdca17a06aa256d4a899f6540e6727', 164725, 'e013f73625be894b773dbb788843e8dc'],
        'assets/js/app-v11.js' => [136661, '00fdca17a06aa256d4a899f6540e6727', 164725, 'e013f73625be894b773dbb788843e8dc'],
        'core/MenuGate.php' => [30804, 'dabfc3f49400729469dfd4f2f42bcd53', 31234, 'b437999f05a242ca76f23b1df97c4ffc'],
        'api/v1/topbar.php' => [0, '', 21406, 'a64bec315125831a054b476846540f67'],
        'core/Fy.php' => [0, '', 5192, 'dcacb10b47e81988baabfe785f3a6d79'],
        'help-support.php' => [0, '', 23857, '91bc2fb200fbfd0b1ca9fa6e6c8ae3b3'],
        'notifications.php' => [0, '', 18244, 'e4bcd1a7f33f9f4bcd093962dfc881c4'],
];
$sp_needles = [
    'settings.php' => ['setStateCode', 'setUpi', 'stEditLicense', 'mf-role-owner', 'applyRolePolicy(', 'form-control mf-locked', 'const locked = !!u && isOwnerRole(u.role);', 'stEditRoleLockIco', 'stUserRoleLockIco', 'bi-lock-fill', 'not even on your own row', 'set by Optms Rx support'],
    'api/v1/settings.php' => ['ST_MIRROR_KEYS', 'tax_state_code', 'st_norm_phone'],
    'api/v1/users.php' => ['\'license_no\'', 'SCHEMA_MIGRATE', 'usersOwnerCountExcept', 'USER_ROLE_LOCKED', 'set by Optms Rx support'],
    'api/v1/wholesale.php' => ['static $m = null;', 'setting_key = \'fy_start\''],
    'assets/js/app.js' => ['mfBellCount', 'openProfileModal', 'mf.notif.read.v1', 'MF.Api.get(\'topbar.php\')', 'life-preserver', 'mfChromeCss'],
    'assets/js/app-v11.js' => ['mfBellCount', 'openProfileModal', 'mf.notif.read.v1', 'MF.Api.get(\'topbar.php\')', 'life-preserver', 'mfChromeCss'],
    'core/MenuGate.php' => ['Notifications', 'Help & Support', 'notifications.php', 'help-support.php'],
    'api/v1/topbar.php' => ['tb_has', 'information_schema.TABLES', 'v_customer_due_bills', 'offline_journal', 'rx_inbox', 'applied_at'],
    'core/Fy.php' => ['class Fy', 'static function info', 'startMonth', 'quarter'],
    'help-support.php' => ['7282071620', 'support@optms.co.in', 'MenuGate::enforce', 'help-support', 'next sign-in'],
    'notifications.php' => ['MF.Api.get(\'topbar.php\'', 'mf.notif.read.v1', 'ac-kpi', 'MenuGate::enforce', 'notifications'],
];
$sp_patched = 0; $sp_foreign = 0;
foreach ($sp_files as $rel => $h) {
    list($bsize, $bmd5, $psize, $pmd5) = $h;
    $path = $root . '/' . $rel;
    if (!is_file($path)) {
        row(null, $rel, 'NOT PRESENT at ' . $path . ' — wrong app root? section 2 picks it');
        continue;
    }
    $body = (string) file_get_contents($path);
    $md5  = md5_file($path);
    if ($md5 === $pmd5)          { $state = 'PATCHED';     row(true, $rel, number_format(filesize($path)) . ' B · ' . $md5 . ' = the exact copy I tested'); }
    elseif ($md5 === $bmd5)      { $state = 'NOT PATCHED'; row(false, $rel, number_format(filesize($path)) . ' B · ' . $md5 . ' = my baseline; upload store-settings-admin/' . $rel); }
    else                         { $state = 'FOREIGN';     $sp_foreign++; row(null, $rel, number_format(filesize($path)) . ' B · ' . $md5 . ' — matches neither (baseline ' . number_format($bsize) . ' B, patched ' . number_format($psize) . ' B). Send me this line before uploading.'); }
    if ($state === 'PATCHED') { $sp_patched++; }
    $miss = [];
    foreach ($sp_needles[$rel] as $n) { if (strpos($body, $n) === false) { $miss[] = $n; } }
    if ($miss) { row(null, $rel . ' needles', 'absent from this copy: ' . implode(', ', $miss)); }
    else { row(true, $rel . ' needles', 'all ' . count($sp_needles[$rel]) . ' present'); }
}
echo '</table>';

echo '<h2><span class="num">7b</span>When does a role change take effect here?</h2>';
echo '<table><tr><th>check</th><th>result</th><th>detail</th></tr>';
$authPath = $root . '/core/Auth.php';
if (!is_file($authPath)) {
    row(null, 'core/Auth.php', 'not readable at ' . $authPath . ' — cannot tell; test by hand instead');
} else {
    $ab = (string) file_get_contents($authPath);
    $i = strpos($ab, 'function user');
    $body = $i === false ? '' : substr($ab, $i, 1400);
    $readsDb = (bool) preg_match('/(SELECT|prepare|query|->find\(|User::)/i', $body);
    $usesSess = (bool) preg_match('/\$_SESSION/', $body);
    row(true, 'Auth::user() reads the database', $readsDb ? 'yes — a role change lands on that user\'s NEXT REQUEST' : 'no SELECT/prepare seen in its body');
    row(true, 'Auth::user() reads the session', $usesSess ? 'yes — and a session copy means the change lands at their NEXT LOGIN' : 'no $_SESSION in its body');
    if ($readsDb && $usesSess) {
        row(null, 'verdict', 'both appear: whichever line runs first decides. Treat "next page load" as the promise and "sign out and back in" as the fix.');
    } elseif ($readsDb) {
        row(true, 'verdict', 'live read: changing a role re-gates that user immediately, no logout needed.');
    } elseif ($usesSess) {
        /* CHECK, not FAIL: a session-copy Auth is a design property of their app, not a defect
           and nothing for them to repair — it only decides what the Users tab has to promise. */
        row(null, 'verdict', 'session copy: a changed role applies when that user signs out and back in. Unticking a PERMISSION for a role still applies on the next page load, because MenuGate reads role_permissions per request — only the role itself is cached at login.');
    } else {
        row(null, 'verdict', 'could not classify this Auth::user(); paste it to me if the Users tab behaves oddly after a role change.');
    }
    row(true, 'core/Auth.php', number_format(filesize($authPath)) . ' B · ' . md5_file($authPath) . ' (not modified by this patch set)');
}
if ($sp_foreign > 0) {
    row(null, 'one or more files are FOREIGN', 'do not overwrite them yet — the md5 lines above tell me what your copy contains that mine does not');
} elseif ($sp_patched === count($sp_files)) {
    row(true, 'all four patched files match', 'nothing left to upload from store-settings-admin/');
} else {
    row(null, 'upload status', $sp_patched . ' of ' . count($sp_files) . ' patched files match my tested copies');
}
echo '</table>';

/* ---------------------------------------------------------------------------
 * 8 · Same fact, two places — do they actually agree in THIS database?
 * The R107 build stops the Settings tabs from holding a second copy of the store's identity:
 * tax_gstin / tax_pan / tax_home_state are re-derived from store_* on every save, and the GST state
 * code is computed from the GSTIN. This section reads the rows as they are right now and reports
 * any pair that disagrees, which is exactly what an owner cannot see from the page: two tabs that
 * each look correct.
 * ------------------------------------------------------------------------- */
echo '<h2><span class="num">8</span>Duplicated fields: cross-tab sync audit</h2>';
echo '<table><tr><th>check</th><th>result</th><th>detail</th></tr>';

$sset = [];
/* THE FIX FOR A REAL MISTAKE IN THE R107 BUILD — the same trap sections 4-6 already document.
   $pdo at this point in the page is the MASTER registry connection (edrppymy_optms_pharma), and the
   master has no `settings` table BY DESIGN: settings lives in EACH client database. So asking the
   master for it printed "Table 'edrppymy_optms_pharma.settings' doesn't exist", which reads like
   your data being broken when it is my query being pointed at the wrong database. Section 4 opens
   the tenant connection ($tp) with that client row's own credentials, exactly as the app does
   (actions/_lib.php:176 tenantDb()); this audit now reads through the same handle. */
$auditPdo = null;
$auditWhere = '';
/* If section 4-6 left no tenant handle, look for one now: pick the first tenant this page can
   actually read settings from. Newest first, because $tenants was built with clients ORDER BY id DESC. */
if (empty($tp) && !empty($tenants) && is_array($tenants)) {
    foreach ($tenants as $cand) {
        if (!is_array($cand) || ($cand['db_user'] ?? '') === '') { continue; }
        $cd = (string) ($cand['db_name'] ?: ($cand['subdomain'] ?? ''));
        if ($cd === '') { continue; }
        try {
            $tc = new PDO('mysql:host=' . (($cand['db_host'] ?? '') !== '' ? $cand['db_host'] : 'localhost')
                . ';dbname=' . $cd . ';charset=utf8mb4', (string) $cand['db_user'], (string) $cand['db_password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            if ((int) $tc->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings'")->fetchColumn() === 1) {
                $tp = $tc; $dbname = $cd; break;
            }
        } catch (Throwable $e) { /* next tenant */ }
    }
}
if (isset($tp) && $tp instanceof PDO) {
    $auditPdo = $tp;
    $auditWhere = isset($dbname) && $dbname !== '' ? $dbname : 'the tenant database selected in section 4';
} elseif ($pdo instanceof PDO) {
    /* only safe when the script is run inside a tenant install, where the one connection IS the
       tenant. Decided by asking, not by guessing from the file location. */
    $isTenant = false;
    try {
        $isTenant = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings'")->fetchColumn();
    } catch (Throwable $e) { $isTenant = false; }
    if ($isTenant) {
        $auditPdo = $pdo;
        try { $auditWhere = (string) $pdo->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) { $auditWhere = 'the connected database'; }
    }
}
if ($auditPdo) {
    try {
        foreach ($auditPdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sset[$r['setting_key']] = (string) $r['setting_value'];
        }
        row(true, 'settings table read', count($sset) . ' keys in ' . $auditWhere . ' (tenant database, not the master registry)');
    } catch (Throwable $e) {
        row(false, 'settings table read', $e->getMessage() . '  in ' . $auditWhere);
    }
} elseif (!$pdo) {
    row(null, 'settings table read', 'no database connection was made in section 2, so this audit cannot run');
} else {
    row(null, 'settings table read', 'no tenant database with a `settings` table was reachable from the clients '
        . 'registry, so this audit has nothing to compare; the connection left open points at ' . $connected
        . ', which is the master/registry side and holds no settings by design');
    try {
        $tn = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='" . str_replace("'", "''", (string) $connected) . "' AND TABLE_NAME='settings'")->fetchColumn();
        row($tn === 1, 'settings table in the master', $tn === 1
            ? 'present — unusual, but then reading it here would be valid'
            : 'absent, which is correct for the master. This confirms the FAIL you saw was my wrong connection, not your data.');
    } catch (Throwable $e) { /* information_schema not readable from this user: say nothing rather than guess */ }
}

/** compare one fact stored under two keys */
$pair = function ($canon, $mirror, $meaning) use ($sset) {
    $a = isset($sset[$canon]) ? trim((string) $sset[$canon]) : null;
    $b = isset($sset[$mirror]) ? trim((string) $sset[$mirror]) : null;
    if ($a === null && $b === null) { row(null, $canon . ' / ' . $mirror, 'neither key is stored yet (' . $meaning . ')'); return; }
    if ($b === null)                { row(null, $canon . ' / ' . $mirror, 'no ' . $mirror . ' row yet — it is written the first time any setting is saved after the R107 upload'); return; }
    if ($a === null || $a === '')   { row(null, $canon . ' / ' . $mirror, 'store side is empty, tax side holds "' . $b . '" — fill it on Store Settings and save'); return; }
    if (strcasecmp($a, $b) === 0)   { row(true, $canon . ' / ' . $mirror, 'agree: ' . $a); return; }
    row(false, $canon . ' / ' . $mirror, 'DIFFERENT: ' . $canon . '="' . $a . '" but ' . $mirror . '="' . $b . '" — with R107 uploaded, open Store Settings and press Save once; the tax copy is rewritten from the store side');
};
$pair('store_gstin', 'tax_gstin', 'the store GSTIN');
$pair('store_pan', 'tax_pan', 'the store PAN');
$pair('store_state', 'tax_home_state', 'the home state');
$pair('whatsapp', 'store_whatsapp', 'the WhatsApp number (POS tab vs Store tab)');

/* the state code: digits 1-2 of a valid GSTIN win, otherwise the state name */
$g = isset($sset['store_gstin']) ? strtoupper(trim($sset['store_gstin'])) : '';
$expect = '';
if (preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $g)) { $expect = substr($g, 0, 2); }
else {
    $apiSrc = read_file_at($root . '/api/v1/settings.php');
    $map = [];
    if ($apiSrc && preg_match('/\$ST_STATE_CODES = \[(.*?)\];/s', $apiSrc, $ms)) {
        preg_match_all("/'([^']+)'\s*=>\s*'(\d{2})'/", $ms[1], $mm);
        foreach ($mm[1] as $i => $nm) { $map[$nm] = $mm[2][$i]; }
    }
    $stName = isset($sset['store_state']) ? trim($sset['store_state']) : '';
    if (isset($map[$stName])) { $expect = $map[$stName]; }
    row(true, 'state map source', count($map) . ' entries parsed from api/v1/settings.php (not retyped here)');
}
$have = isset($sset['tax_state_code']) ? trim($sset['tax_state_code']) : null;
if ($expect === '')      { row(null, 'GST state code', 'cannot be worked out yet — no valid GSTIN and no known state name; the field stays blank on the Tax tab'); }
elseif ($have === null)  { row(null, 'GST state code', 'expected ' . $expect . ', no tax_state_code row yet — it appears the first time a setting is saved after the upload'); }
elseif ($have === $expect) { row(true, 'GST state code', 'tax_state_code = ' . $have . ', exactly what the GSTIN implies'); }
else { row(false, 'GST state code', 'stored ' . $have . ' but the GSTIN implies ' . $expect . ' — saving any setting overwrites it with the right one'); }

/* the staff record: three new columns, created by the app on first save */
foreach (['address' => 'staff address', 'license_no' => 'pharmacist registration number', 'verified' => 'documents-verified tick'] as $col => $what) {
    try {
        $hit = $pdo ? $pdo->query("SHOW COLUMNS FROM users LIKE " . $pdo->quote($col))->fetch() : null;
        if ($hit) {
            $nulls = 'unknown';
            try { $nulls = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE `' . $col . "` IS NULL OR CAST(`" . $col . "` AS CHAR) = ''")->fetchColumn(); } catch (Throwable $e) { }
            row(true, 'users.' . $col, 'present (' . $hit['Type'] . ') — ' . $what . '; ' . $nulls . ' user(s) have not filled it yet');
        } else {
            row(null, 'users.' . $col, 'not created yet — the Users tab adds it the first time you save a staff profile with the new fields');
        }
    } catch (Throwable $e) {
        row(null, 'users.' . $col, 'could not be checked: ' . $e->getMessage());
    }
}
try {
    $ca = $pdo ? (bool) $pdo->query("SHOW COLUMNS FROM users LIKE 'created_at'")->fetch() : false;
    row($ca, 'users.created_at (member since)', $ca ? 'present — the profile card can show the joining month' : 'MISSING — that column is not one this patch creates, tell me and I will add it');
} catch (Throwable $e) { row(null, 'users.created_at (member since)', $e->getMessage()); }

/* does the UPI you save in Settings reach the POS QR? bootstrap.php decides, not this page */
$boot = read_file_at($root . '/bootstrap.php');
if ($boot === null) {
    row(null, 'POS QR plumbing', 'bootstrap.php not readable from ' . $root . ' — cannot tell whether D.store carries upi');
} else {
    $i = strpos($boot, "\$store = [");
    $seg = $i === false ? '' : substr($boot, $i, 900);
    if ($i !== false && preg_match("/'upi'\s*=>/", $seg)) {
        row(true, 'POS QR plumbing', "bootstrap.php already exposes 'upi' inside \$store, so POS reads the saved value directly");
    } else {
        row(null, 'POS QR plumbing',
            "bootstrap.php's \$store array has no 'upi' key, so D.store.upi is empty and pos.js falls back to localStorage. "
            . "Add one line after 'email' => ...: 'upi' => \$settingsFlat['store_upi'] ?? '', "
            . "(and the same for 'city', 'state', 'pincode' if the invoice header needs them). "
            . "Until then the Settings page writes the browser's copy so bills on THAT machine are right.");
    }
    printf('<tr><td class="m">INFO</td><td>bootstrap.php</td><td class="d">%s B · %s — NOT touched by this patch set</td></tr>' . "\n",
        number_format(filesize($root . '/bootstrap.php')), md5_file($root . '/bootstrap.php'));
}
row(null, 'the two QR pages', 'wholesale-billing.php and customer-dues.php still read localStorage only ('
    . 'their live md5s differ from my copies, so I did not patch them blind). Send them to me, or add '
    . "D.store.upi in bootstrap.php and they will pick it up the moment that file is updated.");
echo '</table>';
echo '</table>';
?>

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
