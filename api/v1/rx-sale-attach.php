<?php
session_start();
require dirname(__DIR__,2) . '/middleware/tenant.php';
require dirname(__DIR__,2) . '/core/Auth.php';
require dirname(__DIR__,2) . '/core/Json.php';
require_once dirname(__DIR__,2) . '/core/RxPrivateStorage.php';
if (!Auth::check()) Json::error('Not authenticated.',401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Json::error('Method not allowed.',405);
if (empty($_SESSION['rx_compliance_csrf']) || !hash_equals($_SESSION['rx_compliance_csrf'],(string)($_POST['csrf']??''))) Json::error('Session expired. Reload the page.',403);
$saleId = (int)($_POST['sale_id']??0); $inboxId=(int)($_POST['inbox_id']??0); $upload=$_FILES['photo']??null;
$hasUpload=$upload && ($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
if (!$saleId || ($inboxId>0)===(bool)$hasUpload) Json::error('Choose one photo upload or QR image.',422);
if ($hasUpload && (($upload['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']??''))) Json::error('Photo upload failed.',422);
$pdo=Tenant::db(); $file=null; $committed=false;
try {
    $pdo->beginTransaction();
    $st=$pdo->prepare('SELECT id, invoice_no, customer_id, doctor_id, prescription_id FROM sales WHERE id=? FOR UPDATE'); $st->execute([$saleId]); $sale=$st->fetch(PDO::FETCH_ASSOC);
    if (!$sale) { $pdo->rollBack(); Json::error('Invoice not found.',404); }
    $st=$pdo->prepare("SELECT COUNT(*) FROM sale_items si JOIN medicines m ON m.id=si.medicine_id WHERE si.sale_id=? AND UPPER(COALESCE(m.schedule_class,'')) IN ('H1','X')"); $st->execute([$saleId]);
    if (!(int)$st->fetchColumn()) { $pdo->rollBack(); Json::error('This invoice has no H1/X register item.',422); }
    $rxId=(int)($sale['prescription_id']??0); $rx=null;
    if ($rxId) {
        $st=$pdo->prepare('SELECT id, image_path, patient_name, doctor_id, rx_date FROM prescriptions WHERE id=? FOR UPDATE'); $st->execute([$rxId]); $rx=$st->fetch(PDO::FETCH_ASSOC);
        if (!$rx) { $pdo->rollBack(); Json::error('The linked prescription is unavailable. Correct the link before attaching.',409); }
        if (trim((string)($rx['image_path']??''))!=='') { $pdo->rollBack(); Json::error('A prescription image is already recorded. Refresh the report.',409); }
        $editPatient = ($_POST['patient_edited'] ?? '') === '1'; $editDoctor = ($_POST['doctor_edited'] ?? '') === '1';
        if (($editPatient && (string)($rx['patient_name'] ?? '') !== (string)($_POST['original_patient'] ?? '')) || ($editDoctor && (int)($rx['doctor_id'] ?? 0) !== (int)($_POST['original_doctor_id'] ?? 0))) { $pdo->rollBack(); Json::error('Prescription details changed in another session. Reload and try again.',409); }
        $patient = $editPatient ? trim((string)($_POST['patient'] ?? '')) : (string)($rx['patient_name'] ?? '');
        $doctor = $editDoctor ? (int)($_POST['doctor_id'] ?? 0) : (int)($rx['doctor_id'] ?? 0);
        $len = function_exists('mb_strlen') ? mb_strlen($patient) : strlen($patient);
        if (($editPatient && ($patient === '' || $len > 150)) || ($editDoctor && !$doctor)) { $pdo->rollBack(); Json::error('Enter a valid patient and prescriber.',422); }
        if ($editDoctor) { $st=$pdo->prepare('SELECT id FROM doctors WHERE id=?'); $st->execute([$doctor]); if (!$st->fetchColumn()) { $pdo->rollBack(); Json::error('Select a valid doctor.',422); } }
        if ($editPatient || $editDoctor) {
            $st=$pdo->prepare('UPDATE prescriptions SET patient_name=?, doctor_id=? WHERE id=?'); $st->execute([$patient,$doctor ?: null,$rxId]);
            $rx['patient_name']=$patient; $rx['doctor_id']=$doctor;
        }

    } else {
        $patient=trim((string)($_POST['patient']??'')); $doctor=(int)($_POST['doctor_id']??0); $date=trim((string)($_POST['rx_date']??''));
        $d=DateTime::createFromFormat('!Y-m-d',$date); $len=function_exists('mb_strlen') ? mb_strlen($patient) : strlen($patient);
        if ($patient==='' || $len>150 || !$doctor || !$d || $d->format('Y-m-d')!==$date || $date>date('Y-m-d')) { $pdo->rollBack(); Json::error('Enter the patient, prescriber and actual prescription date.',422); }
        $st=$pdo->prepare('SELECT id FROM doctors WHERE id=?'); $st->execute([$doctor]); if (!$st->fetchColumn()) { $pdo->rollBack(); Json::error('Select a valid doctor.',422); }
    }
    if ($inboxId>0) {
        $st=$pdo->prepare('SELECT image_path,claimed FROM rx_inbox WHERE id=? FOR UPDATE'); $st->execute([$inboxId]); $inbox=$st->fetch(PDO::FETCH_ASSOC);
        if (!$inbox || (int)$inbox['claimed']!==0 || !preg_match('#^rx-inbox-store/[A-Za-z0-9._-]+$#',(string)$inbox['image_path'])) { $pdo->rollBack(); Json::error('QR photo is no longer available.',409); }
        $root=realpath(dirname(__DIR__,2).'/rx-inbox-store'); $source=realpath(dirname(__DIR__,2).'/'.$inbox['image_path']);
        if (!$root || !$source || strpos($source,$root.DIRECTORY_SEPARATOR)!==0 || !is_file($source)) throw new RuntimeException('QR photo missing.');
    } else $source=$upload['tmp_name'];
    $size=filesize($source); $info=@getimagesize($source); $mime=(new finfo(FILEINFO_MIME_TYPE))->file($source);
    if (!$size || $size>6*1024*1024 || !$info || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || ($info['mime']??'')!==$mime || $info[0]>12000 || $info[1]>12000 || $info[0]*$info[1]>40000000) { $pdo->rollBack(); Json::error('Choose a valid JPEG, PNG or WebP image up to 6 MB.',422); }
    $rel='private-rx/'.bin2hex(random_bytes(24)).'.bin'; $file=RxPrivateStorage::path($pdo,$rel);
    if (!copy($source,$file)) throw new RuntimeException('Could not store image.'); @chmod($file,0600);
    if ($rxId) {
        $st=$pdo->prepare("UPDATE prescriptions SET image_path=? WHERE id=? AND (image_path IS NULL OR image_path='')"); $st->execute([$rel,$rxId]); if ($st->rowCount()!==1) throw new RuntimeException('Prescription changed.');
    } else {
        $st=$pdo->prepare('SELECT si.medicine_id,si.qty,m.name FROM sale_items si LEFT JOIN medicines m ON m.id=si.medicine_id WHERE si.sale_id=? ORDER BY si.id'); $st->execute([$saleId]); $lines=$st->fetchAll(PDO::FETCH_ASSOC);
        if (!$lines) throw new RuntimeException('Invoice items missing.');
        $rxNo='RX-REG-'.strtoupper(bin2hex(random_bytes(8)));
        $st=$pdo->prepare('INSERT INTO prescriptions (rx_no,rx_date,customer_id,patient_name,doctor_id,status,image_path) VALUES (?,?,?,?,?,?,?)'); $st->execute([$rxNo,$date,$sale['customer_id']?:null,$patient,$doctor,'Dispensed',$rel]); $rxId=(int)$pdo->lastInsertId();
        $st=$pdo->prepare('INSERT INTO prescription_items (prescription_id,medicine_id,medicine_name,qty) VALUES (?,?,?,?)'); foreach ($lines as $line) $st->execute([$rxId,$line['medicine_id']?:null,$line['name']?:'Removed medicine',max(1,(int)$line['qty'])]);
        $st=$pdo->prepare('UPDATE sales SET prescription_id=? WHERE id=? AND prescription_id IS NULL'); $st->execute([$rxId,$saleId]); if ($st->rowCount()!==1) throw new RuntimeException('Invoice changed.');
    }
    if ($inboxId>0) { $st=$pdo->prepare('UPDATE rx_inbox SET claimed=1 WHERE id=? AND claimed=0'); $st->execute([$inboxId]); if ($st->rowCount()!==1) throw new RuntimeException('QR photo claimed.'); }
    $st=$pdo->prepare("SELECT id FROM sale_audit WHERE invoice_no=? AND event='RX_CAPTURE_PENDING' LIMIT 1"); $st->execute([$sale['invoice_no']]); $pending=(bool)$st->fetchColumn();
    $st=$pdo->prepare("SELECT id FROM sale_audit WHERE invoice_no=? AND event IN ('RX_CAPTURED','RX_CAPTURED_MANUAL') LIMIT 1"); $st->execute([$sale['invoice_no']]); $resolved=(bool)$st->fetchColumn();
    if ($pending && !$resolved && $rx && (empty($rx['patient_name']) || empty($rx['doctor_id']) || empty($rx['rx_date']))) throw new RuntimeException('Existing linked prescription has incomplete patient, doctor or date.');
    $event=($pending && !$resolved) ? 'RX_CAPTURED' : 'RX_ATTACHMENT_ADDED';
    $st=$pdo->prepare('INSERT INTO sale_audit (invoice_no,event,detail) VALUES (?,?,?)'); $st->execute([$sale['invoice_no'],$event,'Prescription image added to linked prescription id '.$rxId.' from compliance register.' . (!empty($editPatient) || !empty($editDoctor) ? ' Prescription patient/prescriber edited during attachment.' : '')]);
    $pdo->commit(); $committed=true; Json::ok(['data'=>['attached'=>true,'prescription_id'=>$rxId,'queue_resolved'=>$event==='RX_CAPTURED']]);
} catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if (!$committed && $file && is_file($file)) @unlink($file); error_log('[rx-sale-attach] '.$e->getMessage()); Json::error('Could not attach the image. Check the prescription details, storage and pending queue; refresh before retrying.',422); }
