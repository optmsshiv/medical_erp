<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';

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
   Fail-open is preserved for the single-user install: an empty role, or one
   containing 'owner'/'admin', is still fully privileged and cannot be locked out
   by an unticked row.
*/
$privileged = ($role === '' || strpos($role, 'owner') !== false || strpos($role, 'admin') !== false);

Json::ok(['data' => [
    'id' => $id,
    'name' => $name,
    'role' => $role !== '' ? $role : 'admin',
    'privileged' => $privileged,
]]);
