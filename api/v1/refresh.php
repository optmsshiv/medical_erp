<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

/**
 * Partial catalog refresh — GET /api/v1/refresh.php?groups=suppliers,medicines
 *
 * bootstrap.php is the full snapshot and every page still needs it once. But pages
 * also call MF.rehydrate() after a save, which used to re-fetch that ENTIRE snapshot —
 * all medicines and all batches — merely so one new supplier would appear in a
 * dropdown. On a shop with a big catalog that is the largest avoidable cost in the app.
 *
 * This endpoint runs ONLY the queries for the groups you name. Each block publishes
 * its own result inside its own guard, so a group can never be published from another
 * group's variable. The mapping code is copied verbatim from bootstrap.php, so a row
 * returned here is the same shape the page already gets from bootstrap — there is no
 * second definition of a medicine or supplier to drift out of sync.
 *
 * Ask for nothing, or for an unknown group, and you get bootstrap's full payload: a
 * client bug can never produce an empty screen.
 */

$pdo = Tenant::db();

$ALL = ['medicines', 'batches', 'customers', 'suppliers', 'categories', 'manufacturers', 'store'];
$want = array_values(array_intersect($ALL, array_map('trim',
    preg_split('/[,\s]+/', (string) ($_GET['groups'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))));
if (!$want) {
    $want = $ALL;
}
$has = function (string $g) use ($want): bool { return in_array($g, $want, true); };

$data = [];

// --- Medicines -------------------------------------------------------------
/* The heavy one — every medicine joined to its category and manufacturer. Skipped unless asked for. */
if ($has('medicines')) {
    // --- Medicines (real data, joined to category/manufacturer names) ---------
    $mStmt = $pdo->query(
        'SELECT m.*, c.name AS category_name, mf.name AS manufacturer_name, gg.name AS generic_group_name
         FROM medicines m
         LEFT JOIN categories c ON m.category_id = c.id
         LEFT JOIN manufacturers mf ON m.manufacturer_id = mf.id
         LEFT JOIN generic_groups gg ON m.generic_group_id = gg.id
         ORDER BY m.name'
    );
    $medicineRows = $mStmt->fetchAll();

    $medicines = array_map(function ($row) {
        return [
            'id'            => (int) $row['id'],
            'name'          => $row['name'],
            'generic'       => $row['generic_name'] ?? '',
            'composition'   => $row['composition'] ?? '',
            'category'      => $row['category_name'] ?? '',
            'manufacturer'  => $row['manufacturer_name'] ?? '',
            'brandRef'      => $row['brand_ref'] ?? '',
            'hsn'           => $row['hsn_code'] ?? '',
            'gst'           => (float) $row['gst_rate'],
            'unit'          => $row['unit'],
            'packSize'      => $row['pack_size'] ?? '',
            'packQty'       => (int) $row['pack_qty'],
            'subUnit'       => $row['sub_unit'] ?? '',
            'allowLoose'    => (bool) $row['allow_loose_sale'],
            'barcode'       => $row['barcode'] ?? '',
            'genericGroupId' => $row['generic_group_id'] ? (int) $row['generic_group_id'] : null,
            'genericGroup'  => $row['generic_group_name'] ?? '',
            'expiryAlertDays' => $row['expiry_alert_days'] !== null ? (int) $row['expiry_alert_days'] : null,
            'boxQty'        => $row['box_qty'] !== null ? (int) $row['box_qty'] : null,
            'boxUnit'       => $row['box_unit'] ?? 'Box',
            'mrp'           => (float) $row['mrp'],
            'retailRate'    => (float) $row['retail_rate'],
            'purchaseRate'  => (float) $row['purchase_rate'],
            'wholesaleRate' => (float) $row['wholesale_rate'],
            'minStock'      => (int) $row['min_stock'],
            'reorderLevel'  => (int) $row['reorder_level'],
            'schedule'      => $row['schedule_class'] ?? '',
            'rxRequired'    => (bool) $row['rx_required'],
            'coldChain'     => (bool) $row['cold_chain'],
            'status'        => ucfirst($row['status']),
        ];
    }, $medicineRows);
    $data['medicines'] = $medicines;

}

// --- Batches ---------------------------------------------------------------
/* Also feeds stockValue, so it is only run when needed. */
if ($has('batches')) {
    // --- Batches (real data) ---------------------------------------------------
    $bStmt = $pdo->query('SELECT * FROM batches ORDER BY expiry_date ASC');
    $batchRows = $bStmt->fetchAll();

    $batches = array_map(function ($row) {
        return [
            'id'           => (int) $row['id'],
            'medId'        => (int) $row['medicine_id'],
            'batchNo'      => $row['batch_no'],
            'purchaseDate' => $row['purchase_date'],
            'expiry'       => $row['expiry_date'],
            'purchaseRate' => (float) $row['purchase_rate'],
            'mrp'          => (float) $row['mrp'],
            'qty'          => (int) $row['quantity'],
            'looseQty'     => (int) $row['loose_qty'],
            'reserved'     => (int) $row['reserved'],
        ];
    }, $batchRows);
    $data['batches'] = $batches;

}

// --- Suppliers -------------------------------------------------------------
/* Ledger truth: bill balances netted against the payments table, same rule as api/v1/supplier-dues.php. */
if ($has('suppliers')) {
    // --- Suppliers (ledger truth: bill balances net of account payments) ----
    // Suppliers: due/paid must net off ACCOUNT payments (the payments table), exactly
    // like api/v1/supplier-dues.php does. This query used to report
    // SUM(purchases.balance_due) alone, which ignores every payment made from
    // Suppliers > Profile, the Supplier Dues ledger or the Payments page — so a
    // supplier who owed 97 and then paid it still showed a payable of 97 here while
    // the ledger said 0. That disagreement is what the profile modal inherited.
    // Pre-aggregating also stops purchases being fanned out across every supplier row.
    $supplierRows = $pdo->query(
        'SELECT s.*,
                COALESCE(b.total_purchases, 0) AS total_purchases,
                /* Same two books, same rule as outstanding() in api/v1/supplier-dues.php:
                   only the part of the account receipts that the bill balances actually
                   need (LEAST) settles the bill; the rest is an advance. Never add both
                   books in full — that is what showed a supplier as paid twice. */
                COALESCE(b.paid, 0) + LEAST(COALESCE(b.due, 0), COALESCE(pay.acct, 0)) AS paid,
                GREATEST(0, COALESCE(b.due, 0) - LEAST(COALESCE(b.due, 0), COALESCE(pay.acct, 0))) AS due,
                COALESCE(pay.acct, 0) AS account_payments,
                GREATEST(0, COALESCE(pay.acct, 0) - COALESCE(b.due, 0)) AS advance,
                b.last_purchase AS last_purchase
         FROM suppliers s
         LEFT JOIN (
           SELECT supplier_id, SUM(grand_total) AS total_purchases, SUM(amount_paid) AS paid,
                  SUM(balance_due) AS due, MAX(invoice_date) AS last_purchase
           FROM purchases GROUP BY supplier_id
         ) b ON b.supplier_id = s.id
         LEFT JOIN (
           SELECT party_id, SUM(amount) AS acct FROM payments
           WHERE party_type = \'supplier\' GROUP BY party_id
         ) pay ON pay.party_id = s.id
         ORDER BY s.name'
    )->fetchAll();

    $suppliers = array_map(function ($row) {
        return [
            'id'      => (int) $row['id'],
            'name'    => $row['name'],
            'gstin'   => $row['gstin'] ?? '',
            'dlNo'    => $row['dl_no'] ?? '',
            'phone'   => $row['phone'] ?? '',
            'address' => $row['address'] ?? '',
            'totalPurchases' => (float) $row['total_purchases'],
            'paid'    => (float) $row['paid'],
            'due'     => (float) $row['due'],
            'advance' => (float) ($row['advance'] ?? 0),
            'lastPurchase' => $row['last_purchase'],
        ];
    }, $supplierRows);
    $data['suppliers'] = $suppliers;

}

// --- Customers -------------------------------------------------------------
/* Same settlement rule as suppliers. */
if ($has('customers')) {
    // --- Customers (ledger truth, same rule as suppliers) ---------------------
    // Customers: same rule as the supplier block above — the ledger is the single
    // source of truth, so a receipt posted from the Customers profile, the Customer
    // Dues page or the Payments page reduces the displayed due here too. The literal
    // is single-quoted: with ANSI_QUOTES enabled on the tenant's MySQL, "Walk-in
    // Customer" would be parsed as a COLUMN and this whole bootstrap would fail.
    $customers = $pdo->query(
        'SELECT c.id, c.name, c.type, c.phone, c.gstin, c.dl_no, c.address,
                COALESCE(b.total_sales, 0) AS total_sales,
                COALESCE(b.paid, 0) + LEAST(COALESCE(b.due, 0), COALESCE(rcpt.acct, 0)) AS paid,
                GREATEST(0, COALESCE(b.due, 0) - LEAST(COALESCE(b.due, 0), COALESCE(rcpt.acct, 0))) AS due,
                GREATEST(0, COALESCE(rcpt.acct, 0) - COALESCE(b.due, 0)) AS advance,
                b.last_sale AS last_purchase
         FROM customers c
         LEFT JOIN (
           SELECT customer_id, SUM(grand_total) AS total_sales, SUM(amount_paid) AS paid,
                  SUM(balance_due) AS due, MAX(sale_date) AS last_sale
           FROM sales GROUP BY customer_id
         ) b ON b.customer_id = c.id
         LEFT JOIN (
           SELECT party_id, SUM(amount) AS acct FROM payments
           WHERE party_type = \'customer\' GROUP BY party_id
         ) rcpt ON rcpt.party_id = c.id
         ORDER BY (c.name = \'Walk-in Customer\') DESC, c.name'
    )->fetchAll();
    $customers = array_map(fn($r) => [
        'id' => (int) $r['id'], 'name' => $r['name'], 'type' => $r['type'], 'phone' => $r['phone'] ?? '',
        'gstin' => $r['gstin'] ?? '', 'dlNo' => $r['dl_no'] ?? '', 'address' => $r['address'] ?? '',
        'totalSales' => (float) $r['total_sales'], 'paid' => (float) $r['paid'], 'due' => (float) $r['due'],
        'advance' => (float) ($r['advance'] ?? 0),
        'lastPurchase' => $r['last_purchase'],
    ], $customers);
    $data['customers'] = $customers;

}

// --- Store settings --------------------------------------------------------
/* Receipt footer details: name, GSTIN, PAN, DL 20B/21B. */
if ($has('store')) {
    // --- Store settings (real, with sensible fallback to the client's name) ---
    $settingsRows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
    $settingsFlat = [];
    foreach ($settingsRows as $r) {
        $settingsFlat[$r['setting_key']] = $r['setting_value'];
    }
    $store = [
        'name'    => $settingsFlat['store_name'] ?? Tenant::current()['name'],
        'address' => $settingsFlat['store_address'] ?? '',
        'phone'   => $settingsFlat['store_phone'] ?? '',
        'gstin'   => $settingsFlat['store_gstin'] ?? '',
        'pan'     => $settingsFlat['store_pan'] ?? '',
        'dl20b'   => $settingsFlat['store_dl20b'] ?? '',
        'dl21b'   => $settingsFlat['store_dl21b'] ?? '',
        'email'   => $settingsFlat['store_email'] ?? '',
    ];
    $data['store'] = $store;

}

// --- Categories and manufacturers ------------------------------------------
/* Plain name lists for dropdowns; one query pair, both published. */
if ($has('categories')) {
    // --- Categories / manufacturers (plain name lists, for dropdowns etc.) ----
    $categories    = $pdo->query('SELECT name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $manufacturers = $pdo->query('SELECT name FROM manufacturers ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $data['categories'] = $categories;
    $data['manufacturers'] = $manufacturers;

}

// --- Doctors --------------------------------------------------------------
/* bootstrap.php answers 'doctors' => [] (doctors.php owns the real list), so the same
   empty array is returned here rather than inventing a second, different one. */
if ($has('doctors')) {
    $data['doctors'] = [];
}

// --- Stock value ----------------------------------------------------------
/* Needs batches. When batches were not requested the dashboard is OMITTED entirely,
   so the client keeps the copy it already has instead of being told the stock is
   worth zero. */
if ($has('batches')) {
    $stockValue = 0.0;
    foreach ($batchRows as $b) {
        $stockValue += $b['quantity'] * $b['purchase_rate'];
    }
    $data['dashboard'] = ['stockValue' => $stockValue];
}

$data['refreshedGroups'] = $want;

Json::ok([
    'data' => $data,
]);
