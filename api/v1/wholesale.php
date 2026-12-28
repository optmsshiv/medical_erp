<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/models/Customer.php';
require dirname(__DIR__, 2) . '/models/Medicine.php';
require dirname(__DIR__, 2) . '/models/Sale.php';
require dirname(__DIR__, 2) . '/models/SaleItem.php';
require_once dirname(__DIR__, 2) . '/core/WholesaleTax.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';
require_once dirname(__DIR__,2).'/core/GstDefault.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

MenuGate::requireLabel('Wholesale Billing');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Json::error('Method not allowed.', 405);
}

/**
 * Wholesale invoice — POST /api/v1/wholesale.php
 *
 * Hardening over the first draft:
 *  · GST-clean WS/YYYY-YY/#### series from a locked counter (no gaps from retail sales)
 *  · idempotent posting — a client UUID can never create a second invoice
 *  · expired batches hard-blocked; one line can consume MULTIPLE batches (FEFO split)
 *  · billed rate may never exceed the batch's own MRP
 *  · credit bills honour customers.credit_limit — over-cap needs client acknowledgement
 */

$input = json_decode(file_get_contents('php://input'), true) ?? [];

$customerId     = (int) ($input['customerId'] ?? 0);
$interstate     = !empty($input['interstate']);
$schemeDiscPct  = min(100, max(0, (float) ($input['schemeDiscPct'] ?? 0)));
$overallDiscPct = min(100, max(0, (float) ($input['overallDiscPct'] ?? 0)));
$paymentMode    = $input['paymentMode'] ?? 'cash';
$items          = $input['items'] ?? [];
$idempotencyKey = substr(trim((string) ($input['idempotencyKey'] ?? '')), 0, 64);
$creditAck      = !empty($input['creditAcknowledged']);

if (!$customerId) {
    Json::error('Select a valid customer.', 422);
}
if (!in_array($paymentMode, ['cash', 'upi', 'bank', 'credit', 'split'], true)) {
    Json::error('Invalid payment method.', 422);
}
if (!is_array($items) || count($items) === 0) {
    Json::error('Add at least one item line.', 422);
}

$pdo = Tenant::db();
// Never accept a sale if the selected terms or payment breakdown cannot be stored.
try {
    $columns = $pdo->query('SHOW COLUMNS FROM sales')->fetchAll(PDO::FETCH_ASSOC);
    $fields = array_column($columns, 'Field');
    foreach (['cash_amount', 'upi_amount', 'bank_amount', 'credit_days_applied', 'due_date', 'tax_origin_state', 'tax_supply_state'] as $col) {
        if (!in_array($col, $fields, true)) {
            Json::error('Wholesale payment migration is required before billing. Missing sales.' . $col, 503);
        }
    }
} catch (Throwable $e) { Json::error('Could not verify the sales table. Contact the administrator.', 503); }

function wsPaise($value): int
{
    if (!is_numeric($value)) { throw new RuntimeException('Enter a valid non-negative payment amount.'); }
    $v = (float) $value;
    if (!is_finite($v) || $v < 0 || $v > 9999999999.99 || abs($v * 100 - round($v * 100)) > 0.000001) {
        throw new RuntimeException('Payment amounts must be non-negative and have at most two decimal places.');
    }
    return (int) round($v * 100);
}


/** Small infra tables — counters never share sequences across tiers. */
try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS invoice_series (
        fy VARCHAR(9) NOT NULL,
        prefix VARCHAR(12) NOT NULL,
        last_no INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (fy, prefix)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
} catch (Throwable $e) { /* usually exists */ }
try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS api_idempotency (
        k VARCHAR(64) NOT NULL PRIMARY KEY,
        invoice_no VARCHAR(60) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
} catch (Throwable $e) { /* usually exists */ }

function fyLabel(): string
{
    /* R106 — fy_start USED TO BE DECORATIVE. Settings stored it and nothing read it: invoice
       numbers were hard-locked to April here, so the field in Store Settings was a control
       wired to nothing. Now the store's own choice drives the number, with April as the
       default, which means a tenant that never touched the setting — every tenant today —
       gets byte-identical invoice numbers to yesterday. tools/sttest asserts that equality.
       Memoised: one query per request, and this runs on the invoice insert path. */
    static $m = null;
    if ($m === null) {
        $m = 4;
        try {
            $v = strtolower(trim((string) Tenant::db()
                ->query("SELECT setting_value FROM settings WHERE setting_key = 'fy_start'")->fetchColumn()));
            $months = ['january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
                       'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11,
                       'december' => 12];
            if (isset($months[$v])) { $m = $months[$v]; }
        } catch (Throwable $e) { /* tenant without a settings table: April, exactly as before */ }
    }
    $start = (int) date('n') >= $m ? (int) date('Y') : (int) date('Y') - 1;
    return $start . '-' . substr((string) ($start + 1), -2);
}

$inr = fn (float $n) => number_format($n, 2, '.', '');

try {
    $pdo->beginTransaction();
    $gstConfig=GstDefault::config($pdo,true);
    $saleToday = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));

    // ---------- Idempotency: refresh/retry must replay, never duplicate. ----------
    if ($idempotencyKey !== '') {
        $st = $pdo->prepare('SELECT invoice_no FROM api_idempotency WHERE k = :k FOR UPDATE');
        $st->execute(['k' => $idempotencyKey]);
        $prev = $st->fetch();
        if ($prev) {
            $pdo->commit();
            Json::ok([
                'id' => 0,
                'invoiceNo' => $prev['invoice_no'],
                'grandTotal' => 0,
                'balanceDue' => 0,
                'duplicate' => true,
            ]);
        }
    }

    // ---------- Party snapshot straight from the database, not client text. ----------
    $st = $pdo->prepare('SELECT id, name, business_name, type, gstin, dl_no, address, credit_limit, credit_days FROM customers WHERE id = :id LIMIT 1');
    $st->execute(['id' => $customerId]);
    $customer = $st->fetch();
    if (!$customer) {
        throw new RuntimeException('Select a valid customer.');
    }

    $taxContext = WholesaleTax::context($pdo, $customerId);
    if (!array_key_exists('interstate', $input) || !is_bool($input['interstate']) || $input['interstate'] !== $taxContext['interstate'] || (string)($input['taxOrigin'] ?? '') !== $taxContext['origin'] || (string)($input['taxSupply'] ?? '') !== $taxContext['supply']) throw new RuntimeException('Tax state changed. Refresh the dealer and verify GST before billing.');
    $interstate = $taxContext['interstate'];

    // ---------- Resolve lines → batch allocations (FEFO, expiry-safe, multi-batch). ----------
    $lines = [];
    $subtotal = 0.0;
    $lineDiscTotal = 0.0;
    $taxAtLineRate = 0.0;

    foreach ($items as $item) {
        $medId = (int) ($item['medId'] ?? 0);
        $qty   = (int) ($item['qty'] ?? 0);
        if (!$medId || $qty <= 0) {
            continue;
        }
        $medicine = Medicine::find($medId);
        if (!$medicine) {
            continue;
        }

        $freeQty  = max(0, (int) ($item['freeQty'] ?? 0));
        $rate     = max(0, (float) ($item['rate'] ?? $medicine['wholesale_rate']));
        $discPct  = min(100, max(0, (float) ($item['discPct'] ?? 0)));
        // Compare the reviewed rate to the current master under the same transaction.
        // Never silently turn NULL into 0%, and never replace a genuine 0% with 12%.
        $gstStmt = $pdo->prepare('SELECT gst_rate FROM medicines WHERE id = ? FOR UPDATE');
        $gstStmt->execute([$medId]); $gstRow = $gstStmt->fetch(PDO::FETCH_ASSOC);
        $resolved=GstDefault::resolve($gstRow['gst_rate'] ?? null,$gstConfig);
        $shownGst=$item['gstPct']??null; $shownSource=(string)($item['gstSource']??'');
        if ($resolved['rate']===null) throw new RuntimeException('GST is not set for '.$medicine['name'].'. Set an individual or default rate before billing.');
        if ($shownGst===null || $shownGst==='' || !is_numeric($shownGst) || !is_finite((float)$shownGst) || abs((float)$shownGst-$resolved['rate'])>0.000001 || $shownSource!==$resolved['source']) throw new RuntimeException('GST rate or source changed for '.$medicine['name'].'. Review the updated bill.');
        $gstPct=$resolved['rate'];
        $batchNo  = strtoupper(trim((string) ($item['batch'] ?? '')));
        $need     = $qty + $freeQty;

        // Candidates: a typed batch always goes first (validated: exists + unexpired),
        // then remaining stock flows across other batches FEFO.
        $candidates = [];
        if ($batchNo !== '' && $batchNo !== 'AUTO') {
            $b1 = $pdo->prepare('SELECT * FROM batches WHERE medicine_id = :m AND batch_no = :b LIMIT 1 FOR UPDATE');
            $b1->execute(['m' => $medId, 'b' => $batchNo]);
            $found = $b1->fetch();
            if (!$found) {
                throw new RuntimeException("Batch {$batchNo} of {$medicine['name']} is not in stock — clear the batch column and FEFO picks it for you.");
            }
            if ($found['expiry_date'] < date('Y-m-d')) {
                throw new RuntimeException("Batch {$batchNo} of {$medicine['name']} expired on {$found['expiry_date']} — expired stock cannot be billed.");
            }
            $candidates[] = $found;
        }
        $st = $pdo->prepare(
            'SELECT * FROM batches WHERE medicine_id = :m AND (quantity - COALESCE(reserved, 0)) > 0 AND expiry_date >= CURDATE() ORDER BY expiry_date ASC FOR UPDATE'
        );
        $st->execute(['m' => $medId]);
        foreach ($st->fetchAll() as $b) {
            $used = false;
            foreach ($candidates as $c) {
                if ((int) $c['id'] === (int) $b['id']) { $used = true; break; }
            }
            if (!$used) $candidates[] = $b;
        }

        // Allocate greedily across the candidates.
        $left = $need;
        $takes = [];
        foreach ($candidates as $b) {
            if ($left <= 0) break;
            $avail = (int) $b['quantity'] - (int) $b['reserved'];
            if ($avail <= 0) continue;
            // Legal ceiling: the billed rate may not cross the batch's own MRP.
            $bm = (float) $b['mrp'];
            if ($bm > 0 && $rate > $bm + 0.001) {
                throw new RuntimeException("Rate ₹{$inr($rate)} crosses the ₹{$inr($bm)} printed MRP on batch {$b['batch_no']} ({$medicine['name']}). Lower the rate — MRP is a ceiling.");
            }
            $take = min($left, $avail);
            $takes[] = ['batch' => $b, 'take' => $take];
            $left -= $take;
        }
        if ($left > 0) {
            $inStock = $need - $left;
            throw new RuntimeException("{$medicine['name']}: only {$inStock} unit(s) of saleable (unexpired) stock across batches — you asked for {$need}.");
        }

        $lineGross  = $qty * $rate;
        $thisDisc   = $lineGross * ($discPct / 100);
        $lineAmount = $lineGross - $thisDisc;

        $subtotal      += $lineGross;
        $lineDiscTotal += $thisDisc;
        $taxAtLineRate += $lineAmount * ($gstPct / 100);

        $lines[] = [
            'medId' => $medId, 'name' => $medicine['name'], 'hsn' => (string) ($medicine['hsn'] ?? ''),
            'qty' => $qty, 'freeQty' => $freeQty, 'rate' => $rate, 'discPct' => $discPct,
            'gstPct' => $gstPct, 'amount' => $lineAmount, 'totalQty' => $qty + $freeQty, 'takes' => $takes,
            'packQty' => isset($medicine['pack_qty']) && (int)$medicine['pack_qty'] > 0 ? (int)$medicine['pack_qty'] : null,
        ];
    }

    if (count($lines) === 0) {
        throw new RuntimeException('Add at least one valid item line.');
    }

    // Two-stage bill-level discount, same formula as the UI: scheme first, then overall.
    $afterLine  = $subtotal - $lineDiscTotal;
    $schemeAmt  = $afterLine * ($schemeDiscPct / 100);
    $overallAmt = ($afterLine - $schemeAmt) * ($overallDiscPct / 100);
    $discount   = $lineDiscTotal + $schemeAmt + $overallAmt;
    $taxable    = $afterLine - $schemeAmt - $overallAmt;

    // Spread the bill-level discount proportionally across the tax too.
    $taxAfterDisc = $afterLine > 0 ? $taxAtLineRate * ($taxable / $afterLine) : 0;

    $rawGrand = $taxable + $taxAfterDisc;
    $grand    = round($rawGrand);
    $roundOff = $grand - $rawGrand;

    $cgst = $interstate ? 0.0 : $taxAfterDisc / 2;
    $sgst = $interstate ? 0.0 : $taxAfterDisc / 2;
    $igst = $interstate ? $taxAfterDisc : 0.0;

    $terms = $input['creditDays'] ?? ($customer['credit_days'] ?? null);
    if ($terms !== null && (!is_numeric($terms) || (int) $terms != (float) $terms || (int) $terms < 0 || (int) $terms > 3650)) {
        throw new RuntimeException('Payment terms must be a whole number of days between 0 and 3650.');
    }
    $days = $terms === null ? null : (int) $terms;
    $cashPaise = $upiPaise = $bankPaise = $creditPaise = 0;
    $grandPaise = (int) round($grand * 100);
    if ($paymentMode === 'split') {
        $parts = $input['split'] ?? null;
        if (!is_array($parts)) { throw new RuntimeException('Enter the split payment breakdown.'); }
        $cashPaise = wsPaise($parts['cash'] ?? 0);
        $upiPaise = wsPaise($parts['upi'] ?? 0);
        $bankPaise = wsPaise($parts['bank'] ?? 0);
        $creditPaise = wsPaise($parts['credit'] ?? 0);
        if ($cashPaise + $upiPaise + $bankPaise + $creditPaise !== $grandPaise) {
            throw new RuntimeException('Split amounts must exactly equal the invoice total.');
        }
    } elseif ($paymentMode === 'cash') { $cashPaise = $grandPaise; }
    elseif ($paymentMode === 'upi') { $upiPaise = $grandPaise; }
    elseif ($paymentMode === 'bank') { $bankPaise = $grandPaise; }
    else { $creditPaise = $grandPaise; }
    $amountPaid = ($cashPaise + $upiPaise + $bankPaise) / 100;
    $balanceDue = $creditPaise / 100;

    // ---------- Credit policy: a wholesale credit bill honours the account cap. ----------
    $dueBy = null;
    if ($balanceDue > 0) {
        if ($days === null) { throw new RuntimeException('Select payment terms for the credit balance.'); }
        $limit = (float) ($customer['credit_limit'] ?? 0);
        if ($limit > 0) {
            // Outstanding identical to the dues-ledger formula: open bill balances
            // minus every account-level receipt (payments never mirror bill collections).
            $s1 = $pdo->prepare('SELECT COALESCE(SUM(balance_due),0) AS bal, COALESCE(SUM(amount_paid),0) AS paid FROM sales WHERE customer_id = :id');
            $s1->execute(['id' => $customerId]);
            $b = $s1->fetch() ?: ['bal' => 0, 'paid' => 0];
            $s2 = $pdo->prepare("SELECT COALESCE(SUM(amount),0) AS pays FROM payments WHERE party_type = 'customer' AND party_id = :id");
            $s2->execute(['id' => $customerId]);
            $pay = (float) ($s2->fetch()['pays'] ?? 0);
            $outstanding = max(0.0, (float) $b['bal'] - $pay);
            $projected   = $outstanding + $balanceDue;
            if ($projected > $limit + 0.004 && !$creditAck) {
                throw new RuntimeException(sprintf(
                    'CREDIT_CAP|%s crosses its ₹%s cap: dues ₹%s + this bill ₹%s → ₹%s (%s over). Acknowledge to proceed knowingly.',
                    $customer['name'], $inr($limit), $inr($outstanding), $inr($balanceDue), $inr($projected), $inr($projected - $limit)
                ));
            }
            if ($projected > $limit + 0.004) {
                // Acknowledged breach — still on record.
                try {
                    $stmtA = $pdo->prepare('INSERT INTO sale_audit (invoice_no, event, detail) VALUES (:inv, :ev, :d)');
                    $stmtA->execute([
                        'inv' => 'PENDING',
                        'ev'  => 'WHOLESALE_OVER_LIMIT',
                        'd'   => sprintf('%s billed ₹%s on credit past its ₹%s cap; projected dues ₹%s.', $customer['name'], $inr($grand), $inr($limit), $inr($projected)),
                    ]);
                } catch (Throwable $e) { /* audit is best-effort */ }
            }
        }
        // 0 days means COD / due on the invoice date.
        $dueBy = $saleToday->modify('+' . $days . ' days')->format('Y-m-d');
    }

    // ---------- Invoice number from the WS counter — contiguous FY series. ----------
    $fy = fyLabel();
    $stmtS = $pdo->prepare(
        'INSERT INTO invoice_series (fy, prefix, last_no) VALUES (:fy, "WS", LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)'
    );
    $stmtS->execute(['fy' => $fy]);
    $seqNo = (int) $pdo->lastInsertId();
    $invoiceNo = 'WS/' . $fy . '/' . str_pad((string) $seqNo, 4, '0', STR_PAD_LEFT);

    $saleId = Sale::create([
        'customer_id'  => $customerId,
        'channel'      => 'wholesale',
        'invoice_no'   => $invoiceNo,
        'sale_date'    => $saleToday->format('Y-m-d'),
        'gstin'        => $customer['gstin'],
        'dl_no'        => $customer['dl_no'],
        'subtotal'     => $subtotal,
        'discount'     => $discount,
        'gst_amount'   => $taxAfterDisc,
        'cgst'         => $cgst,
        'sgst'         => $sgst,
        'igst'         => $igst,
        'round_off'    => $roundOff,
        'grand_total'  => $grand,
        'payment_mode' => $paymentMode,
        'amount_paid'  => $amountPaid,
        'balance_due'  => $balanceDue,
    ]);

    $taxSnapshot = $pdo->prepare('UPDATE sales SET tax_origin_state=?, tax_supply_state=? WHERE id=?');
    $taxSnapshot->execute([$taxContext['origin'], $taxContext['supply'], $saleId]);

    // Bill-level payments are stored on the sale; do NOT insert into payments,
    // which this application's ledger treats as separate account-level receipts.
    $partsUpdate = $pdo->prepare('UPDATE sales SET cash_amount = :cash, upi_amount = :upi, bank_amount = :bank, credit_days_applied = :days, due_date = :due WHERE id = :id');
    $partsUpdate->execute([
        'cash' => $cashPaise / 100, 'upi' => $upiPaise / 100, 'bank' => $bankPaise / 100,
        'days' => $days, 'due' => $dueBy, 'id' => $saleId,
    ]);

    // ---------- Items (one row per allocation) + atomic stock decrement. ----------
    // Money follows PAID units; physical stock-out consumes paid + free together.
    $printLines = [];
    foreach ($lines as $line) {
        $amountLeft = $line['amount'];
        $paidLeft   = $line['qty'];
        $takeCount  = count($line['takes']);
        $i = 0;
        foreach ($line['takes'] as $t) {
            $b         = $t['batch'];
            $takeUnits = $t['take'];
            $paidPart  = min($paidLeft, $takeUnits);
            $freePart  = $takeUnits - $paidPart;
            $paidLeft -= $paidPart;

            $amt = ($i === $takeCount - 1)
                ? $amountLeft                                                        // rounding remainder lands on the final split
                : ($line['qty'] > 0 ? round($line['amount'] * ($paidPart / $line['qty']), 2) : 0.0);
            $amountLeft -= $amt;

            SaleItem::create([
                'sale_id'     => $saleId,
                'medicine_id' => $line['medId'],
                'batch_id'    => $b['id'],
                'qty'         => $paidPart,
                'free_qty'    => $freePart,
                'rate'        => $line['rate'],
                'disc_pct'    => $line['discPct'],
                'gst_pct'     => $line['gstPct'],
                'amount'      => $amt,
                'unit_sold'   => 'pack',
                'pack_qty_at_sale' => $line['packQty'],
            ]);

            $stmt = $pdo->prepare(
                'UPDATE batches SET quantity = quantity - :qty WHERE id = :id AND (quantity - COALESCE(reserved, 0)) >= :qty2'
            );
            $stmt->execute(['qty' => $takeUnits, 'id' => $b['id'], 'qty2' => $takeUnits]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException("Stock moved for batch {$b['batch_no']} while billing — please retry once.");
            }

            $printLines[] = [
                'medId'   => $line['medId'],
                'name'    => $line['name'],
                'hsn'     => $line['hsn'],
                'batchNo' => $b['batch_no'],
                'expiry'  => (string) $b['expiry_date'],
                'qty'     => $paidPart,
                'freeQty' => $freePart,
                'rate'    => $line['rate'],
                'discPct' => $line['discPct'],
                'gstPct'  => $line['gstPct'],
                'amount'  => $amt,
            ];
            $i++;
        }
    }

    if ($idempotencyKey !== '') {
        $stmtI = $pdo->prepare('INSERT INTO api_idempotency (k, invoice_no) VALUES (:k, :inv)');
        $stmtI->execute(['k' => $idempotencyKey, 'inv' => $invoiceNo]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Json::error($e->getMessage() ?: 'Could not save the invoice.', 422);
}

try {
    require_once dirname(__DIR__, 2) . '/core/Audit.php';
    Audit::log('WHOLESALE_SALE', "{$invoiceNo} · ₹{$grand}");
} catch (Throwable $e) { error_log('[wholesale] Committed sale ' . $invoiceNo . ', audit failed: ' . $e->getMessage()); }

Json::ok([
    'id'         => $saleId,
    'invoiceNo'  => $invoiceNo,
    'grandTotal' => $grand,
    'balanceDue' => $balanceDue,
    'dueBy'      => $dueBy,
    'creditDays' => $days,
    'split'      => ['cash' => $cashPaise / 100, 'upi' => $upiPaise / 100, 'bank' => $bankPaise / 100, 'credit' => $creditPaise / 100],
    'lines'      => $printLines,
]);
