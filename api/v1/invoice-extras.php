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
    // Resolve only the link stored on this exact sale. Never infer from patient/date.
    $rx = null; $rxLinkAvailable = false; $rxLinkStatus = 'unavailable';
    try {
        $pdo = Tenant::db();
        $st = $pdo->prepare('SELECT s.prescription_id AS linked_id, p.id, p.rx_no, p.image_path, p.doctor_id, d.name AS rx_doctor_name, d.reg_no AS rx_doctor_reg_no FROM sales s LEFT JOIN prescriptions p ON p.id=s.prescription_id LEFT JOIN doctors d ON d.id=p.doctor_id WHERE s.id=? LIMIT 1');
        $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new RuntimeException('Invoice link lookup failed');
        $rxLinkAvailable = true;
        if (empty($r['linked_id'])) $rxLinkStatus = 'unlinked';
        elseif (empty($r['id'])) $rxLinkStatus = 'missing_record';
        else {
            $path = trim((string) ($r['image_path'] ?? ''));
            $image = preg_match('#^private-rx/[a-f0-9]{48}\.bin$#', $path) ? 'api/v1/rx-capture.php?image=' . (int) $r['id'] : (preg_match('#^rx-inbox-store/[A-Za-z0-9._-]+$#', $path) ? $path : '');
            $rxLinkStatus = 'linked';
            $rx = ['id'=>(int)$r['id'], 'rx_no'=>(string)($r['rx_no'] ?? ''), 'image_path'=>$image,
                'image_status'=>$path === '' ? 'missing' : ($image !== '' ? 'available' : 'unsupported'),
                'doctor_id'=>(int)($r['doctor_id'] ?? 0), 'doctor_name'=>(string)($r['rx_doctor_name'] ?? ''), 'doctor_reg_no'=>(string)($r['rx_doctor_reg_no'] ?? '')];
        }
    } catch (Throwable $e) { error_log('[invoice-extras] prescription lookup unavailable: ' . $e->getMessage()); }
    $settings = ['inv_ws_terms'=>'', 'inv_retail_terms'=>'', 'inv_footer'=>'', 'inv_signatory'=>'', 'store_name'=>''];
    $settingsAvailable = false;
    try {
        $pdo = $pdo ?? Tenant::db();
        $settingsRows = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('inv_ws_terms','inv_retail_terms','inv_footer','inv_signatory','store_name')")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($settingsRows as $setting) if (array_key_exists($setting['setting_key'], $settings)) $settings[$setting['setting_key']] = (string) $setting['setting_value'];
        $settingsAvailable = true;
    } catch (Throwable $e) { error_log('[invoice-extras] settings unavailable: ' . $e->getMessage()); }
    $taxSnapshot = null;
    try {
        $pdo = $pdo ?? Tenant::db(); $st=$pdo->prepare('SELECT tax_origin_state,tax_supply_state FROM sales WHERE id=?'); $st->execute([$id]); $t=$st->fetch(PDO::FETCH_ASSOC);
        if ($t && preg_match('/^[0-9]{2}$/',(string)($t['tax_origin_state']??'')) && preg_match('/^[0-9]{2}$/',(string)($t['tax_supply_state']??''))) $taxSnapshot=['origin'=>$t['tax_origin_state'],'supply'=>$t['tax_supply_state']];
    } catch (Throwable $e) { /* Older installation or legacy invoice: no tax-state snapshot. */ }
    $events = []; $auditAvailable = false;
    try {
        // Filter by the numeric sale id and join on its invoice number; never interpolate the invoice number.
        $events = Manufacturer::query('SELECT a.event, a.detail, a.created_at FROM sale_audit a INNER JOIN sales s ON s.invoice_no = a.invoice_no WHERE s.id = ' . $id . ' ORDER BY a.id DESC LIMIT 50');
        $events = is_array($events) ? array_reverse($events) : [];
        $auditAvailable = true;
    } catch (Throwable $e) { error_log('[invoice-extras] Audit lookup unavailable: ' . $e->getMessage()); }
    Json::ok(['data' => ['invoice_no' => (string) ($row['invoice_no'] ?? ''), 'address' => (string) ($row['address'] ?? ''), 'supply_state' => $state, 'addressSource' => 'current_customer_record', 'auditAvailable' => $auditAvailable, 'events' => $events, 'prescription' => $rx, 'rxLinkAvailable' => $rxLinkAvailable, 'rxLinkStatus' => $rxLinkStatus, 'invoiceSettings' => $settings, 'invoiceSettingsAvailable' => $settingsAvailable, 'taxSnapshot' => $taxSnapshot]]);
} catch (Throwable $e) {
    error_log('[invoice-extras] ' . $e->getMessage());
    Json::error('Invoice details unavailable.', 500);
}
