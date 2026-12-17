<?php
session_start();
require dirname(__DIR__) . '/config/database.php'; // for env() helper

/* Real sign-out for the portal shell (sidebar → Sign out). */
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $c = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
    }
    session_destroy();
    header('Location: /super-admin/login.php');
    exit;
}

/* ==========================================================================
   R85 — super-admin login hardening: strong-key floor, per-IP lockout, CSRF.

   Self-contained on purpose. It needs only session_start() (already on line 2 of
   login.php) and env(); if config/database.php ever stops providing env(), the
   guard below defines it, so the page cannot white-screen on a missing helper.
   A broken security control must degrade to "no lockout", never to a 500.

   LIMITS, stated so this is not mistaken for complete protection:
     - the counter is a per-IP file. It is not shared across load-balanced machines,
       and a botnet with many source IPs is barely slowed.
     - behind a reverse proxy (Cloudflare), REMOTE_ADDR is the proxy's IP, so all
       visitors share one counter; switch the read below to the proxy real-IP header.
     - a leaked key still works instantly. The 64-char key is the actual fix; this
       block only makes guessing expensive.
   ========================================================================== */
if (!function_exists('env')) {
    function env($key, $default = null) {
        $v = getenv($key);
        return ($v === false || $v === '') ? $default : $v;
    }
}

$error    = '';                                      /* the original file initialised this before the
                                                      POST block; the replacement must too, or every
                                                      GET logs "Undefined variable $error" */
$ra      = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$uri     = (string) ($_SERVER['REQUEST_URI'] ?? '');
$locked  = false;
$waitSec = 0;

/* Lockout MINUTES at the 5th, 10th, 15th and 20th consecutive failure. These are minutes; the
   two spots that use them multiply by 60 to get seconds. */
$escalation = [1, 5, 15, 60];

/* attempt state = one file per IP, so no new table and no DB dependency at the login gate */
$stateDir = (string) (env('ADMIN_STATE_DIR', '') ?: sys_get_temp_dir() . '/optms-admin');
@mkdir($stateDir, 0700, true);
$stateFile = $stateDir . '/att_' . substr(hash('sha256', $ra . '|' . (env('SUPER_ADMIN_KEY', '') ?: 'nokey')), 0, 32) . '.json';

$readState = function () use ($stateFile) {
    if (!is_file($stateFile)) { return ['n' => 0, 'u' => 0]; }
    $j = json_decode((string) @file_get_contents($stateFile), true);
    return is_array($j) ? ['n' => (int) ($j['n'] ?? 0), 'u' => (int) ($j['u'] ?? 0)] : ['n' => 0, 'u' => 0];
};
$writeState = function ($n) use ($stateFile) {
    @file_put_contents($stateFile, json_encode(['n' => $n, 'u' => time()]), LOCK_EX);
};

$st = $readState();
$lockedTill = ($st['n'] >= 5)
    ? $st['u'] + 60 * $escalation[min(intdiv($st['n'] - 5, 5), count($escalation) - 1)]
    : 0;
if ($st['n'] >= 5 && time() < $lockedTill) {
    $locked  = true;
    $waitSec = $lockedTill - time();
}

/* CSRF: the token lives in the session, so it also proves the browser loaded the page first.
   It blocks a cross-site POST; it is not protection against someone who has your cookie. */
if (empty($_SESSION['sa_csrf'])) { $_SESSION['sa_csrf'] = bin2hex(random_bytes(16)); }
$csrf = $_SESSION['sa_csrf'];

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent     = (string) ($_POST['key'] ?? '');
    $expected = env('SUPER_ADMIN_KEY', '');
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $error = 'The page expired. Reload it and try again.';
    } else {
        if (strlen((string) $expected) < 16) {
            error_log('[super-admin] SUPER_ADMIN_KEY shorter than 16 chars - the portal is guessable');
        }
        if ($expected !== '' && hash_equals($expected, $sent)) {
            $writeState(0);
            session_regenerate_id(true);                 /* stop session fixation */
            $_SESSION['super_admin'] = true;
            header('Location: /super-admin/clients.php');
            exit;
        }
        $n       = $st['n'] + 1;
        $writeState($n);
        $locked  = ($n >= 5);
        $waitSec = $locked ? 60 * $escalation[min(intdiv($n - 5, 5), count($escalation) - 1)] : 0;
        $error   = $locked
            ? 'Too many incorrect keys. This address is locked out for about ' . (int) ceil($waitSec / 60) . ' minute(s).'
            : 'Incorrect key. (' . $n . ' of 5 before a lockout)';
        error_log("[super-admin] bad key attempt #{$n} from {$ra} on {$uri}");
    }
} elseif ($locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = 'Too many incorrect keys. Try again in about ' . (int) ceil($waitSec / 60) . ' minute(s).';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Super Admin — OPTMS-RX</title>
<style>
    :root {
        --ink:#1A1D27; --ink-2:#5B6270; --ink-3:#8A8F9A; --line:#E5E7F0;
        --brand:#4338CA; --brand-strong:#3730A3; --brand-soft:#EEF0FE; --ring:rgba(67,56,202,.16);
        --bad:#9A2E24; --bad-soft:#FDECEC;
    }
    * { box-sizing:border-box; }
    body {
        margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:28px 16px;
        font-family:-apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
        font-feature-settings:"cv02","cv03","cv04"; color:var(--ink);
        background:
            radial-gradient(640px 340px at 12% -10%, rgba(99,91,255,.16), transparent 60%),
            radial-gradient(560px 300px at 96% 6%, rgba(67,56,202,.10), transparent 55%),
            linear-gradient(180deg, #F7F7FB 0%, #F1F2F8 100%);
    }
    .card {
        width:min(420px, 100%); background:#fff; border:1px solid var(--line); border-radius:18px;
        padding:34px 32px 26px;
        box-shadow:0 1px 2px rgba(23,25,40,.05), 0 24px 60px rgba(36,30,110,.10);
    }
    .mark {
        width:52px; height:52px; border-radius:14px; display:flex; align-items:center; justify-content:center;
        background:linear-gradient(135deg, #4F46E5, #3730A3); box-shadow:0 8px 20px rgba(67,56,202,.35);
        color:#fff;
    }
    .mark svg { width:26px; height:26px; }
    h1 { font-size:20px; letter-spacing:-.015em; margin:18px 0 4px; }
    .sub { margin:0 0 24px; font-size:13px; color:var(--ink-2); }
    label { display:block; font-size:11.5px; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:var(--ink-3); margin-bottom:7px; }
    .field { position:relative; margin-bottom:18px; }
    .field svg { position:absolute; left:12px; top:50%; transform:translateY(-50%); width:15px; height:15px; color:var(--ink-3); pointer-events:none; }
    input[type=password] {
        width:100%; padding:12px 14px 12px 36px; border:1px solid #D8DBE6; border-radius:11px;
        font-size:14.5px; color:var(--ink); background:#FBFBFE; transition:border-color .15s, box-shadow .15s, background .15s;
    }
    input[type=password]:focus { outline:none; border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px var(--ring); }
    .btn {
        width:100%; padding:12px; border:0; border-radius:11px; cursor:pointer;
        background:linear-gradient(135deg, #4F46E5, #3B32C4); color:#fff; font-size:14.5px; font-weight:650;
        letter-spacing:.01em; box-shadow:0 6px 16px rgba(67,56,202,.28);
        transition:transform .15s, box-shadow .15s, filter .15s;
    }
    .btn:hover { transform:translateY(-1px); box-shadow:0 10px 24px rgba(67,56,202,.34); filter:brightness(1.03); }
    .btn:active { transform:translateY(0); box-shadow:0 4px 12px rgba(67,56,202,.25); }
    .error {
        display:flex; align-items:center; gap:8px; margin:0 0 16px; padding:10px 12px; font-size:13px;
        background:var(--bad-soft); border:1px solid #F1C9C4; color:var(--bad); border-radius:10px;
        animation:shake .4s ease;
    }
    .error svg { width:14px; height:14px; flex:none; }
    @keyframes shake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-5px)} 75%{transform:translateX(5px)} }
    .meta {
        margin-top:22px; padding-top:16px; border-top:1px solid #EFF1F6;
        display:flex; justify-content:space-between; align-items:center; font-size:11px; color:var(--ink-3);
    }
    .meta .dot { display:inline-flex; align-items:center; gap:6px; }
    .meta .dot::before { content:""; width:6px; height:6px; border-radius:50%; background:#22C55E; }
</style>
</head>
<body>
<div class="card">
    <div class="mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3l7 3v5c0 4.4-2.9 8.2-7 9.5-4.1-1.3-7-5.1-7-9.5V6l7-3z"/><path d="M9.2 12.1l2 2 3.9-4.2"/>
        </svg>
    </div>
    <h1>Super Admin Console</h1>
    <p class="sub">OPTMS-RX platform control — key-gated entry</p>

    <?php if ($error): ?>
        <div class="error" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4.5M12 16h.01"/></svg>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
        <label for="key">Access key</label>
        <div class="field">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
            <input type="password" id="key" name="key" placeholder="Enter the master access key" autofocus required>
        </div>
        <button type="submit" class="btn"<?= $locked ? ' disabled' : '' ?>>Enter console</button>
    </form>

    <div class="meta">
        <span class="dot">Console online</span>
        <span>Restricted area — authorised staff only</span>
    </div>
</div>
</body>
</html>
