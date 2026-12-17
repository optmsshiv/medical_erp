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

/* Lockout MINUTES, indexed by how many lockouts this IP has already served: 1st -> 1 min,
   2nd -> 5, 3rd -> 15, 4th and beyond -> 60. */
$escalation = [1, 5, 15, 60];

/* attempt state = one file per IP. No new table, and no DB dependency at the login gate. */
$stateDir = (string) (($env_dir ?? '') ?: (getenv('ADMIN_STATE_DIR') ?: '') ?: (sys_get_temp_dir() . '/optms-admin'));
@mkdir($stateDir, 0700, true);
$stateFile = $stateDir . '/att_' . substr(hash('sha256', $ra . '|' . (env('SUPER_ADMIN_KEY', '') ?: 'nokey')), 0, 32) . '.json';

$readState = function () use ($stateFile) {
    if (!is_file($stateFile)) { return ['fails' => 0, 'locks' => 0, 'until' => 0]; }
    $j = json_decode((string) @file_get_contents($stateFile), true);
    if (!is_array($j)) { return ['fails' => 0, 'locks' => 0, 'until' => 0]; }
    return ['fails' => (int) ($j['fails'] ?? 0), 'locks' => (int) ($j['locks'] ?? 0), 'until' => (int) ($j['until'] ?? 0)];
};
$writeState = function (array $v) use ($stateFile) {
    @file_put_contents($stateFile, json_encode($v), LOCK_EX);
};

$st = $readState();

/* THE WHOLE POINT: compare against an absolute unlock timestamp.
   The previous version recomputed  last_failure_time + 60 * escalation[($fails - 5) / 5]  on every
   request. It kept the right answer but was easy to get wrong and impossible to eyeball — an earlier
   draft of it locked a user for an hour when it meant one minute, and the report a user saw ("locked
   for about 1 minute") did not match the time actually enforced. Storing `until` makes the page, the
   log and the enforcement read the same single number. */
if ($st['until'] > time()) {
    $locked  = true;
    $waitSec = $st['until'] - time();
} else {
    $locked  = false;
    $waitSec = 0;
    if ($st['until'] !== 0 && $st['fails'] > 0) {
        /* the lockout has been served and has expired: start a clean window so a single
           future typo can never stack on top of months-old failures */
        $st = ['fails' => 0, 'locks' => $st['locks'], 'until' => 0];
        $writeState($st);      /* persist the reset: previously the file kept fails=5 and an old
                                  `until` until the next POST, so a passive page view left a stale
                                  lock record behind (visible as a wrong count in the self-check) */
    }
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
            $writeState(['fails' => 0, 'locks' => $st['locks'], 'until' => 0]);
            session_regenerate_id(true);                 /* stop session fixation */
            $_SESSION['super_admin'] = true;
            $GLOBALS['redirect'] = '/super-admin/clients.php'; header('Location: /super-admin/clients.php');
            exit;
        }
        $st['fails']++;
        if ($st['fails'] >= 5) {
            $mins       = $escalation[min($st['locks'], count($escalation) - 1)];
            $st['locks']++;
            $st['until'] = time() + 60 * $mins;
            $locked      = true;
            $waitSec     = $st['until'] - time();
            $error       = 'Too many incorrect keys — this address is locked out. See the countdown below for the exact remaining time.';
        } else {
            $error = 'Incorrect key. (' . $st['fails'] . ' of 5 before a lockout)';
        }
        $writeState($st);
        error_log("[super-admin] bad key attempt #{$st['fails']} from {$ra} on {$uri}");
    }
} elseif ($locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = 'Too many incorrect keys — locked out. The countdown below shows the exact time left.';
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
    .lock { display:flex; align-items:center; gap:9px; margin-top:12px; padding:11px 13px;
            border:1px solid var(--line); border-left:3px solid var(--bad);
            background:var(--bad-soft); color:var(--bad); font-weight:600; font-size:13px;
            border-radius:8px; transition:border-color .3s, background .3s, color .3s; }
    .lock.free { border-left-color:#0F7A44; background:#F1FBF5; color:#0F7A44; }
    .lock svg { width:17px; height:17px; flex:none; }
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
        <div class="error" role="alert" id="saErr">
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
        <button type="submit" class="btn" id="saBtn"<?= $locked ? ' disabled' : '' ?>>Enter console</button>
    </form>

<?php if ($locked): ?>
    <!-- R85 — a live countdown. A sentence like "locked out for about 1 minute" is useless the
         moment you look away: you cannot tell whether to wait, reload, or whether it is broken at
         all (which is exactly what happened on first testing). The number comes from the SERVER's
         remaining seconds; JS only paints a display and cannot shorten the real lockout, because
         the enforcement is the state file re-read on the NEXT request. Tampering with data-left
         lets you click the button — it does not let you in. -->
    <div class="lock" id="saLock" data-left="<?= (int) $waitSec ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <span>Locked — you can sign in again in <b id="saClock"><?= str_pad((string) intdiv((int) $waitSec, 60), 2, '0', STR_PAD_LEFT) ?>:<?= str_pad((string) ((int) $waitSec % 60), 2, '0', STR_PAD_LEFT) ?></b></span>
    </div>
    <script>
    (function () {
      var box = document.getElementById('saLock');
      if (!box) { return; }
      var left = parseInt(box.getAttribute('data-left'), 10) || 0;
      var clock = document.getElementById('saClock'), btn = document.getElementById('saBtn'), err = document.getElementById('saErr');
      function paint() {
        var m = Math.floor(left / 60), s = left % 60;
        clock.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
      }
      paint();                                   /* first tick uses the server value, not a stale second */
      var t = setInterval(function () {
        left -= 1;
        if (left <= 0) {
          clearInterval(t);
          clock.textContent = 'now';
          box.classList.add('free');
          box.querySelector('span').lastChild.nodeValue = ' Lockout ended — enter your key.';
          btn.disabled = false;
          if (err) { err.remove(); }
          return;
        }
        paint();
      }, 1000);
      /* if the tab was asleep (laptop lid, background tab) the wall clock moved more than the
         ticks did — resync from Date so the display never lies about being finished */
      var started = Date.now(), base = left;
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState !== 'visible') { return; }
        var real = base - Math.round((Date.now() - started) / 1000);
        if (real !== left) { left = Math.max(0, real); paint(); }
      });
    })();
    </script>
<?php endif; ?>

    <div class="meta">
        <span class="dot">Console online</span>
        <span>Restricted area — authorised staff only</span>
    </div>
</div>
</body>
</html>
