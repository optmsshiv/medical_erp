<?php
/*
 * api/v1/branch.php — the feed behind branch.php (R118a)
 *
 * THE FIRST ENDPOINT IN THIS APP THAT CALLS Scope::where(). That sentence is the whole point of the file:
 * every other endpoint answers for the whole store, and the top-bar chip has been saying so for two rounds.
 * Here the numbers move when the branch changes, which is what makes the switcher honest instead of
 * decorative.
 *
 * Rules this file follows, all of them learned the hard way in earlier rounds:
 *   1. Nothing is assumed to exist. users.location_id / batches.location_id / sales.location_id arrive only
 *      when phase3.sql is run, and 10 of 11 tenants will not have run it. A missing column is reported
 *      (`scope.installed = false`, `unassigned = null`), never guessed at, and never a fatal error:
 *      an exception inside this file would blank the page, which is how round 116 lost a screen.
 *   2. The scope fragment comes from core/Scope.php and nowhere else. It is not read from the query
 *      string, so nobody widens their own view with a URL, and a staffer pinned to a branch cannot ask for
 *      another one — choose() refuses before this file is ever reached.
 *   3. Every aggregate names its own filter. `filterApplied` tells the page whether the figures it is
 *      painting are scoped, so the footer can be true instead of hopeful.
 *   4. stock_transfers is labelled by what the columns actually say, not by what the screen calls them.
 *      The endpoint may be desk-to-desk (counter ids) or branch-to-branch (location ids); this file reads
 *      information_schema and reports which, because a card that says "Inter-branch" over desk movements
 *      would be the kind of lie this app has been built not to tell.
 */
/* TWICE-SAFE ON PURPOSE — this is the fix for a blank 500 on the client's test server.
   Every other endpoint in this application is fetched over HTTP, so it owns a fresh PHP process and a plain
   require is enough. This file has a second caller: branch.php includes it IN THE SAME PROCESS, after that page
   has already required middleware/tenant.php. Their middleware declares `class Tenant` plainly — as do core/Auth
   .php and core/Json.php, none with a class_exists guard — so loading those files a second time is a COMPILE-time
   fatal ("Cannot redeclare class Tenant"), which try/catch cannot reach and which reaches the browser as an empty
   page. Both halves are needed: require_once stops the ordinary double load, class_exists stops the case where the
   same file is reachable under two paths (a symlinked document root resolves differently, and require_once then
   happily loads it again). */
$incRoot = dirname(__DIR__, 2);
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();      /* the page starts the session; a second session_start() only prints a notice */
}
if (!class_exists('Tenant')) { require_once $incRoot . '/middleware/tenant.php'; }
if (!class_exists('Auth'))    { require_once $incRoot . '/core/Auth.php'; }
if (!class_exists('Json'))    { require_once $incRoot . '/core/Json.php'; }

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}
if (!class_exists('MenuGate')) { require_once $incRoot . '/core/MenuGate.php'; }
MenuGate::requireLabel('Branches');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Json::error('Method not allowed. This feed is read-only; transfers are written by their own endpoint.', 405);
}

$scopeFile = dirname(__DIR__, 2) . '/core/Scope.php';
$scopeLoaded = is_file($scopeFile);
if ($scopeLoaded) {
    require_once $scopeFile;
}
if (!class_exists('Scope')) {
    $scopeLoaded = false;
}

$pdo = Tenant::db();
$sources = [];
$degraded = [];

/* ------------------------------------------------------------ helpers
   Each wrapped in function_exists: their own endpoints declare plain globals (`cbDayOk`,
   `cbColumnExists`), which is fine for a request-per-process server but makes the file impossible to
   include twice — and the self-check DOES include things twice while walking tenants. */
if (!function_exists('br_col')) {
    function br_col(PDO $pdo, string $table, string $col): bool
    {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
            $st->execute([':t' => $table, ':c' => $col]);
            return (int) $st->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}
if (!function_exists('br_table')) {
    function br_table(PDO $pdo, string $table): bool
    {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t");
            $st->execute([':t' => $table]);
            return (int) $st->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}
if (!function_exists('br_one')) {
    /** Run one aggregate; a missing table or column degrades to null and is NAMED, never hidden. */
    function br_one(PDO $pdo, string $sql, array $bind, string $who, array &$degraded)
    {
        try {
            $st = $pdo->prepare($sql);
            $st->execute($bind);
            $v = $st->fetch(PDO::FETCH_ASSOC);
            return $v === false ? null : $v;
        } catch (Throwable $e) {
            $degraded[] = $who . ': ' . substr($e->getMessage(), 0, 70);
            return null;
        }
    }
}
if (!function_exists('br_num')) {
    function br_num($v) { return $v === null ? null : (float) $v; }
}

/* ------------------------------------------------------------ the scope of this request
   Nothing here decides a branch on its own: core/Scope.php is the only place the precedence lives
   (pinned person beats a session pick beats the whole store), and this file reads the answer back. */
$trace = ['source' => $scopeLoaded ? 'none' : 'not-installed'];
$branchId = null;
/* Defined here, before the scope-options guard below reads it: the locations census used to set it,
   which left $noLocations undefined at the guard and logged a warning into every page render. */
$noLocations = !br_table($pdo, 'locations');
$fragSales = '';
$fragBatches = '';
$fragTrans = '';
if ($scopeLoaded) {
    $branchId = Scope::id($pdo);
    if (method_exists('Scope', 'trace')) {
        $trace = Scope::trace();
    }
    /* Scope::where() takes a table alias and returns ' AND <alias>.location_id = N' or ''. It validates
       the alias and inlines an integer cast, so nothing here concatenates a user value into SQL. Each
       query below gets the fragment for ITS OWN alias — reusing one across tables raises 1054. */
    $fragSales = Scope::where($pdo, 's');
    $fragBatches = Scope::where($pdo, 'b');
    $fragTrans = Scope::where($pdo, 't.');
}
$filterApplied = $branchId !== null;

$out = [
    'scope' => [
        'installed' => $scopeLoaded && br_col($pdo, 'users', 'location_id'),
        'known' => $scopeLoaded,
        'id' => $branchId,
        'name' => '',
        'pinned' => (($trace['source'] ?? '') === 'user'),
        'source' => (string) ($trace['source'] ?? 'unknown'),
        'canSwitch' => $scopeLoaded && Scope::isManager() && (($trace['source'] ?? '') !== 'user'),
        'options' => [],
        'filterApplied' => $filterApplied,
    ],
    'branches' => [],
    'unassigned' => null,
    'totals' => null,
    'transfers' => ['shape' => 'unknown', 'rows' => [], 'note' => ''],
    'generatedAt' => date('Y-m-d H:i:s'),
];
/* Scope::options() reads locations.code and .is_main. A tenant whose locations table is the pre-round-116
   shape does not have them, and this file has no business raising a 1054 in a panel that is only there to
   describe state — so the modern columns are checked first and the call is wrapped anyway. Found by
   executing the feed against the legacy table, not by reading it. */
if ($scopeLoaded && $out['scope']['canSwitch'] && method_exists('Scope', 'options')
    && !$noLocations && br_col($pdo, 'locations', 'code') && br_col($pdo, 'locations', 'is_main')) {
    try {
        $out['scope']['options'] = Scope::options($pdo);
    } catch (Throwable $e) {
        $degraded[] = 'scope.options: ' . substr($e->getMessage(), 0, 70);
    }
}

/* ------------------------------------------------------------ locations
   A tenant whose locations table does not exist is single-shop. That used to be an early Json::ok(): a
   graceful answer for a fetch, and fatal for branch.php, which INCLUDES this file to draw itself — so the
   fact is recorded and the query is skipped instead. Nothing else in the file reads locations. */
if ($noLocations) {
    $degraded[] = 'locations: table absent — this tenant is a single shop, and the page says so instead of showing an empty branch list';
    $out['singleShop'] = true;
}
$hasLocSales = br_col($pdo, 'sales', 'location_id');
$hasLocBatches = br_col($pdo, 'batches', 'location_id');
$hasLocTransfers = br_col($pdo, 'stock_transfers', 'from_location_id');
$hasCtrTransfers = br_col($pdo, 'stock_transfers', 'from_counter_id');

$rows = [];
$locCols = 'id, name, code, is_main, is_active';
if (!$noLocations) {
try {
    $rows = $pdo->query('SELECT ' . $locCols . ' FROM locations WHERE is_active = 1
                         ORDER BY is_main DESC, id')->fetchAll(PDO::FETCH_ASSOC);
    $sources['locations'] = count($rows) . ' active';
} catch (Throwable $e) {
    /* an older tenant's locations table may not carry code / is_main / is_active yet */
    $rows = $pdo->query('SELECT id, name FROM locations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $k => $r) { $rows[$k]['code'] = ''; $rows[$k]['is_main'] = 0; $rows[$k]['is_active'] = 1; }
    $sources['locations'] = count($rows) . ' active (legacy columns)';
}
}

/* ------------------------------------------------------------ per-branch aggregates
   One prepared statement per metric, bound with the branch id, rather than a GROUP BY: GROUP BY would
   report 0 for a branch that had no sales today and the page cannot tell "quiet shop" from "no data". */
$today = date('Y-m-d');
$fyStart = date('Y-m-01');
foreach ($rows as $r) {
    $lid = (int) $r['id'];
    $b = [
        'id' => $lid,
        'name' => (string) $r['name'],
        'code' => (string) ($r['code'] ?? ''),
        'isMain' => (int) ($r['is_main'] ?? 0) === 1,
        'current' => ($branchId !== null && $branchId === $lid),
        'today' => null, 'todayBills' => null, 'stockValue' => null, 'nearExpiry' => null, 'transfers' => null,
    ];
    if ($hasLocSales && br_table($pdo, 'sales')) {
        $v = br_one($pdo, 'SELECT COUNT(*) AS n, COALESCE(SUM(s.grand_total),0) AS amt FROM sales s
                        WHERE s.location_id = :l AND COALESCE(DATE(s.sale_date), DATE(s.created_at)) = :d',
            [':l' => $lid, ':d' => $today], 'sales.today', $degraded);
        if ($v !== null) { $b['today'] = round(br_num($v['amt']), 2); $b['todayBills'] = (int) $v['n']; }
    }
    if ($hasLocBatches && br_table($pdo, 'batches')) {
        $v = br_one($pdo, 'SELECT COALESCE(SUM(b.quantity * b.mrp),0) AS val,
                                  SUM(CASE WHEN b.expiry_date IS NOT NULL AND b.expiry_date <= :soon THEN 1 ELSE 0 END) AS nearx
                           FROM batches b WHERE b.location_id = :l',
            [':l' => $lid, ':soon' => date('Y-m-d', strtotime('+90 days'))], 'batches.value', $degraded);
        if ($v !== null) { $b['stockValue'] = round(br_num($v['val']), 2); $b['nearExpiry'] = (int) $v['nearx']; }
        $o = br_one($pdo, 'SELECT COUNT(*) AS n FROM stock_adjustments WHERE location_id = :l',
            [':l' => $lid], 'adjust.count', $degraded);
        if ($o !== null) { $b['adjustments'] = (int) $o['n']; }
    }
    if (($hasLocTransfers || $hasCtrTransfers) && br_table($pdo, 'stock_transfers')) {
        $col = $hasLocTransfers ? 'from_location_id' : 'from_counter_id';
        $v = br_one($pdo, "SELECT COUNT(*) AS n FROM stock_transfers t WHERE t.{$col} = :l OR t."
            . ($hasLocTransfers ? 'to_location_id' : 'to_counter_id') . " = :l2",
            [':l' => $lid, ':l2' => $lid], 'transfers.count', $degraded);
        if ($v !== null) { $b['transfers'] = (int) $v['n']; }
    }
    $out['branches'][] = $b;
}
if ($branchId !== null) {
    foreach ($out['branches'] as $k => $b) {
        if ($b['id'] === $branchId) { $out['scope']['name'] = $b['name']; }
    }
}
if ($out['scope']['name'] === '' && $branchId !== null) {
    $out['scope']['stale'] = true;
    $degraded[] = 'scope: branch #' . $branchId . ' is no longer an active location';
}

/* ------------------------------------------------------------ the unassigned bucket
   phase3.sql adds location_id as NULL, so on the day the split goes live every rupee and every batch is
   unassigned. Printing ₹0 per branch without this row reads as "the shops have no stock". */
if ($hasLocSales || $hasLocBatches) {
    $u = ['sales' => null, 'batches' => null, 'salesValue' => null];
    if ($hasLocSales) {
        $v = br_one($pdo, 'SELECT COUNT(*) AS n, COALESCE(SUM(s.grand_total),0) AS amt FROM sales s
                           WHERE s.location_id IS NULL', [], 'sales.unassigned', $degraded);
        if ($v !== null) { $u['sales'] = (int) $v['n']; $u['salesValue'] = round(br_num($v['amt']), 2); }
    }
    if ($hasLocBatches) {
        $v = br_one($pdo, 'SELECT COUNT(*) AS n FROM batches b WHERE b.location_id IS NULL',
            [], 'batches.unassigned', $degraded);
        if ($v !== null) { $u['batches'] = (int) $v['n']; }
    }
    $out['unassigned'] = $u;
}

/* ------------------------------------------------------------ headline totals
   Two sets, because the page has to be able to say which one it is painting. `store` is the whole shop
   group and never filtered; `scoped` is the same query with core/Scope.php's fragment appended, so it is
   the first number in this application that answers to the branch switcher. On a tenant where no branch is
   in force the fragment is empty and both come back identical — which is the truth, not a fallback. */
$storeT = br_one($pdo, 'SELECT COUNT(*) AS n, COALESCE(SUM(s.grand_total),0) AS amt FROM sales s
                        WHERE COALESCE(DATE(s.sale_date), DATE(s.created_at)) = :d', [':d' => $today], 'sales.store', $degraded);
$scopedT = br_one($pdo, 'SELECT COUNT(*) AS n, COALESCE(SUM(s.grand_total),0) AS amt FROM sales s
                         WHERE COALESCE(DATE(s.sale_date), DATE(s.created_at)) = :d' . $fragSales, [':d' => $today], 'sales.scoped', $degraded);
if ($storeT !== null || $scopedT !== null) {
    $out['totals'] = [
        'store' => $storeT === null ? null : ['today' => round(br_num($storeT['amt']), 2), 'bills' => (int) $storeT['n']],
        'scoped' => $scopedT === null ? null : ['today' => round(br_num($scopedT['amt']), 2), 'bills' => (int) $scopedT['n']],
        'fragment' => $fragSales,
        'scopedApplied' => $fragSales !== '',
    ];
}
if ($hasLocBatches && br_table($pdo, 'batches')) {
    $bs = br_one($pdo, 'SELECT COALESCE(SUM(b.quantity * b.mrp),0) AS val, COUNT(*) AS n FROM batches b
                        WHERE 1=1' . $fragBatches, [], 'batches.scoped', $degraded);
    $ba = br_one($pdo, 'SELECT COALESCE(SUM(b.quantity * b.mrp),0) AS val, COUNT(*) AS n FROM batches b',
        [], 'batches.store', $degraded);
    if ($bs !== null) {
        $out['totals']['stockScoped'] = ['value' => round(br_num($bs['val']), 2), 'batches' => (int) $bs['n']];
    }
    if ($ba !== null) {
        $out['totals']['stockStore'] = ['value' => round(br_num($ba['val']), 2), 'batches' => (int) $ba['n']];
    }
}

/* ------------------------------------------------------------ movements, labelled honestly */
if (br_table($pdo, 'stock_transfers')) {
    if ($hasLocTransfers && !$hasCtrTransfers) {
        $out['transfers']['shape'] = 'branch';
        $fromCol = 'from_location_id'; $toCol = 'to_location_id';
        $out['transfers']['note'] = 'Rows name locations: these are branch-to-branch movements.';
        $joinName = true;
    } elseif ($hasCtrTransfers && !$hasLocTransfers) {
        $out['transfers']['shape'] = 'desk';
        $fromCol = 'from_counter_id'; $toCol = 'to_counter_id';
        $out['transfers']['note'] = 'Rows name counters: desk-to-desk inside one shop, not between branches.';
        $joinName = false;
    } else {
        $out['transfers']['shape'] = 'both';
        $fromCol = $hasLocTransfers ? 'from_location_id' : 'from_counter_id';
        $toCol = $hasLocTransfers ? 'to_location_id' : 'to_counter_id';
        $out['transfers']['note'] = 'The table holds BOTH spellings of from/to. Anything written here is ambiguous — read the transfer-table row in optms-selfcheck.php before trusting a route.';
        $joinName = $hasLocTransfers;
    }
    /* $fragTrans names alias `t`, which is this table's alias — reusing the sales fragment here would
       filter on a column the query never declares (MySQL 1054) and quietly break the panel. */
    $sql = "SELECT t.id, t.qty, t.created_at, t.{$fromCol} AS from_id, t.{$toCol} AS to_id"
        . (br_col($pdo, 'stock_transfers', 'status') ? ', t.status' : '')
        . (br_col($pdo, 'stock_transfers', 'notes') ? ', t.notes' : '')
        . ' FROM stock_transfers t WHERE 1=1';
    /* Scope::where() emits a fragment for a SINGLE column named location_id. stock_transfers has TWO
       branch columns — from_location_id and to_location_id — and a branch's movements are the rows where
       it is either end, so no one fragment can express it. The branch id is taken from Scope::id() (an
       integer this file already resolved, never a request value) and bound twice. Reusing $fragTrans here
       was the first draft's mistake: it produced `AND t.location_id = 2` against a table that has no such
       column, and the panel silently came back empty instead of erroring. */
    $trBind = [];
    if ($branchId !== null && ($out['transfers']['shape'] === 'branch' || $out['transfers']['shape'] === 'both')) {
        $sql .= ' AND (t.' . $fromCol . ' = :sloc OR t.' . $toCol . ' = :sloc2)';
        $trBind = [':sloc' => $branchId, ':sloc2' => $branchId];
    }
    $sql .= ' ORDER BY t.id DESC LIMIT 25';
    try {
        $st = $pdo->prepare($sql);
        $st->execute($trBind);
        $names = [];
        if ($joinName && br_table($pdo, 'locations')) {
            foreach ($pdo->query('SELECT id, name FROM locations')->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $names[(int) $l['id']] = (string) $l['name'];
            }
        }
        $out['transfers']['rows'] = array_map(function ($x) use ($names, $joinName) {
            $f = (int) $x['from_id']; $t2 = (int) $x['to_id'];
            return [
                'id' => (int) $x['id'], 'qty' => (int) $x['qty'],
                'at' => (string) ($x['created_at'] ?? ''),
                'status' => (string) ($x['status'] ?? ''),
                'from' => $joinName ? ($names[$f] ?? ('#' . $f)) : ('counter ' . $f),
                'to' => $joinName ? ($names[$t2] ?? ('#' . $t2)) : ('counter ' . $t2),
            ];
        }, $st->fetchAll(PDO::FETCH_ASSOC));
        $sources['stock_transfers'] = count($out['transfers']['rows']) . ' recent (' . $out['transfers']['shape'] . ')';
    } catch (Throwable $e) {
        $degraded[] = 'stock_transfers: ' . substr($e->getMessage(), 0, 70);
    }
} else {
    $out['transfers']['shape'] = 'absent';
    $out['transfers']['note'] = 'no stock_transfers table in this database';
}

/* ------------------------------------------------------------ what the page is allowed to claim */
$out['claims'] = [
    'scopeInstalled' => $out['scope']['installed'],
    /* A number may be described as "this branch" only when the filter was actually applied to it. */
    'canSayBranchOnly' => $filterApplied && ($hasLocSales || $hasLocBatches),
    'degraded' => $degraded,
    'sources' => $sources,
];

/* branch.php includes this file so the page can be drawn with real numbers before a single byte of
   JavaScript runs — the figures end up in the HTML the server sends, which also makes the RENDERING
   testable instead of only the code. Returning is how that caller takes the data; Json::ok() is how the
   endpoint answers a fetch. The rig sets the same flag, so the harness exercises this path, not a copy. */
if (!empty($GLOBALS['OPTMS_BRANCH_RETURN'])) { return $out; }

Json::ok(['data' => $out]);
