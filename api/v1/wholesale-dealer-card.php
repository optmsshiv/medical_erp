<?php
// Read-only account details for the wholesale dealer card.
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
if (!Auth::check()) { Json::error('Not authenticated.', 401); }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { Json::error('Method not allowed.', 405); }
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) { Json::error('Select a dealer.', 422); }
try {
    $pdo = Tenant::db();
    $columns = $pdo->query('SHOW COLUMNS FROM customers')->fetchAll(PDO::FETCH_ASSOC);
    $names = array_column($columns, 'Field');
    $fields = ['id'];
    foreach (['credit_limit', 'credit_days'] as $name) {
        if (in_array($name, $names, true)) { $fields[] = $name; }
    }
    $st = $pdo->prepare('SELECT ' . implode(', ', $fields) . ' FROM customers WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) { Json::error('Dealer not found.', 404); }
    Json::ok(['data' => [
        'id' => (int) $row['id'],
        'credit_limit' => array_key_exists('credit_limit', $row) && $row['credit_limit'] !== null ? (float) $row['credit_limit'] : null,
        'credit_days' => array_key_exists('credit_days', $row) && $row['credit_days'] !== null ? (int) $row['credit_days'] : null,
    ]]);
} catch (Throwable $e) {
    error_log('[wholesale dealer card] ' . $e->getMessage());
    Json::error('Dealer account details unavailable.', 500);
}
