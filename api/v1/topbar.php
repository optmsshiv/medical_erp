<?php
/* ---------------------------------------------------------------------------
 * api/v1/topbar.php — everything the app chrome needs that bootstrap.php must NOT carry.
 *
 * WHY A SEPARATE ENDPOINT
 *   api/v1/bootstrap.php is on the critical path of every page: it is the boot fetch that
 *   renders the whole catalog before the first paint. A notification feed counts rows across
 *   batches, sales, purchases, prescriptions and the offline journal — that belongs in an async
 *   call that can be late by 200 ms, never in boot. This file is fetched after the shell paints,
 *   then re-fetched every 90 s and on tab focus. bootstrap.php is not modified at all.
 *
 * RETURNS  { ok, data: { fy, store, branch, notifications, sources } }
 *   fy            current financial year, from the same rule that numbers the invoices (core/Fy.php)
 *   store         code / state / type / name — the pieces bootstrap.php does not publish
 *   branch        locations list + real movement per branch (multi-branch read-only slice)
 *   notifications grouped, priority-sorted feed. items[] carry a stable `key` so the browser can
 *                 remember what you have seen (localStorage, per device — no new table)
 *   sources       which checks ran and which were skipped because this tenant's database has no
 *                 such table. Honest, because silently dropping a whole group is indistinguishable
 *                 from "nothing to report".
 *
 * NOTHING HERE WRITES. No table is created, no ALTER is run, no session is mutated. Read-only:
 * a store can upload this file and roll it back with no trace.
 * ------------------------------------------------------------------------- */
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
if (is_file(dirname(__DIR__, 2) . '/core/Fy.php')) {
    require_once dirname(__DIR__, 2) . '/core/Fy.php';
}

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Json::error('Method not allowed.', 405);
}

$pdo = Tenant::db();
// Fast authenticated identity path: no notification, financial-year or branch queries.
if (isset($_GET['identity']) && $_GET['identity'] === '1') {
    $tenant = Tenant::current();
    $identity = ['name' => trim((string) ($tenant['name'] ?? '')), 'gstin' => ''];
    try {
        $st = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('store_name', 'store_gstin')");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $value = trim((string) ($row['setting_value'] ?? ''));
            if ($row['setting_key'] === 'store_name' && $value !== '') $identity['name'] = $value;
            if ($row['setting_key'] === 'store_gstin') $identity['gstin'] = $value;
        }
    } catch (Throwable $e) { /* Keep the tenant-name fallback. */ }
    Json::ok(['data' => ['store' => $identity]]);
    exit;
}

$want = array_filter(array_map('trim', preg_split('/[,\s]+/', (string) ($_GET['groups'] ?? ''))));
$wantAll = $want === [];
$wantIt = function ($k) use ($want, $wantAll) { return $wantAll || in_array($k, $want, true); };

/* ---------------------------------------------------------------- helpers -- */

/** Memoised. A missing table is normal here — never let it become a 500. */
function tb_has(PDO $pdo, $table)
{
    static $seen = [];
    if (isset($seen[$table])) { return $seen[$table]; }
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $st->execute([$table]);
        $seen[$table] = (int) $st->fetchColumn() > 0;
    } catch (Throwable $e) {
        $seen[$table] = false;
    }
    return $seen[$table];
}

/** One row, tolerant: returns [] on a missing table or a dead query, and remembers it. */
function tb_one(PDO $pdo, $sql, array $args, &$sources, $tag)
{
    try {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $sources[$tag] = 'ok';
        return is_array($row) ? $row : [];
    } catch (Throwable $e) {
        $sources[$tag] = 'unavailable: ' . substr($e->getMessage(), 0, 90);
        return [];
    }
}

function tb_inr($n)
{
    $n = (float) $n;
    if ($n >= 10000000) { return '₹' . number_format($n / 10000000, 2) . ' Cr'; }
    if ($n >= 100000) { return '₹' . number_format($n / 100000, 2) . ' L'; }
    if ($n >= 1000) { return '₹' . number_format($n / 1000, 1) . 'k'; }
    return '₹' . number_format($n, 0);
}

function tb_days($d)
{
    $d = (int) $d;
    if ($d === 0) { return 'today'; }
    if ($d === 1) { return 'tomorrow'; }
    if ($d === -1) { return 'yesterday'; }
    return $d > 0 ? 'in ' . $d . ' days' : abs($d) . ' days ago';
}

$items = [];
$sources = [];
$add = function ($group, $priority, $tone, $icon, $title, $body, $meta, $href, $key) use (&$items) {
    $items[] = [
        'key' => $group . ':' . $key, 'group' => $group, 'priority' => $priority,
        'tone' => $tone, 'icon' => $icon, 'title' => $title, 'body' => $body,
        'meta' => $meta, 'href' => $href,
    ];
};

/* ------------------------------------------------------------- 1 · store --- */
$settings = [];
if (tb_has($pdo, 'settings')) {
    try {
        $st = $pdo->query('SELECT setting_key, setting_value FROM settings');
        foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $settings[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
        $sources['settings'] = 'ok (' . count($settings) . ' keys)';
    } catch (Throwable $e) {
        $sources['settings'] = 'unavailable: ' . substr($e->getMessage(), 0, 90);
    }
}
$set = function ($k, $d = '') use ($settings) {
    $v = trim((string) ($settings[$k] ?? ''));
    return $v !== '' ? $v : $d;
};
$storeOut = [
    'name' => $set('store_name', ''),
    'code' => $set('store_code', ''),
    'state' => $set('store_state', ''),
    'type' => $set('store_type', 'retail'),
    'phone' => $set('store_phone', ''),
    'gstin' => $set('store_gstin', ''),
    'logo' => $set('store_logo', ''),
];

/* ---------------------------------------------------------------- 2 · FY --- */
$fyOut = ['label' => date('Y') . '-' . substr((string) (date('Y') + 1), -2), 'fallback' => true];
if (class_exists('Fy')) {
    $fyOut = Fy::info($pdo);
    $fyOut['fallback'] = false;
}

/* ------------------------------------------------------ 3 · compliance ----- */
if ($wantIt('compliance') && tb_has($pdo, 'batches')) {
    $r = tb_one($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(b.quantity),0) q,
                            COALESCE(SUM(b.quantity * b.purchase_rate),0) v
                        FROM batches b WHERE b.expiry_date < CURDATE() AND b.quantity > 0',
        [], $sources, 'expired');
    if ((int) $r['n'] > 0) {
        $add('compliance', 1, 'danger', 'calendar2-x-fill',
            $r['n'] . ' expired ' . ($r['n'] == 1 ? 'batch is' : 'batches are') . ' still in stock',
            tb_inr($r['v']) . ' of cost is sitting past its expiry date. It cannot be sold.',
            'Expiry Center', 'expiry-management.php', 'expired:' . $r['n']);
    }
    foreach ([[30, 2, 'warning'], [90, 3, 'info']] as $w) {
        list($days, $prio, $tone) = $w;
        $hi = $days === 90 ? ' AND b.expiry_date <= CURDATE() + INTERVAL ' . $days . ' DAY
                             AND b.expiry_date > CURDATE() + INTERVAL 30 DAY' : ' AND b.expiry_date <= CURDATE() + INTERVAL ' . $days . ' DAY';
        $r = tb_one($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(b.quantity),0) q,
                                  COALESCE(MIN(b.expiry_date),\'\') first_date
                            FROM batches b
                            WHERE b.expiry_date >= CURDATE()' . $hi . ' AND b.quantity > 0',
            [], $sources, 'expiring-' . $days);
        if ((int) $r['n'] > 0) {
            $label = $days === 30 ? '30' : '31–90';
            $add('compliance', $prio, $tone, 'calendar2-week',
                $r['n'] . ' ' . ($r['n'] == 1 ? 'batch expires' : 'batches expire') . ' in ' . $label . ' days',
                ($days === 90
                    ? 'Plan the sell-through now — returns are usually refused inside 90 days.'
                    : 'Earliest: ' . tb_days((int) floor((strtotime(substr((string) $r['first_date'], 0, 10)) - strtotime(date('Y-m-d'))) / 86400)) . '.'),
                'Expiry Center', 'expiry-management.php', 'expiring-' . $days . ':' . $r['n']);
        }
    }
}
if ($wantIt('compliance') && tb_has($pdo, 'medicines')) {
    /* Same rule as position() in api/v1/stock-overview.php: qty>0 and qty<=min_stock. The bell and
       the page it opens must agree, so this deliberately ignores medicines.reorder_level — see
       NOTES-round6.txt, finding F-1: the two thresholds already disagree on the Products page. */
    $r = tb_one($pdo, 'SELECT SUM(CASE WHEN t.qty = 0 THEN 1 ELSE 0 END) out_n,
                             SUM(CASE WHEN t.qty > 0 AND t.min_stock > 0 AND t.qty <= t.min_stock
                                       AND (t.next_expiry IS NULL OR t.next_expiry >= CURDATE()) THEN 1 ELSE 0 END) low_n
                      FROM (SELECT m.id, COALESCE(SUM(b.quantity),0) qty, COALESCE(m.min_stock,0) min_stock,
                                   MIN(CASE WHEN b.quantity > 0 THEN b.expiry_date END) next_expiry
                            FROM medicines m LEFT JOIN batches b ON b.medicine_id = m.id
                            GROUP BY m.id, m.min_stock) t', [], $sources, 'stock-levels');
    if ((int) $r['low_n'] > 0) {
        $add('compliance', 2, 'warning', 'exclamation-triangle',
            $r['low_n'] . ' ' . ($r['low_n'] == 1 ? 'product is' : 'products are') . ' below minimum stock',
            'Reorder before the shelf empties — a lost sale at the counter rarely comes back.',
            'Stock Overview', 'stock-overview.php', 'low:' . $r['low_n']);
    }
    if ((int) $r['out_n'] > 0) {
        $add('compliance', 2, 'danger', 'x-octagon',
            $r['out_n'] . ' ' . ($r['out_n'] == 1 ? 'product shows' : 'products show') . ' zero stock',
            'Customers are being told no today. Check whether the stock is in a batch that was never entered.',
            'Low stock list', 'medicine-master.php?stock=low', 'out:' . $r['out_n']);
    }
}

/* ---------------------------------------------------------- 4 · money ------ */
if ($wantIt('money') && tb_has($pdo, 'customers')) {
    $src = tb_has($pdo, 'v_customer_due_bills') ? 'v_customer_due_bills' : 'sales';
    /* v_customer_due_bills exposes the bill date as `sale_date`, NOT `invoice_date` — the supplier
       view uses invoice_date. Naming the wrong one is silently fatal for this whole item, which is
       why the group is asserted against the rig's own view definition in tools/sttest. */
    if ($src === 'v_customer_due_bills') {
        $r = tb_one($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(d.balance_due),0) amt,
                                 COALESCE(MAX(DATEDIFF(CURDATE(), d.sale_date)),0) oldest,
                                 COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), d.sale_date) > 90 THEN d.balance_due ELSE 0 END),0) aged90
                          FROM v_customer_due_bills d JOIN customers c ON c.id = d.customer_id
                          WHERE d.balance_due > 0
                            AND DATEDIFF(CURDATE(), d.sale_date) > COALESCE(c.credit_days, 0)',
            [], $sources, 'receivable-overdue');
    } else {
        $r = tb_one($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(s.balance_due),0) amt,
                                 COALESCE(MAX(DATEDIFF(CURDATE(), s.sale_date)),0) oldest,
                                 COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), s.sale_date) > 90 THEN s.balance_due ELSE 0 END),0) aged90
                          FROM sales s JOIN customers c ON c.id = s.customer_id
                          WHERE s.balance_due > 0
                            AND DATEDIFF(CURDATE(), s.sale_date) > COALESCE(c.credit_days, 0)',
            [], $sources, 'receivable-overdue');
    }
    if ((int) $r['n'] > 0) {
        $add('money', (int) $r['oldest'] > 90 ? 1 : 2, (int) $r['oldest'] > 90 ? 'danger' : 'warning', 'cash-stack',
            $r['n'] . ' customer ' . ($r['n'] == 1 ? 'bill is' : 'bills are') . ' past their credit days',
            tb_inr($r['amt']) . ' overdue, oldest ' . (int) $r['oldest'] . ' days'
                . ((float) $r['aged90'] > 0 ? ' · ' . tb_inr($r['aged90']) . ' beyond 90 days' : '') . '.',
            'Customer dues', 'customer-dues.php', 'receivable:' . $r['n'] . ':' . (int) $r['oldest']);
    }
    /* `over` is a reserved word in MariaDB (window functions), so the column is over_amt. */
    $r = tb_one($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(x.open_amt),0) amt, COALESCE(MAX(x.over_amt),0) worst
                       FROM (SELECT c.id, COALESCE(SUM(s.balance_due),0) open_amt,
                                    COALESCE(c.credit_limit,0) lim,
                                    COALESCE(SUM(s.balance_due),0) - COALESCE(c.credit_limit,0) over_amt
                             FROM customers c JOIN sales s ON s.customer_id = c.id
                             GROUP BY c.id, c.credit_limit HAVING lim > 0 AND over_amt > 0) x',
        [], $sources, 'credit-limit');
    if ((int) $r['n'] > 0) {
        $add('money', 2, 'warning', 'person-dash',
            $r['n'] . ' ' . ($r['n'] == 1 ? 'account is' : 'accounts are') . ' over their credit limit',
            'Worst is ' . tb_inr($r['worst']) . ' above the limit. Clear a payment before the next credit bill.',
            'Customers', 'customers.php', 'credit:' . $r['n']);
    }
}
if ($wantIt('money') && tb_has($pdo, 'purchases')) {
    /* The view nets purchase returns off the bill, the raw table does not — so use it when the
       tenant has it, and label the source so the activity page can say which one it counted. */
    $tbl = tb_has($pdo, 'v_supplier_due_bills') ? 'v_supplier_due_bills' : 'purchases';
    $r = tb_one($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(d.balance_due),0) amt,
                             COALESCE(MAX(DATEDIFF(CURDATE(), d.invoice_date)),0) oldest
                      FROM ' . $tbl . ' d WHERE d.balance_due > 0', [], $sources, 'payable');
    if ((int) $r['n'] > 0 && (int) $r['oldest'] >= 30) {
        $add('money', 2, 'warning', 'truck',
            $r['n'] . ' supplier ' . ($r['n'] == 1 ? 'bill is' : 'bills are') . ' open for 30+ days',
            tb_inr($r['amt']) . ' payable, oldest ' . (int) $r['oldest'] . ' days. Suppliers shorten your credit before they refuse the order.',
            'Supplier dues', 'supplier-dues.php', 'payable:' . $r['n'] . ':' . (int) $r['oldest']);
    }
}
if ($wantIt('money') && tb_has($pdo, 'cash_counts')) {
    $r = tb_one($pdo, 'SELECT COUNT(*) n, MAX(count_date) last FROM cash_counts', [], $sources, 'cash-count');
    $gap = $r['last'] ? (int) floor((strtotime(date('Y-m-d')) - strtotime(substr((string) $r['last'], 0, 10))) / 86400) : 999;
    if ((int) $r['n'] === 0 || $gap >= 3) {
        $add('money', 3, 'info', 'cash-coin',
            (int) $r['n'] === 0 ? 'No cash count has been recorded yet' : 'Cash counter not closed in ' . $gap . ' days',
            'A daily close is the only way to tell a shortage from a mistake. Takes two minutes at the counter.',
            'Cash Book', 'cash-book.php', 'cashcount:' . $gap);
    }
}

/* ------------------------------------------------------------ 5 · rx ------- */
if ($wantIt('rx') && tb_has($pdo, 'rx_inbox')) {
    $r = tb_one($pdo, 'SELECT COUNT(*) n, MIN(created_at) oldest FROM rx_inbox WHERE claimed = 0',
        [], $sources, 'rx-inbox');
    if ((int) $r['n'] > 0) {
        $add('rx', 1, 'primary', 'inbox',
            $r['n'] . ' ' . ($r['n'] == 1 ? 'prescription photo is' : 'prescription photos are') . ' waiting to be picked up',
            'A customer has sent a photo and is expecting a call. Oldest ' . tb_days(-1 * (int) floor((time() - strtotime((string) $r['oldest'])) / 86400)) . '.',
            'Scan & Send', 'prescriptions.php', 'inbox:' . $r['n']);
    }
}
if ($wantIt('rx') && tb_has($pdo, 'prescriptions')) {
    $r = tb_one($pdo, "SELECT COUNT(*) n, COALESCE(MAX(DATEDIFF(CURDATE(), rx_date)),0) oldest
                       FROM prescriptions
                       WHERE COALESCE(status,'') NOT IN ('Dispensed','Completed','Cancelled','Ready')
                         AND DATEDIFF(CURDATE(), rx_date) >= 1", [], $sources, 'rx-pending');
    if ((int) $r['n'] > 0) {
        $add('rx', 2, 'warning', 'file-medical',
            $r['n'] . ' pending ' . ($r['n'] == 1 ? 'prescription is' : 'prescriptions are') . ' untouched',
            'Nothing has been dispensed on them and they are at least a day old (oldest ' . (int) $r['oldest'] . ' days).',
            'Prescriptions', 'prescriptions.php', 'rxpending:' . $r['n']);
    }
}

/* -------------------------------------------------------- 6 · offline ------ */
if ($wantIt('system') && tb_has($pdo, 'offline_journal')) {
    /* NB: their offline_journal has applied_at, not created_at — naming a column that does not exist
       would make this whole group silently vanish, which is the failure mode I am testing for. */
    $r = tb_one($pdo, "SELECT COUNT(*) n, MIN(applied_at) oldest, COALESCE(MAX(hold_reason),'') reason
                       FROM offline_journal WHERE status NOT IN ('applied','voided')",
        [], $sources, 'offline-queue');
    if ((int) $r['n'] > 0) {
        $add('system', 1, 'danger', 'cloud-arrow-up',
            $r['n'] . ' offline ' . ($r['n'] == 1 ? 'sale is' : 'sales are') . ' still on this device',
            'Until they sync, the stock and the GST numbers on the server are wrong.'
                . ($r['reason'] !== '' ? ' First one is held: ' . substr((string) $r['reason'], 0, 70) . '.' : ''),
            'Offline Billing', 'offline-admin.php', 'offqueue:' . $r['n']);
    }
}

/* ------------------------------------------------------- order + payload --- */
/* Priority first, then the group order the activity page shows. Cap the bell at 12; the page
   asks for the same feed and renders all of it. */
$gOrder = ['compliance' => 0, 'money' => 1, 'rx' => 2, 'system' => 3];
usort($items, function ($a, $b) use ($gOrder) {
    if ($a['priority'] !== $b['priority']) { return $a['priority'] - $b['priority']; }
    return ($gOrder[$a['group']] ?? 9) <=> ($gOrder[$b['group']] ?? 9);
});
$counts = ['compliance' => 0, 'money' => 0, 'rx' => 0, 'system' => 0];
foreach ($items as $it) { $counts[$it['group']] = (int) ($counts[$it['group']] ?? 0) + 1; }

$branchOut = ['multi' => false, 'count' => 0, 'list' => [], 'main' => '', 'mainCode' => '',
              'kind' => 'none', 'note' => ''];
if ($wantIt('branch') && tb_has($pdo, 'locations')) {
    $rows = [];
    /* Two shapes of this table are live in the field. New tenants get the round-115 DDL (primary key,
       code, is_main); tenants provisioned before it may still hold the original six-column keyless table,
       which has NO is_main and NO code. Asking for those columns on such a database throws, and the old
       code caught that and gave up — so on every legacy client the branch chip silently lost its list.
       Try the rich shape, fall back to the shape that must exist, and say which one was used. */
    $rich = true;
    try {
        $st = $pdo->query('SELECT id, code, name, address, phone, is_main, is_active FROM locations '
            . 'ORDER BY is_main DESC, is_active DESC, name ASC');
        $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $rich = false;
        try {
            /* every column this app has ever had on locations, and nothing more: no id, no code, no is_main */
            $st = $pdo->query('SELECT name, address, phone, is_active FROM locations ORDER BY is_active DESC, name ASC');
            $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach (array_keys($rows) as $q) { $rows[$q]['id'] = $q + 1; }   /* display order, not a key */
            $sources['locations'] = 'legacy table (no id/code/is_main columns): ' . count($rows) . ' rows read';
        } catch (Throwable $e2) {
            $sources['locations'] = 'unavailable: ' . substr($e2->getMessage(), 0, 90);
        }
    }
    $moves = [];
    if (!$rich && $rows) {
        $sources['stock_transfers'] = 'skipped: a keyless locations table has no id to match transfers on';
    }
    if ($rich && tb_has($pdo, 'stock_transfers')) {
        /* One row per (branch, direction) — clearer than a two-column aggregate, and it means a
           branch with only inbound movement still shows up. */
        try {
            $st = $pdo->query("SELECT loc, kind, n, q, last_move FROM (
                                 SELECT from_location_id loc, 'sent' kind, COUNT(*) n, COALESCE(SUM(qty),0) q, MAX(created_at) last_move
                                   FROM stock_transfers WHERE status = 'completed' GROUP BY from_location_id
                                 UNION ALL
                                 SELECT to_location_id loc, 'recv' kind, COUNT(*) n, COALESCE(SUM(qty),0) q, MAX(created_at) last_move
                                   FROM stock_transfers WHERE status = 'completed' GROUP BY to_location_id
                               ) t");
            foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $m) {
                $id = (int) $m['loc'];
                $k = (string) $m['kind'];
                $moves[$id][$k] = (int) $m['n'];
                $moves[$id][$k . 'Qty'] = (int) $m['q'];
                $cur = (string) ($moves[$id]['last'] ?? '');
                $new = (string) $m['last_move'];
                $moves[$id]['last'] = $cur > $new ? $cur : $new;
            }
            $sources['stock_transfers'] = 'ok (' . count($moves) . ' branches with movement)';
        } catch (Throwable $e) { /* movement is a bonus, not a promise */
            $sources['stock_transfers'] = 'unavailable: ' . substr($e->getMessage(), 0, 90);
        }
    }
    foreach ($rows as $r) {
        if (!(int) ($r['is_active'] ?? 1)) { continue; }
        $id = (int) $r['id'];
        $isMain = $rich ? (bool) (int) ($r['is_main'] ?? 0) : false;
        if ($isMain && $branchOut['main'] === '') {
            $branchOut['main'] = (string) $r['name'];
            $branchOut['mainCode'] = (string) ($r['code'] ?? '');
        }
        $branchOut['list'][] = [
            'id' => $id, 'name' => $r['name'], 'address' => $r['address'], 'phone' => $r['phone'],
            'code' => (string) ($r['code'] ?? ''), 'isMain' => $isMain,
            'sent' => (int) ($moves[$id]['sent'] ?? 0), 'sentQty' => (int) ($moves[$id]['sentQty'] ?? 0),
            'received' => (int) ($moves[$id]['recv'] ?? 0), 'recvQty' => (int) ($moves[$id]['recvQty'] ?? 0),
            'lastMove' => (string) ($moves[$id]['last'] ?? ''),
        ];
    }
    $branchOut['count'] = count($branchOut['list']);
    $branchOut['multi'] = $branchOut['count'] > 1;
    /* What the chip prints under the store name. A single-branch tenant IS the main branch; a multi
       tenant names how many. If the main row could not be identified (legacy table, or nothing ticked
       main) it says "location" rather than inventing "Main branch" — the chip must not claim a fact the
       database does not hold, which is the same rule the BRANCHES.md note follows. */
    if ($branchOut['count'] === 0) { $branchOut['kind'] = 'none'; }
    elseif ($branchOut['main'] !== '') { $branchOut['kind'] = $branchOut['multi'] ? 'multi-main' : 'single'; }
    else { $branchOut['kind'] = $branchOut['multi'] ? 'multi' : 'unnamed'; }
    $branchOut['note'] = $branchOut['count'] === 0
        ? 'No branch is configured yet. The store itself is the only location.'
        : 'Stock, dues and invoices are recorded against the store, not against a branch. See BRANCHES.md for what a real split needs.';
} elseif ($wantIt('branch')) {
    $branchOut['kind'] = 'absent';
    $branchOut['note'] = 'This database has no locations table yet, so the app runs as a single location.';
}

/* ------------------------------------------------------------------ phase 3 · the active scope
 * Round 115/116 told the truth about branches: they are one row in locations and nothing else knows
 * about them. Phase 3 changes that, and the top bar has to say which of the two worlds this tenant is
 * in, per person:
 *
 *   installed=false  users.location_id does not exist — phase3.sql has not been run here.
 *   pinned=false     the signed-in user is not assigned to a branch (an admin, or an unsplit store).
 *   id/name          the branch their screens are filtered to, which core/Scope.php decided from the
 *                    database — NOT from a query string, so nobody can widen their own view with a URL.
 *
 * Deliberately not claimed here: whether any *number* on the page is actually scoped. That depends on the
 * endpoint the page called, and only some of them have been given Scope::where() so far. The note says
 * exactly that, because a chip that says "Outlet" while the stock table below it is the whole store is
 * the kind of lie this header has been built not to tell.
 */
$scopeOut = ['installed' => false, 'known' => false, 'id' => null, 'name' => '', 'pinned' => false,
             'canSwitch' => false, 'options' => [], 'note' => ''];
if ($wantIt('branch')) {
    if (!class_exists('Scope') && is_file(dirname(__DIR__, 2) . '/core/Scope.php')) {
        require_once dirname(__DIR__, 2) . '/core/Scope.php';
    }
    if (!class_exists('Scope')) {
        $scopeOut['note'] = 'core/Scope.php is not installed, so every screen shows the whole store.';
    } elseif (!tb_has($pdo, 'locations')) {
        $scopeOut['note'] = 'This database has no locations table yet, so there is nothing to scope to.';
    } else {
        $sid = Scope::id($pdo);
        $scopeOut['known'] = true;
        $scopeOut['installed'] = (Scope::trace()['source'] ?? '') !== 'not-installed';
        $scopeOut['pinned'] = (Scope::trace()['source'] ?? '') === 'user';
        $scopeOut['canSwitch'] = Scope::isManager() && !$scopeOut['pinned'];
        $scopeOptionsUnavailable = false;
        if ($scopeOut['canSwitch']) {
            try {
                $scopeOut['options'] = Scope::options($pdo);
            } catch (Throwable $e) {
                // An older locations schema (for example, no `code` column) must
                // not take down the whole top bar or invent a branch scope.
                $scopeOut['canSwitch'] = false;
                $scopeOut['options'] = [];
                $scopeOptionsUnavailable = true;
                $sources['scope_options'] = 'unavailable';
                error_log('[topbar] Branch switcher unavailable: ' . $e->getMessage());
            }
        }
        if ($sid !== null) {
            $scopeOut['id'] = $sid;
            try {
                $st = $pdo->prepare('SELECT name FROM locations WHERE id = :id LIMIT 1');
                $st->execute([':id' => $sid]);
                $scopeOut['name'] = (string) ($st->fetchColumn() ?: '');
            } catch (Throwable $e) {
                $scopeOut['name'] = '';
            }
            $scopeOut['note'] = $scopeOut['name'] === ''
                ? 'Scoped to branch #' . $sid . ', which no longer exists — pick a branch or clear it.'
                : 'Stock and bills shown for ' . $scopeOut['name'] . ' only, where the screen supports it.';
        } else {
            $scopeOut['note'] = $scopeOut['installed']
                ? 'You see every branch combined. Nothing is filtered until a person is pinned or you switch.'
                : 'Run phase3.sql on this database to pin staff to a branch.';
        }
        if ($scopeOptionsUnavailable) {
            $scopeOut['note'] .= ' Branch switching is temporarily unavailable; contact your administrator.';
        }
    }
}

Json::ok(['data' => [
    'fy' => $fyOut,
    'store' => $storeOut,
    'branch' => $branchOut,
    'scope' => $scopeOut,
    'notifications' => [
        'generatedAt' => date('c'),
        'total' => count($items),
        'counts' => $counts,
        'items' => $items,
        'bell' => array_slice($items, 0, 12),
    ],
    'sources' => $sources,
]]);
