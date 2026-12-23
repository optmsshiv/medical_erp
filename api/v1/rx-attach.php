<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/RxPrivateStorage.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Json::error('Method not allowed.', 405);
if (empty($_SESSION['rx_record_csrf']) || !hash_equals($_SESSION['rx_record_csrf'], (string)($_POST['csrf'] ?? ''))) Json::error('Session expired. Reload the page.', 403);
$id = (int) ($_POST['prescription_id'] ?? 0);
$inboxId = (int) ($_POST['inbox_id'] ?? 0);
$upload = $_FILES['photo'] ?? null;
$hasUpload = $upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
if (!$id || ($inboxId > 0) === (bool)$hasUpload) Json::error('Choose one prescription image or QR photo.', 422);
if ($hasUpload && (($upload['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? ''))) Json::error('Photo upload failed. Please choose it again.', 422);
$pdo = Tenant::db(); $file = null; $committed = false;
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT id, image_path FROM prescriptions WHERE id = ? FOR UPDATE'); $st->execute([$id]); $rx = $st->fetch(PDO::FETCH_ASSOC);
    if (!$rx) { $pdo->rollBack(); Json::error('Prescription not found.', 404); }
    if (trim((string)($rx['image_path'] ?? '')) !== '') { $pdo->rollBack(); Json::error('This prescription already has an image. Refresh the list.', 409); }
    if ($inboxId > 0) {
        $st = $pdo->prepare('SELECT image_path, claimed FROM rx_inbox WHERE id = ? FOR UPDATE'); $st->execute([$inboxId]); $inbox = $st->fetch(PDO::FETCH_ASSOC);
        if (!$inbox || (int)$inbox['claimed'] !== 0 || !preg_match('#^rx-inbox-store/[A-Za-z0-9._-]+$#', (string)$inbox['image_path'])) { $pdo->rollBack(); Json::error('That QR photo is no longer available. Refresh the inbox.', 409); }
        $root = realpath(dirname(__DIR__, 2) . '/rx-inbox-store');
        $source = realpath(dirname(__DIR__, 2) . '/' . $inbox['image_path']);
        if (!$root || !$source || strpos($source, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($source)) throw new RuntimeException('QR photo missing.');
    } else $source = $upload['tmp_name'];
    $size = filesize($source); $info = @getimagesize($source); $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
    if (!$size || $size > 6*1024*1024 || !$info || !in_array($mime, ['image/jpeg','image/png','image/webp'], true) || ($info['mime'] ?? '') !== $mime || $info[0] > 12000 || $info[1] > 12000 || $info[0]*$info[1] > 40000000) { $pdo->rollBack(); Json::error('Choose a valid JPEG, PNG or WebP image up to 6 MB.', 422); }
    $relative = 'private-rx/' . bin2hex(random_bytes(24)) . '.bin';
    $file = RxPrivateStorage::path($pdo, $relative);
    if (!copy($source, $file)) throw new RuntimeException('Could not store image.');
    @chmod($file, 0600);
    $st = $pdo->prepare("UPDATE prescriptions SET image_path = ? WHERE id = ? AND (image_path IS NULL OR image_path = '')"); $st->execute([$relative, $id]);
    if ($st->rowCount() !== 1) throw new RuntimeException('Prescription was changed.');
    if ($inboxId > 0) {
        $st = $pdo->prepare('UPDATE rx_inbox SET claimed = 1 WHERE id = ? AND claimed = 0'); $st->execute([$inboxId]);
        if ($st->rowCount() !== 1) throw new RuntimeException('QR photo was claimed.');
    }
    $pdo->commit(); $committed = true;
    Json::ok(['data' => ['attached' => true, 'id' => $id]]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!$committed && $file && is_file($file)) @unlink($file);
    error_log('[rx-attach] ' . $e->getMessage());
    Json::error('Could not attach the image. Check storage and refresh the list before retrying.', 422);
}
