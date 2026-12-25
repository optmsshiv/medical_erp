<?php
session_start();
require dirname(__DIR__,2).'/middleware/tenant.php';
require dirname(__DIR__,2).'/core/Auth.php';
require dirname(__DIR__,2).'/core/Json.php';
require_once dirname(__DIR__,2).'/core/MenuGate.php';
if (!Auth::check()) Json::error('Not authenticated.',401);
MenuGate::requireLabel('Users');
$actorId=(int)((Auth::user() ?: [])['id']??0);
if (!$actorId) Json::error('Invalid session. Sign in again.',401);
$pdo=Tenant::db();
try {
    $st=$pdo->prepare('SELECT id,role,status FROM users WHERE id=?'); $st->execute([$actorId]); $actor=$st->fetch(PDO::FETCH_ASSOC);
    if (!$actor || strtolower((string)$actor['status'])!=='active') Json::error('Account no longer active.',403);
    $canManage=MenuGate::canonicalRole((string)$actor['role'])==='Owner / Admin';
    if (empty($_SESSION['pharm_authorisation_csrf'])) $_SESSION['pharm_authorisation_csrf']=bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        $rows=$pdo->query('SELECT id,is_authorised_pharmacist FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        Json::ok(['data'=>['users'=>$rows,'can_manage'=>$canManage,'csrf'=>$canManage?$_SESSION['pharm_authorisation_csrf']:null]]);
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST') Json::error('Method not allowed.',405);
    if (!$canManage) Json::error('Only an active Owner / Admin can change pharmacist authorisation.',403);
    $input=json_decode(file_get_contents('php://input'),true);
    if (!is_array($input) || !hash_equals((string)$_SESSION['pharm_authorisation_csrf'],(string)($input['csrf']??''))) Json::error('Session expired; reload Users.',403);
    $id=(int)($input['user_id']??0); $desired=$input['authorised']??null; $expected=$input['expected']??null; $password=(string)($input['password']??'');
    if (!$id || !is_bool($desired) || !is_bool($expected) || $password==='') Json::error('Complete all authorisation fields.',422);
    if ($desired && ($input['verified_documents']??false)!==true) Json::error('Confirm that the registration documents were checked.',422);
    $limit=$_SESSION['pharm_password_attempts']??['count'=>0,'until'=>0];
    if (time() < (int)$limit['until']) Json::error('Too many password attempts. Try again later.',429);
    $pdo->beginTransaction();
    $st=$pdo->prepare('SELECT id,name,role,status,password_hash,license_no,verified,is_authorised_pharmacist FROM users WHERE id IN (?,?) ORDER BY id FOR UPDATE');
    $st->execute([min($actorId,$id),max($actorId,$id)]); $rows=[]; foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(int)$r['id']]=$r;
    $a=$rows[$actorId]??null; $t=$rows[$id]??null;
    if (!$a || strtolower((string)$a['status'])!=='active' || MenuGate::canonicalRole((string)$a['role'])!=='Owner / Admin') throw new DomainException('Admin account or role changed; sign in again.');
    if (!password_verify($password,(string)$a['password_hash'])) {
        $pdo->rollBack(); $count=(int)$limit['count']+1; $_SESSION['pharm_password_attempts']=['count'=>$count>=5?0:$count,'until'=>$count>=5?time()+900:0];
        Json::error($count>=5?'Too many password attempts. Try again in 15 minutes.':'Incorrect administrator password.',403);
    }
    $_SESSION['pharm_password_attempts']=['count'=>0,'until'=>0];
    if (!$t) throw new DomainException('User no longer exists.');
    $old=(int)$t['is_authorised_pharmacist']===1;
    if ($old!==$expected) throw new DomainException('Authorisation changed. Reload Users and review again.');
    if ($old===$desired) throw new DomainException('No authorisation change to save.');
    if ($desired && (strtolower((string)$t['status'])!=='active' || trim((string)$t['license_no'])==='' || (int)$t['verified']!==1)) throw new DomainException('Before granting, save an active user with a registration number and Documents seen checked.');
    $st=$pdo->prepare('UPDATE users SET is_authorised_pharmacist=? WHERE id=?'); $st->execute([(int)$desired,$id]);
    $st=$pdo->prepare('INSERT INTO pharmacist_authorisation_events (actor_id,actor_name,target_id,target_name,previous_value,new_value,registration_no,documents_verified) VALUES (?,?,?,?,?,?,?,?)');
    $st->execute([$actorId,$a['name'],$id,$t['name'],(int)$old,(int)$desired,(string)($t['license_no']??''),(int)($t['verified']??0)]);
    $pdo->commit(); Json::ok(['data'=>['authorised'=>$desired]]);
} catch (DomainException $e) { if($pdo->inTransaction()) $pdo->rollBack(); Json::error($e->getMessage(),422); }
catch (Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); error_log('[pharmacist-authorisation] '.$e->getMessage()); Json::error('Authorisation unavailable. Check the migration and try again.',503); }
