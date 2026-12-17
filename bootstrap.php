<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/models/Supplier.php';
require dirname(__DIR__, 2) . '/models/Customer.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

$pdo = Tenant::db();

// PREFLIGHT. Every query below does `$pdo->query(...)->fetchAll()` with no guard, and when a
// table is absent query() returns false — so the response is a FATAL
// ("Call to a member function fetchAll() on false") and a bare HTTP 500, which the app can only
// report as "offline". Seen live on a brand-new client: bootstrap.php joins generic_groups, and
// nothing in database/migrations/ creates that table. This turns the 500 into a named cause.
$bf_need = ['medicines', 'batches', 'suppliers', 'customers', 'settings',
            'categories', 'manufacturers', 'generic_groups'];
foreach ($bf_need as $bf_table) {
    $bf_ok = false;
    try {
        $bf_st = $pdo->query('SELECT 1 FROM `' . $bf_table . '` LIMIT 1');
        $bf_ok = is_object($bf_st);
    } catch (Throwable $bf_e) {
        $bf_ok = false;
    }
    if (!$bf_ok) {
        error_log('[bootstrap] tenant DB missing table: ' . $bf_table);
        Json::error('This account is missing the `' . $bf_table . '` table. Run database/migrations for this tenant.', 500);
    }
}
// same failure mode via a missing COLUMN: the join below needs medicines.generic_group_id
$bf_col = $pdo->query("SELECT COUNT(*) AS n FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'generic_group_id'");
if (is_object($bf_col)) {
    $bf_c = $bf_col->fetch();
    if (!empty($bf_c) && (int) (isset($bf_c['n']) ? $bf_c['n'] : (isset($bf_c[0]) ? $bf_c[0] : 1)) === 0) {
        error_log('[bootstrap] medicines.generic_group_id missing');
        Json::error('This account\'s `medicines` table is missing the `generic_group_id` column. Run database/migrations for this tenant.', 500);
    }
}

// --- Medicines (real data, joined to category/manufacturer names) ---------
$stmt = $pdo->query(
    'SELECT m.*, c.name AS category_name, mf.name AS manufacturer_name, gg.name AS generic_group_name
     FROM medicines m
     LEFT JOIN categories c ON m.category_id = c.id
     LEFT JOIN manufacturers mf ON m.manufacturer_id = mf.id
     LEFT JOIN generic_groups gg ON m.generic_group_id = gg.id
     ORDER BY m.name'
);
$medicineRows = $stmt->fetchAll();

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
        'packQty'       => (int) ($row['pack_qty'] ?? $row['pack_size'] ?? 1),   // pack_qty absent on an un-migrated tenant; pack_size is its new-client twin
        'subUnit'       => $row['sub_unit'] ?? '',
        'allowLoose'    => (bool) ($row['allow_loose_sale'] ?? false),   // absent on an un-migrated tenant
        'barcode'       => $row['barcode'] ?? '',
        'genericGroupId' => $row['generic_group_id'] ? (int) $row['generic_group_id'] : null,
        'genericGroup'  => $row['generic_group_name'] ?? '',
        'expiryAlertDays' => (isset($row['expiry_alert_days']) && $row['expiry_alert_days'] !== null) ? (int) $row['expiry_alert_days'] : null,
        'boxQty'        => (isset($row['box_qty']) && $row['box_qty'] !== null) ? (int) $row['box_qty'] : null,
        'boxUnit'       => $row['box_unit'] ?? 'Box',
        'mrp'           => (float) $row['mrp'],
        'retailRate'    => (float) ($row['retail_rate'] ?? $row['mrp'] ?? 0),   // retail_rate is absent on an un-migrated tenant: fall back to MRP, never a silent 0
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

// --- Batches (real data) ---------------------------------------------------
$stmt = $pdo->query('SELECT * FROM batches ORDER BY expiry_date ASC');
$batchRows = $stmt->fetchAll();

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
        'looseQty'     => (int) ($row['loose_qty'] ?? 0),   // loose_qty absent on an un-migrated tenant
        'reserved'     => (int) $row['reserved'],
    ];
}, $batchRows);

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
    /* Exposed for the receipt header and the per-store sidebar brand. These settings keys
       were written by Store Settings but reached nobody: D.store stopped at e-mail. */
    'city'    => $settingsFlat['store_city'] ?? '',
    'state'   => $settingsFlat['store_state'] ?? '',
    'code'    => $settingsFlat['store_code'] ?? '',
    'type'    => $settingsFlat['store_type'] ?? 'retail',
    'logo'    => $settingsFlat['store_logo'] ?? '',
];

// --- Doctors (real data) -----------------------------------------------------
/* The doctors list used to be queried here and then discarded — the response
   hardcodes 'doctors' => [] a little further down, and doctors.php fetches them
   properly. One fewer query on every single page load. */


// --- Categories / manufacturers (plain name lists, for dropdowns etc.) ----
$categories    = $pdo->query('SELECT name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
$manufacturers = $pdo->query('SELECT name FROM manufacturers ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);

// --- Stock value (real — computed from real batches) -----------------------
$stockValue = 0.0;
foreach ($batchRows as $b) {
    $stockValue += $b['quantity'] * $b['purchase_rate'];
}

// --- Sales/purchase/dues — no sales, purchase, customer, or supplier
// tables exist yet, so these are honest zeros, not fabricated numbers.
// Wire these up for real once those modules are built.
$dashboard = [
    'todaySales'         => 0,
    'todaySalesDelta'    => 0,
    'todayPurchase'      => 0,
    'todayPurchaseDelta' => 0,
    'grossProfit'        => 0,
    'grossProfitDelta'   => 0,
    'stockValue'         => $stockValue,
    'stockValueDelta'    => 0,
    'customerDue'        => 0,
    'customerDueDelta'   => 0,
    'supplierDue'        => 0,
    'supplierDueDelta'   => 0,
    'salesSplit'         => ['retail' => 0, 'wholesale' => 0],
    'topSellers'         => [],
];

Json::ok([
    'data' => [
        'manufacturers'    => $manufacturers,
        'categories'       => $categories,
        'medicines'        => $medicines,
        'batches'          => $batches,
        'doctors'          => [],
        'customers'        => $customers,
        'suppliers'        => $suppliers,
        'salesInvoices'    => [],
        'purchaseInvoices' => [],
        'notifications'    => [],
        'store'            => $store,
        'users'            => [],
        'auditLogs'        => [],
        'dashboard'        => $dashboard,
    ],
]);
