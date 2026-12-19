<?php
require __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/core/Database.php';
require_once __DIR__ . '/actions/_lib.php';
require_once __DIR__ . '/actions/_branches.php';
/* _profile.php holds the state list and the phone rule that _branches.php borrows. It is guarded because
   it is NOT part of this round's upload (your live copy is the correct one) — and if it is ever missing,
   sp_client_branch_save() says validation was skipped instead of quietly accepting anything. */
if (is_file(__DIR__ . '/actions/_profile.php')) {
    require_once __DIR__ . '/actions/_profile.php';
}

/**
 * Read everything the screen needs. Split out as a function taking the master PDO so it can be executed
 * by tools/sttest/branchpage.php against a real database — this page's whole risk is that it opens the
 * WRONG database, and a function that runs in a test is the only proof that it does not.
 *
 * @return array{client: ?array, rows: array, table: string, editable: bool, why: string, err: string}
 */
function sp_branch_page_state(PDO $master, int $id): array
{
    /* SELECT *, never a column list: see sp_branch_profile() — the registry's shape is the one thing here
       I have not seen, and naming columns I cannot prove exist would make this page throw on their server. */
    $st = $master->prepare('SELECT * FROM clients WHERE id = ?');
    $st->execute([$id]);
    $client = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$client) {
        return ['client' => null, 'rows' => [], 'table' => 'absent', 'editable' => false, 'why' => '',
                'profile' => [], 'err' => 'No client with id ' . $id . ' in the registry. Use the Clients list — do not type an id.'];
    }
    [$tpdo, $cerr] = sp_tenant_pdo($client);
    if (!$tpdo) {
        return ['client' => $client, 'rows' => [], 'table' => 'unknown', 'editable' => false, 'why' => '',
                'profile' => [], 'err' => $cerr];
    }
    $cur = sp_client_branch_rows($tpdo);
    return ['client' => $client, 'rows' => $cur['rows'], 'table' => $cur['table'],
            'editable' => $cur['editable'], 'why' => $cur['why'], 'err' => '',
            'profile' => sp_branch_profile($tpdo, $client, $cur)];
}

/* The address a first branch inherits, for a tenant that has no locations rows yet.
 *
 * It comes from the TENANT database's own store profile, not from the registry row, and that is deliberate:
 * the only columns the provisioning code is known to write into 'clients` are name, subdomain, db_host,
 * db_name, db_user, db_password, status (ClientProvisioner::create). Whether this hosting's 'clients`
 * table also has city / state / address / phone / gstin is something I have never seen, and guessing at it
 * is how a first row arrives blank. 'settings` exists in every tenant database (bootstrap.php builds
 * D.store from it) and 'sp_read()` is the shipped reader, so the value below is one the admin already
 * typed into Store Settings. The registry row is consulted only as a fallback, with a plain ?? '', so a missing
 * column is inert rather than fatal. */
function sp_branch_profile(PDO $tpdo, array $client, array $cur): array
{
    if ($cur['rows'] !== []) {
        return ['name' => '', 'city' => '', 'state' => '', 'address' => '', 'phone' => '', 'gstin' => ''];
    }
    $live = [];
    if (function_exists('sp_read')) {
        try { $live = (array) sp_read($tpdo); } catch (Throwable $e) { $live = []; }   /* no settings table: fall through */
    }
    $pick = function ($prefixed, $bare) use ($live, $client) {
        foreach ([$prefixed, $bare] as $k) {
            $v = trim((string) ($live[$k] ?? ''));
            if ($v !== '') { return $v; }
        }
        return trim((string) ($client[$bare] ?? ''));
    };
    return ['name'    => $pick('store_name', 'name'),
            'city'    => $pick('store_city', 'city'),
            'state'   => $pick('store_state', 'state'),
            'address' => $pick('store_address', 'address'),
            'phone'   => $pick('store_phone', 'phone'),
            'gstin'   => $pick('store_gstin', 'gstin')];
}

$id  = (int) ($_GET['id'] ?? 0);
$err = '';
$state = ['client' => null, 'rows' => [], 'table' => 'absent', 'editable' => false, 'why' => '', 'profile' => [], 'err' => 'no id given'];
if ($id > 0) {
    try {
        $master = Database::master();
        $state = sp_branch_page_state(method_exists($master, 'pdo') ? $master->pdo() : $master, $id);
        /* R120 · the cap is a MASTER fact (clients.max_branches) and the count is a TENANT fact
           (rows in that tenant's locations table). Read separately, compared once, and never guessed by
           the form. A master where 2026_12_20_plan_quota.sql has not run has no column at all, and
           $qbMax stays 0, which falls back to SP_MAX_BRANCHES — the screen keeps working, it just has no
           quota to show. */
        $qbMax = 0;
        try {
            $qbRow = master()->query('SELECT max_branches FROM clients WHERE id = ' . (int) $id . ' LIMIT 1')->fetch();
            $qbMax = isset($qbRow['max_branches']) ? (int) $qbRow['max_branches'] : 0;
        } catch (Throwable $e) { $qbMax = 0; }
        $qbCeil = defined('SP_MAX_BRANCHES') ? SP_MAX_BRANCHES : 25;
        $qbCap = $qbMax > 0 ? min($qbMax, $qbCeil) : $qbCeil;
        $qbHave = count((array) ($state['rows'] ?? []));
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
    $err = $err !== '' ? $err : $state['err'];
}
$cl_ = $state['client'];
$pr_ = (isset($state['profile']) && is_array($state['profile'])) ? $state['profile'] : [];

/* Rows written by round 115 came out with an empty address, city and manager: the trimmer was called as
   spb_cut($v, 0, 255) against a two-argument function, so the limit was 0 and the insert "succeeded". The
   fix is in _branches.php now; this counts the damage per tenant so the admin is not asked to remember
   which clients were provisioned when. */
$spbGaps = 0;
foreach ($state['rows'] as $spbR) {
    if (trim((string) $spbR['address']) === '' && trim((string) $spbR['city']) === '') { $spbGaps++; }
}
$flashOk    = $_SESSION['flash_ok_msg'] ?? null;
$flashWarn  = $_SESSION['flash_warn_msg'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_ok_msg'], $_SESSION['flash_warn_msg'], $_SESSION['flash_error']);

$esc = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Branches<?= $cl_ ? ' — ' . $esc($cl_['name']) : '' ?> · OPTMS-RX Admin</title>
<style>

    :root {
        --ink:#1A1D27; --ink-2:#5B6270; --ink-3:#8A8F9A; --line:#E5E7F0; --bg:#F4F5F9;
        --brand:#4338CA; --brand-strong:#3730A3; --brand-soft:#EEF0FE; --ring:rgba(67,56,202,.14);
        --ok:#1B6B3C; --ok-soft:#E8F7EE; --warn:#93650A; --warn-soft:#FFF3DC; --bad:#9A2E24; --bad-soft:#FDECEC;
    }
    * { box-sizing:border-box; }
    body { margin:0; background:var(--bg); color:var(--ink); font-family:-apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif; font-feature-settings:"cv02","cv03","cv04"; font-size:14px; }
    .bar { position:sticky; top:0; z-index:20; background:rgba(255,255,255,.88); backdrop-filter:blur(10px); border-bottom:1px solid var(--line); }
    .bar-in { max-width:1120px; margin:0 auto; padding:0 22px; height:58px; display:flex; align-items:center; gap:22px; }
    .logo { display:flex; align-items:center; gap:9px; text-decoration:none; }
    .logo-mark { width:28px; height:28px; border-radius:8px; background:linear-gradient(135deg,#4F46E5,#3730A3); display:flex; align-items:center; justify-content:center; color:#fff; }
    .logo-mark svg { width:15px; height:15px; }
    .logo b { font-size:14.5px; letter-spacing:-.01em; background:linear-gradient(120deg,#312E81,#4F46E5); -webkit-background-clip:text; background-clip:text; color:transparent; }
    .logo .cap { font-size:9.5px; font-weight:800; letter-spacing:.14em; color:var(--ink-3); text-transform:uppercase; margin-left:2px; }
    .nav { display:flex; gap:4px; margin-left:8px; }
    .nav a { text-decoration:none; font-size:13px; font-weight:600; color:var(--ink-2); padding:7px 13px; border-radius:999px; transition:color .15s, background .15s; }
    .nav a:hover { color:var(--brand-strong); background:var(--brand-soft); }
    .nav a.on { color:var(--brand-strong); background:var(--brand-soft); }
    .bar-right { margin-left:auto; }
    .session { display:inline-flex; align-items:center; gap:7px; font-size:11.5px; font-weight:600; color:var(--ink-2); border:1px solid var(--line); background:#fff; border-radius:999px; padding:6px 12px; }
    .session::before { content:""; width:6px; height:6px; border-radius:50%; background:#22C55E; }

    .wrap { max-width:1120px; margin:0 auto; padding:30px 22px 46px; }
    .head { display:flex; align-items:end; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:20px; }
    h1 { font-size:21px; letter-spacing:-.02em; margin:0 0 3px; }
    .sub { color:var(--ink-2); margin:0; font-size:13px; }
    .count { font-size:12px; font-weight:650; color:var(--brand-strong); background:var(--brand-soft); border:1px solid #DFE3FB; border-radius:999px; padding:5px 12px; }

    .stats { display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; margin-bottom:22px; }
    .stat { background:#fff; border:1px solid var(--line); border-radius:15px; padding:14px 16px; box-shadow:0 1px 2px rgba(23,25,40,.04); }
    .stat span { display:block; font-size:10.5px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:var(--ink-3); }
    .stat strong { display:block; margin-top:4px; font-size:22px; font-weight:750; letter-spacing:-.03em; }
    .stat.ok strong { color:var(--ok); } .stat.warn strong { color:var(--warn); } .stat.bad strong { color:var(--bad); }

    .panel { background:#fff; border:1px solid var(--line); border-radius:16px; padding:26px; margin-bottom:26px; box-shadow:0 1px 2px rgba(23,25,40,.04), 0 14px 34px rgba(36,30,110,.05); }
    .panel-head { display:flex; align-items:center; gap:11px; margin:0 0 20px; }
    .panel-head .ic { width:34px; height:34px; border-radius:10px; background:var(--brand-soft); color:var(--brand); display:flex; align-items:center; justify-content:center; }
    .panel-head .ic svg { width:16px; height:16px; }
    .panel-head h2 { font-size:15px; letter-spacing:-.01em; margin:0; }
    .panel-head p { margin:1px 0 0; font-size:12px; color:var(--ink-2); }
    .grid { display:grid; grid-template-columns:1fr 1fr; gap:15px 16px; }
    .field { display:flex; flex-direction:column; }
    .field.full { grid-column:1 / -1; }
    label { font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--ink-3); margin-bottom:6px; }
    .control { position:relative; display:flex; align-items:center; }
    .control svg { position:absolute; left:12px; width:14px; height:14px; color:var(--ink-3); pointer-events:none; }
    .control input { padding-left:34px; }
    input, select {
        width:100%; padding:10.5px 12px; border:1px solid #D8DBE6; border-radius:10px; font-size:14px; color:var(--ink);
        background:#FCFCFE; transition:border-color .15s, box-shadow .15s, background .15s; font-family:inherit;
    }
    input::placeholder { color:#A7ACBA; }
    input:focus, select:focus { outline:none; border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px var(--ring); }
    .suffix { align-self:stretch; display:flex; align-items:center; gap:7px; margin-top:6px; font-size:11.5px; color:var(--ink-3); }
    .suffix code { background:var(--brand-soft); color:var(--brand-strong); border-radius:5px; padding:1px 6px; font-size:11px; }
    .hint { font-size:11.5px; color:var(--ink-3); margin-top:5px; }
    .actions { margin-top:22px; display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
    .btn {
        display:inline-flex; align-items:center; gap:8px; padding:11px 20px; border:0; border-radius:11px; cursor:pointer;
        background:linear-gradient(135deg,#4F46E5,#3B32C4); color:#fff; font-size:14px; font-weight:650; letter-spacing:.01em;
        box-shadow:0 6px 16px rgba(67,56,202,.26); transition:transform .15s, box-shadow .15s, filter .15s; font-family:inherit;
    }
    .btn svg { width:15px; height:15px; }
    .btn:hover { transform:translateY(-1px); box-shadow:0 10px 24px rgba(67,56,202,.32); filter:brightness(1.03); }
    .btn:active { transform:translateY(0); }
    .actions .note { font-size:11.5px; color:var(--ink-3); }

    .alert { display:flex; gap:12px; border-radius:14px; padding:16px 18px; margin-bottom:22px; font-size:13px; }
    .alert .ic { width:30px; height:30px; flex:none; border-radius:9px; display:flex; align-items:center; justify-content:center; }
    .alert .ic svg { width:15px; height:15px; }
    .alert-error { background:var(--bad-soft); border:1px solid #F1C9C4; color:var(--bad); }
    .alert-error .ic { background:#FAD9D4; }
    .alert-ok { background:var(--ok-soft); border:1px solid #BFEBD0; color:#14532D; align-items:center; }
    .alert-ok .ic { background:#CDF0DC; }
    .alert-success { background:var(--ok-soft); border:1px solid #BFEBD0; color:#14532D; }
    .alert-success .ic { background:#CDF0DC; }
    .alert h3 { margin:0 0 3px; font-size:13.5px; }
    .alert p { margin:0 0 12px; font-size:12px; color:#3F6B51; }
    .cred-row { display:flex; align-items:center; gap:10px; margin-bottom:7px; }
    .cred-label { width:96px; flex:none; font-size:11px; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:#3F8A5C; }
    .cred-value { font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:12.5px; background:#fff; border:1px solid #BFEBD0; border-radius:7px; padding:5px 10px; color:#14532D; }
    .copy { border:1px solid #BFEBD0; background:#fff; color:#14532D; font-size:11px; font-weight:650; padding:5px 11px; border-radius:7px; cursor:pointer; transition:background .15s; }
    .copy:hover { background:#DCF3E6; }
    .cred-warn { margin-top:12px; padding-top:10px; border-top:1px dashed #A9DFC0; font-size:11.5px; color:#3F6B51; line-height:1.55; }
    .cred-warn code { background:#DCF3E6; border-radius:4px; padding:0 5px; }

    .tbl-card { background:#fff; border:1px solid var(--line); border-radius:16px; overflow:hidden; box-shadow:0 1px 2px rgba(23,25,40,.04), 0 14px 34px rgba(36,30,110,.05); margin-bottom:26px; }
    .tbl-head { display:flex; align-items:center; justify-content:space-between; padding:14px 18px; border-bottom:1px solid var(--line); }
    .tbl-head b { font-size:13.5px; letter-spacing:-.01em; }
    .tbl-head span { font-size:11.5px; color:var(--ink-3); }
    table { width:100%; border-collapse:collapse; }
    th, td { text-align:left; padding:13px 16px; border-bottom:1px solid #EEF0F6; font-size:13px; vertical-align:middle; }
    th { font-size:10.5px; font-weight:800; letter-spacing:.09em; text-transform:uppercase; color:var(--ink-3); background:#FAFBFE; border-bottom:1px solid var(--line); }
    tbody tr { transition:background .12s; }
    tbody tr:hover { background:#FAFBFF; }
    tbody tr:last-child td { border-bottom:0; }
    tr.is-suspended { background:#FCF6F6; }
    td .biz { font-weight:650; }
    td .mono { font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:12px; color:var(--ink-2); }
    .dom { color:var(--brand-strong); font-weight:600; }
    .subchips { display:flex; gap:6px; margin-top:5px; flex-wrap:wrap; }
    .planchip { font-size:10px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; border-radius:6px; padding:2px 8px; background:var(--brand-soft); color:var(--brand-strong); border:1px solid #DFE3FB; }
    .trialchip { font-size:10px; font-weight:750; border-radius:6px; padding:2px 8px; background:var(--warn-soft); color:var(--warn); border:1px solid #F0DCB0; }
    .trialchip.over { background:var(--bad-soft); color:var(--bad); border-color:#F1C9C4; }
    .status { display:inline-flex; align-items:center; gap:6px; padding:4px 11px; border-radius:999px; font-size:11px; font-weight:700; letter-spacing:.03em; }
    .status::before { content:""; width:6px; height:6px; border-radius:50%; }
    .status-trial { background:var(--warn-soft); color:var(--warn); } .status-trial::before { background:#D97706; }
    .status-active { background:var(--ok-soft); color:var(--ok); } .status-active::before { background:#16A34A; }
    .status-suspended { background:var(--bad-soft); color:var(--bad); } .status-suspended::before { background:#DC2626; }

    .acts { display:flex; gap:5px; justify-content:flex-end; }
    .act {
        width:30px; height:30px; border:1px solid var(--line); background:#fff; border-radius:9px; cursor:pointer;
        display:inline-flex; align-items:center; justify-content:center; color:var(--ink-2); transition:all .15s;
    }
    .act svg { width:14px; height:14px; }
    .act:hover { border-color:var(--brand); color:var(--brand-strong); background:var(--brand-soft); }
    .act.danger:hover { border-color:#F1C9C4; color:var(--bad); background:var(--bad-soft); }
    .act.ok:hover { border-color:#BFEBD0; color:var(--ok); background:var(--ok-soft); }
    .act.w30 { width:auto; padding:0 10px; font-size:11px; font-weight:700; gap:6px; }

    .empty { padding:52px 24px; text-align:center; color:var(--ink-3); }
    .empty .glyph { width:52px; height:52px; margin:0 auto 12px; border-radius:14px; background:var(--brand-soft); color:var(--brand); display:flex; align-items:center; justify-content:center; }
    .empty .glyph svg { width:24px; height:24px; }
    .empty b { display:block; color:var(--ink); font-size:14px; margin-bottom:3px; }

    /* ---- audit strip ---- */
    .audit li { display:flex; gap:12px; padding:8px 0; border-bottom:1px solid #EFF1F6; font-size:12.5px; }
    .audit li:last-child { border-bottom:0; }
    .audit time { flex:none; width:118px; color:var(--ink-3); font-size:11.5px; padding-top:1px; }
    .audit code { font-size:10px; font-weight:800; letter-spacing:.06em; background:var(--brand-soft); color:var(--brand-strong); border-radius:5px; padding:2px 7px; flex:none; height:fit-content; }
    .audit .d { color:var(--ink-2); }
    .audit-empty { padding:16px 4px; color:var(--ink-3); font-size:12.5px; }

    /* ---- modals ---- */
    .ov { position:fixed; inset:0; background:rgba(26,29,39,.44); backdrop-filter:blur(3px); display:none; align-items:center; justify-content:center; z-index:50; padding:20px; }
    .ov.show { display:flex; }
    .modal { width:min(500px, 100%); background:#fff; border-radius:18px; box-shadow:0 30px 80px rgba(23,25,40,.35); padding:26px; max-height:86vh; overflow:auto; }
    .modal h3 { font-size:16px; margin:0 0 2px; letter-spacing:-.015em; }
    .modal .msub { font-size:12.5px; color:var(--ink-2); margin:0 0 18px; }
    .modal .row2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    .modal .macts { display:flex; gap:10px; justify-content:flex-end; margin-top:22px; }
    .btn-ghost { border:1px solid var(--line); background:#fff; color:var(--ink-2); font-size:13px; font-weight:650; padding:10px 16px; border-radius:11px; cursor:pointer; }
    .btn-ghost:hover { background:#F5F6FA; }
    .fgrp { display:flex; justify-content:space-between; align-items:center; font-size:11px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#8A8FA3; margin:14px 2px 6px; border-bottom:1px solid #EFF1F6; padding-bottom:5px; }
    #featRows { max-height:56vh; overflow:auto; padding-right:6px; }
    .frow { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 0; border-bottom:1px solid #EFF1F6; }
    .frow:last-child { border-bottom:0; }
    .frow .fl { font-size:13px; font-weight:600; }
    .frow .fl span { display:block; font-size:11px; font-weight:500; color:var(--ink-3); margin-top:1px; }
    .sw { position:relative; width:40px; height:22px; flex:none; }
    .sw input { position:absolute; opacity:0; width:0; height:0; }
    .sw i { position:absolute; inset:0; border-radius:999px; background:#DDE0EA; cursor:pointer; transition:background .15s; }
    .sw i:before { content:""; position:absolute; left:3px; top:3px; width:16px; height:16px; border-radius:50%; background:#fff; box-shadow:0 1px 3px rgba(0,0,0,.2); transition:transform .15s; }
    .sw input:checked + i { background:var(--brand); }
    .sw input:checked + i:before { transform:translateX(18px); }
    .foot { margin-top:8px; display:flex; justify-content:space-between; font-size:11px; color:var(--ink-3); }

    @media (max-width: 820px) {
        .stats { grid-template-columns:repeat(2, 1fr); }
        .grid, .modal .row2 { grid-template-columns:1fr; }
        th:nth-child(3), td:nth-child(3) { display:none; }
        .audit time { width:auto; }
    }

    /* the fieldset above was written for a form inside the Clients page; this is a page of its own, so
       only the frame differs — same tokens, same card, no new colours */
    .spb-head { display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
    .spb-head h1 { margin:0; font-size:1.18rem; }
    .spb-back { font-size:.84rem; text-decoration:none; color:var(--brand); border:1px solid var(--line);
        background:#fff; border-radius:10px; padding:6px 11px; }
    .spb-back:hover { background:var(--brand-soft); }
    .spb-chip { font-size:.74rem; font-weight:700; border-radius:999px; padding:3px 10px;
        background:var(--bg); border:1px solid var(--line); color:var(--ink-2); }
    .spb-chip.is-on { background:var(--ok-soft); border-color:#BFE6CD; color:var(--ok); }
    .spb-chip.is-warn { background:var(--warn-soft); border-color:#F0DCB0; color:var(--warn); }
    .spb-note { border:1px solid var(--line); border-left:3px solid var(--brand); background:#fff;
        border-radius:10px; padding:10px 12px; font-size:.86rem; color:var(--ink-2); margin-bottom:14px; }
    .spb-note.is-lock { border-left-color:var(--warn); }
    .spb-card { background:#fff; border:1px solid var(--line); border-radius:16px; padding:16px 18px 18px;
        box-shadow:0 1px 3px rgba(16,32,64,.05); }
    .spb-actions { display:flex; gap:10px; align-items:center; margin-top:14px; padding-top:14px;
        border-top:1px solid var(--line); }
    .spb-save { background:var(--brand); color:#fff; border:0; border-radius:11px; padding:9px 18px;
        font-size:.9rem; font-weight:650; cursor:pointer; box-shadow:0 2px 10px var(--ring); }
    .spb-save:hover { background:var(--brand-strong); }
    .spd-lock { background:var(--warn-soft); border:1px solid #F0DCB0; color:var(--warn);
        border-radius:11px; padding:9px 14px; font-size:.86rem; font-weight:600; }
</style>
</head>
<body>
<div class="wrap">
    <div class="spb-head">
        <a class="spb-back" href="/super-admin/clients.php">← Clients</a>
        <h1><?= $cl_ ? $esc($cl_['name']) : 'Branches' ?></h1>
        <?php if ($cl_): ?>
            <span class="spb-chip"><?= $esc($cl_['subdomain'] ?? '') ?></span>
            <span class="spb-chip <?= $state['table'] === 'present' ? 'is-on' : 'is-warn' ?>">
                locations table: <?= $esc($state['table']) ?></span>
            <span class="spb-chip"><?= count($state['rows']) ?> branch<?= count($state['rows']) === 1 ? '' : 'es' ?> recorded</span>
            <?php if ($spbGaps > 0): ?>
                <span class="spb-chip is-warn"><?= $spbGaps ?> branch<?= $spbGaps === 1 ? '' : 'es' ?> with no address</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php /* inline frames rather than the Clients page's .note classes: those are scoped to that markup
             and this page does not have it. Same tokens, no dependency. */ ?>
    <?php foreach ([['flashError', 'var(--bad)', 'var(--bad-soft)'], ['flashOk', 'var(--ok)', 'var(--ok-soft)'],
                    ['flashWarn', 'var(--warn)', 'var(--warn-soft)']] as $fl): ${$fl[0]} = ${$fl[0]}; ?>
        <?php if (!empty(${$fl[0]})): ?>
            <div style="border:1px solid <?= $fl[2] ?>;border-left:3px solid <?= $fl[1] ?>;background:<?= $fl[2] ?>;
                 color:var(--ink);border-radius:10px;padding:10px 12px;font-size:.86rem;margin-bottom:12px">
                <?= $esc(is_array(${$fl[0]}) ? implode('  ', ${$fl[0]}) : ${$fl[0]}) ?></div>
        <?php endif; ?>
    <?php endforeach; ?>

    <?php if ($err !== ''): ?>
        <div class="spb-note is-lock"><b>The screen could not open this client's database.</b><br><?= $esc($err) ?></div>
    <?php elseif (!$cl_): ?>
        <div class="spb-note is-lock">Open this page from the Clients list (the icon beside each client). Nothing was changed.</div>
    <?php else: ?>
        <?php if ($spbGaps > 0): ?>
            <div class="spb-note">Those <?= $spbGaps === 1 ? 'branch was' : 'branches were' ?> recorded before the
                address fields were fixed, so the name and code are there but the address is not. Open the row,
                type the address and city, and Save — nothing else about that branch changes, and stock and bills
                are not touched.</div>
        <?php endif; ?>
        <?php if ($state['why'] !== ''): ?>
            <div class="spb-note<?= $state['editable'] ? '' : ' is-lock' ?>"><?= $esc($state['why']) ?></div>
        <?php endif; ?>
        <div class="spb-card">
            <form method="POST" action="/super-admin/actions/client-branches.php" id="spbForm">
                <input type="hidden" name="client_id" value="<?= (int) $id ?>">
                <div class="field full" id="spBranches">
                    <div class="sb-head">
                        <label for="sbRow0Name">Branch details
                            <span class="sb-sub">name required, everything else optional</span></label>
                        <span class="sb-count"><b id="sbCount">1</b> of <?= (int) $qbCap ?><?= $qbMax > 0 ? ' on plan' : ' max' ?></span>
                    </div>
<?php if ($qbHave >= $qbCap) { ?>
                    <div class="sb-quota" style="margin:0 0 9px;padding:8px 10px;border-radius:10px;font-size:.84rem;
                         background:<?= $qbHave > $qbCap ? '#FDECEA' : '#FEF3E2' ?>;
                         border:1px solid <?= $qbHave > $qbCap ? '#F3C4BE' : '#F3D6A6' ?>;
                         color:<?= $qbHave > $qbCap ? '#9A2E24' : '#8A5A08' ?>">
                        <?php if ($qbHave > $qbCap) { ?>
                            This tenant has <b><?= $qbHave ?> branches</b> and its plan allows <b><?= $qbCap ?></b>.
                            The migration set the cap below reality: you can <b>edit every branch it already has</b>,
                            but adding one will be refused. Raise the limit on the Clients screen.
                        <?php } else { ?>
                            At the plan limit: <b><?= $qbHave ?> of <?= $qbCap ?></b> branches used. Adding another
                            needs the limit raised on the Clients screen first.
                        <?php } ?>
                    </div>
                    <?php } ?>
                    <div id="sbRows"></div>
                    <div class="sb-foot">
                        <button type="button" class="sb-add" id="sbAdd"><i class="bi bi-plus-lg"></i> Add branch</button>
                        <span id="sbMsg" class="sb-msg" role="status"></span>
                    </div>
                    <div class="hint">The <b>main</b> branch is the original shop: it inherits the store profile above
                        (name, GSTIN, address) and is what consolidated reports fall back to. Exactly one branch is main.</div>
                </div>
                <style>
                /* Round 115 · the branch section, styled as part of this form rather than bolted onto it.
                   Every rule is scoped to #spBranchMode / #spBranches / .sb-*, so no other field on the
                   create-client page moves by a pixel. Colours come from the page's own tokens
                   (--brand, --line, --ink-3 …) with literal fallbacks, because the form's CSS variables are
                   declared inside :root of a stylesheet this block cannot assume has loaded.

                   The radios themselves stay in the DOM — hidden with opacity/position, never display:none —
                   because the browser needs a real radio group for name="branch_mode" and for keyboard use.
                   What was ugly was the DEFAULT paint (a thin circle that fills with the OS accent colour),
                   so it is replaced by .sb-dot / .sb-pill, drawn here. */
                #spBranchMode .sb-sub, #spBranches .sb-sub { font-weight: 500; color: var(--ink-3, #8A8F9A);
                    font-size: .78rem; display: block; margin-top: 1px; }
                #spBranchMode .sb-modes { display: grid; gap: 8px; margin-top: 8px;
                    grid-template-columns: repeat(auto-fit, minmax(214px, 1fr)); }
                #spBranchMode .sb-mode { position: relative; display: block; cursor: pointer; }
                #spBranchMode .sb-mode input { position: absolute; width: 1px; height: 1px; opacity: 0; margin: 0; }
                #spBranchMode .sb-card { display: flex; align-items: center; gap: 9px; height: 100%;
                    padding: 10px 11px; border: 1px solid var(--line, #E5E7F0); border-radius: 12px;
                    background: #fff; box-shadow: 0 1px 2px rgba(16, 32, 64, .04);
                    transition: border-color .16s, background .16s, box-shadow .16s, transform .16s; }
                #spBranchMode .sb-mode:hover .sb-card { border-color: #C9CFE8; transform: translateY(-1px);
                    box-shadow: 0 4px 14px rgba(16, 32, 64, .07); }
                #spBranchMode .sb-card b { display: block; font-size: .86rem; font-weight: 650; color: var(--ink, #1A1D27); }
                #spBranchMode .sb-card-txt { flex: 1 1 auto; min-width: 0; }
                #spBranchMode .sb-card em { display: block; font-style: normal; font-size: .74rem; line-height: 1.35;
                    color: var(--ink-3, #8A8F9A); }
                #spBranchMode .sb-ico { flex: 0 0 30px; width: 30px; height: 30px; border-radius: 9px;
                    display: inline-flex; align-items: center; justify-content: center; font-size: .95rem;
                    color: var(--tint, #4338CA); background: var(--wash, #EEF0FE); }
                #spBranchMode .sb-dot { flex: 0 0 18px; width: 18px; height: 18px; border-radius: 50%;
                    border: 1.5px solid #CBD2E1; background: #fff; position: relative;
                    transition: border-color .16s, background .16s; }
                #spBranchMode .sb-dot::after { content: ""; position: absolute; inset: 3px; border-radius: 50%;
                    background: var(--brand, #4338CA); transform: scale(.2); opacity: 0;
                    transition: transform .16s cubic-bezier(.34, 1.56, .64, 1), opacity .13s; }
                #spBranchMode input:checked + .sb-card { border-color: var(--brand, #4338CA);
                    background: linear-gradient(180deg, #fff 0%, var(--brand-soft, #EEF0FE) 100%);
                    box-shadow: 0 0 0 1px var(--brand, #4338CA) inset, 0 4px 16px rgba(67, 56, 202, .10); }
                #spBranchMode input:checked + .sb-card .sb-dot { border-color: var(--brand, #4338CA); background: #fff; }
                #spBranchMode input:checked + .sb-card .sb-dot::after { transform: scale(1); opacity: 1; }
                #spBranchMode input:checked + .sb-card .sb-card-txt b { color: var(--brand-strong, #3730A3); }
                #spBranchMode input:focus-visible + .sb-card { outline: 2px solid var(--brand, #4338CA);
                    outline-offset: 2px; }
                #spBranchMode .sb-mode:first-child input:checked + .sb-card .sb-ico { background: #E6F1EE; color: #176B5B; }

                /* `hidden` was not hiding. This page's own stylesheet declares `.field { display:flex }`
                   (clients.php:90) and `#spBranches` carries class="field full", so an author rule outranked
                   the browser's default `[hidden] { display:none }` — a client on "Single store" saw the
                   branch rows and the Add branch button the entire time. Specificity is irrelevant to that
                   loss: UA rules sit below author rules. Same trap this file already guards with
                   `.sp-stop[hidden]`, and the fix is written for the hidden state only, so clearing
                   `hidden` returns the panel to `display:flex`. !important because the create-client page's
                   other stylesheets are the client's and are not in this file. */
                #spBranches[hidden] { display:none !important; }

                #spBranches .sb-head { display: flex; align-items: flex-end; justify-content: space-between;
                    gap: 10px; margin: 14px 0 8px; }
                #spBranches .sb-head label { margin: 0; }
                #spBranches .sb-count { font-size: .76rem; color: var(--ink-3, #8A8F9A); white-space: nowrap;
                    background: var(--bg, #F4F5F9); border: 1px solid var(--line, #E5E7F0); border-radius: 999px;
                    padding: 2px 9px; }
                #spBranches .sb-count b { color: var(--ink, #1A1D27); }
                #spBranches .sb-row { position: relative; border: 1px solid var(--line, #E5E7F0); border-radius: 14px;
                    background: #fff; padding: 11px 12px 12px; margin-bottom: 9px; overflow: hidden;
                    box-shadow: 0 1px 2px rgba(16, 32, 64, .04); transition: border-color .16s, box-shadow .16s; }
                #spBranches .sb-row:hover { box-shadow: 0 5px 18px rgba(16, 32, 64, .07); }
                #spBranches .sb-row::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px;
                    background: var(--line, #E5E7F0); transition: background .18s; }
                #spBranches .sb-row.sb-main::before { background: linear-gradient(180deg, #176B5B, #0F4C41); }
                #spBranches .sb-row.sb-main { border-color: #BFD8D1; background: #FBFDFC; }
                #spBranches .sb-top { display: flex; gap: 9px; align-items: flex-end; flex-wrap: wrap; }
                #spBranches .sb-idx { flex: 0 0 auto; align-self: center; font-size: .66rem; font-weight: 800;
                    letter-spacing: .08em; text-transform: uppercase; color: var(--ink-3, #8A8F9A);
                    background: var(--bg, #F4F5F9); border: 1px solid var(--line, #E5E7F0); border-radius: 999px;
                    padding: 3px 9px; min-width: 74px; text-align: center; }
                #spBranches .sb-row.sb-main .sb-idx { color: #0F4C41; background: #E6F1EE; border-color: #BFD8D1; }
                #spBranches .sb-f { display: block; min-width: 0; }
                #spBranches .sb-f.grow { flex: 1 1 210px; }
                #spBranches .sb-f.code { flex: 0 0 116px; }
                #spBranches .sb-cap { display: block; font-size: .68rem; font-weight: 700; letter-spacing: .05em;
                    text-transform: uppercase; color: var(--ink-3, #8A8F9A); margin: 0 0 3px 1px; }
                #spBranches .sb-cap i { color: var(--bad, #9A2E24); font-style: normal; }
                #spBranches .sb-i, #spBranches .sb-ta { width: 100%; box-sizing: border-box; padding: 7px 10px;
                    border: 1px solid var(--line, #E5E7F0); border-radius: 9px; font: inherit; font-size: .86rem;
                    background: #fff; color: inherit; transition: border-color .15s, box-shadow .15s, background .15s; }
                #spBranches .sb-i::placeholder { color: #A9AFBB; }
                #spBranches .sb-i:hover { border-color: #CBD2E1; }
                #spBranches .sb-i:focus { outline: none; border-color: var(--brand, #4338CA);
                    box-shadow: 0 0 0 3px var(--ring, rgba(67, 56, 202, .14)); background: #fff; }
                #spBranches input:-webkit-autofill { -webkit-box-shadow: 0 0 0 40px #fff inset; }
                #spBranches .sb-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(148px, 1fr));
                    gap: 9px; margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--line, #E5E7F0); }
                #spBranches .sb-pill { flex: 0 0 auto; align-self: center; cursor: pointer; position: relative; }
                #spBranches .sb-pill input { position: absolute; width: 1px; height: 1px; opacity: 0; margin: 0; }
                #spBranches .sb-pill span { display: inline-flex; align-items: center; gap: 5px; font-size: .76rem;
                    font-weight: 650; color: var(--ink-2, #5B6270); border: 1px solid var(--line, #E5E7F0);
                    border-radius: 999px; padding: 5px 11px; background: #fff;
                    transition: color .16s, background .16s, border-color .16s, box-shadow .16s; }
                #spBranches .sb-pill:hover span { border-color: #BFD8D1; color: #176B5B; }
                #spBranches .sb-pill input:checked + span { color: #fff; border-color: #176B5B;
                    background: linear-gradient(180deg, #1D7F6C, #176B5B); box-shadow: 0 2px 8px rgba(23, 107, 91, .28); }
                #spBranches .sb-pill input:focus-visible + span { outline: 2px solid var(--brand, #4338CA);
                    outline-offset: 2px; }
                #spBranches .sb-del { flex: 0 0 auto; align-self: center; width: 28px; height: 28px; border-radius: 9px;
                    border: 1px solid var(--line, #E5E7F0); background: #fff; color: var(--ink-3, #8A8F9A);
                    font-size: 1rem; line-height: 1; cursor: pointer; transition: all .15s; }
                #spBranches .sb-del:hover { border-color: #F0B7B2; background: var(--bad-soft, #FDECEC);
                    color: var(--bad, #9A2E24); }
                #spBranches .sb-foot { display: flex; gap: 10px; align-items: center; margin-top: 2px; }
                #spBranches .sb-add { display: inline-flex; align-items: center; gap: 7px; padding: 7px 14px;
                    font-size: .82rem; font-weight: 650; color: var(--brand, #4338CA); background: #fff;
                    border: 1px dashed #B9C0E4; border-radius: 11px; cursor: pointer;
                    transition: background .15s, border-color .15s, transform .12s; }
                #spBranches .sb-add:hover:not(:disabled) { background: var(--brand-soft, #EEF0FE);
                    border-color: var(--brand, #4338CA); transform: translateY(-1px); }
                #spBranches .sb-add:disabled { opacity: .55; cursor: not-allowed; border-style: solid; }
                #spBranches .sb-msg { font-size: .78rem; font-weight: 600; color: var(--bad, #9A2E24); }
                #spBranches .sb-msg:empty { display: none; }
                @media (max-width: 560px) {
                    #spBranches .sb-top { align-items: stretch; }
                    #spBranches .sb-f.code { flex: 1 1 100%; }
                }
                </style>
                <script>
                (function () {
                    /* Self-contained: no framework, no external file, and it never assumes the profile
                       script above ran — sp_state_names() is only used to prefill a datalist. */
                    /* R120 · the form stops at this client's own cap, not the application ceiling, so nobody is
                       invited to fill in rows the server will refuse. The ceiling still bounds it:
                       sp_branch_post() applies min() server-side, and the test suite proves both. */
                    var MAX = <?= (int) min($qbCap, defined('SP_MAX_BRANCHES') ? SP_MAX_BRANCHES : 25) ?>;
                    var STATES = <?= function_exists('sp_state_names') ? json_encode(array_values(sp_state_names())) : '[]' ?>;
                    var box = document.getElementById('spBranches');
                    var rows = document.getElementById('sbRows');
                    var add = document.getElementById('sbAdd');
                    var msg = document.getElementById('sbMsg');
                    var cnt = document.getElementById('sbCount');
                    if (!box || !rows) { return; }
                    var form = box.closest('form');
                    var f = function (name, i, ph, ty, val) {
                        return '<input class="sb-i" type="' + (ty || 'text') + '" name="' + name + '[' + i + ']" '
                            + 'placeholder="' + ph + '"' + (val ? ' value="' + val + '"' : '') + ' autocomplete="off">';
                    };
                    /* one caption per field, so the row can be read without clicking into each box; the
                       asterisk is real (the server refuses a nameless branch), the rest are optional */
                    var fld = function (cls, cap, req, html) {
                        return '<span class="sb-f ' + cls + '"><span class="sb-cap">' + cap
                            + (req ? ' <i>*</i>' : '') + '</span>' + html + '</span>';
                    };
                    function reindex() {
                        /* the server reports “Branch 3: …” by array index, so the visible order has to be
                           the index — otherwise a removed row makes the error message point at the wrong card */
                        var kids = rows.querySelectorAll('.sb-row');
                        for (var k = 0; k < kids.length; k++) {
                            var inputs = kids[k].querySelectorAll('[name]');
                            for (var j = 0; j < inputs.length; j++) {
                                inputs[j].name = inputs[j].name.replace(/\[\d+\]$/, '[' + k + ']');
                            }
                            kids[k].classList.toggle('sb-main', kids[k].querySelector('.sb-is-main').checked);
                            var badge = kids[k].querySelector('.sb-idx');
                            if (badge) { badge.textContent = kids[k].classList.contains('sb-main') ? 'Main' : 'Branch ' + (k + 1); }
                        }
                        cnt.textContent = String(kids.length);
                        add.disabled = kids.length >= MAX;
                        add.innerHTML = kids.length >= MAX
                            ? '<i class="bi bi-check2-circle"></i> Limit reached (' + MAX + ')'
                            : '<i class="bi bi-plus-lg"></i> Add branch';
                    }
                    function mkRow(v) {
                        v = v || {};
                        var d = document.createElement('div');
                        d.className = 'sb-row';
                        d.innerHTML =
                            '<div class="sb-top">'
                            + '<span class="sb-idx">Branch 1</span>'
                            + fld('grow', 'Branch name', true, f('br_name', 0, 'Andheri West', 'text', v.name))
                            + fld('code', 'Code', false, f('br_code', 0, 'BR-0002', 'text', v.code))
                            + '<label class="sb-pill"><input type="radio" class="sb-is-main" name="br_is_main" value="1"'
                            + (v.main ? ' checked' : '') + '><span><i class="bi bi-house-door-fill"></i> Main branch</span></label>'
                            + '<button type="button" class="sb-del" title="Remove this branch" aria-label="Remove this branch">&times;</button>'
                            + '</div>'
                            + '<div class="sb-grid">'
                            + fld('', 'Address', false, f('br_address', 0, 'Shop / road / area', 'text', v.address))
                            + fld('', 'City', false, f('br_city', 0, 'City', 'text', v.city))
                            + fld('', 'State', false, f('br_state', 0, 'State', 'text', v.state))
                            + fld('', 'PIN code', false, f('br_pincode', 0, '400001', 'text', v.pincode))
                            + fld('', 'Phone', false, f('br_phone', 0, 'Branch phone', 'text', v.phone))
                            + fld('', 'GSTIN', false, f('br_gstin', 0, 'Branch GSTIN (optional)', 'text', v.gstin))
                            + fld('', 'Manager', false, f('br_manager', 0, 'Manager name'))
                            + fld('', 'Manager phone', false, f('br_manager_phone', 0, 'Manager phone'))
                            + '</div>';
                        if (STATES.length) {
                            var st = d.querySelector('[name^="br_state"]');
                            st.setAttribute('list', 'spStateList');
                        }
                        /* Radios are only mutually exclusive inside one NAME group, and the server needs
                           br_is_main[0], br_is_main[1] … as separate keys — one key per row, present means
                           "this row is main". Distinct names therefore buy no exclusivity in the browser:
                           without this handler an admin can leave three rows all ticked as main and the
                           database would then hold three main branches. Enforced here, and re-checked by
                           sp_seed_branches() server-side (first tick wins), so a JS failure cannot corrupt. */
                        var mr = d.querySelector('.sb-is-main');
                        mr.addEventListener('change', function () {
                            if (!mr.checked) { mr.checked = true; return; }   /* main is never unticked, only moved */
                            var all = rows.querySelectorAll('.sb-is-main');
                            for (var k = 0; k < all.length; k++) { if (all[k] !== mr) { all[k].checked = false; } }
                            reindex();
                        });
                        mr.addEventListener('click', function (e) { if (mr.checked) { e.preventDefault(); } });
                        d.querySelector('.sb-del').addEventListener('click', function () {
                            if (rows.querySelectorAll('.sb-row').length <= 1) { msg.textContent = 'Multi-branch needs at least one branch.'; return; }
                            var wasMain = d.querySelector('.sb-is-main').checked;
                            d.parentNode.removeChild(d);
                            if (wasMain) { rows.querySelector('.sb-is-main').checked = true; }
                            msg.textContent = '';
                            reindex();
                        });
                        return d;
                    }
                    /* radios must be one group per row, not one group for the whole form: the server
                       reads br_is_main[i] as "row i is main", so the name is rewritten after render */
                    function fixMainNames() {
                        var kids = rows.querySelectorAll('.sb-is-main');
                        for (var k = 0; k < kids.length; k++) { kids[k].name = 'br_is_main[' + k + ']'; }
                    }
                    function addRow(v) {
                        if (rows.querySelectorAll('.sb-row').length >= MAX) { msg.textContent = 'Maximum ' + MAX + ' branches at provisioning.'; return; }
                        rows.appendChild(mkRow(v));
                        fixMainNames();
                        reindex();
                    }
                    add.addEventListener('click', function () { addRow({}); });
                    var modeInputs = form ? form.querySelectorAll('[name="branch_mode"]') : [];
                    var hasModes = modeInputs.length > 0;

                    /* One function, called on change AND once at load. Two reasons both matter:
                       - a browser restores a checked radio across a reload without firing `change`, so an
                         admin who chose "Multiple branches", reloaded the page, and came back would find the
                         panel hidden with no rows to type into;
                       - `box.hidden` by itself proved nothing about what is on screen (see the CSS guard
                         above), so the visible state and the attribute are now set in the same call.
                       On the branch screen (client-branches.php) there are no radios at all — that page IS
                       the multi case, and its panel ships without `hidden` — so no radios means shown. */
                    function syncMode() {
                        var chosen = hasModes ? form.querySelector('[name="branch_mode"]:checked') : null;
                        var multi = !hasModes || (!!chosen && chosen.value === 'multi');
                        box.hidden = !multi;
                        box.style.display = multi ? '' : 'none';   /* the inline declaration is the belt;
                                                                       the stylesheet rule is the braces,
                                                                       and it works with JavaScript off */
                        /* a disabled control is not submitted: an admin who typed three branches and then
                           went back to "Single store" must not have those rows ride along invisibly. The
                           server already ignores them — sp_branch_post() returns no rows unless
                           branch_mode is multi — this stops the POST carrying them at all. */
                        var ctl = box.querySelectorAll('input, select, textarea, button');
                        for (var z = 0; z < ctl.length; z++) { ctl[z].disabled = !multi; }
                        if (multi && hasModes && !rows.querySelectorAll('.sb-row').length) {
                            addRow({ main: true });
                        }
                    }
                    for (var m = 0; m < modeInputs.length; m++) {
                        modeInputs[m].addEventListener('change', function () { msg.textContent = ''; syncMode(); });
                    }
                    if (STATES.length) {
                        var dl = document.createElement('datalist');
                        dl.id = 'spStateList';
                        for (var q = 0; q < STATES.length; q++) {
                            var o = document.createElement('option'); o.value = STATES[q]; dl.appendChild(o);
                        }
                        document.body.appendChild(dl);
                    }
                    /* the first row pre-fills from the store profile above: the main branch IS the shop
                       that was already being described, and asking for its address twice is how typos happen */
                    function grab(id) { var e = document.getElementById(id); return e && e.value ? e.value.trim() : ''; }
                    if (form) {
                        form.addEventListener('submit', function (ev) {
                            /* On the create-client form this guard only fires for "Multiple branches".
                               This screen has no mode radios at all — it IS the multi case — so "no
                               chosen mode" must mean "go ahead", never "stand down". */
                            var chosen = form.querySelector('[name="branch_mode"]:checked');
                            if (chosen && chosen.value !== 'multi') { return; }
                            var kids = rows.querySelectorAll('.sb-row');
                            var named = 0;
                            for (var k = 0; k < kids.length; k++) {
                                if (kids[k].querySelector('[name^="br_name"]').value.trim()) { named++; }
                            }
                            if (!named) {
                                ev.preventDefault();
                                msg.textContent = 'Type at least one branch name, or choose “Single store”.';
                            }
                        });
                    }
                    /* The main branch starts life as the store described above, so the admin types the
                       address once. Field ids verified against this form: name, sp_address, sp_city,
                       sp_state, sp_phone, sp_gstin. There is no PIN input on the create-client form, so
                       that one is left empty rather than guessed at. */
                    /* SPB_SEED is printed by the page from the tenant's locations table. When it is empty
                       — a client being converted for the first time — the first row starts as the shop the
                       client record already names, because that is the branch that has been trading. */
                    if (window.SPB_SEED && SPB_SEED.length) {
                        for (var z = 0; z < SPB_SEED.length; z++) { addRow(SPB_SEED[z]); }
                    } else {
                        addRow({ main: true, name: (window.SPB_STORE || '').trim() || 'Main Branch',
                                 city: window.SPB_CITY || '', state: window.SPB_STATE || '',
                                 address: window.SPB_ADDRESS || '', phone: window.SPB_PHONE || '',
                                 gstin: window.SPB_GSTIN || '' });
                    }
                    /* after the seeded row, not before it: syncMode() is what disables the controls, and a
                       row created afterwards would sit enabled inside a hidden panel. */
                    syncMode();
                })();
                </script>
                
                <div class="spb-actions">
                    <?php if ($state['editable']): ?>
                        <button type="submit" class="spb-save">Save branches</button>
                    <?php else: ?>
                        <span class="spd-lock">Editing is locked for this client — read the note above.</span>
                    <?php endif; ?>
                    <span class="sb-sub" style="font-size:.8rem">Saving adds new branches and applies your edits.
                        A branch is never deleted here — it may hold stock or invoices — so taking a row out of
                        the list leaves it in the database. When you want to retire one properly, tell me and I
                        will send the deactivate control.</span>
                </div>
            </form>
        </div>
        <script>
        /* Rows come from the tenant database, already in the shape the row builder takes. is_main is
           carried so the one main branch is the one the database says it is, not whichever sorts first. */
        window.SPB_SEED = <?= json_encode(array_map(function ($r) {
            return ['name' => $r['name'], 'code' => $r['code'], 'address' => $r['address'], 'city' => $r['city'],
                    'state' => $r['state'], 'pincode' => $r['pincode'], 'phone' => $r['phone'],
                    'gstin' => $r['gstin'], 'manager' => $r['manager_name'], 'manager_phone' => $r['manager_phone'],
                    'main' => !empty($r['is_main'])];
        }, $state['rows']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        /* These six feed only the FIRST row of a tenant that has no branches yet. They are read from the
           tenant's own store profile (sp_branch_profile above), which is why a registry that lacks a city
           column cannot make the new branch arrive empty. */
        window.SPB_STORE   = <?= json_encode(($pr_['name'] ?? '') !== '' ? $pr_['name'] : (string) ($cl_['name'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
        window.SPB_CITY    = <?= json_encode($pr_['city'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
        window.SPB_STATE   = <?= json_encode($pr_['state'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
        window.SPB_ADDRESS = <?= json_encode($pr_['address'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
        window.SPB_PHONE   = <?= json_encode($pr_['phone'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
        window.SPB_GSTIN   = <?= json_encode($pr_['gstin'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
        </script>
    <?php endif; ?>
</div>
</body>
</html>
