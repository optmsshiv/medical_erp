<?php
/** Private, tenant-isolated image storage, never under the web document root. */
final class RxPrivateStorage {
    public static function directory(PDO $pdo): string {
        $appRoot = dirname(__DIR__);
        $base = getenv('RX_PRIVATE_DIR') ?: dirname($appRoot) . '/optms-private-rx';
        if (!is_dir($base) && !@mkdir($base, 0700, true) && !is_dir($base)) throw new RuntimeException('Private prescription storage is not writable.');
        $base = realpath($base);
        $doc = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if (!$base || !$doc || $base === $doc || strpos($base . '/', rtrim($doc, '/') . '/') === 0) throw new RuntimeException('Set RX_PRIVATE_DIR to a folder outside the web document root.');
        $db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($db === '') throw new RuntimeException('Tenant database is unavailable.');
        $dir = $base . '/' . hash('sha256', $db);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Private tenant storage is not writable.');
        return $dir;
    }
    public static function path(PDO $pdo, string $relative): string {
        if (!preg_match('#^private-rx/([a-f0-9]{48})\.bin$#', $relative, $m)) throw new RuntimeException('Invalid prescription image.');
        return self::directory($pdo) . '/' . $m[1] . '.bin';
    }
}
