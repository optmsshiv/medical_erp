<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/RxPrivateStorage.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Json::error('Method not allowed.', 405);
if (empty($_SESSION['rx_record_csrf']) || !hash_equals($_SESSION['rx_record_csrf'], (string)($_POST['csrf'] ?? ''))) Json::error('Session expired. Refresh the page.', 403);
$key = (string) ($_POST['request_key'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $key)) Json::error('Invalid request key.', 422);
$data = json_decode((string) ($_POST['data'] ?? ''), true);
if (!is_array($data)) Json::error('Invalid prescription details.', 422);
$patient = trim((string) ($data['patient_name'] ?? ''));
$date = trim((string) ($data['date'] ?? ''));
$d = DateTime::createFromFormat('!Y-m-d', $date);
$len = function(string $s): int { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); };
if ($patient === '' || $len($patient) > 150 || !$d || $d->format('Y-m-d') !== $date) Json::error('Patient name and a valid date are required.', 422);
$age = $data['patient_age'] ?? null;
if ($age !== null && $age !== '' && (!ctype_digit((string)$age) || (int)$age > 120)) Json::error('Age must be between 0 and 120.', 422);
$phone = trim((string)($data['patient_phone'] ?? ''));
$diagnosis = trim((string)($data['diagnosis'] ?? ''));
if ($len($phone) > 32 || $len($diagnosis) > 255) Json::error('A field is too long.', 422);
$doctor = (int)($data['doctor_id'] ?? 0); $customer = (int)($data['customer_id'] ?? 0);
$items = $data['items'] ?? [];
if (!is_array($items) || !$items || count($items) > 100) Json::error('Add at least one medicine.', 422);
foreach ($items as $item) {
    if (!is_array($item) || trim((string)($item['medicine_name'] ?? '')) === '' || $len((string)$item['medicine_name']) > 200) Json::error('Each medicine requires a name.', 422);
    foreach (['dosage'=>80,'frequency'=>80,'duration'=>80,'instructions'=>255] as $field=>$limit) if ($len((string)($item[$field] ?? '')) > $limit) Json::error('A medicine instruction is too long.', 422);
    if (!isset($item['qty']) || !is_numeric($item['qty']) || (int)$item['qty'] < 1 || (int)$item['qty'] > 9999) Json::error('Enter a valid quantity.', 422);
}
$inboxId = (int)($_POST['inbox_id'] ?? 0);
$upload = $_FILES['photo'] ?? null;
if ($inboxId && $upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) Json::error('Choose either an upload or a QR photo, not both.', 422);
if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && (($upload['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? ''))) Json::error('Photo upload failed. Please choose it again.', 422);
$photoHash = ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) ? hash_file('sha256', $upload['tmp_name']) : '';
$fingerprint = hash('sha256', (string)$_POST['data'] . '|' . $inboxId . '|' . $photoHash);
$pdo = Tenant::db(); $file = null; $committed = false;
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('INSERT INTO rx_record_requests (request_key, request_fingerprint) VALUES (?, ?) ON DUPLICATE KEY UPDATE request_key = request_key'); $st->execute([$key, $fingerprint]);
    $st = $pdo->prepare('SELECT prescription_id, request_fingerprint FROM rx_record_requests WHERE request_key = ? FOR UPDATE'); $st->execute([$key]); $prior = $st->fetch(PDO::FETCH_ASSOC);
    if (!$prior || !hash_equals((string)$prior['request_fingerprint'], $fingerprint)) { $pdo->rollBack(); Json::error('This request was already submitted with different details. Check the prescription list before starting a new record.', 409); }
    $old = (int) ($prior['prescription_id'] ?? 0);
    if ($old > 0) { $pdo->commit(); Json::ok(['data'=>['id'=>$old, 'already_saved'=>true]]); }
    if ($doctor) { $st=$pdo->prepare('SELECT id FROM doctors WHERE id=?'); $st->execute([$doctor]); if (!$st->fetchColumn()) throw new RuntimeException('Doctor not found.'); }
    if ($customer) { $st=$pdo->prepare('SELECT id FROM customers WHERE id=?'); $st->execute([$customer]); if (!$st->fetchColumn()) throw new RuntimeException('Customer not found.'); }
    $source = null;
    if ($inboxId) {
        $st=$pdo->prepare('SELECT image_path, claimed FROM rx_inbox WHERE id=? FOR UPDATE'); $st->execute([$inboxId]); $inbox=$st->fetch(PDO::FETCH_ASSOC);
        if (!$inbox || (int)$inbox['claimed'] !== 0 || !preg_match('#^rx-inbox-store/[A-Za-z0-9._-]+$#', (string)$inbox['image_path'])) throw new RuntimeException('QR image no longer available.');
        $root = realpath(dirname(__DIR__,2) . '/rx-inbox-store'); $source=realpath(dirname(__DIR__,2) . '/' . $inbox['image_path']);
        if (!$root || !$source || strpos($source, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($source)) throw new RuntimeException('QR image not found.');
    } elseif ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) $source = $upload['tmp_name'];
    $relative = null;
    if ($source) {
        $size = filesize($source); $info = @getimagesize($source); $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
        if (!$size || $size > 6*1024*1024 || !$info || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || ($info['mime']??'') !== $mime || $info[0] > 12000 || $info[1] > 12000 || $info[0]*$info[1] > 40000000) throw new RuntimeException('Invalid image.');
        $relative = 'private-rx/' . bin2hex(random_bytes(24)) . '.bin'; $file=RxPrivateStorage::path($pdo,$relative);
        if (!copy($source,$file)) throw new RuntimeException('Image storage failed.'); @chmod($file,0600);
    }
    $rxNo='RX-REC-' . strtoupper(bin2hex(random_bytes(8)));
    $st=$pdo->prepare('INSERT INTO prescriptions (rx_no,rx_date,customer_id,patient_name,patient_age,patient_phone,doctor_id,diagnosis,status,image_path) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $st->execute([$rxNo,$date,$customer ?: null,$patient,($age === null || $age === '') ? null : (int)$age,$phone ?: null,$doctor ?: null,$diagnosis ?: null,'Pending',$relative]);
    $id=(int)$pdo->lastInsertId();
    $st=$pdo->prepare('INSERT INTO prescription_items (prescription_id,medicine_id,medicine_name,dosage,frequency,duration,qty,instructions) VALUES (?,?,?,?,?,?,?,?)');
    foreach($items as $item) $st->execute([$id,(int)($item['medicine_id'] ?? 0) ?: null,trim((string)$item['medicine_name']),trim((string)($item['dosage'] ?? '')) ?: null,trim((string)($item['frequency'] ?? '')) ?: null,trim((string)($item['duration'] ?? '')) ?: null,(int)$item['qty'],trim((string)($item['instructions'] ?? '')) ?: null]);
    if ($inboxId) { $st=$pdo->prepare('UPDATE rx_inbox SET claimed=1 WHERE id=? AND claimed=0'); $st->execute([$inboxId]); if ($st->rowCount() !== 1) throw new RuntimeException('QR photo was claimed.'); }
    $st=$pdo->prepare('UPDATE rx_record_requests SET prescription_id=? WHERE request_key=?'); $st->execute([$id,$key]);
    $pdo->commit(); $committed=true;
    Json::ok(['data'=>['id'=>$id,'rx_no'=>$rxNo]]);
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$committed && $file && is_file($file)) @unlink($file);
    error_log('[rx-record] ' . $e->getMessage());
    Json::error('Could not save the prescription. Check that the selected QR photo is still pending, storage is configured and migration was applied.', 422);
}
