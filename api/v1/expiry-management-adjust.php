<?php
session_start();
require dirname(__DIR__,2).'/middleware/tenant.php';
require dirname(__DIR__,2).'/core/Auth.php';
require dirname(__DIR__,2).'/core/Json.php';
require_once dirname(__DIR__,2).'/core/MenuGate.php';
require_once dirname(__DIR__,2).'/core/Audit.php';
if (!Auth::check()) Json::error('Not authenticated.',401);
MenuGate::requireLabel('Expiry Management'); MenuGate::requireLabel('Stock Adjustment');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') Json::error('Method not allowed.',405);
$input=json_decode(file_get_contents('php://input'),true);
if (!is_array($input)) Json::error('Invalid request.',422);
$csrf=(string)($_SESSION['expiry_management_csrf']??'');
if ($csrf==='' || !hash_equals($csrf,(string)($input['csrf']??''))) Json::error('Session expired. Reload the page.',403);
$med=(int)($input['medicine_id']??0); $batch=(int)($input['batch_id']??0); $raw=$input['qty_change']??'';
$reason=(string)($input['reason']??''); $notes=trim((string)($input['notes']??'')); $key=(string)($input['request_key']??'');
if (!$med || !$batch || !preg_match('/^-?[0-9]{1,10}$/',(string)$raw) || !preg_match('/^[a-f0-9]{64}$/',$key)) Json::error('Invalid medicine, batch, quantity or request.',422);
$qty=(int)$raw;
if ($qty>=0 || abs($qty)>2147483647) Json::error('Enter a valid whole quantity to remove.',422);
if (!in_array($reason,['Damage','Expired Write-off','Theft / Loss','Stock Recount','Other'],true)) Json::error('Choose a valid reason.',422);
if (in_array($reason,['Damage','Expired Write-off','Theft / Loss'],true) && $qty>0) Json::error('This reason is only valid for removing stock.',422);
if ((function_exists('mb_strlen')?mb_strlen($notes,'UTF-8'):strlen($notes))>255) Json::error('Notes must be 255 characters or fewer.',422);
$session=Auth::user() ?: []; $actor=(int)($session['id']??0);
if (!$actor) Json::error('Session has no user ID. Sign in again.',401);
$pdo=Tenant::db(); $adjustmentId=0; $batchName=''; $replayed=false;
try {
    $tables=['users','batches','stock_adjustments','stock_overview_adjustment_requests'];
    $st=$pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?,?,?)'); $st->execute($tables); $engines=[];
    foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r) $engines[(string)$r['TABLE_NAME']]=strtoupper((string)$r['ENGINE']);
    foreach($tables as $table) if(($engines[$table]??'')!=='INNODB') throw new DomainException('Adjustment unavailable: required InnoDB tables or migration are missing.');
    $fingerprint=hash('sha256',json_encode(['actor'=>$actor,'medicine'=>$med,'batch'=>$batch,'qty'=>$qty,'reason'=>$reason,'notes'=>$notes],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    $pdo->beginTransaction();
    $st=$pdo->prepare('SELECT name,role,status FROM users WHERE id=? FOR UPDATE'); $st->execute([$actor]); $user=$st->fetch(PDO::FETCH_ASSOC);
    if(!$user || strtolower((string)$user['status'])!=='active' || MenuGate::roleSlug((string)$user['role'])!==MenuGate::roleSlug((string)($session['role']??''))) throw new DomainException('Your account or role changed. Sign in again.');
    $actorName=trim((string)($user['name']??'')); if($actorName==='') throw new DomainException('Your account name is missing.');
    $st=$pdo->prepare('INSERT INTO stock_overview_adjustment_requests (request_key,request_fingerprint) VALUES (?,?) ON DUPLICATE KEY UPDATE request_key=request_key'); $st->execute([$key,$fingerprint]);
    $st=$pdo->prepare('SELECT request_fingerprint,adjustment_id FROM stock_overview_adjustment_requests WHERE request_key=? FOR UPDATE'); $st->execute([$key]); $req=$st->fetch(PDO::FETCH_ASSOC);
    if(!$req || !hash_equals((string)$req['request_fingerprint'],$fingerprint)) throw new DomainException('This request key has different details. Check adjustment history.');
    if($req['adjustment_id']!==null) { $adjustmentId=(int)$req['adjustment_id']; $replayed=true; }
    else {
        $st=$pdo->prepare('SELECT id,batch_no,quantity,reserved,expiry_date,location_id FROM batches WHERE id=? AND medicine_id=? FOR UPDATE'); $st->execute([$batch,$med]); $b=$st->fetch(PDO::FETCH_ASSOC);
        if(!$b) throw new DomainException('The selected batch no longer exists for this medicine.');
        if($qty>0 && (string)$b['expiry_date']<date('Y-m-d')) throw new DomainException('Cannot add stock to an expired batch.');
        $next=(int)$b['quantity']+$qty;
        if($next<(int)$b['reserved'] || $next<0 || $next>2147483647) throw new DomainException('This change would put stock below reservations or exceed the allowed quantity.');
        $st=$pdo->prepare('UPDATE batches SET quantity=quantity+? WHERE id=? AND medicine_id=? AND quantity+?>=reserved AND quantity+?>=0 AND quantity+?<=2147483647'); $st->execute([$qty,$batch,$med,$qty,$qty,$qty]);
        if($st->rowCount()!==1) throw new DomainException('Stock changed. Refresh the batch and try again.');
        $st=$pdo->prepare('INSERT INTO stock_adjustments (medicine_id,batch_id,qty_change,reason,notes,adjusted_by,location_id) VALUES (?,?,?,?,?,?,?)');
        $st->execute([$med,$batch,$qty,$reason,$notes!==''?$notes:null,$actorName,$b['location_id']]); $adjustmentId=(int)$pdo->lastInsertId();
        if(!$adjustmentId) throw new RuntimeException('Adjustment ID unavailable.');
        $st=$pdo->prepare('UPDATE stock_overview_adjustment_requests SET adjustment_id=? WHERE request_key=?'); $st->execute([$adjustmentId,$key]);
        $batchName=(string)$b['batch_no'];
    }
    $pdo->commit();
} catch(DomainException $e) { if($pdo->inTransaction())$pdo->rollBack(); Json::error($e->getMessage(),422); }
catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('[expiry-management adjustment] '.$e->getMessage()); Json::error('Adjustment unavailable. Retry the same request; do not submit a new one.',503); }
if(!$replayed) { try { Audit::log('STOCK_ADJUSTMENT','Batch '.$batchName.' · '.($qty>0?'+':'').$qty.' ('.$reason.')'); } catch(Throwable $e) { error_log('[expiry-management audit] '.$e->getMessage()); } }
Json::ok(['data'=>['id'=>$adjustmentId,'replayed'=>$replayed]]);
