<?php
/**
 * core/Scope.php — one place that knows which branch the current request belongs to.
 *
 * WHY THIS FILE EXISTS
 *   Rounds 115/116 made branches visible. They did not make them real: measured across the 36 JSON
 *   API files in the client's own uploads, `batches` is read and written in 13 of them (41 query
 *   references), `sales` in 12, `stock_adjustments` in 5 — and not one of those queries mentions a
 *   location. So every screen shows the whole store's numbers under whichever branch name the header
 *   happens to be wearing. This file is the single seam that changes that: it resolves the branch once
 *   per request and hands every caller either a SQL fragment or the empty string.
 *
 *   The empty string is the important part. When the feature is not installed (no location_id column),
 *   when the user is not assigned to a branch, or when an admin has deliberately chosen "All branches",
 *   Scope::where() returns '' and the query is the query that runs today, character for character.
 *   That is what makes this deployable to eleven live databases one at a time: nothing a store is
 *   counting on changes until somebody pins a staffer to a branch.
 *
 * WHY THE BRANCH IS RESOLVED FROM users.location_id AND NOT FROM LOGIN
 *   `$_SESSION['user']` is READ in the code I was given (api/v1/whoami.php:23) and ASSIGNED nowhere in
 *   it — the login script was never uploaded. A login-time change is therefore not possible with the
 *   files on disk, and one would also go stale: re-assigning a staffer would need them to log out.
 *   Resolving per request means the admin's change takes effect on the staffer's next page load, and
 *   the cost is one indexed SELECT on users.id, cached in a static, so a page with six API calls pays
 *   it once.
 *
 * WHAT THIS FILE DELIBERATELY DOES NOT DO
 *   It does not authorise. Roles stay exactly as R107 left them; a scope is a filter, not a permission.
 *   It does not invent a branch. If the tenant has no locations rows, or the column is missing, the
 *   answer is "not split yet" and every number stays consolidated — the same rule the top-bar chip was
 *   built on (do not claim a fact the database does not hold).
 *   It does not accept a branch from the request. `?location_id=` from a browser is ignored: a staffer
 *   must not be able to read another shop's stock by editing a query string. Only an admin, and only
 *   to a branch that exists, can narrow the view, and that choice lives in the session, not the URL.
 *
 * DEPLOYMENT
 *   Upload to: <app root>/core/Scope.php    (PHP 7.4+, no dependencies, nothing else to install)
 *   Then, in <app root>/bootstrap.php, after `$pdo = Tenant::db();`:
 *
 *       require_once dirname(__DIR__, 2) . '/core/Scope.php';
 *       $currentLocation = Scope::id($pdo);        // null = whole store, as today
 *
 *   and in a query that touches a branch-aware table:
 *
 *       $sql = 'SELECT * FROM batches b WHERE b.quantity > 0' . Scope::where($pdo, 'b.');
 *
 *   Requires phase3.sql (the nullable location_id column on users, batches, sales, stock_adjustments).
 *   Without it this file is inert by design — see the catch in Scope::resolve().
 *
 * @package OPTMS
 */
final class Scope
{
    /**
     * Role strings allowed to widen or narrow the view. Everyone else is pinned or global.
     *
     * NOT the whole answer, and this was wrong in the first draft: `users.role` in a live tenant stores a
     * DISPLAY LABEL ('Owner / Admin', 'Billing Clerk', 'Pharmacist'), not a slug — see core/MenuGate.php
     * ROLE_SLUGS and whoami.php, which lowercases the stored value before comparing. A set of slugs alone
     * would have made isManager() false for the store owner, and api/v1/scope.php would have answered 403
     * to the one person allowed to switch. So isManager() delegates to MenuGate when it is installed and
     * falls back to the same substring test ownerExists() has always used.
     */
    const MANAGER_ROLES = ['admin', 'owner', 'owner / admin', 'owner_admin', 'super_admin', 'superadmin'];

    /** Session key holding the logged-in user, as api/v1/whoami.php:23 reads it. */
    const SESSION_KEYS = ['user', 'auth_user'];

    /** @var int|null resolved branch id, 0 means "resolved: none", null means "not resolved yet" */
    private static $loc = null;

    /** @var bool whether users.location_id could be read at all (false = phase3.sql not run) */
    private static $installed = null;

    /** @var array<string,mixed> what happened, for the self-check and the debug payload */
    private static $trace = ['source' => 'none', 'override' => false, 'queries' => 0];

    /** Drop every cached decision. Tests and long-running workers must call this between requests. */
    public static function reset(): void
    {
        self::$loc = null;
        self::$installed = null;
        self::$trace = ['source' => 'none', 'override' => false, 'queries' => 0];
    }

    /** @return array<string,mixed> */
    public static function trace(): array
    {
        return self::$trace;
    }

    /** The logged-in user's id, from whichever session shape the app happens to use. 0 when unknown. */
    public static function userId(): int
    {
        foreach (self::SESSION_KEYS as $k) {
            if (!empty($_SESSION[$k]) && is_array($_SESSION[$k])) {
                $id = (int) ($_SESSION[$k]['id'] ?? 0);
                if ($id > 0) { return $id; }
            }
        }
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public static function role(): string
    {
        foreach (self::SESSION_KEYS as $k) {
            if (!empty($_SESSION[$k]) && is_array($_SESSION[$k]) && !empty($_SESSION[$k]['role'])) {
                return strtolower(trim((string) $_SESSION[$k]['role']));
            }
        }
        $r = $_SESSION['role'] ?? $_SESSION['user_role'] ?? '';
        return strtolower(trim((string) $r));
    }

    public static function isManager(): bool
    {
        $role = self::role();
        if ($role === '') { return false; }
        if (in_array($role, self::MANAGER_ROLES, true)) { return true; }
        /* Prefer the app's own one-definition-of-a-role file when it is present; a label this list has
           never seen ('Owner-Admin', a renamed label) still resolves there instead of being refused. */
        if (class_exists('MenuGate') && method_exists('MenuGate', 'canonicalRole')) {
            $label = MenuGate::canonicalRole($role);
            if ($label !== null) { return in_array(strtolower($label), self::MANAGER_ROLES, true); }
        }
        return strpos($role, 'owner') !== false || strpos($role, 'admin') !== false;
    }

    /**
     * The branch this request is scoped to, or null for the whole store.
     *
     * Precedence, and each step is the reason the previous one was not enough:
     *   1. phase3.sql not applied  -> null. The feature is off; nothing changes on screen.
     *   2. user pinned to a branch -> that branch, always. An override cannot un-pin them.
     *   3. manager who picked a branch in the top bar, and it still exists -> that branch.
     *   4. anyone else            -> null (whole store, which is what they see today).
     */
    public static function id(PDO $pdo): ?int
    {
        if (self::$loc !== null) { return self::$loc === 0 ? null : self::$loc; }
        $resolved = self::resolve($pdo);
        self::$loc = $resolved === null ? 0 : $resolved;
        return $resolved;
    }

    private static function resolve(PDO $pdo): ?int
    {
        if (!empty($_SESSION['scope_loc'])) {
            self::$trace['override'] = (int) $_SESSION['scope_loc'];
        }
        if (self::$installed === false) { return null; }

        $uid = self::userId();
        $own = null;
        if ($uid > 0) {
            try {
                $st = $pdo->prepare('SELECT location_id FROM users WHERE id = :id LIMIT 1');
                $st->execute([':id' => $uid]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                self::$installed = true;
                self::$trace['queries']++;
                if ($row && $row['location_id'] !== null && $row['location_id'] !== '') {
                    $own = (int) $row['location_id'];
                }
            } catch (Throwable $e) {
                /* No users.location_id yet, or no users table in this context. Phase 3 has not been
                   applied to this tenant: stay silent and stay global rather than breaking a screen. */
                self::$installed = false;
                self::$trace['source'] = 'not-installed';
                return null;
            }
        }

        if ($own !== null) {
            self::$trace['source'] = 'user';
            return $own;
        }

        $pick = isset($_SESSION['scope_loc']) ? (int) $_SESSION['scope_loc'] : 0;
        if ($pick > 0 && self::isManager()) {
            if (!self::branchExists($pdo, $pick)) {
                /* The branch was deleted after the choice was made. Fall back to the whole store —
                   showing consolidated numbers is honest, showing an empty screen is not. */
                /* Ignored, not deleted: a GET must not leave a trace in the session (api/v1/topbar.php
                   promises to write nothing). Clearing a stale choice is api/v1/scope.php's job. */
                self::$trace['source'] = 'stale-override';
                return null;
            }
            self::$trace['source'] = 'override';
            return $pick;
        }

        self::$trace['source'] = $pick > 0 ? 'ignored-override' : 'global';
        return null;
    }

    private static function branchExists(PDO $pdo, int $id): bool
    {
        try {
            $st = $pdo->prepare('SELECT 1 FROM locations WHERE id = :id LIMIT 1');
            $st->execute([':id' => $id]);
            return (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * The SQL fragment to append to a query on a branch-aware table.
     *
     * Returns '' when the request is not scoped, which is the whole point: the caller's query then is
     * literally the query that runs today. The id is cast to int and inlined, so it is safe in a
     * string-built statement (there is no bound-parameter name to collide with in the 36 endpoints, and
     * a second :location_id in one statement would be a fresh bug class).
     *
     * @param string $alias prefix with dot, e.g. 'b.' — must be a bare identifier, checked not trusted
     */
    public static function where(PDO $pdo, string $alias = '', string $column = 'location_id'): string
    {
        $id = self::id($pdo);
        if ($id === null) { return ''; }
        $alias = preg_match('/^[A-Za-z_][A-Za-z0-9_]*\.?$/', $alias) ? $alias : '';
        $column = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) ? $column : 'location_id';
        /* Normalize the separator. where($pdo,'b') used to return ' AND blocation_id = 3' — a fragment
           that parses as a name, raises MySQL 1054 on the caller's own query, and in an endpoint written to
           degrade quietly comes back as "no rows" instead of an error. Every phase-3 endpoint conversion
           passes an alias, so the dot is added here rather than trusted to 36 call sites. An empty alias
           stays empty: that is the unaliased form (WHERE location_id = 3). */
        if ($alias !== '' && substr($alias, -1) !== '.') { $alias .= '.'; }
        return ' AND ' . $alias . $column . ' = ' . $id;
    }

    /**
     * The value to WRITE into location_id on a new row (a batch, a bill, an adjustment).
     * 0 means "leave it NULL": not scoped, or the column is not there yet. Callers should skip the
     * column entirely when this returns 0, so an INSERT stays valid on a tenant without phase 3.
     */
    public static function stamp(PDO $pdo): int
    {
        $id = self::id($pdo);
        if ($id === null || !self::tableHasColumn($pdo, 'sales', 'location_id')) { return 0; }
        return $id;
    }

    /** @param string $table one of the four phase-3 tables (validated against a fixed list) */
    public static function tableHasColumn(PDO $pdo, string $table, string $column = 'location_id'): bool
    {
        if (!isset(self::BRANCH_TABLES[$table])) { return false; }
        try {
            $st = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1');
            $st->execute([':t' => $table, ':c' => $column]);
            return (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** The tables this file is allowed to talk about. Anything else is a programming error. */
    const BRANCH_TABLES = ['users' => true, 'batches' => true, 'sales' => true, 'stock_adjustments' => true];

    /**
     * Branch list for the top-bar switcher, with the current pick marked.
     *
     * A staffer pinned to one branch gets that branch only — they are not offered a menu they cannot
     * use. A manager with no pin gets "All branches" plus each branch. If locations is missing or
     * unreadable this returns an empty array and the caller draws no switcher at all.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function options(PDO $pdo): array
    {
        $id = self::id($pdo);
        $src = self::$trace['source'];
        // Older tenants have locations.id/name but may lack code or is_main.
        // Discover only these optional columns; never change the pinned-user filter.
        try {
            $columns = $pdo->query('SHOW COLUMNS FROM locations')->fetchAll(PDO::FETCH_ASSOC);
            $names = array_map(static function ($col) { return (string) ($col['Field'] ?? ''); }, $columns);
            if (!in_array('id', $names, true) || !in_array('name', $names, true)) {
                return [];
            }
            $hasCode = in_array('code', $names, true);
            $hasMain = in_array('is_main', $names, true);
            $fields = 'id, name' . ($hasCode ? ', code' : '') . ($hasMain ? ', is_main' : '');
            if ($src === 'user' && $id !== null) {
                $st = $pdo->prepare('SELECT ' . $fields . ' FROM locations WHERE id = :id');
                $st->execute([':id' => $id]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $order = $hasMain ? 'is_main DESC, id' : 'id';
                $rows = $pdo->query('SELECT ' . $fields . ' FROM locations ORDER BY ' . $order . ' LIMIT 50')
                            ->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Throwable $e) {
            error_log('[Scope] Unable to load branch options: ' . $e->getMessage());
            return [];
        }
        $out = [];
        if ($src !== 'user') {
            $out[] = ['id' => 0, 'name' => 'All branches', 'code' => '', 'isMain' => 0, 'current' => $id === null];
        }
        foreach ($rows as $r) {
            $out[] = [
                'id'      => (int) $r['id'],
                'name'    => (string) $r['name'],
                'code'    => (string) ($r['code'] ?? ''),
                'isMain'  => (int) ($r['is_main'] ?? 0),
                'current' => $id !== null && $id === (int) $r['id'],
            ];
        }
        return $out;
    }

    /**
     * Record a switcher choice. Refused for anyone who is not a manager, and refused for a staffer
     * already pinned to a branch — otherwise the pin is decoration.
     *
     * @return bool whether the choice was accepted
     */
    public static function choose(PDO $pdo, int $locId): bool
    {
        if (!self::isManager()) { return false; }
        if (self::userId() > 0 && self::pinnedLocation($pdo) !== null) { return false; }
        if ($locId <= 0) { unset($_SESSION['scope_loc']); return true; }
        return self::branchExists($pdo, $locId) ? (($_SESSION['scope_loc'] = $locId) > 0) : false;
    }

    /** The branch the user's own row carries, ignoring any override. Null when unassigned/uninstalled. */
    public static function pinnedLocation(PDO $pdo): ?int
    {
        $uid = self::userId();
        if ($uid <= 0) { return null; }
        try {
            $st = $pdo->prepare('SELECT location_id FROM users WHERE id = :id LIMIT 1');
            $st->execute([':id' => $uid]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return null;
        }
        if (!$row || $row['location_id'] === null || $row['location_id'] === '') { return null; }
        return (int) $row['location_id'];
    }
}
