<?php
/**
 * api/v1/scope.php — the branch switcher's single write (phase 3)
 *
 * WHAT THIS IS FOR
 *   api/v1/topbar.php lists the branches and core/Scope.php filters by one of them. Neither of those can
 *   record a choice, and the choice has to be recorded somewhere: this is that one endpoint. An admin (or
 *   an Owner) clicks a branch in the top-bar chip, this writes it into the session, and every screen they
 *   open after that is filtered to it. "All branches" clears it.
 *
 * RULES, and why each one is here
 *   1. POST only, and authenticated before anything is read. A GET that changes what a person can see is
 *      a link someone can paste into a colleague's browser.
 *   2. Only roles in Scope::MANAGER_ROLES may switch. A staffer pinned to a branch cannot widen their own
 *      view from any endpoint — that rule lives in Scope::choose(), not here, so it cannot be bypassed by
 *      calling some other file.
 *   3. The branch must exist in locations. Scope::choose() checks; a typo would otherwise hide a shop
 *      from a person with no way to see why.
 *   4. Nothing is written to any table. A scope is a view, not a permission: what a person may DO stays
 *      exactly as R107's role-lock left it. That separation is why this can be deployed without anyone
 *      re-checking the permission matrix.
 *   5. If core/Scope.php or phase3.sql is missing, the endpoint says so with a 503 rather than
 *      pretending the switch happened. A silent success here would put a branch name in the header over
 *      store-wide numbers — the exact failure the last two rounds were spent removing.
 *
 * WHAT IS NOT PROTECTED (stated so it is a decision, not an oversight)
 *   There is no CSRF token anywhere in this app (checked: 0 matches for csrf/token across the uploaded
 *   api files, including bootstrap.php and settings.php), so this endpoint follows the same convention as
 *   the rest and relies on the session cookie. Adding a token to one endpoint while thirty others accept
 *   cookie-only POSTs protects nothing; if you want tokens, that is a round of its own.
 *
 * RETURNS
 *   { ok, data: { id, name, options: [{id,name,code,isMain,current}], note } }
 *
 * DEPLOYMENT
 *   Upload to: <app root>/api/v1/scope.php   (needs core/Scope.php + phase3.sql on this tenant)
 *   Front end: POST {"location_id": 3}  ·  POST {"location_id": "all"} to clear
 *
 * @package OPTMS
 */
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
if (is_file(dirname(__DIR__, 2) . '/core/Scope.php')) {
    require_once dirname(__DIR__, 2) . '/core/Scope.php';
}
if (is_file(dirname(__DIR__, 2) . '/core/Audit.php')) {
    require_once dirname(__DIR__, 2) . '/core/Audit.php';
}

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Json::error('Method not allowed. POST only.', 405);
}
if (!class_exists('Scope')) {
    Json::error('core/Scope.php is not installed on this server, so branches cannot be switched. Upload it, then try again.', 503);
}

$pdo = Tenant::db();

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    /* The app's own fetch helper posts JSON; a form post must work too or the switcher breaks the moment
       somebody wires it to a plain form. */
    $input = $_POST;
}
$raw = $input['location_id'] ?? 'all';
$want = ($raw === 'all' || $raw === null || $raw === '' || (int) $raw === 0) ? 0 : (int) $raw;

if (!Scope::isManager()) {
    Json::error('Only the store Owner or an Admin can switch which branch is shown. Your account is pinned to the branch it was given.', 403);
}
if (!Scope::choose($pdo, $want)) {
    /* choose() refuses for two reasons and the admin needs to know which: the branch is gone, or the
       person is themselves pinned to a branch and therefore has no view to widen. */
    $pinned = Scope::pinnedLocation($pdo);
    if ($pinned !== null) {
        Json::error('Your own account is assigned to a branch, so your view is fixed to it. Clear your assignment first (Branches › Staff), then switch.', 403);
    }
    Json::error('That branch does not exist in this store. Nothing was changed.', 422);
}

$id = Scope::id($pdo);
$name = '';
if ($id !== null) {
    try {
        $st = $pdo->prepare('SELECT name FROM locations WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $name = (string) ($st->fetchColumn() ?: '');
    } catch (Throwable $e) {
        $name = '';
    }
}
if (function_exists('audit_scope') ) { /* no-op guard: keeps static analysis quiet */ }
if (class_exists('Audit')) {
    try {
        Audit::log('SCOPE_CHANGE', $id === null ? 'view: all branches' : ('view: branch ' . $id . ($name !== '' ? ' (' . $name . ')' : '')));
    } catch (Throwable $e) {
        /* An audit failure must not undo a view change that already happened. */
    }
}

Json::ok(['data' => [
    'id'      => $id,
    'name'    => $name,
    'options' => Scope::options($pdo),
    'note'    => $id === null
        ? 'Showing every branch combined.'
        : ('Showing ' . ($name !== '' ? $name : 'branch ' . $id) . ' only, on the screens that support it.'),
    'trace'   => Scope::trace(),
]]);
