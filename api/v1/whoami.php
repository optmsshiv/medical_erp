<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';   // R78: one privilege rule, shared with every page

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

/**
 * Who am I — GET /api/v1/whoami.php
 * Tells the front-end the signed-in user's role so it can apply UI policy
 * (e.g. cashier discount caps). Auth stores the user in the session; this
 * reads it defensively, preferring the Auth class when it exposes an accessor.
 */

$user = null;
if (method_exists('Auth', 'user')) {
    try { $user = Auth::user(); } catch (Throwable $e) { $user = null; }
}
if ($user === null) {
    $user = $_SESSION['user'] ?? $_SESSION['auth_user'] ?? null;
}

$role = '';
$name = '';
$id = 0;
if (is_array($user)) {
    $role = strtolower(trim((string) ($user['role'] ?? '')));
    $name = trim((string) ($user['name'] ?? ''));
    $id = (int) ($user['id'] ?? 0);
}
if ($role === '') {
    $role = strtolower(trim((string) ($_SESSION['role'] ?? $_SESSION['user_role'] ?? '')));
}

/* IMPORTANT — this rule used to be an ALLOW-LIST:
     $privileged = !in_array($role, ['staff', 'cashier'], true);
   Every page-load in the app asks this file who the user is, and that one line
   declared any role whose name was not exactly 'staff' or 'cashier' to be an
   owner. Real roles such as 'billing clerk' and 'pharmacist' therefore arrived
   flagged privileged, which (a) made app.js skip the Roles & Permissions matrix
   entirely, so a saved DENIAL never hid its menu item, and (b) left
   pos.js DISC_CAP_STAFF (10% per line) unenforced for exactly the counter staff
   it was written for — a clerk could discount an invoice to zero.

   It is now the same DENY-LIST core/MenuGate.php has always used, so the menu
   the browser draws and the page the server blocks are decided identically.
   R78 CHANGED THE FAIL-OPEN. An empty role used to be privileged unconditionally, so a legacy row
   whose role column is '' (or an old import) was an OWNER everywhere. Both tenant schemas declare
   `role VARCHAR(50) NOT NULL DEFAULT 'staff'`, so '' is never a normal state. It is now privileged
   only while the tenant has saved NO permission rows -- which is precisely the single-user install
   this used to protect, and nothing is denied there because there is no intent to deny yet. Once
   the first row exists, '' is treated as 'staff'.
   app.js:686 tests /owner|admin/i against the `role` string below as well as reading this flag, so
   the OLD OUTPUT WAS ITSELF THE ESCALATION: a blank role was reported to the browser as 'admin'.
   Both values now come from core/MenuGate.php, never from a local copy of the test.
*/
$signed = MenuGate::signedIn();
$privileged = $signed['privileged'];

/* R123 · the signed-in user's own photo, so the top bar can show a face instead of letters.
   Read from the database rather than the session: the session was written at login, and a photo
   uploaded five minutes later has to appear without anyone signing out.
   Everything about this read is optional. users.avatar only exists once someone has uploaded a
   photo (users-api.php self-migrates the column on first write), this file answers EVERY page load,
   and a tenant whose users table predates the column must still get a normal answer -- so a missing
   column, a missing row, a missing file or a dead connection all produce '' and the browser falls
   back to initials. Nothing here may be able to turn whoami into a 500. */
$avatar = '';
if ($id > 0) {
    try {
        $st = Tenant::db()->prepare('SELECT avatar FROM users WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $avatar = is_array($row) ? trim((string) ($row['avatar'] ?? '')) : '';
    } catch (Throwable $e) {
        $avatar = '';
    }
}
/* Only ever a path this app wrote. users-api.php stores assets/uploads/avatars/user_<id>.<ext>;
   anything else (an absolute URL, ../, a hand-edited row) is dropped rather than handed to the
   browser as an <img src>. And if the file is not on disk, do not ask for it at all. */
if ($avatar !== '' && !preg_match('#^assets/uploads/avatars/user_[0-9]{1,10}\.(png|jpe?g|webp)$#', $avatar)) {
    $avatar = '';
}
if ($avatar !== '' && !is_file(dirname(__DIR__, 2) . '/' . $avatar)) {
    $avatar = '';
}

Json::ok(['data' => [
    'id' => $id,
    'name' => $name,
    'role' => $signed['effective'],   // never 'admin' for a blank role (see the block above)
    'privileged' => $privileged,
    'avatar' => $avatar,              // '' = no photo; the top bar shows initials
]]);
