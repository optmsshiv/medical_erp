<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/core/Audit.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';   // roleSlug(): ONE identity rule, shared with enforcement

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

$pdo = Tenant::db();

/* B: rows are keyed on the stable slug, not the display label. role_id is written when the
   role-identity migration has been applied; on an un-migrated tenant we fall back to the
   original three columns instead of throwing (which is what produced the old opaque 500). */
$rpCols = 'role, module, allowed';
$roleIds = [];
try {
    $chk = $pdo->query("SELECT COUNT(*) AS n FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'role_permissions' AND COLUMN_NAME = 'role_id'");
    $c = is_object($chk) ? $chk->fetch(PDO::FETCH_ASSOC) : null;
    if (is_array($c) && (int) ($c['n'] ?? ($c[0] ?? 0)) > 0) {
        $rpCols .= ', role_id';
        $rs = $pdo->query('SELECT id, slug FROM roles');
        if (is_object($rs)) { foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $rr) { $roleIds[(string) $rr['slug']] = (int) $rr['id']; } }
    }
} catch (Throwable $e) { $rpCols = 'role, module, allowed'; $roleIds = []; }

/* The Settings ▸ Roles & Permissions tab was cosmetic: this endpoint's only guard was
   Auth::check() above, so ANY signed-in clerk could POST a new matrix (granting themselves
   everything) or GET the whole table and read every role's config. The ?mine=1 read stays open —
   app.js needs it on every boot to paint the sidebar. */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['mine'])) {
    MenuGate::requireLabel('Roles & Permissions');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    /* Every authenticated page load asks for the permission list in order to draw
       the sidebar, and it only ever consults the signed-in user's own role
       (menuAllowed matches one role). Asking for the whole table meant shipping
       every role x module row to every till. ?mine=1 returns just this user's
       rows. With no role in the session we deliberately do NOT filter, so an
       unreadable session can never blank out the menu (fail-open, matching
       core/MenuGate.php). The unfiltered GET stays as-is: Settings > Role
       permissions renders the matrix for ALL roles. */
    /* One rule (R78): the role used to filter this read is the SAME value MenuGate uses to decide
       permissions, not a fourth private copy of "read the session, trim it, lowercase it". The old
       code skipped filtering entirely when the session role was empty -- so a legacy blank-role
       account, which used to be an owner anyway, was handed EVERY role's configuration. It is now
       treated as 'staff' and gets staff's rows only. */
    $mine = MenuGate::effectiveRole();
    if ($mine !== '' && isset($_GET['mine'])) {
        /* The stored value may be the label (before this change) or the slug (after). Match both,
           or a migrated tenant would silently see "no permissions" and the till would go blank. */
        $st = $pdo->prepare('SELECT role, module, allowed FROM role_permissions
            WHERE LOWER(TRIM(role)) = :exact OR LOWER(TRIM(role)) = :slug OR role LIKE :like
            ORDER BY module');
        $st->execute(['exact' => $mine, 'slug' => MenuGate::roleSlug($mine), 'like' => $mine]);
        $rows = $st->fetchAll();
    } else {
        $rows = $pdo->query('SELECT role, module, allowed FROM role_permissions ORDER BY role, module')->fetchAll();
    }
    /* ONE read path for both branches, and it hands back what the two consumers already compare:
       a display label in `role` (settings.php:857 uses ===, app.js:688 is case-insensitive), with
       the stable identity alongside in `slug`. Storage stays slug-keyed; only the projection is
       normalised. role_id is included when the tenant's table has it. */
    Json::ok(['data' => array_map(function ($r) {
        $out = [
            'role'    => MenuGate::roleLabel((string) $r['role']),
            'slug'    => MenuGate::roleSlug((string) $r['role']),
            'module'  => $r['module'],
            'allowed' => (bool) $r['allowed'],
        ];
        if (isset($r['role_id'])) { $out['role_id'] = $r['role_id']; }
        return $out;
    }, $rows)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    MenuGate::requireLabel('Roles & Permissions');      // writes: the matrix IS the privilege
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

    /* The stored key is the SLUG, so a role can be renamed in Settings > Roles without orphaning
       its whole permission set (which, until this change, silently granted everything). */
    $insCols = $rpCols;
    $vals = ':role, :module, :allowed';
    $upd  = 'allowed = :allowed2';
    if ($rpCols !== 'role, module, allowed') {
        $vals .= ', :role_id';
        $upd .= ', role_id = :role_id2';
    }
    $stmt = $pdo->prepare(
        "INSERT INTO role_permissions ($insCols) VALUES ($vals) ON DUPLICATE KEY UPDATE $upd"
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
            $slug = MenuGate::roleSlug($role);
            $bind = [
                'role'     => mb_substr($slug !== '' ? $slug : $role, 0, 50),
                'module'   => mb_substr($module, 0, 50),
                'allowed'  => $allowed,
                'allowed2' => $allowed,
            ];
            /* role_id is only bound on a migrated tenant: a named placeholder that the SQL does
               not contain makes PDO throw, which would roll the whole save back. */
            if ($insCols !== 'role, module, allowed') {
                $bind['role_id'] = isset($roleIds[$slug]) ? $roleIds[$slug] : null;
                $bind['role_id2'] = $bind['role_id'];
            }
            $stmt->execute($bind);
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
