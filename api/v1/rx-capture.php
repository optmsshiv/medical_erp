<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/RxPrivateStorage.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
$pdo = Tenant::db();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int) ($_GET['image'] ?? 0);
    if (!$id) { http_response_code(404); exit; }
    try {
        $st = $pdo->prepare('SELECT image_path FROM prescriptions WHERE id = ? LIMIT 1'); $st->execute([$id]);
        $rel = (string) $st->fetchColumn();
        $file = RxPrivateStorage::path($pdo, $rel);
        if (!is_file($file) || !is_readable($file)) { http_response_code(404); exit; }
        $info = @getimagesize($file); $mime = $info['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) { http_response_code(404); exit; }
        header('Content-Type: ' . $mime); header('Content-Disposition: inline; filename="prescription-' . $id . '"');
        header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
        readfile($file); exit;
    } catch (Throwable $e) { http_response_code(404); exit; }
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Json::error('Method not allowed.', 405);
$token = (string) ($_POST['csrf'] ?? '');
if (empty($_SESSION['rx_capture_csrf']) || !hash_equals($_SESSION['rx_capture_csrf'], $token)) Json::error('Session expired. Refresh the page and try again.', 403);
$invoice = trim((string) ($_POST['invoice'] ?? ''));
$patient = trim((string) ($_POST['patient'] ?? ''));
$doctor = (int) ($_POST['doctor_id'] ?? 0);
$date = trim((string) ($_POST['rx_date'] ?? ''));
$age = trim((string) ($_POST['age'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$d = DateTime::createFromFormat('!Y-m-d', $date);
if ($invoice === '' || strlen($invoice) > 30 || $patient === '' || (function_exists('mb_strlen') ? mb_strlen($patient) : strlen($patient)) > 150 || !$doctor || !$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d')) Json::error('Enter the patient, doctor and a valid prescription date.', 422);
if ($age !== '' && (!ctype_digit($age) || (int)$age > 120)) Json::error('Age must be between 0 and 120.', 422);
if ($phone !== '' && (!preg_match('/^[+0-9 ()-]{7,32}$/', $phone))) Json::error('Enter a valid phone number.', 422);
$f = $_FILES['photo'] ?? null;
$inboxId = (int) ($_POST['inbox_id'] ?? 0);
$hasUpload = $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
if (($inboxId > 0) === (bool)$hasUpload) Json::error('Choose either a photo upload or a QR inbox image.', 422);
if ($hasUpload && (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'] ?? ''))) Json::error('Photo upload failed.', 422);
$file = null; $committed = false;
try {
    $pdo->beginTransaction();
    if ($inboxId > 0) {
        $st = $pdo->prepare('SELECT image_path, claimed FROM rx_inbox WHERE id = ? FOR UPDATE'); $st->execute([$inboxId]); $inbox = $st->fetch(PDO::FETCH_ASSOC);
        if (!$inbox || (int)$inbox['claimed'] !== 0 || !preg_match('#^rx-inbox-store/[A-Za-z0-9._-]+$#', (string)$inbox['image_path'])) throw new RuntimeException('QR image is no longer available.');
        $root = realpath(dirname(__DIR__,2) . '/rx-inbox-store'); $source = realpath(dirname(__DIR__,2) . '/' . $inbox['image_path']);
        if (!$root || !$source || strpos($source, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($source)) throw new RuntimeException('QR image is missing.');
    } else $source = $f['tmp_name'];
    $size = filesize($source); $info = @getimagesize($source); $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
    if (!$size || $size > 6 * 1024 * 1024 || !$info || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || ($info['mime'] ?? '') !== $mime || $info[0] > 12000 || $info[1] > 12000 || $info[0]*$info[1] > 40000000) throw new RuntimeException('Invalid photo.');
    $rel = 'private-rx/' . bin2hex(random_bytes(24)) . '.bin';
    $file = RxPrivateStorage::path($pdo, $rel);
    if (!copy($source, $file)) throw new RuntimeException('Could not store photo.');
    @chmod($file, 0600);
    $st = $pdo->prepare('SELECT id, customer_id, prescription_id FROM sales WHERE invoice_no = ? FOR UPDATE'); $st->execute([$invoice]); $sales = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($sales) !== 1) throw new RuntimeException('Invoice not found or invoice number is not unique.');
    $sale = $sales[0];
    $st = $pdo->prepare("SELECT id FROM sale_audit WHERE invoice_no = ? AND event = 'RX_CAPTURE_PENDING' LIMIT 1"); $st->execute([$invoice]);
    if (!$st->fetchColumn()) throw new RuntimeException('This invoice is not in the capture queue.');
    $st = $pdo->prepare("SELECT id FROM sale_audit WHERE invoice_no = ? AND event IN ('RX_CAPTURED', 'RX_CAPTURED_MANUAL') LIMIT 1"); $st->execute([$invoice]);
    if ($st->fetchColumn() || !empty($sale['prescription_id'])) throw new RuntimeException('This invoice has already been captured or linked. Refresh the queue.');
    $st = $pdo->prepare('SELECT id FROM doctors WHERE id = ? LIMIT 1'); $st->execute([$doctor]);
    if (!$st->fetchColumn()) throw new RuntimeException('Selected doctor was not found.');
    $st = $pdo->prepare('SELECT si.medicine_id, si.qty, m.name FROM sale_items si LEFT JOIN medicines m ON m.id = si.medicine_id WHERE si.sale_id = ? ORDER BY si.id');
    $st->execute([(int)$sale['id']]); $lines = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$lines) throw new RuntimeException('Invoice has no saved medicine lines.');
    $rxNo = 'RX-CAP-' . strtoupper(bin2hex(random_bytes(8)));
    $st = $pdo->prepare('INSERT INTO prescriptions (rx_no, rx_date, customer_id, patient_name, patient_age, patient_phone, doctor_id, diagnosis, status, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->execute([$rxNo, $date, $sale['customer_id'] ?: null, $patient, $age === '' ? null : (int)$age, $phone === '' ? null : $phone, $doctor, 'Captured for ' . $invoice, 'Dispensed', $rel]);
    $rxId = (int)$pdo->lastInsertId();
    $st = $pdo->prepare('INSERT INTO prescription_items (prescription_id, medicine_id, medicine_name, qty) VALUES (?, ?, ?, ?)');
    foreach ($lines as $line) $st->execute([$rxId, $line['medicine_id'] ?: null, $line['name'] ?: 'Removed medicine', max(1, (int)$line['qty'])]);
    $st = $pdo->prepare('UPDATE sales SET prescription_id = ? WHERE id = ? AND prescription_id IS NULL'); $st->execute([$rxId, (int)$sale['id']]);
    if ($st->rowCount() !== 1) throw new RuntimeException('Invoice was changed; refresh the queue.');
    $st = $pdo->prepare("INSERT INTO sale_audit (invoice_no, event, detail) VALUES (?, 'RX_CAPTURED', ?)"); $st->execute([$invoice, 'Prescription ' . $rxNo . ' (id ' . $rxId . ') captured with image.']);
    if ($inboxId > 0) {
        $st = $pdo->prepare('UPDATE rx_inbox SET claimed = 1 WHERE id = ? AND claimed = 0'); $st->execute([$inboxId]);
        if ($st->rowCount() !== 1) throw new RuntimeException('QR photo already claimed.');
    }
    $pdo->commit(); $committed = true;
    Json::ok(['data' => ['captured' => true, 'prescription_id' => $rxId, 'rx_no' => $rxNo]]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[rx-capture] ' . $e->getMessage());
    if (!$committed && $file && is_file($file)) @unlink($file);
    Json::error('Capture was not completed. Check that the invoice is still pending and that private storage and the database migration are configured. Refresh the queue before retrying.', 422);
}
