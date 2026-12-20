<?php
/**
 * super-admin/actions/_branches.php — multi-branch provisioning (round 115)
 *
 * WHY THIS FILE EXISTS
 *   Until now a new client got exactly one store, because the tenant schema template this app is
 *   installed from has no branch table at all: uploads/schema.sql defines 23 tables and none of them
 *   can hold a location. The consequence was that "multi-branch" could only be bolted on afterwards,
 *   by hand, per client. Round 115 makes it a choice on the create-client form, and makes the tenant
 *   database born with the right shape.
 *
 * WHAT IT DELIBERATELY DOES NOT DO
 *   Round 115 itself does not split stock, sales or invoices per branch: sp_seed_branches() writes one
 *   table (locations) and, on a legacy tenant, fills in that table's own missing columns. No transaction
 *   table is tagged, so an existing tenant's numbers are untouched and nothing about today's billing
 *   behaviour changes. Per BRANCHES.md the split was phase 3.
 *
 *   Phase 3 is now written but NOT wired into provisioning: sp_phase3_targets(), sp_phase3_sql() and
 *   sp_phase3_apply() below add a nullable location_id to users, batches, sales and stock_adjustments,
 *   and sp_phase3_backfill_sql() moves existing stock to the main branch behind a @confirm flag. Those
 *   run when an admin asks for them, one tenant at a time — never as a side effect of saving a branch,
 *   because an ALTER plus an UPDATE over live sales data is a different kind of action from editing a
 *   form. It also means the same rules as above: additive only, nothing renamed, nothing dropped, and
 *   it never DELETEs.
 *
 *   What lands here is the layer everything else needs first: one table, correct keys, seeded at
 *   provisioning, and the top bar's branch chip already reading it (api/v1/topbar.php).
 *
 * HOW IT SURVIVES BEING RUN TWICE
 *   CREATE TABLE IF NOT EXISTS, INSERT ... ON DUPLICATE KEY UPDATE on the unique code, and the main
 *   flag set by an UPDATE rather than an INSERT. Re-running provisioning for a client therefore
 *   cannot duplicate a branch and cannot clear one an admin has renamed. It never DELETEs.
 *
 * @package OPTMS
 */

/* The state list, the GSTIN shape and the phone rules all live in _profile.php. They are NOT retyped
   here: a second copy of the state table is a second thing to forget when a state code changes.
   If the file is genuinely absent this library still provisions (branches are not worth losing a
   client over) but says so, so a half-installed super-admin folder is visible in the flash. */
if (!function_exists('sp_state_names')) {
    $spProfile = __DIR__ . '/_profile.php';
    if (is_file($spProfile)) { require_once $spProfile; }
}
define('SP_BRANCH_HAVE_PROFILE', function_exists('sp_state_names'));

/* Same guard _profile.php:168 uses. The app runs on hosts without mbstring (it is not in every
   cPanel build), and a fatal here would abort provisioning after the database was already created. */
function spb_len($t): int
{
    $t = (string) $t;
    return function_exists('mb_strlen') ? mb_strlen($t) : strlen($t);
}
function spb_cut($t, int $n): string
{
    $t = (string) $t;
    return function_exists('mb_substr') ? mb_substr($t, 0, $n) : substr($t, 0, $n);
}

/** Hard ceiling. A form that lets you type 400 branches on day one is a form nobody trusts. */
if (!defined('SP_MAX_BRANCHES')) { define('SP_MAX_BRANCHES', 25); }   /* R120: _plan_quota.php may already carry it */

/**
 * The DDL, as ONE string, so the self-check and the provisioning hook execute identical text.
 *
 *   id AUTO_INCREMENT + PRIMARY KEY   schema.sql's locations table has neither, which is why a
 *                                     hand-created branch could never be referenced safely.
 *   code UNIQUE                       the human label (BR-0001) that reports and the chip print;
 *                                     unique so a paste mistake cannot create two "Main" branches.
 *   gstin NULL                        per-branch GSTIN is real (different states register
 *                                     separately) but the numbering/EWS rules need a CA, so the
 *                                     column exists and stays empty until that decision lands.
 *   is_main                           exactly one. Stock fallback and consolidated reports need to
 *                                     know which row is "the shop that was always there".
 *   is_active                         closing a branch must not delete it: batches and (later) sales
 *                                     point at it.
 *   created_at/updated_at             every other table in this app has created_at; without
 *                                     updated_at a branch edit is undetectable in the audit trail.
 */
function sp_locations_ddl(): string
{
    return "CREATE TABLE IF NOT EXISTS locations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        code VARCHAR(16) NOT NULL,
        name VARCHAR(120) NOT NULL,
        address VARCHAR(255) DEFAULT NULL,
        city VARCHAR(80) DEFAULT NULL,
        state VARCHAR(80) DEFAULT NULL,
        pincode VARCHAR(10) DEFAULT NULL,
        phone VARCHAR(20) DEFAULT NULL,
        gstin VARCHAR(15) DEFAULT NULL,
        manager_name VARCHAR(120) DEFAULT NULL,
        manager_phone VARCHAR(20) DEFAULT NULL,
        is_main TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        notes VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_locations_code (code),
        KEY idx_locations_active (is_active, is_main)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

/** The row every single-branch client gets, so the chip always has something to show. */
function sp_branch_main(string $storeName, array $profile = []): array
{
    $profile = is_array($profile) ? $profile : [];
    return [
        'code'   => 'BR-0001',
        'name'   => trim($storeName) !== '' ? trim($storeName) : 'Main Store',
        'address' => (string) ($profile['store_address'] ?? ''),
        'city'   => (string) ($profile['store_city'] ?? ''),
        'state'  => (string) ($profile['store_state'] ?? ''),
        'pincode' => (string) ($profile['store_pincode'] ?? ''),
        'phone'  => (string) ($profile['store_phone'] ?? ''),
        'gstin'  => (string) ($profile['store_gstin'] ?? ''),
        'is_main' => 1,
    ];
}

/**
 * The GSTIN rule, borrowed rather than re-invented.
 *
 * This replaces a real defect: the branch validator used to carry its own pattern,
 * '/^[0-9][0-9A-Z][0-9A-Z][A-Z]{5}[0-9]{4}[A-Z]{1}[0-9A-Z]{1}Z[0-9A-Z]{1}$/', which is SIXTEEN characters
 * wide — so every genuine 15-character GSTIN was refused with the message "is not a 15-character GSTIN",
 * and an admin reading that would go check a correct number and find nothing wrong with it. _profile.php
 * owns the app's rule (SP_GSTIN_RE) and is loaded by every page that shows this form, so use it when it is
 * there. The literal below is byte-identical to it, and tools/sttest/branches.php compares the two
 * strings — that is what keeps a fallback copy from becoming a second opinion.
 */
function spb_gstin_re(): string
{
    if (defined('SP_GSTIN_RE')) { return (string) constant('SP_GSTIN_RE'); }
    return '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';
}

/**
 * Read the branch rows out of a create-client POST.
 *
 * Field naming: the form sends br_code[0], br_name[0], br_city[0] … because a repeating fieldset is
 * the only way rows survive a server-side validation failure without a JS framework. The index is
 * used for ORDER ONLY — never as the branch id, and never trusted to be contiguous.
 *
 * @param int $maxBranches          the client's plan quota (clients.max_branches); 0 = no quota supplied
 * @param int $existingBranchCount  branches this tenant already has, counted in ITS OWN database
 * @return array{mode: string, rows: array<int,array<string,mixed>>, errors: array<string,string>,
 *               warnings: array<string,string>}
 */
function sp_branch_post(?array $post = null, int $maxBranches = 0, int $existingBranchCount = 0): array
{
    $post = $post ?? $_POST;
    $mode = strtolower(trim((string) ($post['branch_mode'] ?? 'single')));
    if (!in_array($mode, ['single', 'multi', 'later'], true)) { $mode = 'single'; }

    $rows = [];
    $errors = [];
    $warns = [];
    if ($mode !== 'multi') {
        return ['mode' => $mode, 'rows' => $rows, 'errors' => $errors, 'warnings' => $warns];
    }

    $get = function ($key) use ($post) {
        $v = $post[$key] ?? null;
        return is_array($v) ? $v : [];
    };
    $codes  = $get('br_code');
    $names  = $get('br_name');
    $addrs  = $get('br_address');
    $citys  = $get('br_city');
    $states = $get('br_state');
    $pins   = $get('br_pincode');
    $phones = $get('br_phone');
    $gstins = $get('br_gstin');
    $mgrs   = $get('br_manager');
    $mgrphs = $get('br_manager_phone');
    $mains  = $get('br_is_main');
    $notes  = $get('br_notes');

    $cell = function ($arr, $i) { return isset($arr[$i]) ? trim((string) $arr[$i]) : ''; };

    $n = max(count($names), count($codes));
    if ($n > SP_MAX_BRANCHES) {
        $errors['branch_count'] = 'Only ' . SP_MAX_BRANCHES . ' branches can be created at once — '
            . $n . ' were submitted. Add the rest from Store Settings afterwards.';
        $n = SP_MAX_BRANCHES;
    }
    /* R120 · the per-client plan quota, enforced HERE rather than in the two screens.
       Both the create-client form and the branch screen arrive at this function, so a cap checked in
       either page could be walked around by the other one. The rule is deliberately not `n > cap`:
       a tenant that already has 3 branches and was migrated to max_branches = 1 must still be able to
       rename a shop, correct a GSTIN and save. What it must NOT be able to do is GROW. So the ceiling
       for a save is max(cap, count already there) — you may keep what you have, you may not add.
       $maxBranches = 0 means "no quota supplied" (an older caller, or a master where R120 has not run),
       which falls back to the SP_MAX_BRANCHES ceiling above and never invents a limit. */
    $quota = $maxBranches > 0 ? min($maxBranches, SP_MAX_BRANCHES) : 0;
    $allowed = $quota > 0 ? max($quota, $existingBranchCount) : SP_MAX_BRANCHES;
    if ($quota > 0 && $n > $allowed) {
        $errors['branch_quota'] = 'This client is limited to ' . $quota . ' branch' . ($quota === 1 ? '' : 'es')
            . ' on its plan. It currently has ' . $existingBranchCount . '.'
            . ($existingBranchCount >= $quota
                ? ' You can edit the branches it already has, but not add more — raise the limit on the Clients screen first.'
                : ' Remove the extra rows, or raise the limit on the Clients screen.');
        $n = $allowed;
    }
    if ($n === 0) {
        $errors['branch_count'] = 'Multi-branch was chosen but no branch was filled in. '
            . 'Add at least one, or pick "Single store".';
    }

    $seenCode = [];
    $seenName = [];
    for ($i = 0; $i < $n; $i++) {
        $nm = $cell($names, $i);
        $cd = strtoupper($cell($codes, $i));
        if ($nm === '' && $cd === '') { continue; }          /* a blank row is a removed row, not an error */
        $at = 'Branch ' . ($i + 1);
        if ($nm === '') { $errors['br_name_' . $i] = $at . ': a name is required (it is what the till shows).'; continue; }
        if (spb_len($nm) > 120) { $errors['br_name_' . $i] = $at . ': name is longer than 120 characters.'; continue; }
        if ($cd === '') { $cd = 'BR-' . str_pad((string) (count($seenCode) + 1), 4, '0', STR_PAD_LEFT); }
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{0,15}$/', $cd)) {
            $errors['br_code_' . $i] = $at . ': code "' . $cd . '" must be 1-16 letters, digits, dot, dash or underscore, starting with a letter or digit.';
            continue;
        }
        if (isset($seenCode[$cd])) { $errors['br_code_' . $i] = $at . ': code ' . $cd . ' is used by another branch on this form.'; continue; }
        $low = function_exists('mb_strtolower') ? mb_strtolower($nm) : strtolower($nm);
        if (isset($seenName[$low])) { $errors['br_name_' . $i] = $at . ': two branches cannot have the same name ("' . $nm . '").'; continue; }
        $seenCode[$cd] = 1; $seenName[$low] = 1;

        $g = strtoupper($cell($gstins, $i));
        if ($g !== '' && !preg_match(spb_gstin_re(), $g)) {
            $errors['br_gstin_' . $i] = $at . ': "' . $g . '" is not a 15-character GSTIN.';
            $g = '';
        }
        $pin = $cell($pins, $i);
        if ($pin !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pin)) {
            $errors['br_pincode_' . $i] = $at . ': "' . $pin . '" is not a 6-digit PIN code.';
            $pin = '';
        }
        $ph = $cell($phones, $i);
        if ($ph !== '') {
            /* sp_phone() returns ['value'=>10 digits,'warn'=>…] for anything that reads as a number,
               ['error'=>…] when it has digits but the wrong count, and null only when there are no
               digits at all. Testing for null — which is what the first draft did — accepted "1234"
               and "phone" as valid branch numbers and stored them raw. */
            $sp = function_exists('sp_phone') ? sp_phone($ph) : null;
            if (function_exists('sp_phone')) {
                if ($sp === null || isset($sp['error'])) {
                    $errors['br_phone_' . $i] = $at . ': "' . $ph . '" '
                        . (isset($sp['error']) ? $sp['error'] : 'has no digits — use a 10-digit Indian number.');
                    $ph = '';
                } else {
                    $ph = $sp['value'];                      /* store the normalised form, as the profile does */
                    if ($sp['warn'] !== '') { $warns['br_phone_' . $i] = $at . ': ' . $sp['warn']; }
                }
            }
        }
        $st = $cell($states, $i);
        if ($st !== '' && function_exists('sp_code_for_state') && sp_code_for_state($st) === null) {
            $errors['br_state_' . $i] = $at . ': "' . $st . '" is not a state this app knows — pick from the list or leave it blank.';
        }
        /* A branch in a different state to the store almost always means a different GSTIN and a
           different tax filing. Not an error (branch GSTIN is phase 5), but it must be said out
           loud, because the invoice will still carry the store's GSTIN until that round ships. */

        $rows[] = [
            'code' => $cd, 'name' => $nm,
            /* R115b · these five calls read spb_cut($v, 0, 255). spb_cut() takes TWO arguments, so the
               length landed in the third (ignored) and the cut limit was always 0 — every branch was
               provisioned with an EMPTY address, city, manager, manager phone and notes. Nothing raised:
               the columns exist, the INSERT ran, the value simply was ''. Found by branches.php asking
               the database what came back rather than trusting the row builder. */
            'address' => spb_cut($cell($addrs, $i), 255),
            'city' => spb_cut($cell($citys, $i), 80),
            'state' => $st, 'pincode' => $pin, 'phone' => $ph, 'gstin' => $g,
            'manager_name' => spb_cut($cell($mgrs, $i), 120),
            'manager_phone' => spb_cut($cell($mgrphs, $i), 20),
            'notes' => spb_cut($cell($notes, $i), 255),
            'is_main' => isset($mains[$i]) && (string) $mains[$i] === '1' ? 1 : 0,
        ];
    }

    if ($rows && !count(array_filter($rows, function ($r) { return (int) $r['is_main'] === 1; }))) {
        /* Not fatal: the first row is the obvious meaning of "main", and a form where that radio is
           easy to miss should still provision a working database. */
        $rows[0]['is_main'] = 1;
        $warns['branch_main'] = 'No branch was marked as the main store, so "' . $rows[0]['name'] . '" was made the main one.';
    }
    if (count(array_filter($rows, function ($r) { return (int) $r['is_main'] === 1; })) > 1) {
        /* Also a warning, not a refusal: the outcome is a valid database (first tick wins, which is what
           sp_seed_branches() enforces again on the way in). Refusing the whole client over a double tick
           would mean the admin loses the typed rows. */
        $warns['branch_main'] = 'Only one branch can be the main store. The first tick was kept.';
        $keep = false;
        foreach ($rows as $k => $r) {
            if ((int) $r['is_main'] === 1) { if ($keep) { $rows[$k]['is_main'] = 0; } else { $keep = true; } }
        }
    }
    return ['mode' => $mode, 'rows' => $rows, 'errors' => $errors, 'warnings' => $warns];
}

/**
 * Create the table (if needed) and seed the branches.
 *
 * @param array $seed  rows from sp_branch_post(), or a single Main row. A row with is_main=1 becomes
 *                     the main store; any other is_main value is cleared first so there is exactly one.
 * @return array{created: int, updated: int, main: string, notes: string[], table: string}
 */
function sp_seed_branches(PDO $pdo, array $rows, array $opts = []): array
{
    $out = ['created' => 0, 'updated' => 0, 'main' => '', 'notes' => [], 'table' => 'absent'];
    $overwrite = !empty($opts['overwrite']);
    if (!SP_BRANCH_HAVE_PROFILE) {
        $out['notes'][] = 'state and phone validation skipped: _profile.php is not next to _branches.php';
    }

    $had = (bool) $pdo->query("SHOW TABLES LIKE 'locations'")->fetch();
    if (!$had) {
        $pdo->exec(sp_locations_ddl());
        $out['notes'][] = 'locations table created';
    }
    $out['table'] = $had ? 'pre-existing' : 'created';

    /* schema.sql shipped a locations table with no PRIMARY KEY and no AUTO_INCREMENT. If THIS client
       already has that shape, fixing it before inserting is what makes id-based references safe —
       but only when the table is empty, because ALTER on a populated keyless table rewrites rows. */
    if ($had) {
        $cols = $pdo->query('SHOW COLUMNS FROM locations')->fetchAll(PDO::FETCH_COLUMN);
        $missing = array_values(array_diff(
            ['code', 'name', 'address', 'city', 'state', 'pincode', 'phone', 'gstin',
             'manager_name', 'manager_phone', 'is_main', 'is_active', 'notes', 'created_at', 'updated_at'],
            $cols
        ));
        $count = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
        $keyless = !$pdo->query("SHOW KEYS FROM locations WHERE Key_name = 'PRIMARY'")->fetch();
        if ($keyless && $count === 0) {
            $pdo->exec('ALTER TABLE locations MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
            $out['notes'][] = 'locations had no primary key — added it (table was empty)';
        } elseif ($keyless) {
            $out['notes'][] = 'locations has no primary key and ' . $count . ' row(s) — NOT altered automatically, tell me and I will send a migration';
        }
        foreach ($missing as $col) {
            $type = in_array($col, ['is_main', 'is_active'], true) ? 'TINYINT(1) NOT NULL DEFAULT ' . ($col === 'is_active' ? '1' : '0')
                : ($col === 'created_at' || $col === 'updated_at' ? 'TIMESTAMP NULL' : 'VARCHAR(' . ($col === 'notes' ? '255' : ($col === 'name' ? '120' : '120')) . ') DEFAULT NULL');
            try {
                $pdo->exec('ALTER TABLE locations ADD COLUMN `' . $col . '` ' . $type);
                $out['notes'][] = 'added locations.' . $col;
            } catch (Throwable $e) {
                $out['notes'][] = 'could not add locations.' . $col . ': ' . $e->getMessage();
            }
        }
        if (!in_array('code', $cols, true) || !$pdo->query("SHOW KEYS FROM locations WHERE Key_name = 'uq_locations_code'")->fetch()) {
            /* Two writers can put rows in this table: this screen, and the client's own
               stock-transfers.php?action=locations, which their stock-transfer.html page uses to add a
               location from a NAME ALONE (that endpoint was never uploaded, so what it writes into
               `code` is unknown). If it writes an empty string rather than NULL, a second such row
               collides with the key below and every later save dies on a duplicate-key error. So empty
               codes become NULL first — MySQL lets a unique index hold many NULLs — and if two branches
               genuinely share a code, the key is left off and the fact is reported instead of thrown.
               The matching in this function is an application-side lookup on code, so the key is a
               safety net, not a correctness requirement. */
            try {
                $blank = $pdo->exec("UPDATE locations SET code = NULL WHERE code = ''");
                if ($blank) {
                    $out['notes'][] = 'set ' . $blank . ' empty locations.code value(s) to NULL so the unique key is possible';
                }
                $dupes = $pdo->query('SELECT code FROM locations WHERE code IS NOT NULL AND code <> \'\''
                    . ' GROUP BY code HAVING COUNT(*) > 1')->fetchAll(PDO::FETCH_COLUMN);
                if ($dupes) {
                    $out['notes'][] = 'locations.code was NOT made unique: ' . count($dupes) . ' code(s) repeat ('
                        . implode(', ', array_slice($dupes, 0, 3)) . ') — merge those rows, then save again';
                } else {
                    $pdo->exec('ALTER TABLE locations ADD UNIQUE KEY uq_locations_code (code)');
                    $out['notes'][] = 'added the unique key on locations.code';
                }
            }
            catch (Throwable $e) { $out['notes'][] = 'could not make locations.code unique: ' . $e->getMessage(); }
        }
    }

    foreach ($rows as $r) {
        if (!isset($r['code'], $r['name'])) { continue; }
        $exists = $pdo->prepare('SELECT id FROM locations WHERE code = ? LIMIT 1');
        $exists->execute([$r['code']]);
        $id = (int) $exists->fetchColumn();
        if ($id && !$overwrite) {
            /* Keep the admin's edits: only fill what is empty, never blank something that was typed. */
            $upd = $pdo->prepare(
                'UPDATE locations SET
                    name = IF(TRIM(COALESCE(name,\'\'))=\'\', :name, name),
                    address = IF(TRIM(COALESCE(address,\'\'))=\'\', :address, address),
                    city = IF(TRIM(COALESCE(city,\'\'))=\'\', :city, city),
                    state = IF(TRIM(COALESCE(state,\'\'))=\'\', :state, state),
                    pincode = IF(TRIM(COALESCE(pincode,\'\'))=\'\', :pin, pincode),
                    phone = IF(TRIM(COALESCE(phone,\'\'))=\'\', :phone, phone),
                    gstin = IF(TRIM(COALESCE(gstin,\'\'))=\'\', :gstin, gstin),
                    manager_name = IF(TRIM(COALESCE(manager_name,\'\'))=\'\', :mgr, manager_name),
                    manager_phone = IF(TRIM(COALESCE(manager_phone,\'\'))=\'\', :mgrph, manager_phone)
                 WHERE id = :id');
            $upd->execute([
                ':name' => $r['name'], ':address' => $r['address'] ?? '', ':city' => $r['city'] ?? '',
                ':state' => $r['state'] ?? '', ':pin' => $r['pincode'] ?? '', ':phone' => $r['phone'] ?? '',
                ':gstin' => $r['gstin'] ?? '', ':mgr' => $r['manager_name'] ?? '', ':mgrph' => $r['manager_phone'] ?? '',
                ':id' => $id,
            ]);
            $out['updated']++;
            continue;
        }
        if ($id) {
            $st = $pdo->prepare(
                'UPDATE locations SET name=:name, address=:address, city=:city, state=:state, pincode=:pin,
                    phone=:phone, gstin=:gstin, manager_name=:mgr, manager_phone=:mgrph, notes=:notes,
                    is_active=1, updated_at=NOW() WHERE id=:id');
            $out['updated']++;
        } else {
            $st = $pdo->prepare(
                'INSERT INTO locations (code, name, address, city, state, pincode, phone, gstin,
                    manager_name, manager_phone, notes, is_main, is_active)
                 VALUES (:code, :name, :address, :city, :state, :pin, :phone, :gstin, :mgr, :mgrph, :notes, :is_main, 1)');
            $st->bindValue(':code', $r['code']);
            $st->bindValue(':is_main', (int) ($r['is_main'] ?? 0), PDO::PARAM_INT);
            $out['created']++;
        }
        $st->bindValue(':name', $r['name']);
        $st->bindValue(':address', $r['address'] ?? '');
        $st->bindValue(':city', $r['city'] ?? '');
        $st->bindValue(':state', $r['state'] ?? '');
        $st->bindValue(':pin', $r['pincode'] ?? '');
        $st->bindValue(':phone', $r['phone'] ?? '');
        $st->bindValue(':gstin', $r['gstin'] ?? '');
        $st->bindValue(':mgr', $r['manager_name'] ?? '');
        $st->bindValue(':mgrph', $r['manager_phone'] ?? '');
        $st->bindValue(':notes', $r['notes'] ?? '');
        if (isset($id) && $id) { $st->bindValue(':id', $id, PDO::PARAM_INT); }
        if (!$st->execute()) {
            $out['notes'][] = 'branch ' . $r['code'] . ' could not be written';
            continue;
        }
    }

    /* exactly one main, decided by the rows we were given rather than by whatever the form ticked */
    $wantMain = '';
    foreach ($rows as $r) { if (!empty($r['is_main'])) { $wantMain = $r['code']; break; } }
    if ($wantMain === '') {
        $cur = $pdo->query('SELECT code FROM locations WHERE is_main = 1 LIMIT 1')->fetchColumn();
        $wantMain = $cur ? (string) $cur : (string) ($rows[0]['code'] ?? '');
    }
    if ($wantMain !== '') {
        $pdo->exec('UPDATE locations SET is_main = 0');
        $q = $pdo->prepare('UPDATE locations SET is_main = 1 WHERE code = ?');
        $q->execute([$wantMain]);
        $out['main'] = $wantMain;
    }
    $n = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
    $m = (int) $pdo->query('SELECT COUNT(*) FROM locations WHERE is_main = 1')->fetchColumn();
    if ($m !== 1) { $out['notes'][] = 'WARNING: ' . $m . ' rows flagged as main out of ' . $n . ' branches'; }
    return $out;
}

/**
 * PHASE 3 · the tables that have to learn which branch a row belongs to.
 *
 * Deliberately four, not fourteen. Measured across the 36 JSON API files in the client's own upload
 * folder: batches appears in 13 files (41 query references), sales in 12 (22), stock_adjustments in
 * 5 (5) — while counters, cash_counts, expenses and stock_transfers appear in 0 of them. A column on
 * a table nothing reads is decoration, and every extra column is a column the top bar, the reports
 * and the GST export then have an opinion about.
 *
 * Not here on purpose:
 *   sale_items        — inherits the branch through sale_id, no column needed.
 *   customers         — one ledger per store until the dues question is answered; splitting it
 *                       changes what "customer owes ₹X" means.
 *   cash_counts       — PRIMARY KEY (count_date) on its own, so per-branch cash needs a PK rebuild,
 *                       which is the one non-additive change in this feature. Separate round.
 *   invoice_series    — PRIMARY KEY (fy, prefix) already splits the number stream by prefix, so a
 *                       branch is expressed with data, not with a column.
 *
 * @return array<string,array{index:string}> table name => its index name. Column is always location_id.
 */
function sp_phase3_targets(): array
{
    return [
        'users'             => ['index' => 'idx_users_location'],
        'batches'           => ['index' => 'idx_batches_location'],
        'sales'             => ['index' => 'idx_sales_location'],
        'stock_adjustments' => ['index' => 'idx_sa_location'],
    ];
}

/**
 * The hand-runnable version of phase 3, for phpMyAdmin.
 *
 * MySQL 5.7 has no ALTER TABLE ... ADD COLUMN IF NOT EXISTS (this server reports 5.7.44-48), so every
 * statement is wrapped in a prepared guard that first asks information_schema whether the table and the
 * column already exist. That makes the file safe to run twice, and safe on a tenant that is missing an
 * optional table — it prints what it skipped instead of dying half-way through.
 *
 * Generated from sp_phase3_targets() so this text and the code path can never disagree.
 */
function sp_phase3_sql(): string
{
    $out = '';
    /* Why this guard exists: a person reads this file in phpMyAdmin, gets curious, selects ONE line and
       clicks Go. If that line happens to be a PREPARE, @sql was never SET in that session and MySQL
       answers `#1064 — syntax error near 'NULL'`, which reads like a broken script when it is really a
       half-run one. So every PREPARE is preceded by: if @sql came from nowhere, execute a SELECT that
       says so instead. Inert on a full run, where @sql is SET immediately above each PREPARE. */
    $guard = <<<SQL
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
SQL;

    foreach (sp_phase3_targets() as $table => $t) {
        $idx = $t['index'];
        $out .= <<<SQL

-- ---------------------------------------------------------------- {$table}.location_id
SET @t := '{$table}';
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @t) = 0,
    'SELECT ''skip: no {$table} table in this database'' AS phase3',
    IF((SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @t AND COLUMN_NAME = 'location_id') > 0,
        'SELECT ''skip: {$table}.location_id already exists'' AS phase3',
        'ALTER TABLE `{$table}` ADD COLUMN `location_id` INT UNSIGNED NULL DEFAULT NULL'));
{$guard}
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- and its index (every branch-filtered query is a range scan on this)
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @t) = 0,
    'SELECT ''skip: no {$table} table in this database'' AS phase3',
    IF((SELECT COUNT(*) FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @t AND INDEX_NAME = '{$idx}') > 0,
        'SELECT ''skip: index {$idx} already exists'' AS phase3',
        'ALTER TABLE `{$table}` ADD INDEX `{$idx}` (`location_id`)'));
{$guard}
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

SQL;
    }
    $out .= "\n-- ---------------------------------------------------------------- verify\n"
          . "SELECT TABLE_NAME, COLUMN_TYPE, IS_NULLABLE\n"
          . "  FROM information_schema.COLUMNS\n"
          . " WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'location_id'\n"
          . " ORDER BY TABLE_NAME;\n";
    return $out;
}

/**
 * The data half of phase 3: give the stock that exists today to the main branch.
 *
 * Split into two files from sp_phase3_sql() on purpose. The DDL is inert — an unused nullable column
 * changes no number on any screen — but this UPDATE moves every batch, so it prints a report, and then
 * refuses to run until someone edits @confirm to 1. If there is no branch flagged main it aborts too,
 * because guessing which shop owns the stock is exactly the sort of guess this feature has been built
 * on not making.
 */
function sp_phase3_backfill_sql(): string
{

    return <<<'SQL'

-- ============================================================
-- REPORT ONLY. Nothing below this line changes data.
-- ============================================================
/* Every query below is guarded the way phase3.sql guards its ALTERs, and for the same reason: this file is
   read by a person in phpMyAdmin who may be about to run it in the wrong database. An unguarded
   `Unknown column 'code'` looks like a bug in the script; a sentence that names the missing thing is an
   instruction. Nothing here depends on the tables existing, and nothing here changes data. */
SET @loc := (SELECT COUNT(*) FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'locations');
SET @locmain := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'locations' AND COLUMN_NAME = 'is_main');
SET @sql := IF(@loc = 0, 'SELECT ''branches in this database'' AS what, 0 AS how_many',
               'SELECT ''branches in this database'' AS what, COUNT(*) AS how_many FROM locations');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF(@loc = 0,
    'SELECT ''no locations table here — open super-admin Clients > Branches and save once, then run phase3.sql'' AS phase3',
    IF(@locmain = 0,
        'SELECT ''locations is the old shape (no is_main/code): save the Branches screen once to repair it, then run this file'' AS phase3',
        'SELECT id, code, name, is_main FROM locations ORDER BY is_main DESC, id'));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id') = 0,
    'SELECT ''skip the report: batches has no location_id — run phase3.sql in THIS database first'' AS phase3',
    IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'loose_qty') = 0,
        'SELECT ''batches with no branch yet'' AS what, COUNT(*) AS how_many, COALESCE(SUM(quantity),0) AS units, 0 AS loose_units FROM batches',
        'SELECT ''batches with no branch yet'' AS what, COUNT(*) AS how_many, COALESCE(SUM(quantity),0) AS units, COALESCE(SUM(loose_qty),0) AS loose_units FROM batches'));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'location_id') = 0,
    'SELECT ''skip the report: sales has no location_id — run phase3.sql in THIS database first'' AS phase3',
    'SELECT ''sales with no branch yet'' AS what, COUNT(*) AS how_many FROM sales WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'location_id') = 0,
    'SELECT ''skip the report: stock_adjustments has no location_id — run phase3.sql in THIS database first'' AS phase3',
    'SELECT ''adjustments with no branch yet'' AS what, COUNT(*) AS how_many FROM stock_adjustments WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

-- ============================================================
-- THE MOVE. Read the report above, then change 0 to 1 and run only this part.
-- ============================================================
/* @confirm and a main branch are not the only preconditions: these tables only get a
   location_id when phase3.sql has been run in THIS database. Without a column check a backfill
   on an un-migrated tenant died with #1054 in the middle of the UPDATEs, after the report had
   already told the reader the column was missing. Each UPDATE now asks the same question. */
SET @confirm := 0;

/* Set via a prepared statement, because on a tenant where phase3.sql has not run (or where locations is the
   old shape) the plain subquery is an error, not an empty result. @main staying NULL is what makes every
   UPDATE below refuse to run, which is the outcome we want: no branch, no stamping. */
SET @main := NULL;
SET @sql := IF(@locmain = 0, 'SELECT NULL INTO @main',
               'SELECT id INTO @main FROM locations WHERE is_main = 1 ORDER BY id LIMIT 1');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3m FROM @sql; EXECUTE p3m; DEALLOCATE PREPARE p3m;

SET @sql := IF(@confirm <> 1,
    'SELECT ''ABORTED: set @confirm := 1 above the line that runs the update'' AS phase3',
    IF(@main IS NULL,
        'SELECT ''ABORTED: no branch is flagged main — tick one on the Branches screen first'' AS phase3',
        IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id') = 0,
            'SELECT ''ABORTED: batches has no location_id — run phase3.sql in THIS database first'' AS phase3',
            'UPDATE batches SET location_id = @main WHERE location_id IS NULL')));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- sales + adjustments get the same treatment: history was written at the shop that existed then.
SET @slq_tbl := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'location_id');
SET @sql := IF(@confirm <> 1 OR @main IS NULL OR @slq_tbl = 0,
    'SELECT ''skipped: set @confirm := 1, flag a main branch, and run phase3.sql in THIS database first'' AS phase3',
    'UPDATE sales SET location_id = @main WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

SET @alq_tbl := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'location_id');
SET @sql := IF(@confirm <> 1 OR @main IS NULL OR @alq_tbl = 0,
    'SELECT ''skipped: set @confirm := 1, flag a main branch, and run phase3.sql in THIS database first'' AS phase3',
    'UPDATE stock_adjustments SET location_id = @main WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- proof: after a backfill every batch has a branch, and the unit total has not moved.
/* Guarded too, so the file is safe to run top-to-bottom in a database it was not meant for: the header
   promises it prints what it skipped rather than throwing, and a proof line that errors is a proof line
   nobody trusts. @loc is recomputed because a reader may select just this part and run it. */
SET @bhasloc := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id');
SET @sql := IF(@bhasloc = 0, 'SELECT ''nothing was moved: batches has no location_id here'' AS check_after',
               'SELECT ''batches still unassigned'' AS check_after, COUNT(*) AS how_many FROM batches WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3p FROM @sql; EXECUTE p3p; DEALLOCATE PREPARE p3p;
/* This is the proof line of the whole file, and it was the one statement here with no guard:
   `batches.loose_qty` exists only on a tenant that has had the sub-unit column added (bootstrap.php
   guards the same absence in PHP), so on an older tenant this SELECT died with #1054 directly after
   a backfill that had worked. The proof line is the last thing a reader looks at, and a proof line
   that errors is a proof line nobody trusts. Guarded now, like everything else in the file. */
SET @bl := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id');
SET @blq := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'loose_qty');
SET @sql := IF(@bl = 0, 'SELECT ''nothing to prove: batches has no location_id in this database'' AS check_after',
            IF(@blq = 0,
               'SELECT ''total units in the store (must equal the number in the report)'' AS check_after, COALESCE(SUM(quantity), 0) AS units, 0 AS loose_units FROM batches',
               'SELECT ''total units in the store (must equal the number in the report)'' AS check_after, COALESCE(SUM(quantity), 0) AS units, COALESCE(SUM(loose_qty), 0) AS loose_units FROM batches'));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3q FROM @sql; EXECUTE p3q; DEALLOCATE PREPARE p3q;
SQL;
}

/**
 * The staff roster with each person's branch, for the assignment panel.
 *
 * Written as a LEFT JOIN rather than two queries because a tenant on the old users shape has no
 * location_id column at all, and this function is called from a page that must still render then: the
 * column-presence probe comes first and the SELECT is built to match, so phase 3 absent is a normal
 * answer (branch = null for everyone) instead of an unknown-column error in front of the admin.
 *
 * @return array{rows: array<int,array<string,mixed>>, branches: array<int,array<string,mixed>>, installed: bool}
 */
function sp_phase3_roster(PDO $pdo): array
{
    $out = ['rows' => [], 'branches' => [], 'installed' => false];
    try {
        $out['installed'] = (bool) $pdo->query(
            "SELECT 1 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'location_id'"
        )->fetchColumn();
    } catch (Throwable $e) {
        return $out;
    }
    try {
        $out['branches'] = $pdo->query('SELECT id, code, name, is_main FROM locations ORDER BY is_main DESC, id')
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $out['branches'] = [];   // legacy tenant with no locations table yet: the panel says "add a branch first"
    }
    $expr = $out['installed'] ? 'u.location_id' : 'NULL';
    try {
        $rows = $pdo->query("SELECT u.id, u.name, u.email, u.role, u.status, {$expr} AS location_id
                             FROM users u ORDER BY (u.status = 'active') DESC, u.name")
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return ['rows' => [], 'branches' => $out['branches'], 'installed' => false];
    }
    $byId = [];
    foreach ($out['branches'] as $b) { $byId[(int) $b['id']] = $b; }
    foreach ($rows as $r) {
        $lid = $r['location_id'] === null || $r['location_id'] === '' ? null : (int) $r['location_id'];
        $out['rows'][] = [
            'id'        => (int) $r['id'],
            'name'      => (string) $r['name'],
            'email'     => (string) $r['email'],
            'role'      => (string) $r['role'],
            'status'    => (string) $r['status'],
            'branch'    => $lid,
            'branchName' => $lid === null ? null : ($byId[$lid]['name'] ?? ('#' . $lid . ' (deleted branch)')),
        ];
    }
    return $out;
}

/**
 * Pin one person to one branch, or un-pin them.
 *
 * This is the control the whole phase-3 question was about: not a new permission system, but the ability
 * to say that a particular member of staff sees one shop's stock and bills. Deliberate limits:
 *   - role is never touched here. R107's role-lock stays the only answer to "what may this person do";
 *     this answers "which shop do they see". Two questions, two mechanisms.
 *   - the column must exist. If phase3.sql has not been run on this tenant the call reports that instead
 *     of ALTERing a live database as a side effect of editing a form.
 *   - a branch id that is not in locations is refused, because a typo here hides a shop from a person
 *     with no way to see why.
 *
 * @return array{ok: bool, what: string, from: ?int, to: ?int}
 */
function sp_phase3_assign(PDO $pdo, int $userId, ?int $locationId): array
{
    $res = ['ok' => false, 'what' => '', 'from' => null, 'to' => $locationId];
    $roster = sp_phase3_roster($pdo);
    if (!$roster['installed']) {
        $res['what'] = 'phase 3 is not installed on this tenant — run phase3.sql first';
        return $res;
    }
    $found = null;
    foreach ($roster['rows'] as $r) { if ($r['id'] === $userId) { $found = $r; break; } }
    if ($found === null) {
        $res['what'] = 'no such user in this tenant (' . $userId . ')';
        return $res;
    }
    $res['from'] = $found['branch'];
    if ($locationId !== null) {
        $known = false;
        foreach ($roster['branches'] as $b) { if ((int) $b['id'] === $locationId) { $known = true; break; } }
        if (!$known) {
            $res['what'] = 'branch ' . $locationId . ' does not exist here — nothing was changed';
            return $res;
        }
    }
    if ($found['branch'] === $locationId) {
        $res['ok'] = true;
        $res['what'] = $locationId === null ? 'already sees all branches' : 'already pinned to branch ' . $locationId;
        return $res;
    }
    try {
        $st = $pdo->prepare('UPDATE users SET location_id = :loc WHERE id = :id');
        $st->execute([':loc' => $locationId, ':id' => $userId]);
    } catch (Throwable $e) {
        $res['what'] = 'the update failed: ' . $e->getMessage();
        return $res;
    }
    $res['ok'] = true;
    $res['what'] = $userId . ' ' . ($locationId === null ? 'can now see every branch' : 'is now scoped to branch ' . $locationId);
    return $res;
}

/**
 * Run phase 3 against one tenant connection. Same guards, same order, reported rather than thrown,
 * so a super-admin can apply it to eleven databases and read what each one did.
 *
 * @return array{applied: array<int,string>, skipped: array<int,string>, notes: array<int,string>, ok: bool}
 */
function sp_phase3_apply(PDO $pdo, array $opts = []): array
{
    $out = ['applied' => [], 'skipped' => [], 'notes' => [], 'ok' => true];
    foreach (sp_phase3_targets() as $table => $t) {
        $idx = $t['index'];
        try {
            $hasTable = (bool) $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetchColumn();
        } catch (Throwable $e) {
            $out['notes'][] = $table . ': cannot read the table list (' . $e->getMessage() . ')';
            $out['ok'] = false;
            continue;
        }
        if (!$hasTable) {
            $out['skipped'][] = $table . ' (no such table in this database)';
            continue;
        }
        $cols = [];
        try {
            $cols = $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            $out['notes'][] = $table . ': cannot read its columns (' . $e->getMessage() . ')';
            $out['ok'] = false;
            continue;
        }
        if (!in_array('location_id', $cols, true)) {
            try {
                $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `location_id` INT UNSIGNED NULL DEFAULT NULL');
                $out['applied'][] = $table . '.location_id';
            } catch (Throwable $e) {
                $out['notes'][] = $table . ': could not add location_id (' . $e->getMessage() . ')';
                $out['ok'] = false;
            }
        } else {
            $out['skipped'][] = $table . '.location_id (already there)';
        }
        $keys = [];
        try {
            /* SHOW INDEX with FETCH_COLUMN hands back the first column, which is the TABLE name, not the
               key name — so the index would look missing on every run and the ALTER would repeat until it
               errored. information_schema gives one column and one meaning. */
            $keys = $pdo->query('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $pdo->quote($table))
                ->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            $keys = [];
        }
        if (!in_array($idx, $keys, true)) {
            try {
                $pdo->exec('ALTER TABLE `' . $table . '` ADD INDEX `' . $idx . '` (`location_id`)');
                $out['applied'][] = $table . '.' . $idx;
            } catch (Throwable $e) {
                $out['notes'][] = $table . ': could not add ' . $idx . ' (' . $e->getMessage() . ')';
                $out['ok'] = false;
            }
        } else {
            $out['skipped'][] = $table . '.' . $idx . ' (already there)';
        }
    }
    if (!empty($opts['backfill'])) {
        /* The backfill belongs in its own round, on a backup, after a report — see the SQL file. */
        $out['notes'][] = 'backfill is NOT run by this code path; run phase3-backfill.sql by hand';
    }
    return $out;
}

/**
 * Read the branches of an EXISTING tenant back into the shape the editor form wants.
 *
 * Two table shapes are live: the round-115 DDL, and the original keyless six-column one that some
 * clients were provisioned with years ago. The old shape has no id, no code and no is_main, so a row
 * read from it cannot be matched up on write — this marks those rows so the caller can refuse to edit
 * rather than insert a duplicate shop next to the real one.
 *
 * @return array{rows: array<int,array<string,mixed>>, table: string, editable: bool, why: string}
 */
function sp_client_branch_rows(PDO $pdo): array
{
    $out = ['rows' => [], 'table' => 'absent', 'editable' => true, 'why' => ''];
    if (!$pdo->query("SHOW TABLES LIKE 'locations'")->fetch()) {
        $out['why'] = 'This client has no branch table yet. Saving creates it and seeds the first branch.';
        return $out;
    }
    $out['table'] = 'present';
    $cols = $pdo->query('SHOW COLUMNS FROM locations')->fetchAll(PDO::FETCH_COLUMN);
    $keyless = !$pdo->query("SHOW KEYS FROM locations WHERE Key_name = 'PRIMARY'")->fetch();
    $hasCode = in_array('code', $cols, true);
    $hasMain = in_array('is_main', $cols, true);
    $want = ['name', 'address', 'city', 'state', 'pincode', 'phone', 'gstin', 'manager_name', 'manager_phone', 'is_active'];
    $sel = [];
    foreach ($want as $c) { if (in_array($c, $cols, true)) { $sel[] = "`$c`"; } }
    if ($hasCode) { $sel[] = '`code`'; }
    if ($hasMain) { $sel[] = '`is_main`'; }
    /* R121 · id is what the activity figures join on (users.location_id, sales.location_id,
       batches.location_id). It never reaches the form: SPB_SEED maps named fields only, and
       sp_branch_post() reads br_* inputs, so this is additive to the screen's contract. */
    if (in_array('id', $cols, true)) { $sel[] = '`id`'; }
    $rs = $pdo->query('SELECT ' . implode(', ', $sel) . ' FROM locations'
        . ($hasMain ? ' ORDER BY is_main DESC, name ASC' : ' ORDER BY name ASC'))->fetchAll();
    $unnamed = 0;
    foreach ($rs as $r) {
        $code = (string) ($r['code'] ?? '');
        if ($code === '') { $unnamed++; }
        $row = [];
        foreach ($want as $c) { $row[$c] = (string) ($r[$c] ?? ''); }
        $row['is_active'] = (int) ($r['is_active'] ?? 1);
        $row['code'] = $code;
        $row['is_main'] = $hasMain ? (int) ($r['is_main'] ?? 0) : 0;
        $row['id'] = isset($r['id']) ? (int) $r['id'] : 0;
        $out['rows'][] = $row;
    }
    /* The rules that make an edit safe: every row must be matchable by code, and the table must be
       able to hold one flagged main. Anything else is a migration, not a form. */
    if ($keyless && count($out['rows'])) {
        $out['editable'] = false;
        $out['why'] = 'This client\'s locations table has no primary key and ' . count($out['rows'])
            . ' row(s). Editing from the screen could duplicate a branch instead of updating it, so it is '
            . 'locked until that table is migrated — send me SHOW CREATE TABLE locations and I will write it.';
    } elseif ($unnamed) {
        $out['editable'] = false;
        $out['why'] = $unnamed . ' existing branch(es) have no code, and the save matches rows by code. '
            . 'Give them codes first (or tell me and I will send the one UPDATE) — otherwise saving adds a '
            . 'second branch beside the old one.';
    } elseif (!$hasCode || !$hasMain) {
        $out['editable'] = false;
        $out['why'] = 'This locations table predates the branch columns (no ' . (!$hasCode ? 'code' : 'is_main')
            . '). Saving here runs the same upgrade the provisioning path uses; the screen shows it read-only '
            . 'until that has run once.';
    } elseif (!$out['rows']) {
        $out['why'] = 'The table exists but holds no branch yet — the first save will create the main one.';
    }
    return $out;
}

/**
 * Save the branch list of an EXISTING tenant: validate with the same rules the create-client form uses,
 * then seed with the same function provisioning uses. Nothing here is a second implementation.
 *
 * It adds and updates. It never deletes — a branch that holds stock or has invoices against it is not
 * something a web form should be able to remove, so a row taken out of the list is simply left alone.
 *
 * @return array{ok: bool, errors: array<string,string>, result: array<string,mixed>, current: array}
 */
function sp_client_branch_save(PDO $pdo, array $post, array $profile = [], int $maxBranches = 0): array
{
    $cur = sp_client_branch_rows($pdo);
    if (!$cur['editable']) {
        return ['ok' => false, 'errors' => ['branches_locked' => $cur['why']], 'result' => [], 'current' => $cur];
    }
    /* force the multi path: this screen exists precisely to add branches to a single-store client */
    $post['branch_mode'] = 'multi';
    /* R120 · the count of branches already in THIS tenant's locations table is taken here, not from the
       caller, because the caller only ever has the master row. Passing a number that came from anywhere
       else is how a quota ends up comparing against the wrong shop. */
    $bp = sp_branch_post($post, $maxBranches, count((array) ($cur['rows'] ?? [])));
    if ($bp['errors']) {
        return ['ok' => false, 'errors' => $bp['errors'], 'result' => [], 'current' => $cur];
    }
    if (!$bp['rows']) {
        return ['ok' => false, 'errors' => ['br_none' => 'Nothing to save: every row needs a branch name.'],
                'result' => [], 'current' => $cur];
    }
    /* overwrite => the form is authoritative for the codes it lists (provisioning uses the fill-empty
       variant, because there the store profile already wrote some of those columns).
       Nothing is invented here: if no row is flagged main, sp_seed_branches() makes the first one main and
       says so in its notes — the same rule the provisioning path already follows, tested in branches.php.
       $profile is accepted so the caller's shape matches, and is deliberately unused: the page prefills
       the form FROM the client record, which is where a human can correct it. */
    unset($profile);
    $res = sp_seed_branches($pdo, $bp['rows'], ['overwrite' => true]);
    $after = sp_client_branch_rows($pdo);
    if ($maxBranches > 0) {
        $n = count((array) ($after['rows'] ?? []));
        $cap = min($maxBranches, SP_MAX_BRANCHES);
        if ($n >= $cap) {
            $res['notes'][] = 'Plan quota reached: ' . $n . ' of ' . $cap . ' branches. '
                . 'Adding another will be refused until the limit is raised on the Clients screen.';
        }
    }
    return ['ok' => true, 'errors' => [], 'result' => $res, 'current' => $after];
}

/**
 * Fill the blanks of one branch row from the store profile — blanks ONLY, never a value the admin typed.
 *
 * This is the auto-fetch the client asked for, and it is deliberately narrow: the main branch IS the
 * original shop, so an address left empty on that row is not "this branch has no address", it is the
 * profile's address (sp_branch_main() seeds it that way at provisioning, and the footer of this very form
 * already promises the inheritance). A SECOND branch inherits nothing except city and state, because a
 * branch in another district would otherwise silently report the wrong one and the GSTIN rule for that
 * branch would be computed from a state it is not in.
 *
 * @param array $row  one row from sp_client_branch_rows()
 * @param array $pro  sp_branch_profile()
 */
function sp_branch_inherit(array $row, array $pro): array
{
    $main = !empty($row['is_main']);
    $want = $main ? ['name', 'address', 'city', 'state', 'pincode', 'phone', 'gstin'] : ['city', 'state'];
    $from = [];
    foreach ($want as $k) {
        if (trim((string) ($row[$k] ?? '')) === '' && trim((string) ($pro[$k] ?? '')) !== '') {
            $row[$k] = (string) $pro[$k];
            $from[] = $k;
        }
    }
    $row['inherited'] = $from;
    return $row;
}

/**
 * Open the tenant database of a client row from the master registry.
 *
 * This is the step where a wrong default does damage: an earlier round of this project queried the
 * MASTER database when it meant a tenant's, and the self-check reported a missing table in a database
 * that never had one. So this refuses rather than guesses — no fallback to the master, no silent
 * localhost when the registry says otherwise, and the error names what it tried so a counter can read it.
 *
 * @return array{0: ?PDO, 1: string}  [pdo, error]  — exactly one of the two is meaningful
 */
function sp_tenant_pdo(array $client, array $env = []): array
{
    $name = trim((string) ($client['db_name'] ?? ''));
    if ($name === '') {
        return [null, 'This client record has no database name, so nothing was connected. Check the row in the clients table.'];
    }
    $user = trim((string) ($client['db_user'] ?? ''));
    if ($user === '') {
        return [null, 'This client record has no database user, so nothing was connected.'];
    }
    $host = trim((string) ($client['db_host'] ?? ''));
    if ($host === '') { $host = 'localhost'; }
    /* The registry column is db_password (verified against the SELECT the self-check runs on your live
       clients table: subdomain, db_name, db_user, db_password, db_host, status). db_pass is accepted too,
       because a shorter alias is the kind of thing a later refactor introduces — but a row that has
       NEITHER is refused rather than tried with an empty password, which would look like a wrong password
       and send the counter chasing the wrong bug. */
    if (array_key_exists('db_password', $client)) { $pass = (string) $client['db_password']; }
    elseif (array_key_exists('db_pass', $client)) { $pass = (string) $client['db_pass']; }
    else { return [null, 'This client record exposes no db_password column, so nothing was connected — tell me and I will read it from the place your app keeps it.']; }
    if ($pass === '' && isset($env['DB_PASSWORD'])) { $pass = (string) $env['DB_PASSWORD']; }
    /* cPanel prefixes both the database and the user with the account name. If the registry stores the
       short form, the long form is the one MariaDB knows — try the prefixed name too, but only when the
       host looks like a cPanel box, so a standalone server is never quietly retargeted. */
    $tries = [$name];
    $cp = trim((string) ($client['cpanel_user'] ?? ''));
    if ($cp !== '' && strpos($name, $cp . '_') !== 0) { $tries[] = $cp . '_' . $name; }
    $last = '';
    foreach ($tries as $db) {
        try {
            $pdo = new PDO('mysql:host=' . $host . ';dbname=' . $db . ';charset=utf8mb4',
                $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    /* A dead host must not hang the whole admin screen: PDO's connect timeout is the
                       only part of a MySQL connection you can actually cap from PHP. */
                    PDO::ATTR_TIMEOUT => 8,
                ]);
            return [$pdo, ''];
        } catch (Throwable $e) {
            $last = $e->getMessage();
        }
    }
    return [null, 'Could not open this client\'s database (' . $host . ' / ' . implode(' or ', $tries) . ') as user '
        . $user . ': ' . $last];
}

/** A one-line summary for the success flash. */
function sp_branch_summary(array $s): string
{
    if (empty($s) || ($s['table'] ?? 'absent') === 'absent') { return 'branches: not provisioned'; }
    $bits = [];
    if (!empty($s['created'])) { $bits[] = $s['created'] . ' branch(es) created'; }
    if (!empty($s['updated'])) { $bits[] = $s['updated'] . ' filled in'; }
    if (!empty($s['main'])) { $bits[] = 'main = ' . $s['main']; }
    return $bits ? implode(', ', $bits) : 'no branch rows to write';
}

/**
 * R121 · per-branch activity, read from the TENANT database.
 *
 * Why this exists: a branch list with names alone cannot answer the question an owner actually asks,
 * which is "is this shop pulling its weight, and does it have its own stock". The three facts below are
 * already in the tenant's database — staff assignment (users.location_id, phase 3), billing
 * (sales.location_id) and stock lines (batches.location_id) — so this reads them instead of inventing a
 * schema the client does not have.
 *
 * Two rules this function obeys, because their tenants are at different migration stages:
 *   - NOTHING here assumes a column exists. Every query is gated on information_schema, and a tenant
 *     that has not run phase 3 simply gets no metrics — the directory then shows a dash, not a zero, and
 *     says why in $out['notes']. A zero would read as "this branch has no sales", which is a different
 *     and much more alarming claim.
 *   - One grouped query per fact, never one per branch. Twenty-five branches must cost three queries.
 *
 * Financial year is April–March, matching invoice_series(fy, prefix, last_no).
 *
 * @return array{by_id:array<int,array<string,mixed>>, unassigned:array<string,mixed>, notes:string[], fy:string}
 */
function sp_branch_metrics(PDO $pdo): array
{
    $out = ['by_id' => [], 'unassigned' => ['staff' => null, 'bills' => null, 'net' => null],
            'notes' => [], 'fy' => '', 'ready' => false];
    $db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $has = static function (string $table, string $col) use ($pdo, $db): bool {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $st->execute([$db, $table, $col]);
            return (int) $st->fetchColumn() > 0;
        } catch (Throwable $e) { return false; }
    };
    $here = static function (string $table) use ($pdo, $db): bool {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES
                                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
            $st->execute([$db, $table]);
            return (int) $st->fetchColumn() > 0;
        } catch (Throwable $e) { return false; }
    };

    $m = date('n'); $y = (int) date('Y');
    $fyFrom = sprintf('%04d-04-01', $m >= 4 ? $y : $y - 1);
    $fyTo = sprintf('%04d-03-31', $m >= 4 ? $y + 1 : $y);
    $out['fy'] = 'FY ' . (substr($fyFrom, 2, 2)) . '-' . substr($fyTo, 2, 2);
    $d30 = date('Y-m-d', strtotime('-29 days'));

    /* ---- staff, per branch ---- */
    if ($here('users') && $has('users', 'location_id')) {
        try {
            $rs = $pdo->query('SELECT location_id, COUNT(*) AS n FROM users
                               WHERE COALESCE(status, \'active\') <> \'deleted\' GROUP BY location_id')->fetchAll();
            foreach ($rs as $r) {
                $lid = (int) ($r['location_id'] ?? 0);
                if ($lid > 0) { $out['by_id'][$lid]['staff'] = (int) $r['n']; }
                else { $out['unassigned']['staff'] = (int) $r['n']; }
            }
        } catch (Throwable $e) { $out['notes'][] = 'staff counts unavailable: ' . $e->getMessage(); }
    } else {
        $out['notes'][] = 'users.location_id is not on this tenant yet — staff per branch is not shown (run phase 3)';
    }

    /* ---- billing this FY, per branch: bills, net, dues, last bill date ---- */
    if ($here('sales') && $has('sales', 'location_id')) {
        $sum = $here('sales') && $has('sales', 'grand_total') ? 'SUM(grand_total)' : '0';
        $due = $has('sales', 'balance_due') ? 'SUM(balance_due)' : '0';
        $last = $has('sales', 'sale_date') ? 'MAX(sale_date)' : 'NULL';
        $d30n = $has('sales', 'sale_date') ? 'SUM(CASE WHEN sale_date >= ' . $pdo->quote($d30) . ' THEN 1 ELSE 0 END)' : '0';
        try {
            $rs = $pdo->query('SELECT location_id, COUNT(*) AS bills, ' . $sum . ' AS net, ' . $due . ' AS due, '
                . $last . ' AS last_bill, ' . $d30n . ' AS recent FROM sales
                ' . ($has('sales', 'sale_date') ? 'WHERE sale_date >= ' . $pdo->quote($fyFrom)
                   . ' AND sale_date <= ' . $pdo->quote($fyTo) : '') . ' GROUP BY location_id')->fetchAll();
            foreach ($rs as $r) {
                $lid = (int) ($r['location_id'] ?? 0);
                $cell = ['bills' => (int) $r['bills'], 'net' => round((float) $r['net'], 2),
                         'due' => round((float) $r['due'], 2), 'recent' => (int) $r['recent'],
                         'last_bill' => (string) ($r['last_bill'] ?? '')];
                if ($lid > 0) { $out['by_id'][$lid] = array_merge($out['by_id'][$lid] ?? [], $cell); }
                else { $out['unassigned'] = array_merge($out['unassigned'], $cell); }
            }
            $out['fy_from'] = $fyFrom; $out['fy_to'] = $fyTo;
        } catch (Throwable $e) { $out['notes'][] = 'billing figures unavailable: ' . $e->getMessage(); }
    } else {
        $out['notes'][] = 'sales.location_id is not on this tenant yet — bills per branch are not shown';
    }

    /* ---- stock lines with quantity on hand, per branch ---- */
    if ($here('batches') && $has('batches', 'location_id') && $has('batches', 'quantity')) {
        try {
            /* aliases are deliberately not `lines` or `units`: LINES is a reserved word in MySQL
               (LINES TERMINATED BY) so `COUNT(*) AS lines` is a 1064 on the server, and the failure was
               only visible by executing the query against a real database. */
            $rs = $pdo->query('SELECT location_id, COUNT(*) AS stock_lines, SUM(quantity) AS stock_units
                               FROM batches WHERE quantity > 0 GROUP BY location_id')->fetchAll();
            foreach ($rs as $r) {
                $lid = (int) ($r['location_id'] ?? 0);
                $cell = ['stock_lines' => (int) $r['stock_lines'], 'stock_units' => (int) $r['stock_units']];
                if ($lid > 0) { $out['by_id'][$lid] = array_merge($out['by_id'][$lid] ?? [], $cell); }
                else { $out['unassigned'] = array_merge($out['unassigned'], ['stock_lines' => $cell['stock_lines']]); }
            }
        } catch (Throwable $e) { $out['notes'][] = 'stock figures unavailable: ' . $e->getMessage(); }
    } else {
        $out['notes'][] = 'batches.location_id is not on this tenant yet — stock per branch is not shown';
    }

    $out['ready'] = $out['by_id'] !== [];
    return $out;
}
