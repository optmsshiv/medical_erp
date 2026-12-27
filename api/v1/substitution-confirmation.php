<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
MenuGate::requireLabel('Retail POS');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') Json::error('Method not allowed.', 405);
$actor = (int) ((Auth::user() ?: [])['id'] ?? 0);
$id = (int) ($_GET['event_id'] ?? 0);
$source = (int) ($_GET['source_id'] ?? 0);
$target = (int) ($_GET['target_id'] ?? 0);
if ($actor <= 0) Json::error('Sign in again.', 401);
if ($id <= 0 || $source <= 0 || $target <= 0) Json::error('Invalid confirmation request.', 422);
try {
    $pdo = Tenant::db();
    $st = $pdo->prepare("SELECT e.actor_name,e.created_at,e.customer_id,e.doctor_id,e.prescription_id,e.source_snapshot,e.target_snapshot FROM medicine_substitute_events e JOIN users u ON u.id=e.actor_id AND u.status='active' WHERE e.id=? AND e.event='confirmed' AND e.actor_id=? AND e.source_id=? AND e.target_id=? LIMIT 1");
    $st->execute([$id, $actor, $source, $target]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) Json::error('Confirmation details are unavailable for this account.', 404);
    $src = json_decode((string) $row['source_snapshot'], true);
    $dst = json_decode((string) $row['target_snapshot'], true);
    if (!is_array($src) || !is_array($dst) || (int)($src['id'] ?? 0) !== $source || (int)($dst['id'] ?? 0) !== $target) throw new RuntimeException('Invalid confirmation snapshot');
    $present = static function (array $m): array {
        return ['name'=>(string)($m['name']??''), 'composition'=>(string)($m['composition']??''), 'form'=>(string)($m['form']??''), 'schedule'=>(string)($m['schedule']??'')];
    };
    header('Cache-Control: no-store');
    Json::ok(['data'=>['source'=>$present($src),'target'=>$present($dst),'confirmed_by'=>(string)$row['actor_name'],'confirmed_at'=>(string)$row['created_at'],'customer_id'=>$row['customer_id']===null?null:(int)$row['customer_id'],'doctor_id'=>$row['doctor_id']===null?null:(int)$row['doctor_id'],'prescription_id'=>$row['prescription_id']===null?null:(int)$row['prescription_id']]]);
} catch (Throwable $e) {
    error_log('[substitution-confirmation] ' . $e->getMessage());
    Json::error('Confirmation details are unavailable.', 503);
}
