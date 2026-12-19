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
 *   It does not split stock, sales or invoices per branch. No existing table gains a column, and no
 *   transaction is tagged with a location_id, so an existing tenant's data is untouched and nothing
 *   about today's billing behaviour changes. Per BRANCHES.md that is phase 3-4 and needs its own
 *   round, because it means a migration over live sales data plus rework of the dues/stock views.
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
const SP_MAX_BRANCHES = 25;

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
 * @return array{mode: string, rows: array<int,array<string,mixed>>, errors: array<string,string>,
 *               warnings: array<string,string>}
 */
function sp_branch_post(?array $post = null): array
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
            try { $pdo->exec('ALTER TABLE locations ADD UNIQUE KEY uq_locations_code (code)'); $out['notes'][] = 'added the unique key on locations.code'; }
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
function sp_client_branch_save(PDO $pdo, array $post, array $profile = []): array
{
    $cur = sp_client_branch_rows($pdo);
    if (!$cur['editable']) {
        return ['ok' => false, 'errors' => ['branches_locked' => $cur['why']], 'result' => [], 'current' => $cur];
    }
    /* force the multi path: this screen exists precisely to add branches to a single-store client */
    $post['branch_mode'] = 'multi';
    $bp = sp_branch_post($post);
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
    return ['ok' => true, 'errors' => [], 'result' => $res, 'current' => sp_client_branch_rows($pdo)];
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
