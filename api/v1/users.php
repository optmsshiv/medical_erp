<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require dirname(__DIR__, 2) . '/core/Audit.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';   // requireLabel(): one rule, shared with the pages
require dirname(__DIR__, 2) . '/models/User.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

$method = $_SERVER['REQUEST_METHOD'];

/* Profile fields the settings UI edits; each entry = validator. */
const EDITABLE_PROFILE_FIELDS = ['name', 'email', 'mobile', 'role', 'address', 'license_no'];
/* R107 — a pharmacy's staff record needed three things it never had:
     address     who is dispensing (kept for the register; never printed on a bill)
     license_no  that person's pharmacist / D.Pharm registration — the one number an inspector
                 asks for by name, and which is NOT the shop's 20B/21B
     verified    has the store owner seen those documents (drives the green tick)
   All three self-migrate on first save, exactly the way users.avatar already does, so nothing has
   to be run by hand on the live server. */
/* 'staff' here was a slug in a list of display labels, and the guard below compared with
   in_array(..., true) -- strict, so case-sensitive. MenuGate::roleLabel() returns 'Staff' for that
   role, meaning the API refused the very string it hands out, and Settings could not save a Staff
   user. Validation now goes through MenuGate::canonicalRole() (one list, in MenuGate); this constant
   is the canonical label set, and tools/roletest/role_write.py asserts it still equals
   array_values(MenuGate::ROLE_LABELS) so the two cannot drift apart unnoticed. */
const USER_ROLES = ['Owner / Admin', 'Pharmacist', 'Billing Clerk', 'Purchase Manager', 'Staff'];

/* ---------------------------------------------------------------------------
   R106 — MAY THE OWNER ROLE BE CHANGED? Yes, but never out of the store.
   'Owner / Admin' is the only role that bypasses the permission matrix
   (core/MenuGate.php:305 — strpos 'owner' / 'admin'), so it is the only way back
   into Settings once someone unticks 'Roles & Permissions' for every other role.
   Until now the Users tab could edit it freely, which left two lockouts one click
   away: (a) change the only Owner's role to Pharmacist; (b) disable the only Owner.
   MenuGate::ownerExists() keeps a BLANK role privileged when no owner row remains,
   but that rescues a legacy row, not a demoted one: the demoted user holds a real
   role, so nothing gets them back in except a database edit. The invariant is:
   a live store keeps at least one active Owner. "Owner-shaped" uses the same
   substring test the rest of the app uses, so both spellings ever stored
   ('Owner / Admin' and 'owner_admin') are covered.
   The query failing OPEN (return -1, never 0) is deliberate: a broken read must not
   be the thing that blocks a legitimate save — same judgement MenuGate applies to
   its own ownerExists() at core/MenuGate.php:317-335.
   ------------------------------------------------------------------------- */
function usersOwnerCountExcept(int $excludeId): int
{
    try {
        $st = Tenant::db()->prepare("SELECT COUNT(*) FROM users
              WHERE status <> 'disabled'
                AND (LOWER(role) LIKE '%owner%' OR LOWER(role) LIKE '%admin%')
                AND id <> :id");
        $st->execute(['id' => $excludeId]);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('[users] last-owner check failed, allowing the save: ' . $e->getMessage());
        return -1;
    }
}

switch ($method) {
    case 'GET':
        /* The whole staff roster (names, emails, roles) was readable by any signed-in user,
           because only the PAGE was gated. The tab it belongs to is 'Users'. */
        MenuGate::requireLabel('Users');
        $rows = User::all('name');
        /* core/User::all() decides its own column list, and it predates the R107 fields — so the
           roster would save an address and then show a blank one. Merge the columns directly here
           (one extra query, on a roster of a few dozen staff) so the page can never be the reason
           a saved value looks lost. Fails soft: before the columns exist, nothing changes. */
        try {
            $pdor = Tenant::db();
            $extra = [];
            $q = $pdor->query('SELECT id, address, license_no, verified, created_at FROM users');
            if ($q) {
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $extra[(int) $r['id']] = $r; }
                foreach ($rows as &$r) {
                    $id = (int) (isset($r['id']) ? $r['id'] : 0);
                    if (isset($extra[$id])) {
                        foreach (['address', 'license_no', 'verified', 'created_at'] as $k) {
                            if (!array_key_exists($k, $r)) { $r[$k] = $extra[$id][$k]; }
                        }
                    }
                }
                unset($r);
            }
        } catch (Throwable $e) { /* the columns are not there yet — the tab simply shows em-dashes */ }
        $rows = array_map(function ($u) {
            unset($u['password_hash']);
            return $u;
        }, $rows);
        Json::ok(['data' => $rows]);
        break;

    case 'POST':
        $input = json_decode(file_get_contents('php://input'), true) ?? [];

        /* ---- Password flows -------------------------------------------------
         * Self-service change (action: password-otp → otp-verify → password-set)
         * and admin force-reset (action: reset-password). Identity always comes
         * from the SESSION — these endpoints can never target another account,
         * except reset-password which is deliberately admin-only. OTPs are
         * stored hashed, live 10 minutes, die after 5 wrong tries, and re-sends
         * are throttled to one per 45 s. The verify step mints a one-shot
         * 64-hex token; password-set consumes it. Everything self-migrates:
         * the challenge table is created on first use, no installer needed. */
        $action = trim((string) ($input['action'] ?? ''));
        if (in_array($action, ['password-otp', 'otp-verify', 'password-set', 'reset-password'], true)) {
            $pdo = Tenant::db();
            try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS user_pass_challenges (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                otp_hash VARCHAR(190) NOT NULL,
                verify_token CHAR(64) NULL,
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY upc_user (user_id),
                KEY upc_token (verify_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            } catch (Throwable $e) { Json::error('Password challenge table could not be prepared on this database: ' . $e->getMessage(), 500); }

            $me = Auth::user();
            $myId = (int) ($me['id'] ?? 0);
            if ($myId <= 0) { Json::error('Your session has no user id — sign out and back in.', 401); }
            $meRow = User::find($myId);
            if (!$meRow) { Json::error('Account not found.', 404); }

            $maskEmail = function ($email) {
                $email = (string) $email;
                $at = strpos($email, '@');
                if ($at === false) { return '***'; }
                $local = substr($email, 0, $at);
                return ($local === '' ? '' : $local[0]) . str_repeat('*', max(2, strlen($local) - 1)) . substr($email, $at);
            };
            $sendMail = function ($to, $subject, $body) {
                $host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
                $headers  = "From: OPTMS-RX <noreply@{$host}>\r\n";
                $headers .= "Reply-To: noreply@{$host}\r\n";
                $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
                return @mail($to, $subject, $body, $headers);
            };

            if ($action === 'password-otp') {
                if (!filter_var($meRow['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    Json::error('This account has no valid email to receive a code — ask an owner to force-reset instead.', 422);
                }
                $cur = (string) ($input['current_password'] ?? '');
                if ($cur === '') { Json::error('Enter your current password first.', 422); }
                if (!password_verify($cur, (string) $meRow['password_hash'])) {
                    Audit::log('USER_PWD_DENY', ($meRow['name'] ?? '?') . ' — wrong current password while requesting an OTP');
                    Json::error('That current password is incorrect.', 422);
                }
                $last = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM user_pass_challenges WHERE user_id = ? ORDER BY id DESC LIMIT 1');
                $last->execute([$myId]);
                $lc = $last->fetch();
                if ($lc && (int) $lc['age'] < 45) {
                    Json::error('A code was just sent — try again in ' . (45 - (int) $lc['age']) . 's.', 429);
                }
                $pdo->prepare('DELETE FROM user_pass_challenges WHERE user_id = ? AND (expires_at < NOW() OR attempts >= 5)')->execute([$myId]);
                $otp = (string) random_int(100000, 999999);
                $pdo->prepare('INSERT INTO user_pass_challenges (user_id, otp_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))')
                    ->execute([$myId, password_hash($otp, PASSWORD_DEFAULT)]);
                $body = "Hi {$meRow['name']},\n\nYour OPTMS-RX password change code is:\n\n    {$otp}\n\nIt expires in 10 minutes and works once. If you did not request this, ignore the email — your password stays unchanged.\n";
                if (!$sendMail($meRow['email'], 'Your OPTMS-RX security code', $body)) {
                    Json::error('The server could not send mail (PHP mail is unavailable here). An owner can force-reset your password instead.', 500);
                }
                Audit::log('USER_PWD_OTP', ($meRow['name'] ?? '?') . ' — password-change OTP emailed to ' . $maskEmail($meRow['email']));
                Json::ok(['data' => ['sent' => true, 'masked' => $maskEmail($meRow['email']), 'expiresMin' => 10, 'cooldownSec' => 45]]);
            }

            if ($action === 'otp-verify') {
                $otp = preg_replace('/\D/', '', (string) ($input['otp'] ?? ''));
                if (strlen($otp) !== 6) { Json::error('Enter the complete 6-digit code.', 422); }
                $st = $pdo->prepare('SELECT * FROM user_pass_challenges WHERE user_id = ? AND verify_token IS NULL AND expires_at >= NOW() AND attempts < 5 ORDER BY id DESC LIMIT 1');
                $st->execute([$myId]);
                $row = $st->fetch();
                if (!$row) { Json::error('That request has expired — start the change again.', 422); }
                $pdo->prepare('UPDATE user_pass_challenges SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
                if (!password_verify($otp, (string) $row['otp_hash'])) {
                    $left = max(0, 5 - ((int) $row['attempts'] + 1));
                    Json::error('Incorrect code — ' . $left . ' attempt(s) left before this code dies.', 422);
                }
                $token = bin2hex(random_bytes(32));
                $pdo->prepare('UPDATE user_pass_challenges SET verify_token = ?, expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = ?')
                    ->execute([$token, $row['id']]);
                Audit::log('USER_PWD_OTP_OK', ($meRow['name'] ?? '?') . ' — OTP verified for password change');
                Json::ok(['data' => ['verified' => true, 'token' => $token, 'expiresInSec' => 600]]);
            }

            if ($action === 'password-set') {
                $token = (string) ($input['token'] ?? '');
                if (!preg_match('/^[a-f0-9]{64}$/', $token)) { Json::error('Verification missing — start the change again.', 422); }
                $st = $pdo->prepare('SELECT id FROM user_pass_challenges WHERE user_id = ? AND verify_token = ? AND expires_at >= NOW() LIMIT 1');
                $st->execute([$myId, $token]);
                if (!$st->fetch()) { Json::error('Verification expired — request a fresh code.', 422); }
                $np = (string) ($input['new_password'] ?? '');
                if (strlen($np) < 8 || strlen($np) > 200 || !preg_match('/[A-Za-z]/', $np) || !preg_match('/\d/', $np)) {
                    Json::error('Password must be at least 8 characters and mix letters with numbers.', 422);
                }
                if (password_verify($np, (string) $meRow['password_hash'])) {
                    Json::error('Choose a password different from your current one.', 422);
                }
                User::update($myId, ['password_hash' => password_hash($np, PASSWORD_DEFAULT)]);
                $pdo->prepare('DELETE FROM user_pass_challenges WHERE user_id = ?')->execute([$myId]);
                $sendMail($meRow['email'], 'Your OPTMS-RX password was changed', "Hi {$meRow['name']},\n\nYour sign-in password was changed just now, after a verified OTP. If this was not you, tell an owner immediately — they can force-reset it in seconds.\n");
                Audit::log('USER_PASSWORD_CHANGE', ($meRow['name'] ?? '?') . ' — password changed after OTP verification');
                Json::ok(['data' => ['changed' => true]]);
            }

            /* admin force-reset: owner-issued temp password, shown once, same
               principle as account creation. Fail-open on empty legacy role,
               matching whoami.php's policy. */
            $tid = (int) ($input['id'] ?? 0);
            $myRole = strtolower(trim((string) ($me['role'] ?? $_SESSION['role'] ?? '')));
            $mayReset = ($myRole === '' || strpos($myRole, 'owner') !== false || strpos($myRole, 'admin') !== false);
            if (!$mayReset) { Json::error("Only an Owner / Admin can force-reset another user's password.", 403); }
            if ($tid === $myId) { Json::error('Use the OTP flow to change your own password.', 422); }
            $target = User::find($tid);
            if (!$target) { Json::error('User not found.', 404); }
            $temp = substr(bin2hex(random_bytes(6)), 0, 10);
            User::update($tid, ['password_hash' => password_hash($temp, PASSWORD_DEFAULT)]);
            $pdo->prepare('DELETE FROM user_pass_challenges WHERE user_id = ?')->execute([$tid]);
            $emailed = false;
            if (filter_var($target['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                $emailed = (bool) $sendMail($target['email'], 'Your OPTMS-RX password was reset', "Hi {$target['name']},\n\nAn administrator reset your OPTMS-RX sign-in password.\n\nTemporary password: {$temp}\n\nSign in with it and change it right away from Settings > Users > Change password (OTP protected).\n");
            }
            Audit::log('USER_PWD_RESET', $target['name'] . ' — temp password force-issued by ' . ($meRow['name'] ?? 'admin') . ($emailed ? ' (also emailed)' : ' (email unavailable)'));
            Json::ok(['data' => ['tempPassword' => $temp, 'emailed' => $emailed, 'email' => $target['email'] ?? '']]);
        }

        /* User management is an owner/admin privilege — the same trust the
           Settings ▸ Users tab assumes. The password/OTP actions handled
           above stay open to every signed-in user (they are self-service). */
        if (!MenuGate::isPrivileged()) {   // R78: a blank role is no longer an owner (core/MenuGate.php)
            Json::error('User management is restricted to Owner / Admin.', 403);
        }
        $name = trim($input['name'] ?? '');
        $email = trim($input['email'] ?? '');

        if ($name === '' || $email === '') {
            Json::error('Name and email are required.', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Json::error('That email address is not valid.', 422);
        }
        if (User::first('email', '=', $email)) {
            Json::error('A user with this email already exists.', 422);
        }

        /* The create path validated nothing at all: any string a caller typed went straight into
           users.role, while the update path rejected unknown roles. A typo here ('billing-clerk',
           'Pharmacist' with a trailing space) produced a user matching no permission row -- and the
           fallback for an unmatched role is "allow", so that user got everything. Same single list
           as the update path, and it rejects out loud instead of defaulting. */
        $newRole = MenuGate::canonicalRole((string) ($input['role'] ?? 'Staff'));
        if ($newRole === null) { Json::error('Unknown role: ' . $input['role'], 422); }
        /* R107c — same rule on the way in: a new account is never created as the Owner. The store's
           Owner row is made at onboarding (core/ClientProvisioner.php), and a hand-over goes through
           the super-admin side, so there is no tenant path that mints unbypassable access. */
        if (preg_match('/owner|admin/i', (string) $newRole)) {
            Audit::log('USER_ROLE_LOCKED', "new user {$email} — Owner / Admin refused at creation from the tenant side");
            Json::error('A new account cannot be created as Owner / Admin. Create the person as Pharmacist or Staff, then ask Optms Rx support to hand the Owner role over.', 403);
        }

        $tempPassword = substr(bin2hex(random_bytes(6)), 0, 10);

        $id = User::create([
            'name'          => $name,
            'email'         => $email,
            'mobile'        => trim($input['mobile'] ?? ''),
            'password_hash' => password_hash($tempPassword, PASSWORD_DEFAULT),
            'role'          => $newRole,
            'status'        => 'active',
        ]);

        Audit::log('USER_CREATE', "{$name} ({$email}) — role: " . $newRole);   // what was actually stored

        // Temp password is shown ONCE here — it's hashed immediately above
        // and never retrievable again, same principle as client provisioning.
        Json::ok(['id' => $id, 'tempPassword' => $tempPassword]);
        break;

    case 'PUT':
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int) ($input['id'] ?? 0);
        $user = User::find($id);
        if (!$user) {
            Json::error('User not found.', 404);
        }
        /* Non-owners may touch exactly one thing: their own profile photo. */
        /* $meP is still needed below for the self-service id, so it stays even though the role test
           moved into MenuGate. (Deleting it was my own regression at first pass: php -l cannot see an
           undefined variable, only a test of the self-avatar path can.) */
        $meP = Auth::user();
        if (!MenuGate::isPrivileged()) {   // R78: same rule as the create gate above
            $selfId = (int) ($meP['id'] ?? $_SESSION['user_id'] ?? 0);
            $ownOnly = ((int) $id === $selfId) && !array_diff(array_keys($input), ['id', 'avatar']);
            if (!$ownOnly) {
                Json::error('You may only change your own profile photo.', 403);
            }
        }

        /* (a) status lifecycle — unchanged behavior from the original deploy */
        if (isset($input['status'])) {
            $newStatus = $input['status'] === 'active' ? 'active' : 'disabled';
            if ((int) $user['id'] === (int) (Auth::user()['id'] ?? 0) && $newStatus === 'disabled') {
                Json::error('You cannot disable your own account while logged in.', 422);
            }
            /* R106 (b): disabling the last Owner locks the store exactly like demoting it. */
            if ($newStatus === 'disabled' && preg_match('/owner|admin/i', (string) ($user['role'] ?? ''))
                && usersOwnerCountExcept($id) === 0) {
                Audit::log('USER_LOCKOUT_BLOCKED', "{$user['name']} — disable refused: the store's only Owner");
                Json::error("This is the store's only Owner account. Disabling it would leave nobody who can open Settings, and this page cannot hand Owner / Admin to anyone else — ask Optms Rx support to set a second owner (or re-enable this account) first.", 422);
            }
            User::update($id, ['status' => $newStatus]);
            Audit::log('USER_STATUS', "{$user['name']} set to {$newStatus}");
        }

        /* (b) profile fields — name / email / mobile / role */
        $notice = null;          // R106: when the new role takes effect, told to the admin who set it
        $patch = [];
        foreach (EDITABLE_PROFILE_FIELDS as $f) {
            if (array_key_exists($f, $input)) { $patch[$f] = trim((string) $input[$f]); }
        }
        if ($patch) {
            if (isset($patch['name'])) {
                if ($patch['name'] === '') { Json::error('Name cannot be empty.', 422); }
                if (mb_strlen($patch['name']) > 80) { Json::error('Name is too long (80 max).', 422); }
            }
            if (isset($patch['email'])) {
                if (!filter_var($patch['email'], FILTER_VALIDATE_EMAIL)) { Json::error('That email address is not valid.', 422); }
                $taken = User::first('email', '=', $patch['email']);
                if ($taken && (int) $taken['id'] !== $id) { Json::error('A user with this email already exists.', 422); }
            }
            if (isset($patch['role'])) {
                $canonical = MenuGate::canonicalRole($patch['role']);
                if ($canonical === null) { Json::error('Unknown role: ' . $patch['role'], 422); }
                /* R107c — WHO MAY CHANGE THE OWNER / ADMIN ROLE: the super-admin, and nobody else.
                   That role is the only one that bypasses the permission matrix (core/MenuGate.php:305),
                   so whoever can write it effectively owns the store account: granting it turns a clerk
                   into an unbypassable admin, and revoking it can strand the shop with no way back into
                   Settings. R106 stopped the tenant UI from EMPTYING the role (the last Owner cannot be
                   demoted or disabled); this stops it from MOVING the role at all — into Owner, out of
                   Owner, including your own row. The Users tab now locks that select and the super-admin
                   side has sp_set_owner() for the hand-over that used to be done here.
                   Only a real CHANGE is refused: the payload always echoes the current role back (the
                   select is part of the form even when disabled), and an owner must still be able to save
                   their name, email, mobile, address, licence and photo. */
                $fromOwner = (bool) preg_match('/owner|admin/i', (string) ($user['role'] ?? ''));
                $toOwner   = (bool) preg_match('/owner|admin/i', (string) $canonical);
                if ($fromOwner !== $toOwner) {
                    Audit::log('USER_ROLE_LOCKED', "{$user['name']} — role change "
                        . ($toOwner ? 'INTO' : 'OUT OF') . " Owner / Admin refused from the tenant side (posted '"
                        . $patch['role'] . "', stored '" . ($user['role'] ?? '') . "')");
                    Json::error('Owner / Admin is set by Optms Rx support, not from this page — it is the one role that bypasses the permission matrix, so it changes only on the Optms Rx super-admin side. Everything else on this form saves normally.', 403);
                }
                /* Stored as the display label, which is what the other four already were. Safe to
                   normalise: every consumer of this column compares case-insensitively or by
                   substring -- app.js:688 (String(r.role).toLowerCase()), MenuGate.php:251 and
                   api/v1/whoami.php:54 (strpos 'owner'/'admin'), api/v1/offline.php:38
                   (preg '/owner|admin/') -- and no code anywhere compares it to 'staff' exactly. */
                $patch['role'] = $canonical;
                /* R106 (a): the last Owner may still change its name, email, mobile and photo —
                   it may not stop being the Owner while it is the only one. */
                $wasOwner   = (bool) preg_match('/owner|admin/i', (string) ($user['role'] ?? ''));
                $staysOwner = (bool) preg_match('/owner|admin/i', (string) $canonical);
                if ($wasOwner && !$staysOwner && usersOwnerCountExcept($id) === 0) {
                    Audit::log('USER_LOCKOUT_BLOCKED', "{$user['name']} — role change refused: the store's only Owner");
                    Json::error("This account is the store's only Owner, and Owner is the only role that can always reach Settings. Promote another user to Owner / Admin first — then you can change this one.", 422);
                }
            }
            if (isset($patch['mobile']) && mb_strlen($patch['mobile']) > 20) {
                Json::error('Mobile number is too long.', 422);
            }
            if (isset($patch['address'])) {
                $patch['address'] = trim((string) $patch['address']);
                if (mb_strlen($patch['address']) > 190) { Json::error('Address is too long (190 characters).', 422); }
            }
            if (isset($patch['license_no'])) {
                $lic = preg_replace('/\s+/', '', strtoupper((string) $patch['license_no']));
                if ($lic !== '' && !preg_match('/^[A-Z0-9\/\-\.]{3,40}$/', $lic)) {
                    Json::error('A registration number uses letters, digits, / - and . — e.g. PBA/PH/2016/12345.', 422);
                }
                $patch['license_no'] = $lic;
            }

        /* (b2) R107 — the three new columns, added on demand exactly as users.avatar is. The tenant
               database user owns its schema, so an ALTER needs no extra privilege, and doing it in code
               means the field works the moment this file is uploaded instead of after somebody remembers
               to run a script. If the ALTER fails (a read-only replica, a user without DDL) the request
               is refused with the reason rather than quietly dropping what the admin just typed.
               It runs BEFORE the write on purpose: the first time an address is saved the column does not
               exist yet, and an UPDATE against a missing column is a fatal error, not a silent miss. */
            $needsCols = [];
            if (array_key_exists('address', $input)) { $needsCols['address'] = 'VARCHAR(190) NULL'; }
            if (array_key_exists('license_no', $input) || array_key_exists('verified', $input)) {
                $needsCols['license_no'] = 'VARCHAR(40) NULL';
                $needsCols['verified']   = 'TINYINT(1) NOT NULL DEFAULT 0';
            }
            if ($needsCols) {
                try {
                    $pdoo = Tenant::db();
                    foreach ($needsCols as $col => $decl) {
                        $chk = $pdoo->query("SHOW COLUMNS FROM users LIKE '" . $col . "'");
                        if (!$chk || !$chk->fetch()) {
                            $pdoo->exec('ALTER TABLE users ADD COLUMN `' . $col . '` ' . $decl);
                            Audit::log('SCHEMA_MIGRATE', 'users.' . $col . ' added by the Users tab');
                        }
                    }
                } catch (Throwable $e) {
                    Json::error('The staff fields could not be prepared in this store: ' . $e->getMessage(), 500);
                }
            }
            /* '1'/'0' as STRINGS: the loop underneath compares strictly against the row it just read, and
               PDO hands MySQL integers back as strings — an int here would make every save look like the
               verification changed, and bury the role notice in audit noise. */
            if (array_key_exists('verified', $input)) {
                $vv = $input['verified'];
                $patch['verified'] = (!empty($vv) && (string) $vv !== '0') ? '1' : '0';
            }

            // only write fields that actually changed — the audit line stays truthful
            $changed = [];
            foreach ($patch as $f => $v) {
                if ((string) ($user[$f] ?? '') !== $v) { $changed[$f] = $v; }
            }
            if ($changed) {
                User::update($id, $changed);
                Audit::log('USER_UPDATE', $user['name'] . ' — changed: ' . implode(', ', array_keys($changed)));
                /* R106 — WHEN DOES A ROLE CHANGE TAKE EFFECT?
                   MenuGate::signedIn() (core/MenuGate.php:274-281) asks Auth::user() FIRST and
                   only then $_SESSION['role'] / ['user_role'], and its `static $cached` lives for
                   a single request — so MenuGate itself keeps nothing stale between requests.
                   The whole question therefore moves to core/Auth.php, which is NOT in this
                   workspace: if Auth::user() re-reads the users table, a change lands on the
                   target's very next request; if it hands back the row captured at login, it
                   lands at their next login. Section 7 of optms-selfcheck.php now reads THEIR
                   core/Auth.php and prints which one it is, so that answer comes from the server
                   instead of from me guessing. What is unambiguous is the self-service case, so
                   that one is fixed in code: refresh the session copy of the role of whoever
                   just changed their own. */
                /* Deliberately before the role block: if one save changes both, the role sentence is
                   the one the admin has to read. And it only speaks when the tick really moved —
                   un-verifying somebody who was never verified is not news. */
                if (array_key_exists('verified', $changed)) {
                    $nowV = (string) $changed['verified'] === '1';
                    $wasV = !empty($user['verified']);
                    if ($nowV && !$wasV) { $notice = 'Marked as verified — the green tick now shows on their profile.'; }
                    elseif ($wasV && !$nowV) { $notice = 'Verification removed from this account.'; }
                }
                if (isset($changed['role'])) {
                    $meId = 0;
                    try { $meId = (int) (Auth::user()['id'] ?? ($_SESSION['user_id'] ?? 0)); } catch (Throwable $e) { }
                    if ($meId === (int) $id) {
                        foreach (['role', 'user_role'] as $sk) {
                            if (array_key_exists($sk, $_SESSION)) { $_SESSION[$sk] = $patch['role']; }
                        }
                        if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
                            $_SESSION['user']['role'] = $patch['role'];
                        }
                        $notice = 'Your own role changed: your menus follow on the next page load.';
                    } else {
                        /* Wording settled by measurement, not by politeness. Section 7b of
                           optms-selfcheck.php read their core/Auth.php (1,869 B, md5
                           5018d220aa0a3d38abdc7b5b19a3fe83) on the live server and found a
                           SESSION COPY: user() returns the row captured at login, with no
                           SELECT. So for anyone but yourself the new role cannot appear until
                           that user signs in again — an earlier draft of this notice promised
                           "next page load", which is exactly the false hope that produces the
                           support message "permissions did not change". */
                        $notice = 'Role changed. ' . $user['name'] . ' keeps their current menus until they sign out and back in — this app reads the role from the login session, so a new role only applies at their next sign-in. Ask them to re-login.';
                    }
                }
            }
        }

        /* (c) profile photo — data-URI upload; self-migrates the users.avatar column. */
        if (array_key_exists('avatar', $input)) {
            $av = trim((string) $input['avatar']);
            $pdo = Tenant::db();
            try {
                if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar'")->fetch()) {
                    $pdo->exec('ALTER TABLE users ADD COLUMN avatar VARCHAR(190) NULL AFTER status');
                }
            } catch (Throwable $e) { Json::error('Avatar column could not be prepared: ' . $e->getMessage(), 500); }
            if ($av === '') {
                User::update($id, ['avatar' => null]);
                Audit::log('USER_AVATAR', $user['name'] . ' — photo removed');
                Json::ok(['avatar' => null]);
            }
            if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#', $av, $m)) {
                Json::error('Avatar must be a PNG, JPG or WebP image.', 422);
            }
            $bin = base64_decode($m[2], true);
            if ($bin === false || strlen($bin) > 400000) { Json::error('Avatar image is too large.', 422); }
            $ext = $m[1] === 'png' ? 'png' : ($m[1] === 'webp' ? 'webp' : 'jpg');
            $dir = dirname(__DIR__, 2) . '/assets/uploads/avatars';
            if (!is_dir($dir) && !mkdir($dir, 0775, true)) { Json::error('Uploads folder is not writable on the server.', 500); }
            $rel = 'assets/uploads/avatars/user_' . $id . '.' . $ext;
            if (file_put_contents($dir . '/user_' . $id . '.' . $ext, $bin) === false) { Json::error('Could not save the photo file.', 500); }
            User::update($id, ['avatar' => $rel]);
            Audit::log('USER_AVATAR', $user['name'] . ' — photo updated');
            Json::ok(['avatar' => $rel]);
        }

        Json::ok($notice === null ? [] : ['notice' => $notice]);
        break;

    default:
        Json::error('Method not allowed.', 405);
}
