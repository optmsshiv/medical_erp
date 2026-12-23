<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/models/Manufacturer.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

/**
 * Sale audit — POST /api/v1/sale-audit.php
 * Best-effort ledger for sensitive POS events. Today it records below-cost
 * sales that the cashier consciously allowed; tomorrow: overrides, voids,
 * large discounts. Same auto-create pattern as the refill log.
 */

function qr(string $sql): array
{
    $rows = Manufacturer::query($sql);
    return is_array($rows) ? $rows : [];
}

try {
    qr('CREATE TABLE IF NOT EXISTS sale_audit (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_no VARCHAR(60) NOT NULL,
            event VARCHAR(40) NOT NULL,
            detail TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY ix_event (event)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
} catch (Throwable $e) { /* table creation is best-effort */ }

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    /* Read side. `?event=PENDING_RX` answers the capture-later queue: every
       RX_CAPTURE_PENDING sale with no later RX_CAPTURED event for the same
       invoice. Plain GET returns the last events of any kind. */
    try {
        $kind = strtoupper(trim((string) ($_GET['event'] ?? '')));
        if ($kind === 'PENDING_RX') {
            $rows = qr("SELECT a.invoice_no, a.detail, a.created_at,
                               s.id AS sale_id, s.customer_id,
                               COALESCE(NULLIF(ctx.customer_name,''), c.name, '') AS customer_name,
                               COALESCE(NULLIF(ctx.customer_phone,''), c.phone, '') AS customer_phone,
                               COALESCE(ctx.doctor_id, s.doctor_id) AS doctor_id,
                               COALESCE(NULLIF(ctx.doctor_name,''), d.name, '') AS doctor_name,
                               COALESCE(ctx.cashier_name,'') AS cashier_name,
                               CASE WHEN ctx.sale_id IS NULL THEN 0 ELSE 1 END AS context_snapshot
                          FROM sale_audit a
                          LEFT JOIN sales s ON s.invoice_no = a.invoice_no
                          LEFT JOIN rx_capture_context ctx ON ctx.sale_id = s.id
                          LEFT JOIN customers c ON c.id = s.customer_id
                          LEFT JOIN doctors d ON d.id = COALESCE(ctx.doctor_id, s.doctor_id)
                         WHERE a.event = 'RX_CAPTURE_PENDING'
                           AND NOT EXISTS (
                               SELECT 1 FROM sale_audit b
                                WHERE b.event IN ('RX_CAPTURED', 'RX_CAPTURED_MANUAL') AND b.invoice_no = a.invoice_no
                           )
                         ORDER BY a.created_at DESC
                         LIMIT 100");
            Json::ok(['data' => ['pending' => $rows]]);
        }
        $rows = qr('SELECT invoice_no, event, detail, created_at FROM sale_audit ORDER BY id DESC LIMIT 50');
        Json::ok(['data' => ['events' => $rows]]);
    } catch (Throwable $e) {
        Json::error('Audit read failed.', 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Json::error('Method not allowed.', 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$event = strtoupper(substr(trim((string) ($input['event'] ?? '')), 0, 40));
$invoice = substr(trim((string) ($input['invoiceNo'] ?? $input['invoice'] ?? '')), 0, 60);
$detail = (string) ($input['detail'] ?? '');
if (strlen($detail) > 8000) $detail = substr($detail, 0, 8000);

if ($event === '') Json::error('Event name is required.', 422);
if (in_array($event, ['RX_CAPTURED', 'RX_CAPTURED_MANUAL'], true)) Json::error('Capture requires the prescription details and photo. Use the Rx capture form.', 403);

$esc = fn(string $s) => "'" . addslashes($s) . "'";
try {
    Manufacturer::query('INSERT INTO sale_audit (invoice_no, event, detail) VALUES (' . $esc($invoice) . ', ' . $esc($event) . ', ' . $esc($detail) . ')');
} catch (Throwable $e) {
    Json::error('Audit write failed.', 500);
}

Json::ok(['data' => ['logged' => true]]);
