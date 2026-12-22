<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
if (!Auth::check()) { Json::error('Not authenticated.', 401); }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { Json::error('Method not allowed.', 405); }
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) { Json::error('Invalid invoice.', 422); }
try {
    $pdo = Tenant::db();
    $st = $pdo->prepare('SELECT s.invoice_no, c.address FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) { Json::error('Invoice not found.', 404); }
    $events = []; $auditAvailable = false;
    try {
        $st = $pdo->prepare('SELECT event, detail, created_at FROM sale_audit WHERE invoice_no = :invoice ORDER BY id DESC LIMIT 50');
        $st->execute([':invoice' => $row['invoice_no']]);
        $events = array_reverse($st->fetchAll(PDO::FETCH_ASSOC));
        $auditAvailable = true;
    } catch (Throwable $e) { error_log('[invoice-extras] Audit lookup unavailable: ' . $e->getMessage()); }
    Json::ok(['data' => ['address' => (string) ($row['address'] ?? ''), 'addressSource' => 'current_customer_record', 'auditAvailable' => $auditAvailable, 'events' => $events]]);
} catch (Throwable $e) {
    error_log('[invoice-extras] ' . $e->getMessage());
    Json::error('Invoice details unavailable.', 500);
}
