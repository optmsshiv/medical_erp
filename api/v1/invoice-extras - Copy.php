<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/models/Manufacturer.php';
if (!Auth::check()) { Json::error('Not authenticated.', 401); }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { Json::error('Method not allowed.', 405); }
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) { Json::error('Invalid invoice.', 422); }
try {
    $rows = Manufacturer::query('SELECT s.invoice_no, c.address FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.id = ' . $id . ' LIMIT 1');
    if (!is_array($rows) || !$rows) { Json::error('Invoice not found.', 404); }
    $row = $rows[0];
    $state = '';
    try {
        $states = Manufacturer::query('SELECT c.supply_state FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.id = ' . $id . ' LIMIT 1');
        if (is_array($states) && isset($states[0])) $state = (string) ($states[0]['supply_state'] ?? '');
    } catch (Throwable $e) { /* Optional wholesale-customer migration not installed. */ }
    $rx = null; $rxLinkAvailable = true;
    try {
        $r = Manufacturer::query('SELECT p.id, p.rx_no, p.image_path FROM sales s LEFT JOIN prescriptions p ON p.id = s.prescription_id WHERE s.id = ' . $id . ' LIMIT 1');
        if (is_array($r) && !empty($r[0]['id'])) {
            $path = (string) ($r[0]['image_path'] ?? '');
            $image = preg_match('#^private-rx/[a-f0-9]{48}\.bin$#', $path) ? 'api/v1/rx-capture.php?image=' . (int) $r[0]['id'] : (preg_match('#^rx-inbox-store/[A-Za-z0-9._-]+$#', $path) ? $path : '');
            $rx = ['id' => (int) $r[0]['id'], 'rx_no' => (string) ($r[0]['rx_no'] ?? ''), 'image_path' => $image];
        }
    } catch (Throwable $e) { $rxLinkAvailable = false; }
    $settings = ['inv_ws_terms' => '', 'inv_footer' => '', 'inv_signatory' => '', 'store_name' => ''];
    try {
        $settingsRows = Manufacturer::query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('inv_ws_terms','inv_footer','inv_signatory','store_name')");
        foreach (is_array($settingsRows) ? $settingsRows : [] as $setting) if (array_key_exists($setting['setting_key'], $settings)) $settings[$setting['setting_key']] = (string) $setting['setting_value'];
    } catch (Throwable $e) { error_log('[invoice-extras] settings unavailable: ' . $e->getMessage()); }
    $events = []; $auditAvailable = false;
    try {
        // Filter by the numeric sale id and join on its invoice number; never interpolate the invoice number.
        $events = Manufacturer::query('SELECT a.event, a.detail, a.created_at FROM sale_audit a INNER JOIN sales s ON s.invoice_no = a.invoice_no WHERE s.id = ' . $id . ' ORDER BY a.id DESC LIMIT 50');
        $events = is_array($events) ? array_reverse($events) : [];
        $auditAvailable = true;
    } catch (Throwable $e) { error_log('[invoice-extras] Audit lookup unavailable: ' . $e->getMessage()); }
    Json::ok(['data' => ['address' => (string) ($row['address'] ?? ''), 'supply_state' => $state, 'addressSource' => 'current_customer_record', 'auditAvailable' => $auditAvailable, 'events' => $events, 'prescription' => $rx, 'rxLinkAvailable' => $rxLinkAvailable, 'invoiceSettings' => $settings]]);
} catch (Throwable $e) {
    error_log('[invoice-extras] ' . $e->getMessage());
    Json::error('Invoice details unavailable.', 500);
}
