<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/core/Audit.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

$pdo = Tenant::db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    /* Every authenticated page load asks for the permission list in order to draw
       the sidebar, and it only ever consults the signed-in user's own role
       (menuAllowed matches one role). Asking for the whole table meant shipping
       every role x module row to every till. ?mine=1 returns just this user's
       rows. With no role in the session we deliberately do NOT filter, so an
       unreadable session can never blank out the menu (fail-open, matching
       core/MenuGate.php). The unfiltered GET stays as-is: Settings > Role
       permissions renders the matrix for ALL roles. */
    $who = null;
    foreach (['user', 'auth_user'] as $k) {
        if (is_array($_SESSION[$k] ?? null)) { $who = $_SESSION[$k]; break; }
    }
    $mine = strtolower(trim((string) (
        (is_array($who) ? ($who['role'] ?? '') : '')
        ?: ($_SESSION['role'] ?? $_SESSION['user_role'] ?? '')
    )));
    if ($mine !== '' && isset($_GET['mine'])) {
        $st = $pdo->prepare('SELECT role, module, allowed FROM role_permissions WHERE role LIKE :role ORDER BY module');
        $st->execute(['role' => $mine]);
        $rows = $st->fetchAll();
    } else {
        $rows = $pdo->query('SELECT role, module, allowed FROM role_permissions ORDER BY role, module')->fetchAll();
    }
    Json::ok(['data' => array_map(fn($r) => ['role' => $r['role'], 'module' => $r['module'], 'allowed' => (bool) $r['allowed']], $rows)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $rows = $input['rows'] ?? [];

    $stmt = $pdo->prepare(
        'INSERT INTO role_permissions (role, module, allowed) VALUES (:role, :module, :allowed)
         ON DUPLICATE KEY UPDATE allowed = :allowed2'
    );
    foreach ($rows as $r) {
        $allowed = !empty($r['allowed']) ? 1 : 0;
        $stmt->execute(['role' => $r['role'], 'module' => $r['module'], 'allowed' => $allowed, 'allowed2' => $allowed]);
    }

    Audit::log('PERMISSIONS_UPDATE', count($rows) . ' permission entries saved');
    Json::ok();
}

Json::error('Method not allowed.', 405);
