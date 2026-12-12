<?php
/**
 * Supplier settlement self-check — READ ONLY, writes nothing to the database.
 *
 * Run it once after uploading core/Ledger.php:
 *   1. log into the store as usual
 *   2. open  https://YOUR-DOMAIN/ledger-selftest.php
 *   3. every line should say PASS
 *   4. DELETE this file afterwards
 *
 * Section A proves the arithmetic on your real PHP (the same figures you saw on
 * screen: 538 billed / 197 at the counter / 341 paid from Profile).
 * Section B re-runs the settlement against your LIVE database and checks the
 * invariant the ledger must obey: after account payments are apportioned, the
 * bills' remaining due must equal the supplier's account due exactly.
 */
session_start();
require __DIR__ . '/middleware/tenant.php';
require __DIR__ . '/core/Auth.php';
require_once __DIR__ . '/models/Manufacturer.php';
require_once __DIR__ . '/core/Ledger.php';

header('Content-Type: text/plain; charset=UTF-8');

if (!class_exists('Ledger')) {
    echo "FAIL: core/Ledger.php is not at " . __DIR__ . "/core/Ledger.php\n";
    exit;
}
if (!Auth::check()) {
    echo "Not logged in. Sign into the store first, then reload this page.\n";
    exit;
}

$pass = 0;
$fail = 0;
function fmt($v)
{
    return is_string($v) ? $v : number_format((float) $v, 2, '.', '');
}
function ok(string $label, $got, $want): void
{
    global $pass, $fail;
    $g = fmt($got);
    $w = fmt($want);
    $same = $g === $w;
    printf("  %s  %-42s got %s  want %s\n", $same ? 'PASS' : 'FAIL', $label, $g, $w);
    if ($same) {
        $pass++;
    } else {
        $fail++;
    }
}
function bill(array $over = []): array
{
    return array_merge([
        'id' => 1, 'supplier_id' => 7, 'invoice_no' => 'mp/2026/895', 'invoice_date' => '2026-12-12',
        'grand_total' => 538, 'amount_paid' => 197, 'balance_due' => 341,
        'return_credit' => 0, 'created_at' => '2026-12-12 16:35:00',
    ], $over);
}

echo "A. arithmetic (your PHP " . PHP_VERSION . ")\n";
$b = Ledger::settleBills([bill()], [7 => 341.0])[0];
ok('1. paid off from Profile -> due', $b['balance_due'], 0);
ok('1. seconds survive when stored', Ledger::time('2026-12-12 16:35:07'), '16:35:07');
ok('1. minute-only column', Ledger::time('2026-12-12 16:35'), '16:35');
ok('1. plain date -> no fake time', Ledger::time('2026-12-12'), '');
ok('1. paid total on the bill', $b['amount_paid'], 538);
ok('1. share taken from account', $b['paid_by_account'], 341);
ok('1. status', Ledger::billStatus($b), 'Paid');
ok('1. time shown', Ledger::time($b['created_at']), '16:35:00');

$b = Ledger::settleBills([bill()], [])[0];
ok('2. no account payment -> due', $b['balance_due'], 341);
ok('2. no account payment -> status', Ledger::billStatus($b), 'Partial');

$b = Ledger::settleBills([bill(['invoice_no' => 'ml/2026/569', 'supplier_id' => 4, 'grand_total' => 956, 'amount_paid' => 500, 'balance_due' => 456])], [4 => 456.0])[0];
ok('3. 956 bill -> due', $b['balance_due'], 0);
ok('3. 956 bill -> paid', $b['amount_paid'], 956);

$bills = Ledger::settleBills([
    bill(['id' => 3, 'supplier_id' => 9, 'invoice_no' => 'C', 'invoice_date' => '2026-03-03', 'grand_total' => 400, 'amount_paid' => 0, 'balance_due' => 400]),
    bill(['id' => 1, 'supplier_id' => 9, 'invoice_no' => 'A', 'invoice_date' => '2026-01-01', 'grand_total' => 200, 'amount_paid' => 0, 'balance_due' => 200]),
    bill(['id' => 2, 'supplier_id' => 9, 'invoice_no' => 'B', 'invoice_date' => '2026-02-02', 'grand_total' => 300, 'amount_paid' => 0, 'balance_due' => 300]),
], [9 => 250.0]);
$byNo = [];
foreach ($bills as $row) {
    $byNo[$row['invoice_no']] = $row;
}
ok('4. oldest bill settled first', $byNo['A']['balance_due'], 0);
ok('4. next bill takes remainder', $byNo['B']['paid_by_account'], 50);
ok('4. next bill still owes', $byNo['B']['balance_due'], 250);
ok('4. newest bill untouched', $byNo['C']['balance_due'], 400);
ok('4. statuses A/B/C', Ledger::billStatus($byNo['A']) . '/' . Ledger::billStatus($byNo['B']) . '/' . Ledger::billStatus($byNo['C']), 'Paid/Partial/Due');

$b = Ledger::settleBills([bill(['supplier_id' => 5, 'grand_total' => 500, 'amount_paid' => 0, 'balance_due' => 500])], [5 => 700.0])[0];
ok('5. overpayment never negative', $b['balance_due'], 0);
ok('5. allocation capped at bill', $b['paid_by_account'], 500);

$two = Ledger::settleBills([
    bill(['id' => 11, 'supplier_id' => 7, 'grand_total' => 100, 'amount_paid' => 0, 'balance_due' => 100]),
    bill(['id' => 12, 'supplier_id' => 8, 'invoice_date' => '2026-01-11', 'invoice_no' => 'S8', 'grand_total' => 100, 'amount_paid' => 0, 'balance_due' => 100]),
], [7 => 100.0]);
ok('6. supplier 7 settled', $two[0]['balance_due'], 0);
ok('6. supplier 8 unaffected', $two[1]['balance_due'], 100);

function rows(string $sql): array
{
    $r = Manufacturer::query($sql);
    return is_array($r) ? $r : [];
}

echo "\nB. live database\n";
$pool = [];
try {
    foreach (rows("SELECT party_id, COALESCE(SUM(amount), 0) AS paid FROM payments WHERE party_type = 'supplier' GROUP BY party_id") as $r) {
        $pool[(int) $r['party_id']] = round((float) $r['paid'], 2);
    }
} catch (Throwable $e) {
    echo "  payments table unreadable: " . $e->getMessage() . "\n";
}
if (!$pool) {
    echo "  (no account-level supplier payments recorded yet — section A already proved the arithmetic)\n";
}
foreach ($pool as $sid => $paid) {
    $name = '';
    try {
        $n = rows('SELECT name FROM suppliers WHERE id = ' . (int) $sid . ' LIMIT 1');
        $name = $n ? (string) $n[0]['name'] : '#' . $sid;
    } catch (Throwable $e) {
        $name = '#' . $sid;
    }
    $sql = 'SELECT p.id, p.supplier_id, p.invoice_no, p.invoice_date, p.grand_total, p.amount_paid,
                   p.balance_due, p.created_at,
                   COALESCE((SELECT SUM(pr.credit_amount) FROM purchase_returns pr WHERE pr.purchase_id = p.id), 0) AS return_credit
            FROM purchases p WHERE p.supplier_id = ' . (int) $sid . ' ORDER BY p.invoice_date, p.id';
    try {
        $bills = Ledger::settleBills(rows($sql), [$sid => $paid]);
    } catch (Throwable $e) {
        echo "  " . $name . ': purchases unreadable — ' . $e->getMessage() . "\n";
        continue;
    }
    $rawDue = 0.0;
    $effDue = 0.0;
    foreach ($bills as $row) {
        $rawDue += (float) $row['bill_balance_due'];
        $effDue += (float) $row['balance_due'];
    }
    printf("  %s — billed %s, on bills %s, via account %s\n", $name,
        fmt(array_sum(array_map(fn ($r) => (float) $r['grand_total'], $bills))),
        fmt(array_sum(array_map(fn ($r) => (float) $r['bill_amount_paid'], $bills))), fmt($paid));
    foreach ($bills as $row) {
        printf("      %-14s %-12s total %8s  paid %8s (bill %8s + acct %8s)  due %8s  %s %s\n",
            $row['invoice_no'], substr((string) $row['invoice_date'], 0, 10), fmt($row['grand_total']),
            fmt($row['amount_paid']), fmt($row['bill_amount_paid']), fmt($row['paid_by_account']),
            fmt($row['balance_due']), Ledger::billStatus($row),
            Ledger::time($row['created_at'] ?? '') ? '@ ' . Ledger::time($row['created_at']) : '');
    }
    ok('  ' . $name . ': bills due == account due', $effDue, round(max(0, $rawDue - $paid), 2));
}

echo "\nC. endpoint agreement (the real files, fetched over loopback with your session)\n";
/** Fetch one of our own API endpoints using the caller's session cookie. */
function apiJson(string $path): ?array
{
    $sid = isset($_COOKIE['PHPSESSID']) ? preg_replace('/[^a-z0-9]/i', '', (string) $_COOKIE['PHPSESSID']) : '';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
    $url = $scheme . '://' . $host . $dir . '/api/v1/' . ltrim($path, '/');
    $ctx = stream_context_create(['http' => [
        'header' => "Cookie: PHPSESSID={$sid}\r\nX-Requested-With: fetch\r\nAccept: application/json\r\n",
        'ignore_errors' => true,
        'timeout' => 25,
    ]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        echo "  could not reach {$url} (server cannot call itself) — section C skipped\n";
        return null;
    }
    $j = json_decode($raw, true);
    if (!is_array($j)) {
        echo "  {$path} did not return JSON — got " . substr(preg_replace('/\s+/', ' ', $raw), 0, 90) . "\n";
        return null;
    }
    return $j;
}

$boot = apiJson('bootstrap.php');
$dues = apiJson('supplier-dues.php');
if ($boot && $dues) {
    $led = [];
    foreach ((($dues['data']['suppliers']) ?? []) as $r) {
        $led[(int) $r['supplier_id']] = $r;
    }
    $drift = 0;
    $checked = 0;
    foreach ((($boot['data']['suppliers']) ?? []) as $s) {
        $id = (int) $s['id'];
        if (!isset($led[$id])) {
            continue;
        }
        $checked++;
        $bDue = round((float) $s['due'], 2);
        $lDue = round((float) $led[$id]['outstanding'], 2);
        $bPaid = round((float) $s['paid'], 2);
        $lPaid = round(max((float) $led[$id]['amount_paid'], (float) $led[$id]['payments']) + min((float) $led[$id]['amount_paid'], (float) $led[$id]['payments']), 2);
        if (abs($bDue - $lDue) > 0.009 || abs($bPaid - $lPaid) > 0.009) {
            $drift++;
            printf("  DRIFT  %-24s bootstrap due %8s paid %8s | ledger due %8s paid %8s\n",
                substr($s['name'], 0, 24), fmt($bDue), fmt($bPaid), fmt($lDue), fmt($lPaid));
        }
    }
    printf("  %s  suppliers: bootstrap and the dues ledger agree for %d of %d\n", $drift ? 'FAIL' : 'PASS', $checked - $drift, $checked);
    if ($drift) {
        $fail++;
    } else {
        $pass++;
    }
    if ($checked === 0) {
        echo "  (no supplier rows to compare)\n";
    }
} else {
    echo "  bootstrap.php / supplier-dues.php unreadable — nothing compared\n";
}

$cd = apiJson('customer-dues.php');
if ($boot && $cd) {
    $cled = [];
    foreach ((($cd['data']['customers']) ?? []) as $r) {
        $cled[(int) $r['customer_id']] = $r;
    }
    $cdrift = 0;
    $cc = 0;
    foreach ((($boot['data']['customers']) ?? []) as $c) {
        $id = (int) $c['id'];
        if (!isset($cled[$id])) {
            continue;
        }
        $cc++;
        if (abs(round((float) $c['due'], 2) - round((float) $cled[$id]['outstanding'], 2)) > 0.009) {
            $cdrift++;
            printf("  DRIFT  %-24s bootstrap due %8s | ledger due %8s\n",
                substr($c['name'], 0, 24), fmt((float) $c['due']), fmt((float) $cled[$id]['outstanding']));
        }
    }
    printf("  %s  customers: bootstrap and the dues ledger agree for %d of %d\n", $cdrift ? 'FAIL' : 'PASS', $cc - $cdrift, $cc);
    if ($cdrift) {
        $fail++;
    } else {
        $pass++;
    }
    if ($cc === 0) {
        echo "  (no customer rows to compare)\n";
    }
} else {
    echo "  customer-dues.php unreadable — customers not compared\n";
}

printf("\n%s — %d passed, %d failed\n", $fail ? 'PROBLEMS FOUND' : 'ALL CHECKS PASSED', $pass, $fail);
echo "Now delete this file: " . __FILE__ . "\n";
