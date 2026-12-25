<?php
session_start();
/* Two plain requires used to sit here. On this server a missing file behind a plain require is a COMPILE-time
   fatal, which no try/catch can reach, so the whole screen came up as a blank 500 with nothing on it to read —
   and the most common reason for that is the mildest possible mistake: the file uploaded one folder too deep.
   Asked for, in words, that is a five-second fix. Left as a 500, it is an hour and a wrong conclusion about
   the code. Nothing is leaked by this early exit: the page has not opened a database connection, has not run a
   query, and is not showing any figure the visitor was not entitled to. */
$brxRoot = [];
foreach (['middleware/tenant.php', 'middleware/auth.php'] as $brxNeed) {
    if (!is_file(__DIR__ . '/' . $brxNeed)) { $brxRoot[] = $brxNeed; }
}
if ($brxRoot) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>branch.php cannot start</title>'
       . '<body style="font:15px/1.65 system-ui,sans-serif;max-width:62ch;margin:12vh auto;padding:0 22px">'
       . '<h2 style="font-size:1.25rem">branch.php is not sitting in your app root</h2>'
       . '<p>This page expects <code>' . implode('</code> and <code>', $brxRoot) . '</code> in the same folder '
       . 'as itself. It is running from <code>' . htmlspecialchars(__DIR__, ENT_QUOTES, 'UTF-8') . '</code>, '
       . 'and they are not there, so it stopped before reading anything — no database connection, no query, '
       . 'no figures.</p><p>Put <code>branch.php</code> beside <code>dashboard.php</code> (the folder that '
       . 'holds <code>middleware/</code> and <code>api/</code>), and keep <code>api/v1/branch.php</code> '
       . 'inside <code>api/v1/</code>. Then reload this URL.</p></body>';
    exit;
}
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/middleware/auth.php';
if (is_file(__DIR__ . '/core/MenuGate.php')) { require_once __DIR__ . '/core/MenuGate.php'; MenuGate::enforce(); }  // roles matrix — typed URLs obey
/**
 * branch.php — the multi-branch dashboard (R118).
 *
 * build 2026-12-20.1 - branch page, first screen in OPTMS whose figures answer to the branch switcher
 *
 * WHY THE NUMBERS ARE DRAWN IN PHP AND NOT IN JAVASCRIPT
 * Their pages (cash-book.php, sales.php) fetch api/v1/*.php and build their innerHTML in the browser. On a
 * slow connection that is a white screen, and in the delivery it is two renderers for one set of figures: I
 * check the PHP, the client sees the JS, and they are separate code. So this page asks its own feed
 * (api/v1/branch.php, which returns instead of exiting when a page includes it) and paints the answer into
 * the HTML. One renderer, checked by tools/sttest/branchrender4.php before shipping. The endpoint still
 * exists as JSON, because the page is not the only thing that will ever want these figures.
 *
 * WHY THE SWITCHER ON THIS PAGE DEFERS TO core/Scope.php
 * A form that changed the branch here could re-implement "who may switch and which branches exist" — the
 * third copy of that rule, and the one nobody checks. So the page writes its choice into the session and
 * then ASKS Scope::id() what it resolved to. If Scope declines (not a manager, pinned staffer, branch
 * deleted), the page says so in the same words as the top-bar chip. One definition, one place to fix.
 */

/* ------------------------------------------------------------ the switch, then the redirect */
$switchNote = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['branch_switch'])) {
    $root = __DIR__;
    foreach ([__DIR__ . '/core/Scope.php', __DIR__ . '/../core/Scope.php', $root . '/../core/Scope.php'] as $f) {
        if (is_file($f)) { require_once $f; break; }
    }
    $want = ($_POST['branch_switch'] === 'all') ? 0 : (int) $_POST['branch_switch'];
    $before = isset($_SESSION['scope_loc']) ? (int) $_SESSION['scope_loc'] : 0;
    if (class_exists('Scope')) {
        $_SESSION['scope_loc'] = $want;                 // tentative…
        Scope::reset();
        $applied = Scope::id(Tenant::db());             // …and this is what the application actually honours
        if ($want > 0 && $applied !== $want) {
            $_SESSION['scope_loc'] = $before;           // refused: put back what was there, do not half-apply
            /* Scope::trace() already knows WHY the pick was declined — the same three reasons the top-bar
               chip reports. Restating them here by re-testing isManager()/pinned would be a second
               implementation of the rule, and the first thing to drift out of agreement with the first. */
            $src = (string) ((Scope::trace()['source'] ?? ''));
            $switchNote = ['ok' => false, 'msg' => $src === 'user'
                ? 'Your account is tied to one branch, so this screen follows that assignment.'
                : ($src === 'stale-override'
                    ? 'That branch is no longer in the list, so nothing was changed.'
                    : 'Only an owner, manager or pharmacist may change the branch on screen. Nothing was changed.')];
        }
    }
    if ($switchNote === null) {
        /* POST-redirect-GET: otherwise a refresh resubmits the switch, and the browser history fills with
           branch changes. The note travels in the query string because the redirect starts a new request. */
        header('Location: branch.php?switched=' . ($want > 0 ? (int) $applied : 'all'));
        exit;
    }
}
if (isset($_GET['switched'])) {
    $switchNote = ['ok' => true, 'msg' => $_GET['switched'] === 'all'
        ? 'Viewing the whole store.'
        : 'Viewing one branch. The figures below are filtered to it.'];
}

/* ------------------------------------------------------------ the data, from the same file the API serves */
$GLOBALS['OPTMS_BRANCH_RETURN'] = true;
$feed = null;
$feedRaw = '';
/* BEGIN FEED BUILD — generated by tools/sttest/bake.py, do not hand-edit */
$BRX_FEED_SIZE = 20588;
$BRX_FEED_MD5 = '31ef87f5aad49a95592e45217b6911f3';
/* END FEED BUILD */
/* The include below is inside try/catch, which covers everything the feed can THROW — a dead table, a lost
   column, a bad session. It does not cover a feed file that was TRUNCATED in transfer or left with an unmatched
   brace after an edit: that fails while PHP compiles it, which is fatal and uncapturable, and reaches the
   browser as a blank page. This screen exists to say what it could not work out, so it refuses to load a file
   it cannot recognise, and says why. ?feeddev=1 loads it anyway — if you edited the feed on purpose, a
   mismatch is expected, and you would rather see your own result than this notice. */
$feedFile = __DIR__ . '/api/v1/branch.php';
$feedSize = is_file($feedFile) ? (int) filesize($feedFile) : 0;
$feedHash = is_file($feedFile) ? (string) @md5_file($feedFile) : '';
if (!is_file($feedFile)) {
    $feedError = 'api/v1/branch.php is not beside this page (looked in ' . dirname($feedFile)
        . ') — it is the file that runs the queries, so there is nothing to show until it is uploaded.';
} elseif (!isset($_GET['feeddev']) && ($feedSize !== $BRX_FEED_SIZE || $feedHash !== $BRX_FEED_MD5)) {
    $feedError = 'api/v1/branch.php on this server is ' . number_format($feedSize) . ' B (' . substr($feedHash, 0, 10)
        . '…), which is not the build this page ships with (' . number_format($BRX_FEED_SIZE) . ' B ('
        . substr($BRX_FEED_MD5, 0, 10) . '…)), so the page has not loaded it: a file truncated in upload stops '
        . 'the screen with no message at all. Re-upload that one file in binary mode. If you changed it on '
        . 'purpose, add ?feeddev=1 to this URL to run your copy.';
} else {
    ob_start();
    try {
        $feed = include $feedFile;
    } catch (Throwable $e) {
        $feed = null;
        $feedError = $e->getMessage();
    }
    $feedRaw = (string) ob_get_clean();
}
unset($GLOBALS['OPTMS_BRANCH_RETURN']);
if (!is_array($feed)) {
    $feed = ['scope' => [], 'branches' => [], 'totals' => [], 'transfers' => ['shape' => 'absent', 'rows' => []],
             'unassigned' => null, 'singleShop' => false,
             'claims' => ['degraded' => [$feedError ?? 'the feed returned nothing'], 'sources' => []]];
}

/* ------------------------------------------------------------ formatting, once */
if (!function_exists('brx_e')) {
    /** Their pages escape inline with MF.esc in the browser; here it is the server that writes the HTML. */
    function brx_e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('brx_inr')) {
    /** Indian digit grouping, because ₹12,34,560 is what the client reads; number_format's default is not. */
    function brx_inr($v, $dec = 0)
    {
        if ($v === null || $v === '') { return '—'; }
        $n = (float) $v;
        $neg = $n < 0; $n = abs($n);
        /* No separator here on purpose: number_format's own grouping is Western, and feeding its output
           back into the regrouping below produced '₹2,,500' — a bug the first rendered page showed and no
           amount of reading the file found. */
        $s = number_format($n, $dec, '.', '');
        if (strpos($s, '.') !== false) { list($int, $frac) = explode('.', $s); } else { $int = $s; $frac = ''; }
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $rest = preg_replace('/(\d)(?=(\d\d)+$)/', '$1,', $rest);
            $s = $rest . ',' . $last3 . ($frac !== '' ? '.' . $frac : '');
        }
        return ($neg ? '-' : '') . '₹' . $s;
    }
}
if (!function_exists('brx_short')) {
    function brx_short($v)
    {
        if ($v === null || $v === '') { return null; }
        $n = (float) $v;
        if ($n >= 10000000) { return '₹' . number_format($n / 10000000, 2) . 'Cr'; }
        if ($n >= 100000) { return '₹' . number_format($n / 100000, 2) . 'L'; }
        if ($n >= 1000) { return '₹' . number_format($n / 1000, 1) . 'K'; }
        return '₹' . number_format($n, 0);
    }
}
if (!function_exists('brx_day')) {
    function brx_day($iso)
    {
        $iso = (string) $iso;
        if ($iso === '') { return ''; }
        $d = date_create($iso);
        return $d === false ? '' : $d->format('j M');
    }
}

$sc = $feed['scope'];
$brs = $feed['branches'];
$tot = $feed['totals'];
$claimBranch = !empty($feed['claims']['canSayBranchOnly']);
$scopeWord = $claimBranch ? 'this branch' : 'all branches';
$degraded = $feed['claims']['degraded'];
$sources = $feed['claims']['sources'];
$un = $feed['unassigned'];
$tr = $feed['transfers'];
$trRows = isset($tr['rows']) ? $tr['rows'] : [];
$todayVal = $claimBranch ? ($tot['scoped']['today'] ?? null) : ($tot['store']['today'] ?? null);
$todayBills = $claimBranch ? ($tot['scoped']['bills'] ?? null) : ($tot['store']['bills'] ?? null);
$stockVal = $claimBranch ? ($tot['stockScoped']['value'] ?? null) : ($tot['stockStore']['value'] ?? null);
$expN = $claimBranch ? ($tot['nearExpiry'] ?? null) : ($tot['nearExpiryStore'] ?? null);

/* The share of today's sales that belongs to no branch yet, and the shares for the ring. Computed here so
   the ring and the table cannot disagree: both read $shares. */
$sumBranch = 0.0;
foreach ($brs as $b) { $sumBranch += (float) ($b['today'] ?? 0); }
$unVal = (is_array($un) && isset($un['salesValue'])) ? (float) $un['salesValue'] : 0.0;
$grand = $sumBranch + $unVal;
$shares = [];
foreach ($brs as $b) {
    $shares[(int) $b['id']] = $grand > 0 ? round(100 * ((float) ($b['today'] ?? 0)) / $grand, 2) : 0.0;
}
$unShare = $grand > 0 ? round(100 * $unVal / $grand, 2) : 0.0;

/* Conic-gradient stops. Hand-rolled because the mock's ring is the one bit of decoration that must match the
   numbers underneath it — a CSS variable per row, derived, never typed. */
$palette = ['#12675A', '#0E9F8F', '#2E6FB7', '#B8892B', '#7C5CD6', '#C0563B', '#4B7B3F', '#8A6D3B'];
$stops = [];
$acc = 0.0;
$pi = 0;
foreach ($brs as $b) {
    $w = $shares[(int) $b['id']];
    if ($w <= 0) { continue; }
    $stops[] = $palette[$pi % count($palette)] . ' ' . $acc . '% ' . ($acc + $w) . '%';
    $acc += $w;
    $pi++;
}
if ($unShare > 0) { $stops[] = '#C7CFDB ' . $acc . '% ' . min(100, $acc + $unShare) . '%'; }
$ringCss = count($stops) ? 'conic-gradient(' . implode(',', $stops) . ')' : 'conic-gradient(#E5E8EF 0 100%)';
$colors = [];
$ci = 0;
foreach ($brs as $b) { $colors[(int) $b['id']] = $palette[$ci % count($palette)]; $ci++; }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Branches · OPTMS-RX</title>
  <link rel="icon" href="assets/images/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    /* Scoped to this page with a brx- prefix so nothing here can restyle another screen. */
    .brx-band { display:flex; flex-wrap:wrap; align-items:center; gap:10px; background:#fff; border:1px solid #E5E8EF;
                border-radius:12px; padding:12px 16px; margin-bottom:14px; box-shadow:0 1px 2px rgba(16,24,40,.04); }
    .brx-band .seg { display:inline-flex; background:#F1F4F8; border-radius:8px; padding:3px; }
    .brx-band .seg button { border:0; background:transparent; font:600 .76rem Inter,system-ui,sans-serif; color:#5A6577;
                            padding:6px 12px; border-radius:6px; cursor:pointer; }
    .brx-band .seg button.on { background:#fff; color:#12675A; box-shadow:0 1px 3px rgba(16,24,40,.12); }
    .brx-select { font:600 .8rem Inter,system-ui,sans-serif; padding:7px 30px 7px 11px; border-radius:8px;
                 border:1px solid #E5E8EF; color:#0F4D42; cursor:pointer;
                 background:#fff url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2312675A' stroke-width='3'><path d='M6 9l6 6 6-6'/></svg>") no-repeat right 10px center;
                 -webkit-appearance:none; appearance:none; }
    .brx-select:disabled { opacity:.55; cursor:not-allowed; }
    .brx-note { margin-left:auto; font-size:.72rem; color:#8A94A6; }
    .brx-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:14px; }
    .brx-card { background:#fff; border:1px solid #E5E8EF; border-radius:12px; padding:16px 18px;
               box-shadow:0 1px 2px rgba(16,24,40,.04); }
    .brx-kpi-top { display:flex; align-items:center; gap:8px; margin-bottom:10px; }
    .brx-ic { width:26px; height:26px; border-radius:7px; display:grid; place-items:center; font-size:.78rem; }
    .brx-trend { margin-left:auto; font:700 .68rem Inter,system-ui,sans-serif; padding:3px 8px; border-radius:20px; }
    .brx-trend.up { background:#E7F5EF; color:#0F4D42; } .brx-trend.flat { background:#F1F4F8; color:#5A6577; }
    .brx-lab { font-size:.7rem; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:#8A94A6; }
    .brx-num { font-size:1.6rem; font-weight:800; letter-spacing:-.02em; font-variant-numeric:tabular-nums; margin:3px 0 2px; }
    .brx-sub { font-size:.74rem; color:#8A94A6; }
    .brx-bento { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:14px; }
    .brx-b-wide { grid-column:span 2; }
    .brx-head { display:flex; align-items:center; gap:10px; padding:14px 18px 12px; border-bottom:1px solid #EEF1F6; }
    .brx-title { font:700 .92rem Inter,system-ui,sans-serif; letter-spacing:-.01em; }
    .brx-pill { font-size:.66rem; font-weight:700; padding:2px 7px; border-radius:20px; background:#F1F4F8; color:#5A6577; }
    .brx-right { margin-left:auto; display:flex; align-items:center; gap:9px; }
    .brx-table { width:100%; border-collapse:collapse; }
    .brx-table th { font:600 .66rem Inter,system-ui,sans-serif; letter-spacing:.05em; text-transform:uppercase;
                   color:#8A94A6; text-align:left; padding:10px 12px; border-bottom:1px solid #EEF1F6; }
    .brx-table th.r, .brx-table td.r { text-align:right; }
    .brx-table td { padding:12px; border-bottom:1px solid #F4F6FA; vertical-align:middle;
                   font-variant-numeric:tabular-nums; font-size:.86rem; }
    .brx-table tr:last-child td { border-bottom:0; }
    .brx-table tbody tr:hover { background:#FAFBFD; }
    .brx-table tr.me { background:#F4FAF7; }
    .brx-table tr.me td:first-child { box-shadow:inset 3px 0 0 #12675A; }
    .brx-code { font:600 .68rem ui-monospace,monospace; background:#F6F8FB; border:1px solid #E5E8EF;
               padding:1px 5px; border-radius:4px; color:#5A6577; }
    .brx-tag { font-size:.6rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase;
              padding:1px 5px; border-radius:4px; background:#E7F5EF; color:#0F4D42; margin-left:5px; }
    .brx-dots { display:block; height:3px; background:#EEF1F6; border-radius:2px; margin-top:5px; }
    .brx-dots i { display:block; height:100%; border-radius:2px; }
    .brx-foot { display:flex; align-items:center; gap:12px; padding:11px 18px; border-top:1px solid #EEF1F6;
               font-size:.7rem; color:#8A94A6; background:#FCFDFF; border-radius:0 0 12px 12px; }
    .brx-ring-wrap { display:flex; align-items:center; gap:18px; padding:18px; }
    .brx-ring { width:112px; height:112px; border-radius:50%; flex:none; position:relative; background:<?= $ringCss ?>; }
    .brx-hole { position:absolute; inset:19px; background:#fff; border-radius:50%; display:grid; place-items:center; text-align:center; }
    .brx-legend { flex:1; display:grid; gap:8px; }
    .brx-lg { display:flex; align-items:center; gap:8px; font-size:.78rem; }
    .brx-lg .d { width:8px; height:8px; border-radius:50%; }
    .brx-lg .p { margin-left:auto; font-weight:700; font-variant-numeric:tabular-nums; }
    .brx-line { display:flex; align-items:center; gap:12px; padding:11px 18px; border-bottom:1px solid #F4F6FA; }
    .brx-line:hover { background:#FAFBFD; }
    .brx-line .when { font:600 .66rem ui-monospace,monospace; color:#8A94A6; width:42px; flex:none; }
    .brx-line .route { font-size:.82rem; }
    .brx-line .qty { margin-left:auto; font-weight:700; font-variant-numeric:tabular-nums; font-size:.82rem; }
    .brx-status { font-size:.6rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; padding:2px 6px; border-radius:4px; }
    .brx-alert { display:flex; gap:10px; padding:11px 18px; border-bottom:1px solid #F4F6FA; font-size:.79rem; }
    .brx-alert:last-of-type { border-bottom:0; }
    .brx-alert .n { margin-left:auto; font:700 .78rem Inter,system-ui,sans-serif; padding:2px 9px; border-radius:20px; }
    .brx-empty { padding:26px 18px; color:#8A94A6; font-size:.82rem; }
    .brx-scope-banner { display:flex; align-items:center; gap:10px; padding:10px 14px; border-radius:10px; margin-bottom:14px;
                       font-size:.79rem; background:#FDF6E7; border:1px solid #EEDFB8; color:#6B5410; }
    .brx-switchnote { background:#E7F5EF; border-color:#BCE0CE; color:#0F4D42; }
    .brx-denial { background:#FDECEA; border-color:#F3C6BF; color:#8B2E20; }
    .brx-foot-honest { display:flex; flex-wrap:wrap; gap:6px 18px; padding:12px 2px; font-size:.68rem; color:#8A94A6; }
    @media (max-width:1180px) { .brx-grid { grid-template-columns:repeat(2,1fr); } .brx-bento { grid-template-columns:1fr; } .brx-b-wide { grid-column:auto; } }
  </style>
</head>
<body data-page="branch">
  <div class="mf-layout">
    <aside class="mf-sidebar" id="mf-sidebar"></aside>
    <div class="mf-body">
      <header class="mf-topbar" id="mf-topbar"></header>
      <main class="mf-main">

        <div class="page-head">
          <div>
            <h1 class="page-title">Branches</h1>
            <p class="page-sub">
              <?php if (!empty($sc['id'])): ?>
                Viewing <strong><?= brx_e($sc['name']) ?></strong>
                <?php if (!empty($sc['pinned'])): ?> · your account is assigned to this branch<?php endif; ?>
              <?php else: ?>
                Viewing <?= count($brs) ?> branch<?= count($brs) === 1 ? '' : 'es' ?> together
              <?php endif; ?>
            </p>
          </div>
        </div>

        <div class="brx-band">
          <span class="brx-lab">Scope</span>
          <span class="seg">
            <button type="button" class="<?= $claimBranch ? '' : 'on' ?>" data-brx-all="1">Whole store</button>
            <?php /* The button has to name a branch to switch TO. On a tenant with nothing in force that is the
                     main branch, or the first one listed — never an empty value, which would post 0 and quietly
                     read back as "whole store". */ ?>
            <button type="button" class="<?= $claimBranch ? 'on' : '' ?>"
                    data-brx-to="<?= (int) ($claimBranch ? ($sc['id'] ?? 0) : ($brs[0]['id'] ?? 0)) ?>"><?= $claimBranch ? 'This branch' : 'One branch' ?></button>
          </span>
          <form method="post" action="branch.php" id="brxForm" style="display:contents">
            <select name="branch_switch" id="mfScopeSelect" class="brx-select"
                    title="Switching branch reloads this page; it does not sign anyone out"
                    <?= empty($sc['canSwitch']) ? 'disabled' : '' ?>>
              <?php if (!empty($sc['canSwitch'])): foreach ($sc['options'] as $o): ?>
                <option value="<?= ((int) ($o['id'] ?? 0)) === 0 ? 'all' : (int) $o['id'] ?>" <?= !empty($o['current']) ? 'selected' : '' ?>>
                  <?= brx_e($o['name'] . (($o['code'] ?? '') !== '' ? ' · ' . $o['code'] : '')) ?>
                </option>
              <?php endforeach; endif; ?>
            </select>
            <noscript><button type="submit" class="brx-select" style="cursor:pointer">Apply</button></noscript>
          </form>
          <span class="brx-note" id="mfSwitchMsg" aria-live="polite"></span>
          <span class="brx-note">Updated <?= brx_e(date('j M, H:i', strtotime((string) ($feed['generatedAt'] ?? 'now')))) ?></span>
        </div>

        <?php if (!$sc || ($sc['installed'] ?? false) !== true): ?>
          <div class="brx-scope-banner">
            <i class="bi bi-info-circle"></i>
            <span>Branch numbers are not separated on this account yet. The figures below are the whole store.
              Running <code>phase3.sql</code> adds the columns this screen filters on; nothing changes until you do.</span>
          </div>
        <?php endif; ?>
        <?php if ($switchNote !== null): ?>
          <div class="brx-scope-banner <?= $switchNote['ok'] ? 'brx-switchnote' : 'brx-denial' ?>">
            <i class="bi bi-<?= $switchNote['ok'] ? 'check2-circle' : 'exclamation-triangle' ?>"></i>
            <span><?= brx_e($switchNote['msg']) ?></span>
          </div>
        <?php endif; ?>

        <div class="brx-grid">
          <div class="brx-card">
            <div class="brx-kpi-top"><span class="brx-ic" style="background:#E7F5EF;color:#0F4D42"><i class="bi bi-cash-coin"></i></span><span class="brx-lab">Sales · today</span><span class="brx-trend flat"><?= $scopeWord ?></span></div>
            <div class="brx-num"><?= brx_inr($todayVal) ?></div>
            <div class="brx-sub"><?= $todayBills === null ? '—' : (int) $todayBills ?> bill<?= (int) $todayBills === 1 ? '' : 's' ?> so far today</div>
          </div>
          <div class="brx-card">
            <div class="brx-kpi-top"><span class="brx-ic" style="background:#E6F0FA;color:#2E6FB7"><i class="bi bi-box-seam"></i></span><span class="brx-lab">Stock value</span></div>
            <div class="brx-num"><?= brx_inr($stockVal) ?></div>
            <div class="brx-sub">batches × MRP, the same sum the stock report uses</div>
          </div>
          <div class="brx-card">
            <div class="brx-kpi-top"><span class="brx-ic" style="background:#FDF6E7;color:#B8892B"><i class="bi bi-calendar-x"></i></span><span class="brx-lab">Expiring ≤ 90 days</span></div>
            <div class="brx-num"><?= $expN === null ? '—' : (int) $expN ?></div>
            <div class="brx-sub">batches, counted on <?= $scopeWord ?> stock</div>
          </div>
          <div class="brx-card">
            <div class="brx-kpi-top"><span class="brx-ic" style="background:#F1F4F8;color:#5A6577"><i class="bi bi-geo-alt"></i></span><span class="brx-lab">Active branches</span></div>
            <div class="brx-num"><?= count($brs) ?></div>
            <div class="brx-sub"><?= $un && !empty($un['batches']) ? number_format((int) $un['batches']) . ' batches not yet assigned' : 'every batch carries a branch' ?></div>
          </div>
        </div>

        <div class="brx-bento">
          <div class="brx-card brx-b-wide" style="padding:0">
            <div class="brx-head">
              <span class="brx-title">Branch performance</span>
              <span class="brx-pill"><?= count($brs) ?> rows</span>
              <span class="brx-right">
                <span class="brx-pill">today</span>
                <button type="button" class="brx-select" onclick="location.reload()">Refresh</button>
              </span>
            </div>
            <?php if (!count($brs)): ?>
              <div class="brx-empty">
                <?php if (!empty($feed['singleShop'])): ?>
                  This database has no <code>locations</code> table, so there is nothing to split. The store's own
                  figures above are complete and correct for a single shop.
                <?php else: ?>
                  No active branches. Add one under Locations.
                <?php endif; ?>
              </div>
            <?php else: ?>
            <div style="overflow-x:auto">
              <table class="brx-table">
                <thead><tr>
                  <th>Branch</th><th class="r">Today</th><th class="r">Bills</th><th class="r">Stock value</th>
                  <th class="r">Exp ≤90d</th><th class="r">Movements</th><th style="width:110px">Share of today</th>
                </tr></thead>
                <tbody>
                <?php foreach ($brs as $b): $id = (int) $b['id']; ?>
                  <tr class="<?= !empty($b['current']) ? 'me' : '' ?>">
                    <td>
                      <div style="font-weight:600"><?= brx_e($b['name']) ?><?php if (!empty($b['isMain'])): ?><span class="brx-tag">Main</span><?php endif; ?></div>
                      <div style="margin-top:3px"><?= $b['code'] !== '' ? '<span class="brx-code">' . brx_e($b['code']) . '</span>' : '<span class="brx-sub">no code</span>' ?></div>
                    </td>
                    <td class="r"><?= brx_inr($b['today']) ?></td>
                    <td class="r"><?= $b['todayBills'] === null ? '—' : (int) $b['todayBills'] ?></td>
                    <td class="r"><?= brx_inr($b['stockValue']) ?></td>
                    <td class="r"><?= $b['nearExpiry'] === null ? '—' : (int) $b['nearExpiry'] ?></td>
                    <td class="r"><?= $b['transfers'] === null ? '—' : (int) $b['transfers'] ?></td>
                    <td>
                      <div style="text-align:right;font-weight:600"><?= $grand > 0 ? number_format($shares[$id], 1) . '%' : '—' ?></div>
                      <span class="brx-dots"><i style="width:<?= $shares[$id] ?>%;background:<?= $colors[$id] ?>"></i></span>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <?php if ($un && ((int) ($un['sales'] ?? 0) > 0 || (int) ($un['batches'] ?? 0) > 0)): ?>
                  <tr>
                    <td>
                      <div style="font-weight:600;color:#6B5410">Not assigned to a branch</div>
                      <div class="brx-sub" style="margin-top:3px">sales and stock that predate the split</div>
                    </td>
                    <td class="r">—</td>
                    <td class="r"><?= (int) ($un['sales'] ?? 0) ?></td>
                    <td class="r"><?= brx_inr($un['salesValue'] ?? null) ?></td>
                    <td class="r"><?= (int) ($un['batches'] ?? 0) ?></td>
                    <td class="r">—</td>
                    <td>
                      <div style="text-align:right;font-weight:600"><?= number_format($unShare, 1) ?>%</div>
                      <span class="brx-dots"><i style="width:<?= $unShare ?>%;background:#C7CFDB"></i></span>
                    </td>
                  </tr>
                <?php endif; ?>
                </tbody>
                <tfoot>
                  <tr>
                    <td style="font-weight:700;color:#1B2434">Store total</td>
                    <td class="r" style="font-weight:700"><?= brx_inr($grand > 0 ? $grand : ($tot['store']['today'] ?? null)) ?></td>
                    <td class="r" style="font-weight:700"><?= $tot['store']['bills'] ?? '—' ?></td>
                    <td class="r" style="font-weight:700"><?= brx_inr($tot['stockStore']['value'] ?? null) ?></td>
                    <td class="r" style="font-weight:700"><?= $tot['nearExpiryStore'] ?? '—' ?></td>
                    <td class="r" style="font-weight:700">—</td>
                    <td class="r" style="font-weight:600;color:#8A94A6">100%</td>
                  </tr>
                </tfoot>
              </table>
            </div>
            <div class="brx-foot">
              <span>“Today” = <?= brx_e(date('j M Y')) ?> · Movements = transfers with this branch at either end.</span>
            </div>
            <?php endif; ?>
          </div>

          <div class="brx-card" style="padding:0">
            <div class="brx-head"><span class="brx-title">Share of today’s sales</span></div>
            <div class="brx-ring-wrap">
              <div class="brx-ring" role="img" aria-label="Ring chart of today's sales share by branch">
                <div class="brx-hole">
                  <div>
                    <div style="font:800 1.05rem Inter,system-ui,sans-serif"><?= brx_short($grand > 0 ? $grand : ($tot['store']['today'] ?? null)) ?></div>
                    <div class="brx-lab" style="margin-top:2px">today</div>
                  </div>
                </div>
              </div>
              <div class="brx-legend">
                <?php $anySlice = false; foreach ($brs as $b): $id = (int) $b['id']; if ($shares[$id] <= 0) { continue; } $anySlice = true; ?>
                  <div class="brx-lg"><span class="d" style="background:<?= $colors[$id] ?>"></span><?= brx_e($b['name']) ?><span class="p"><?= number_format($shares[$id], 1) ?>%</span></div>
                <?php endforeach; ?>
                <?php if ($unShare > 0): ?>
                  <div class="brx-lg"><span class="d" style="background:#C7CFDB"></span>Not assigned<span class="p"><?= number_format($unShare, 1) ?>%</span></div>
                <?php endif; ?>
                <?php if (!$anySlice && $unShare <= 0): ?>
                  <div class="brx-empty" style="padding:0">No sales recorded today, so there is nothing to share out.</div>
                <?php endif; ?>
              </div>
            </div>
            <div class="brx-foot"><span>The ring follows the same figures as the table; a branch with no sales today takes no slice.</span></div>
          </div>
        </div>

        <div class="brx-bento">
          <div class="brx-card brx-b-wide" style="padding:0">
            <div class="brx-head">
              <span class="brx-title">Branch movements</span>
              <span class="brx-pill"><?= count($trRows) ?> shown</span>
              <span class="brx-right"><a class="brx-pill" style="text-decoration:none" href="stock-transfer.php">New transfer</a></span>
            </div>
            <?php if (($tr['shape'] ?? 'absent') === 'absent'): ?>
              <div class="brx-empty">This database has no <code>stock_transfers</code> table, so nothing has been moved between branches.</div>
            <?php elseif (!count($trRows)): ?>
              <div class="brx-empty">No movements recorded<?= $claimBranch ? ' for this branch' : '' ?>.</div>
            <?php else: foreach ($trRows as $m): ?>
              <div class="brx-line">
                <span class="when"><?= brx_day($m['at']) ?></span>
                <span class="route"><i class="bi bi-arrow-left-right" style="color:#8A94A6"></i>
                  <?= brx_e($m['from']) ?> → <?= brx_e($m['to']) ?>
                  <?php if (($tr['shape'] ?? '') === 'both'): ?><span class="brx-tag" style="background:#FDECEA;color:#8B2E20">ambiguous</span><?php endif; ?>
                </span>
                <span class="qty"><?= (int) $m['qty'] ?> units</span>
                <span class="brx-status" style="background:#F1F4F8;color:#5A6577"><?= brx_e($m['status'] !== '' ? $m['status'] : '—') ?></span>
              </div>
            <?php endforeach; endif; ?>
            <div class="brx-foot">
              <span><?= brx_e($tr['note'] ?? '') ?></span>
            </div>
          </div>

          <div class="brx-card" style="padding:0">
            <div class="brx-head">
              <span class="brx-title">What this screen checked</span>
              <span class="brx-pill">read-only</span>
            </div>
            <?php if ($degraded): foreach ($degraded as $d): ?>
              <div class="brx-alert"><i class="bi bi-exclamation-triangle" style="color:#B8892B"></i><span><?= brx_e($d) ?></span></div>
            <?php endforeach; else: ?>
              <div class="brx-alert"><i class="bi bi-check2-circle" style="color:#0F4D42"></i><span>Every figure above came back from this database.</span></div>
            <?php endif; ?>
            <?php if ($un && ((int) ($un['sales'] ?? 0) > 0 || (int) ($un['batches'] ?? 0) > 0)): ?>
              <div class="brx-alert"><i class="bi bi-circle-half" style="color:#2E6FB7"></i><span>Some records carry no branch yet</span><span class="n" style="background:#F1F4F8;color:#5A6577">not counted in any row</span></div>
            <?php endif; ?>
            <?php if (($tr['shape'] ?? '') === 'desk'): ?>
              <div class="brx-alert"><i class="bi bi-info-circle" style="color:#2E6FB7"></i><span>These are counter movements, not branch transfers</span><span class="n" style="background:#E6F0FA;color:#2E6FB7">desk</span></div>
            <?php endif; ?>
            <div class="brx-foot"><span>Nothing here writes to the database. Stock values are batches × MRP.</span></div>
          </div>
        </div>

        <div class="brx-foot-honest">
          <span><?= $claimBranch
              ? 'The figures marked “this branch” were filtered by core/Scope.php on this request.'
              : 'No branch filter is in force on this request, so every figure is the whole store — the page says so rather than implying otherwise.' ?></span>
          <span>Sources: <?= brx_e(count($sources) ? implode(' · ', $sources) : 'none') ?></span>
        </div>

      </main>
    </div>
  </div>

  <script src="assets/js/data.js"></script>
  <script src="assets/js/config.js"></script>
  <script src="assets/js/app.js"></script>
  <script>
    (function () {
      'use strict';
      var $ = function (s) { return document.querySelector(s); };
      document.addEventListener('DOMContentLoaded', function () {
        /* R117: MF.wireBranchScope is defined in both bundles, in the same order, and renders the menu the
           top bar uses. It posts api/v1/scope.php then reloads — which is also what the plain <select> above
           does, through the form. */
        if (window.MF && MF.wireBranchScope) { MF.wireBranchScope(); }
        var one = $('[data-brx-one]'), all = $('[data-brx-all]'), sel = $('#mfScopeSelect');
        if (!sel || !one || !all) { return; }
        function jump(to) {
          if (!sel.disabled) { sel.value = to; try { sel.dispatchEvent(new Event('change')); } catch (e) {} }
          var f = sel ? sel.form : null;
          if (f) { f.submit(); }
        }
        /* Form submit only. wireBranchScope() already listens for 'change' on this same select, so firing a
           synthetic change event here would post api/v1/scope.php AND submit branch.php — two writers, two
           reloads, and whichever wins the race decides what the screen shows. */
        one.addEventListener('click', function () { if (!sel.disabled) { jump(one.getAttribute('data-brx-to') || 'all'); } });
        all.addEventListener('click', function () { jump('all'); });
      });
    })();
  </script>
</body>
</html>
