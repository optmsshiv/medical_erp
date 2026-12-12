<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/Ledger.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

/**
 * One party's ledger: their bills and the payments recorded against the account.
 *
 * The old version read straight off sales/purchases and stamped
 * `'Paid' : 'Due'` from balance_due alone. That was wrong twice over:
 *   - a bill paid at the counter and finished later through the Payments page
 *     kept its stored balance_due, so it read "Due" forever, and
 *   - a bill part-paid at the counter could never read "Partial" at all.
 * Those receipts live in the payments table, on the ACCOUNT, and never touch the
 * bill row — so they are apportioned onto bills here, oldest first, at read time
 * (core/Ledger.php). Nothing is written; deleting a payment reopens the bill.
 *
 * Response keys keep their old names so existing pages keep working; added per
 * invoice: paid, due (effective), time, bill_amount_paid, bill_balance_due,
 * paid_by_account, and a 'Partial' status the badge already understands.
 */

$partyType = $_GET['type'] ?? '';
$partyId   = (int) ($_GET['id'] ?? 0);

if (!in_array($partyType, ['customer', 'supplier'], true) || !$partyId) {
    Json::error('Invalid request.', 422);
}

$pdo = Tenant::db();

/** Rows, or null when this SQL shape is not available on this tenant. */
function ledgerRows(PDO $pdo, string $sql, array $params): ?array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return null;
    }
}

$isCustomer = $partyType === 'customer';
$table      = $isCustomer ? 'sales' : 'purchases';
$dateCol    = $isCustomer ? 'sale_date' : 'invoice_date';
$partyCol   = $isCustomer ? 'customer_id' : 'supplier_id';

/* amount_paid is what the bill settled at the counter, created_at is what puts a
   time on the line. Both are tried first and dropped silently on an older schema,
   so a tenant missing a column still gets a ledger — with no time, never a
   fabricated one. */
$colsWith = "id, {$partyCol} AS party_id, invoice_no AS no, {$dateCol} AS date, grand_total AS amount,
            payment_mode AS mode, amount_paid, balance_due, created_at";
$colsBare = "id, {$partyCol} AS party_id, invoice_no AS no, {$dateCol} AS date, grand_total AS amount,
            payment_mode AS mode, balance_due";
$order = "{$dateCol} DESC, id DESC";

$rows = ledgerRows($pdo, "SELECT {$colsWith} FROM {$table} WHERE {$partyCol} = :id ORDER BY {$order}", ['id' => $partyId]);
if ($rows === null) {
    $rows = ledgerRows($pdo, "SELECT {$colsBare}, 0 AS amount_paid, NULL AS created_at FROM {$table} WHERE {$partyCol} = :id ORDER BY {$order}", ['id' => $partyId]) ?: [];
}

$accountPaid = 0.0;
$sum = ledgerRows(
    $pdo,
    'SELECT COALESCE(SUM(amount), 0) AS paid FROM payments WHERE party_type = :type AND party_id = :id',
    ['type' => $partyType, 'id' => $partyId]
);
if ($sum) {
    $accountPaid = round((float) ($sum[0]['paid'] ?? 0), 2);
}

$invoices = array_map(function ($r) {
    $due = (float) ($r['balance_due'] ?? 0);
    $paid = (float) ($r['amount_paid'] ?? 0);
    return [
        'id' => (int) ($r['id'] ?? 0),
        'party_id' => (int) ($r['party_id'] ?? 0),
        'no' => (string) ($r['no'] ?? ''),
        'date' => (string) ($r['date'] ?? ''),
        'amount' => (float) ($r['amount'] ?? 0),
        'grand_total' => (float) ($r['amount'] ?? 0),
        'mode' => (string) ($r['mode'] ?? ''),
        'paid' => $paid,
        'due' => $due,
        'amount_paid' => $paid,
        'balance_due' => $due,
        'time' => Ledger::time($r['created_at'] ?? ''),
        'status' => $due <= 0.009 ? 'Paid' : ($paid > 0.009 ? 'Partial' : 'Due'),
    ];
}, $rows);

$invoices = Ledger::settleBills($invoices, [$partyId => $accountPaid], 'party_id', 'date');
foreach ($invoices as $i => $row) {
    /* settleBills rewrote amount_paid / balance_due to the effective figures;
       mirror them onto the keys this endpoint has always exposed. */
    $invoices[$i]['paid'] = $row['amount_paid'];
    $invoices[$i]['due'] = $row['balance_due'];
    $invoices[$i]['status'] = Ledger::billStatus($row);
}

$paySql = 'id, amount, mode, payment_date AS date, note, created_at';
$payments = ledgerRows(
    $pdo,
    "SELECT {$paySql} FROM payments WHERE party_type = :type AND party_id = :id ORDER BY payment_date DESC, id DESC",
    ['type' => $partyType, 'id' => $partyId]
);
if ($payments === null) {
    $payments = ledgerRows(
        $pdo,
        "SELECT id, amount, mode, payment_date AS date, note, NULL AS created_at FROM payments WHERE party_type = :type AND party_id = :id ORDER BY payment_date DESC, id DESC",
        ['type' => $partyType, 'id' => $partyId]
    ) ?: [];
}
$payments = array_map(fn ($r) => [
    'id' => (int) $r['id'],
    'amount' => (float) $r['amount'],
    'mode' => (string) $r['mode'],
    'date' => (string) $r['date'],
    'time' => Ledger::time($r['created_at'] ?? ''),
    'note' => (string) ($r['note'] ?? ''),
], $payments);

Json::ok([
    'invoices' => $invoices,
    'payments' => $payments,
    'account_paid' => $accountPaid,
    'billed' => round(array_sum(array_map(fn ($r) => (float) $r['amount'], $invoices)), 2),
    'settled' => round(array_sum(array_map(fn ($r) => (float) $r['paid_by_account'], $invoices)), 2),
]);
