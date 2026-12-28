<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
MenuGate::requireLabel('Wholesale Billing');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') Json::error('Method not allowed.', 405);
$raw = (string)($_GET['ids'] ?? '');
if ($raw === '' || !preg_match('/^[0-9,]+$/', $raw)) Json::error('Select valid medicines.', 422);
$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), fn($v) => $v > 0)));
if (!$ids || count($ids) > 200) Json::error('Select 1 to 200 medicines.', 422);
try {
    $pdo = Tenant::db();
    $st = $pdo->prepare('SELECT id,gst_rate FROM medicines WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute($ids);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $v = $row['gst_rate'];
        $valid = $v !== null && $v !== '' && is_numeric($v) && is_finite((float)$v) && (float)$v >= 0 && (float)$v <= 100;
        $out[] = ['id'=>(int)$row['id'], 'gst'=>$valid ? (float)$v : null];
    }
    header('Cache-Control: no-store');
    Json::ok(['data'=>$out]);
} catch (Throwable $e) {
    error_log('[wholesale-gst-rates] ' . $e->getMessage());
    Json::error('Could not verify medicine GST rates.', 503);
}
