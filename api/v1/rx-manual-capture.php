<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Json::error('Method not allowed.', 405);
$input = json_decode(file_get_contents('php://input'), true) ?? [];
if (empty($_SESSION['rx_capture_csrf']) || !hash_equals($_SESSION['rx_capture_csrf'], (string)($input['csrf'] ?? ''))) Json::error('Session expired. Reload the page.', 403);
$invoice = trim((string)($input['invoice'] ?? ''));
$reason = trim((string)($input['reason'] ?? ''));
$len = function_exists('mb_strlen') ? mb_strlen($reason) : strlen($reason);
if ($invoice === '' || strlen($invoice) > 30 || $len < 8 || $len > 300) Json::error('Enter a manual handling reference between 8 and 300 characters.', 422);
$pdo = Tenant::db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT id, prescription_id, channel FROM sales WHERE invoice_no = ? FOR UPDATE'); $st->execute([$invoice]); $sales = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($sales) !== 1) throw new RuntimeException('Invoice not found or not unique.');
    $sale = $sales[0];
    if (strtolower((string)$sale['channel']) !== 'retail') throw new RuntimeException('Retail sales only.');
    $st = $pdo->prepare("SELECT detail FROM sale_audit WHERE invoice_no = ? AND event = 'RX_CAPTURE_PENDING' ORDER BY id DESC LIMIT 1"); $st->execute([$invoice]); $pending = $st->fetchColumn();
    if ($pending === false) throw new RuntimeException('Invoice is not pending.');
    $st = $pdo->prepare("SELECT id FROM sale_audit WHERE invoice_no = ? AND event IN ('RX_CAPTURED', 'RX_CAPTURED_MANUAL') LIMIT 1"); $st->execute([$invoice]);
    if ($st->fetchColumn() || !empty($sale['prescription_id'])) throw new RuntimeException('Already resolved.');
    // Historical queued schedule is a conservative additional guard: unknown or mixed
    // histories cannot be manually cleared. Never silently infer missing classes.
    if (!preg_match('/schedules:\\s*([^·]+)/iu', (string)$pending, $match)) throw new RuntimeException('Schedule history missing.');
    $history = array_map(function($v) { return preg_replace('/^SCHEDULE\\s+/i', '', strtoupper(trim($v))); }, explode(',', $match[1]));
    if (!$history || count(array_filter($history, fn($v) => $v !== 'H')) !== 0) throw new RuntimeException('Only Schedule H is eligible.');
    $st = $pdo->prepare('SELECT si.medicine_id, m.id AS found_id, m.schedule_class, m.rx_required FROM sale_items si LEFT JOIN medicines m ON m.id = si.medicine_id WHERE si.sale_id = ?');
    $st->execute([(int)$sale['id']]); $lines = $st->fetchAll(PDO::FETCH_ASSOC); $hasH = false;
    if (!$lines) throw new RuntimeException('Invoice medicines missing.');
    foreach ($lines as $line) {
        if (empty($line['found_id'])) throw new RuntimeException('Medicine no longer available.');
        $sch = preg_replace('/^SCHEDULE\\s+/i', '', strtoupper(trim((string)($line['schedule_class'] ?? ''))));
        if ($sch === 'H') { $hasH = true; continue; }
        if (!in_array($sch, ['', 'OTC', 'GENERAL'], true) || !empty($line['rx_required'])) throw new RuntimeException('Non-H prescription medicine found.');
    }
    if (!$hasH) throw new RuntimeException('Schedule H medicine not found.');
    $actor = Auth::user(); $actor = is_array($actor) ? trim((string)($actor['name'] ?? $actor['email'] ?? '')) : '';
    $detail = 'Manually resolved without a stored image. Reference: ' . $reason . ($actor !== '' ? ' · By ' . $actor : '');
    $st = $pdo->prepare("INSERT INTO sale_audit (invoice_no, event, detail) VALUES (?, 'RX_CAPTURED_MANUAL', ?)"); $st->execute([$invoice, $detail]);
    $pdo->commit();
    Json::ok(['data' => ['resolved' => true, 'mode' => 'manual']]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[rx-manual] ' . $e->getMessage());
    Json::error('Manual resolution is available only for a pending Schedule H invoice with verifiable medicine records. Refresh the queue or attach a photo.', 409);
}
