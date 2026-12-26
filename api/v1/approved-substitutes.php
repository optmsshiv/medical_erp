<?php
session_start();
require dirname(__DIR__,2).'/middleware/tenant.php';
require dirname(__DIR__,2).'/core/Auth.php';
require dirname(__DIR__,2).'/core/Json.php';
require_once dirname(__DIR__,2).'/core/MenuGate.php';
require_once dirname(__DIR__,2).'/core/PharmacistAccess.php';
if (!Auth::check()) Json::error('Not authenticated.',401);
$pdo=Tenant::db(); $user=Auth::user() ?: []; $actor=(int)($user['id']??0); $actorName=''; $pharmacist=false;
// Re-read the account, so a disabled or demoted session cannot approve medicines.
try { $st=$pdo->prepare('SELECT id,name,email,role,status,is_authorised_pharmacist,verified,license_no FROM users WHERE id=?'); $st->execute([$actor]); $current=$st->fetch(PDO::FETCH_ASSOC);
    if ($current && strtolower((string)$current['status'])==='active') { $actorName=trim((string)($current['name']??'')); if($actorName==='') $actorName=trim((string)($current['email']??'')); $pharmacist=$actor>0 && $actorName!=='' && pharmacistMayApprove($current); }
} catch(Throwable $e) { error_log('[approved-substitutes] account lookup failed'); Json::error('Account verification unavailable.',503); }
MenuGate::requireLabel('Products / Medicines','Retail POS');
if (empty($_SESSION['substitute_csrf'])) $_SESSION['substitute_csrf']=bin2hex(random_bytes(32));
function subMedicine(PDO $pdo,int $id,bool $lock=false): ?array {
    $st=$pdo->prepare('SELECT id,name,brand_ref,brand_name,generic_name,composition,generic_group,generic_group_id,dosage_form,unit,pack_size,pack_qty,sub_unit,allow_loose_sale,schedule_class,schedule_id,class_id,rx_required,status,substitute_revision,retail_rate FROM medicines WHERE id=?'.($lock?' FOR UPDATE':''));
    $st->execute([$id]); $v=$st->fetch(PDO::FETCH_ASSOC); return $v ?: null;
}
function subHash(array $m): string {
    $fields=['id','name','brand_ref','brand_name','generic_name','composition','generic_group','generic_group_id','dosage_form','unit','pack_size','pack_qty','sub_unit','allow_loose_sale','schedule_class','schedule_id','class_id','rx_required','status','substitute_revision']; $data=[];
    foreach ($fields as $f) $data[$f]=(string)($m[$f]??''); return hash('sha256',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function subPresent(array $m): array { return ['id'=>(int)$m['id'],'name'=>(string)$m['name'],'brand_ref'=>(string)($m['brand_ref']??''),'brand_name'=>(string)($m['brand_name']??''),'generic'=>(string)($m['generic_name']??''),'composition'=>(string)($m['composition']??''),'form'=>(string)($m['dosage_form']??''),'pack_size'=>(string)($m['pack_size']??''),'generic_group'=>(string)($m['generic_group']??''),'generic_group_id'=>(int)($m['generic_group_id']??0),'unit'=>(string)($m['unit']??''),'pack_qty'=>(int)($m['pack_qty']??0),'sub_unit'=>(string)($m['sub_unit']??''),'allow_loose_sale'=>(int)($m['allow_loose_sale']??0),'schedule'=>(string)($m['schedule_class']??''),'schedule_id'=>(int)($m['schedule_id']??0),'class_id'=>(int)($m['class_id']??0),'rx_required'=>(int)($m['rx_required']??0),'revision'=>(string)($m['substitute_revision']??''),'retail_rate'=>isset($m['retail_rate'])?(string)$m['retail_rate']:null,'status'=>(string)($m['status']??''),'fingerprint'=>subHash($m)]; }
function subActive(array $m): bool { return strtolower(trim((string)($m['status']??'')))==='active'; }
function subLink(PDO $pdo,int $a,int $b,bool $lock=false): ?array { $st=$pdo->prepare('SELECT * FROM medicine_substitute_links WHERE source_id=? AND target_id=?'.($lock?' FOR UPDATE':'')); $st->execute([$a,$b]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; }
function subValid(?array $link,?array $a,?array $b): bool { return $link && $a && $b && subActive($a) && subActive($b) && hash_equals((string)$link['source_hash'],subHash($a)) && hash_equals((string)$link['target_hash'],subHash($b)); }
function subEvent(PDO $pdo,int $a,int $b,string $event,int $actor,string $name,string $ah,string $bh,array $source,array $target,?int $linkEvent=null,?array $context=null): int { $st=$pdo->prepare('INSERT INTO medicine_substitute_events (source_id,target_id,event,actor_id,actor_name,source_hash,target_hash,source_snapshot,target_snapshot,link_event_id,customer_id,doctor_id,prescription_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'); $st->execute([$a,$b,$event,$actor,$name,$ah,$bh,json_encode(subPresent($source),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode(subPresent($target),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$linkEvent,$context['customer']??null,$context['doctor']??null,$context['prescription']??null]); return (int)$pdo->lastInsertId(); }
$method=$_SERVER['REQUEST_METHOD'];
try {
    if ($method==='GET') {
        $action=(string)($_GET['action']??'list'); $source=(int)($_GET['source']??0); $target=(int)($_GET['target']??0);
        if (!$source) Json::error('Select a saved source medicine.',422);
        $a=subMedicine($pdo,$source); if (!$a) Json::error('Source medicine not found.',404);
        if ($action==='pair') {
            if (!$target || $source===$target) Json::error('Select a different medicine.',422);
            $b=subMedicine($pdo,$target); if(!$b) Json::error('Alternative not found.',404);
            $sourceInfo=subPresent($a); $targetInfo=subPresent($b);
            // Tenant-wide snapshot, including all locations and unassigned batches. It is not
            // branch-scoped and does not reserve stock. Missing/failed query is not zero stock.
            $sourceInfo['stock']=null; $targetInfo['stock']=null;
            try {
                $st=$pdo->prepare('SELECT medicine_id, COALESCE(SUM(GREATEST(quantity-reserved,0)),0) AS packs, COALESCE(SUM(GREATEST(loose_qty,0)),0) AS loose FROM batches WHERE medicine_id IN (?,?) AND expiry_date>=CURDATE() GROUP BY medicine_id');
                $st->execute([$source,$target]);
                $stocks=[$source=>['packs'=>0,'loose'=>0],$target=>['packs'=>0,'loose'=>0]];
                foreach($st->fetchAll(PDO::FETCH_ASSOC) as $row) { $id=(int)$row['medicine_id']; if(isset($stocks[$id])) $stocks[$id]=['packs'=>max(0,(int)$row['packs']),'loose'=>max(0,(int)$row['loose'])]; }
                $sourceInfo['stock']=$stocks[$source]; $targetInfo['stock']=$stocks[$target];
            } catch (Throwable $e) { error_log('[approved-substitutes] stock snapshot unavailable: '.$e->getMessage()); }
            Json::ok(['data'=>['source'=>$sourceInfo,'target'=>$targetInfo,'pharmacist'=>$pharmacist,'csrf'=>$_SESSION['substitute_csrf']]]);
        }
        if ($action==='history') { MenuGate::requireLabel('Products / Medicines'); $st=$pdo->prepare('SELECT event,actor_name,created_at,source_snapshot,target_snapshot FROM medicine_substitute_events WHERE source_id=? ORDER BY id DESC LIMIT 100'); $st->execute([$source]); Json::ok(['data'=>$st->fetchAll(PDO::FETCH_ASSOC)]); }
        if ($action!=='list') Json::error('Unknown request.',422);
        $st=$pdo->prepare('SELECT * FROM medicine_substitute_links WHERE source_id=? ORDER BY target_id LIMIT 501'); $st->execute([$source]); $links=$st->fetchAll(PDO::FETCH_ASSOC); if(count($links)>500) Json::error('Too many approvals; contact administrator.',503); $out=[];
        foreach ($links as $link) { $b=subMedicine($pdo,(int)$link['target_id']); if (!$b) continue; $valid=subValid($link,$a,$b); $out[]=['medicine'=>subPresent($b),'valid'=>$valid,'approved_by'=>(string)$link['approved_name'],'approved_at'=>(string)$link['approved_at']]; }
        Json::ok(['data'=>['source'=>subPresent($a),'links'=>$out,'pharmacist'=>$pharmacist,'csrf'=>$_SESSION['substitute_csrf']]]);
    }
    if ($method!=='POST') Json::error('Method not allowed.',405);
    $input=json_decode(file_get_contents('php://input'),true); if (!is_array($input)) Json::error('Invalid request.',422);
    if (!hash_equals((string)$_SESSION['substitute_csrf'],(string)($input['csrf']??''))) Json::error('Session expired; reload.',403);
    if (!$pharmacist) Json::error('A signed-in pharmacist account is required.',403);
    $action=(string)($input['action']??''); if (!in_array($action,['approve','revoke','confirm'],true)) Json::error('Unknown request.',422);
    if ($action!=='confirm') MenuGate::requireLabel('Products / Medicines'); else MenuGate::requireLabel('Retail POS');
    $a=(int)($input['source']??0); $b=(int)($input['target']??0); if (!$a || !$b || $a===$b) Json::error('Choose two different saved medicines.',422);
    if (empty($input['acknowledged'])) Json::error('Confirm pharmacist review before proceeding.',422);
    $pdo->beginTransaction();
    // Recheck the authorisation under a lock so revocation cannot race an approval.
    $st=$pdo->prepare('SELECT id,name,email,role,status,is_authorised_pharmacist,verified,license_no FROM users WHERE id=? FOR UPDATE'); $st->execute([$actor]); $current=$st->fetch(PDO::FETCH_ASSOC);
    if (!$current || !pharmacistMayApprove($current)) throw new DomainException('Pharmacist authorisation is no longer active.');
    $actorName=trim((string)($current['name']??'')); if($actorName==='') $actorName=trim((string)($current['email']??''));
    if ($actorName==='') throw new DomainException('Account name unavailable.');
    // Consistent lock order avoids reciprocal-approval deadlocks.
    $first=subMedicine($pdo,min($a,$b),true); $second=subMedicine($pdo,max($a,$b),true); $source=$a<$b?$first:$second; $target=$a<$b?$second:$first;
    if (!$source || !$target) throw new DomainException('Medicine no longer exists.');
    $link=subLink($pdo,$a,$b,true); $ah=subHash($source); $bh=subHash($target);
    if ($action==='revoke') {
        if ($link) { $st=$pdo->prepare('DELETE FROM medicine_substitute_links WHERE source_id=? AND target_id=?'); $st->execute([$a,$b]); subEvent($pdo,$a,$b,'revoked',$actor,$actorName,(string)$link['source_hash'],(string)$link['target_hash'],$source,$target); }
    } elseif ($action==='approve') {
        if (!subActive($source) || !subActive($target) || trim((string)$source['composition'])==='' || trim((string)$target['composition'])==='' || trim((string)$source['dosage_form'])==='' || trim((string)$target['dosage_form'])==='') throw new DomainException('Both medicines must be active and have composition and form recorded.');
        if (!hash_equals($ah,(string)($input['source_hash']??'')) || !hash_equals($bh,(string)($input['target_hash']??''))) throw new DomainException('Medicine details changed. Review the pair again.');
        if (!subValid($link,$source,$target)) { $eventId=subEvent($pdo,$a,$b,'approved',$actor,$actorName,$ah,$bh,$source,$target); $st=$pdo->prepare('INSERT INTO medicine_substitute_links (source_id,target_id,source_hash,target_hash,approval_event_id,approved_by,approved_name) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE source_hash=VALUES(source_hash),target_hash=VALUES(target_hash),approval_event_id=VALUES(approval_event_id),approved_by=VALUES(approved_by),approved_name=VALUES(approved_name),approved_at=CURRENT_TIMESTAMP'); $st->execute([$a,$b,$ah,$bh,$eventId,$actor,$actorName]); }
    } else {
        if (!subValid($link,$source,$target) || !hash_equals($ah,(string)($input['source_hash']??'')) || !hash_equals($bh,(string)($input['target_hash']??''))) throw new DomainException('Approval or medicine details changed. Review them again.');
        $unit=(string)($input['unit']??'pack'); if (!in_array($unit,['pack','loose'],true)) throw new DomainException('Invalid sale unit.');
        $st=$pdo->prepare("SELECT COALESCE(SUM(GREATEST(quantity-reserved,0)),0) AS packs, COALESCE(SUM(GREATEST(loose_qty,0)),0) AS loose FROM batches WHERE medicine_id=? AND expiry_date>=CURDATE()"); $st->execute([$b]); $stock=$st->fetch(PDO::FETCH_ASSOC);
        if (!$stock || ($unit==='pack' ? (int)$stock['packs']<=0 : (empty($target['allow_loose_sale']) || ((int)$stock['packs']<=0 && (int)$stock['loose']<=0)))) throw new DomainException('No unexpired stock is available for this sale unit.');
        $ctx=['customer'=>max(0,(int)($input['customer']??0)),'doctor'=>max(0,(int)($input['doctor']??0)),'prescription'=>max(0,(int)($input['prescription']??0))];
        if (!$ctx['customer']) throw new DomainException('Select a customer before confirming a substitute.');
        $eventId=subEvent($pdo,$a,$b,'confirmed',$actor,$actorName,$ah,$bh,$source,$target,(int)$link['approval_event_id'],$ctx);
    }
    $pdo->commit(); Json::ok(['data'=>['done'=>true,'event_id'=>($action==='confirm' ? $eventId : null)]]);
} catch(DomainException $e) { if($pdo->inTransaction()) $pdo->rollBack(); Json::error($e->getMessage(),422); }
catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); error_log('[approved-substitutes] '.$e->getMessage()); Json::error('Substitute data unavailable. Check migration, permissions and connection.',503); }
