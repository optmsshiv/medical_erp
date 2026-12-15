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

    /* This loop used to read $r['role'] / $r['module'] unconditionally. A caller that
       omitted either key (as the Settings matrix did via the Owner column) made PDO bind
       NULL into a NOT NULL column, MySQL threw, and the uncaught PDOException became an
       opaque HTTP 500 — the user saw "Could not save permissions" with no reason, and
       because it died on the very first bad row NONE of the real changes were written. */
    if (!is_array($rows)) {
        Json::error('Expected "rows" to be a list of {role, module, allowed}.', 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO role_permissions (role, module, allowed) VALUES (:role, :module, :allowed)
         ON DUPLICATE KEY UPDATE allowed = :allowed2'
    );

    $saved = 0;
    $skipped = 0;
    $pdo->beginTransaction();
    try {
        foreach ($rows as $r) {
            $role   = is_array($r) ? trim((string) ($r['role'] ?? '')) : '';
            $module = is_array($r) ? trim((string) ($r['module'] ?? '')) : '';
            if ($role === '' || $module === '') {
                $skipped++;          /* an identity-less row is not a permission: ignore it */
                continue;
            }
            $allowed = !empty($r['allowed']) ? 1 : 0;
            $stmt->execute([
                'role'     => mb_substr($role, 0, 50),
                'module'   => mb_substr($module, 0, 50),
                'allowed'  => $allowed,
                'allowed2' => $allowed,
            ]);
            $saved++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('role-permissions.php POST: ' . $e->getMessage());
        Json::error('Could not save permissions: ' . $e->getMessage(), 500);
    }

    /* Auditing must never undo a committed save: if the audit write itself fails the
       permissions are still correct, so this is deliberately non-fatal. */
    try {
        Audit::log('PERMISSIONS_UPDATE', $saved . ' permission entries saved (' . $skipped . ' skipped)');
    } catch (Throwable $e) {
        error_log('role-permissions.php audit: ' . $e->getMessage());
    }

    Json::ok(['saved' => $saved, 'skipped' => $skipped]);
}

Json::error('Method not allowed.', 405);
