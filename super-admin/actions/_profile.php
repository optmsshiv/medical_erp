<?php
/* =============================================================================
   super-admin/actions/_profile.php
   Single source of truth for tenant STORE PROFILE data.

   WHY THIS FILE EXISTS
   bootstrap.php:199-208 builds D.store from the tenant `settings` table, and the
   Store tab of settings.php reads and writes those same keys — but provisioning
   (core/ClientProvisioner.php) never inserted a single settings row. Measured on a
   fresh database built from schema.sql: 50 tables, 10 views, 230 role_permissions
   rows, and 0 settings rows. So every new tenant opens Store Settings blank, and
   receipts print a store name only because bootstrap.php falls back to the client
   name. Both the create-client form and the per-client Store Profile page call the
   functions here, so the rules cannot drift between the two paths.

   CONTRACTS THIS FILE HOLDS
   - sp_state_names() is derived from settings.php's IN_STATES literal, so the
     super-admin dropdown and the tenant dropdown accept exactly the same strings.
     (settings.php populates a <select> and silently falls back to 'retail' for an
     unknown store_type — a value that is not in the list is a silent no-op, not an
     error, so the list has to match rather than be approximately right.)
   - sp_seed() will not overwrite a value the tenant has already saved unless the
     caller passes $overwrite = true. Provisioning passes false; the Store Profile
     page passes true (an explicit save by an authenticated admin).
   - Every field is OPTIONAL. Validation only rejects a value that is present and
     malformed. Empty stays empty.
   - Nothing here throws on a bad value: it returns errors, so the caller decides
     whether to block provisioning or just report it.
   ============================================================================= */

/** 32 names, generated from the IN_STATES literal in settings.php. */
function sp_state_names(): array
{
    return [
        'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Delhi', 'Goa',
        'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka',
        'Kerala', 'Ladakh', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram',
        'Nagaland', 'Odisha', 'Punjab', 'Puducherry', 'Rajasthan', 'Sikkim', 'Tamil Nadu',
        'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal',
    ];
}

/** The five store types settings.php's <select> offers (settings.php:81-85). */
function sp_types(): array
{
    return ['retail', 'wholesale', 'hybrid', 'hospital', 'echain'];
}

/**
 * GST state codes -> the names the CBIC list gives them, with the spelling variants
 * that appear in this app (IN_STATES says "Jammu and Kashmir"; official lists say
 * "Jammu & Kashmir"). Codes 25 and 28 are historical and map to nothing here on
 * purpose — a GSTIN starting 25 or 28 is a stale record and should say so.
 * Cross-checked against six published tables including nagalandtax.nic.in.
 */
function sp_gst_codes(): array
{
    return [
        '01' => ['Jammu and Kashmir', 'Jammu & Kashmir'],
        '02' => ['Himachal Pradesh'],
        '03' => ['Punjab'],
        '04' => ['Chandigarh'],
        '05' => ['Uttarakhand'],
        '06' => ['Haryana'],
        '07' => ['Delhi'],
        '08' => ['Rajasthan'],
        '09' => ['Uttar Pradesh'],
        '10' => ['Bihar'],
        '11' => ['Sikkim'],
        '12' => ['Arunachal Pradesh'],
        '13' => ['Nagaland'],
        '14' => ['Manipur'],
        '15' => ['Mizoram'],
        '16' => ['Tripura'],
        '17' => ['Meghalaya'],
        '18' => ['Assam'],
        '19' => ['West Bengal'],
        '20' => ['Jharkhand'],
        '21' => ['Odisha', 'Orissa'],
        '22' => ['Chhattisgarh'],
        '23' => ['Madhya Pradesh'],
        '24' => ['Gujarat'],
        '26' => ['Dadra and Nagar Haveli and Daman and Diu'],
        '27' => ['Maharashtra'],
        '29' => ['Karnataka'],
        '30' => ['Goa'],
        '31' => ['Lakshadweep'],
        '32' => ['Kerala'],
        '33' => ['Tamil Nadu'],
        '34' => ['Puducherry', 'Pondicherry'],
        '35' => ['Andaman and Nicobar Islands'],
        '36' => ['Telangana'],
        '37' => ['Andhra Pradesh'],
        '38' => ['Ladakh'],
        '97' => ['Other Territory'],
        '99' => ['Centre Jurisdiction'],
    ];
}

/** settings.php:188 in manufacturers.php is the app's own GSTIN shape — reused verbatim. */
const SP_GSTIN_RE = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';
const SP_PAN_RE   = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';
/* Drug licence numbers vary by state; this keeps out anything that is not a
   plausible reference string (letters, digits, slash, dash, single spaces). */
const SP_DL_RE    = '/^[A-Z0-9][A-Z0-9\-\/ ]{2,19}$/';
/* Same e-mail shape settings.php:468 already uses, so a number accepted here is
   accepted there too. */
const SP_MAIL_RE  = '/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/';

/** Indian number -> 10 digits, or null if it cannot be read as one. */
function sp_phone(?string $raw): ?array
{
    $t = trim((string) $raw);
    if ($t === '') { return null; }
    $d = preg_replace('/\D+/', '', $t);
    if ($d === null || $d === '') { return null; }
    if (strlen($d) === 12 && strpos($d, '91') === 0)   { $d = substr($d, 2); }  // 91 + ten
    if (strlen($d) === 11 && $d[0] === '0')            { $d = substr($d, 1); }  // 0 + ten (STD)
    if (strlen($d) !== 10) { return ['error' => 'must be a 10-digit number (got ' . strlen($d) . ' digits)']; }
    $warn = ($d[0] >= '6') ? '' : 'does not start 6-9, so it is a landline — WhatsApp alerts need a mobile number';
    return ['value' => $d, 'warn' => $warn];
}

/** Canonical comparison key for a state name (case, spacing, & vs and). */
function sp_norm(string $s): string
{
    $s = strtolower($s);
    $s = str_replace(['&', ' and '], [' and ', ' and '], $s);
    return preg_replace('/\s+/', ' ', trim($s));
}

/** GST code implied by a state name, or null when IN_STATES cannot express it. */
function sp_code_for_state(string $name): ?string
{
    $n = sp_norm($name);
    foreach (sp_gst_codes() as $code => $names) {
        foreach ($names as $cand) { if (sp_norm($cand) === $n) { return sprintf('%02d', $code); } }
    }
    return null;
}

/**
 * A short human code for the store: GRE-1042. Deterministic (same subdomain + id
 * always gives the same code) and unique without a lookup, because the numeric part
 * is the client's own primary key. This is what store_code was supposed to be:
 * today it is a readonly input whose fallback text 'MAIN' is a literal in
 * settings.php:425, written by nobody and read by nothing.
 */
function sp_store_code(string $subdomain, int $id): string
{
    $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', $subdomain));
    $prefix  = substr($letters . 'XXX', 0, 3);
    return $prefix . '-' . str_pad((string) max(1, $id), 4, '0', STR_PAD_LEFT);
}

/**
 * Validate and normalise a store-profile payload.
 * @return array{v: array<string,string>, e: array<string,string>, w: array<string,string>}
 */
function sp_validate(array $in): array
{
    $v = []; $e = []; $w = [];

    $txt = function (string $key, string $field, int $max) use (&$in, &$v, &$e): void {
        $val = trim((string) ($in[$key] ?? ''));
        if ($val === '') { return; }
        $val = preg_replace('/\s+/', ' ', $val) ?? $val;
        $len = function_exists('mb_strlen') ? mb_strlen($val) : strlen($val);
        if ($len > $max) { $e[$field] = "is longer than {$max} characters (" . $len . ')'; return; }
        $v[$field] = $val;
    };

    $upper = function (string $key, string $field, string $re, string $hint) use (&$in, &$v, &$e): void {
        $val = strtoupper(preg_replace('/\s+/', '', trim((string) ($in[$key] ?? ''))) ?? '');
        if ($val === '') { return; }
        if (!preg_match($re, $val)) { $e[$field] = $hint; return; }
        $v[$field] = $val;
    };

    $txt('store_name',    'store_name',    120);
    $txt('address',       'store_address', 250);
    $txt('city',          'store_city',     60);
    $txt('email',         'store_email',    90);
    $txt('dl20b',         'store_dl20b',    20);
    $txt('dl21b',         'store_dl21b',    20);

    /* state: must be one of the names the tenant's own dropdown can hold. */
    $state = trim((string) ($in['state'] ?? ''));
    if ($state !== '') {
        if (!in_array($state, sp_state_names(), true)) {
            $e['store_state'] = 'is not one of the states Store Settings offers'
                . ' (' . count(sp_state_names()) . ' names — pick from the list)';
        } else { $v['store_state'] = $state; }
    }

    /* store_type: the five <option> values, not the labels. */
    $type = strtolower(trim((string) ($in['store_type'] ?? '')));
    if ($type !== '') {
        if (!in_array($type, sp_types(), true)) { $e['store_type'] = 'is not a valid store type'; }
        else { $v['store_type'] = $type; }
    }

    $upper('gstin', 'store_gstin', SP_GSTIN_RE, 'must be 15 characters: 2 digits, 5 letters, 4 digits, then letters/digits (e.g. 10ABCDE1234F1Z5)');
    $upper('pan',   'store_pan',   SP_PAN_RE,   'must be 10 characters: 5 letters then 4 digits then a letter (e.g. ABCDE1234F)');
    /* Licences are written in capitals on the certificate, and the form uppercases as you
       type. Doing it here too means a pasted lowercase value is stored the same way as a
       typed one — settings.php never normalised either way, so both cases were reaching SQL. */
    foreach (['store_dl20b', 'store_dl21b'] as $f) { if (isset($v[$f])) { $v[$f] = strtoupper($v[$f]); } }
    foreach (['dl20b' => 'store_dl20b', 'dl21b' => 'store_dl21b'] as $k => $f) {
        if (isset($v[$f]) && !preg_match(SP_DL_RE, $v[$f])) { $e[$f] = 'has characters a drug licence number cannot contain'; unset($v[$f]); }
    }
    if (isset($v['store_email']) && !preg_match(SP_MAIL_RE, $v['store_email'])) {
        $e['store_email'] = 'is not a valid e-mail address'; unset($v['store_email']);
    }

    /* phone + whatsapp; "same as contact" is resolved here, not in the browser,
       so the checkbox cannot make the two paths disagree. */
    $contact = sp_phone($in['contact_phone'] ?? '');
    if (isset($in['contact_phone']) && trim((string) $in['contact_phone']) !== '' && isset($contact['error'])) {
        $e['store_phone'] = $contact['error'];
    } elseif (!empty($contact['value'])) {
        $v['store_phone'] = $contact['value'];
        if (!empty($contact['warn'])) { $w['store_phone'] = $contact['warn']; }
    }
    $waRaw = $in['whatsapp'] ?? '';
    $wa = sp_phone($waRaw);
    if (isset($in['whatsapp']) && trim((string) $in['whatsapp']) !== '' && isset($wa['error'])) {
        $e['whatsapp'] = $wa['error'];
    } elseif (!empty($wa['value'])) {
        $v['whatsapp'] = $wa['value'];
        if (!empty($wa['warn'])) { $w['whatsapp'] = $wa['warn']; }
    }

    /* "Same number" means whichever side is missing takes the other one. The checkbox
       is resolved here rather than only in the browser, because the browser can be
       disabled and because the Store Profile page has the same rule. */
    if (!empty($in['wa_same'])) {
        if (!isset($v['whatsapp']) && !empty($v['store_phone'])) { $v['whatsapp'] = $v['store_phone']; }
        if (!isset($v['store_phone']) && !empty($v['whatsapp'])) { $v['store_phone'] = $v['whatsapp']; }
    }

    /* GSTIN embeds the issuing state. A mismatch is a WARNING, never an error:
       four of the 38 codes (Chandigarh 04, Daman 26, Lakshadweep 31, Andaman 35)
       have no entry in IN_STATES, and a store legitimately registered in one
       state can be typed as another. Blocking provisioning on it would reject
       real customers. */
    if (isset($v['store_gstin'], $v['store_state'])) {
        $byGstin = substr($v['store_gstin'], 0, 2);
        $byState = sp_code_for_state($v['store_state']);
        if (in_array($byGstin, ['25', '28'], true)) {
            $w['store_gstin'] = 'state code ' . $byGstin . ' was discontinued (25 merged into 26, old Andhra Pradesh 28 into 37) — this looks like a stale number';
        } elseif ($byState !== null && (string) $byState !== (string) $byGstin) {
            $w['store_gstin'] = 'starts with ' . $byGstin . ', but ' . $v['store_state'] . ' is ' . $byState
                . ' — one of the two is wrong';
        }
    }

    return ['v' => $v, 'e' => $e, 'w' => $w];
}

/**
 * Write store-profile settings into ONE tenant database.
 * $overwrite = false  → fill only keys that are empty or absent (safe for provisioning).
 * $overwrite = true   → write exactly what was given (an explicit admin save).
 * Keys are never deleted, so a blank form cannot wipe a tenant's Store Settings.
 * @return array{written: int, skipped: int}
 */
function sp_seed(PDO $pdo, array $values, bool $overwrite = false): array
{
    /* The IF() keeps a value the tenant already saved. That is the difference between
       "provision a new store" and "silently edit a live store". */
    if ($overwrite) {
        $sql = 'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)'
            . ' ON DUPLICATE KEY UPDATE setting_value = :v2';
    } else {
        $sql = 'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)'
            . ' ON DUPLICATE KEY UPDATE setting_value = IF(setting_value IS NULL OR setting_value = \'\', :v2, setting_value)';
    }
    $stmt = $pdo->prepare($sql);
    $written = 0; $skipped = 0;
    foreach ($values as $key => $val) {
        if ($key === '' || $key === null) { continue; }
        $val = (string) $val;
        $stmt->execute(['k' => $key, 'v' => $val, 'v2' => $val]);
        /* rowCount(): 1 = inserted, 2 = updated, 0 = the IF() kept the old value. */
        if ($stmt->rowCount() >= 1) { $written++; } else { $skipped++; }
    }
    /* R107 — ONE IDENTITY, WHICHEVER SIDE EDITS IT.
       api/v1/settings.php re-derives tax_gstin / tax_pan / tax_home_state / tax_state_code from the
       store_* keys on every tenant save, and section 8 of the self-check reports the pair. The
       super-admin Store Profile writes those SAME store_* keys through this function, so without the
       matching derivation a GSTIN corrected here would leave the tenant's Tax tab showing the old
       number until somebody pressed Save in Store Settings.
       Mirrored through the same prepared $stmt, so the two existing modes keep their meaning:
       provisioning ($overwrite = false) still fills only empty keys, an explicit admin save still
       saves. Blank values are skipped — an empty field on this form means "not supplied", and it
       must not wipe a value the tenant typed. */
    $live = sp_read($pdo);
    $mir  = [
        'tax_gstin'      => strtoupper(trim((string) (isset($live['store_gstin']) ? $live['store_gstin'] : ''))),
        'tax_pan'        => strtoupper(trim((string) (isset($live['store_pan']) ? $live['store_pan'] : ''))),
        'tax_home_state' => trim((string) (isset($live['store_state']) ? $live['store_state'] : '')),
    ];
    $mir['tax_state_code'] = preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $mir['tax_gstin'])
        ? substr($mir['tax_gstin'], 0, 2)
        : (string) (sp_code_for_state($mir['tax_home_state']) ?? '');
    foreach ($mir as $k => $mv) {
        if ($mv === '') { continue; }
        $stmt->execute(['k' => $k, 'v' => $mv, 'v2' => $mv]);
        if ($stmt->rowCount() >= 1) { $written++; } else { $skipped++; }
    }

    return ['written' => $written, 'skipped' => $skipped];
}

/**
 * R107c — THE SUPER-ADMIN SIDE OF THE OWNER ROLE.
 * api/v1/users.php now refuses any tenant change into or out of 'Owner / Admin', so this is the only
 * way a store's ownership moves. It is deliberately narrow: it never deletes a user, never touches a
 * password, and returns the names it displaced so the caller can print what changed. $pdo MUST be the
 * tenant connection (the same handle sp_seed/sp_read use) — running it against the master registry
 * would create an owner nobody can log in as.
 * @return array{ok: bool, error?: string, user?: string, granted?: bool, demoted?: string[]}
 */
function sp_set_owner(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare('SELECT id, name, role, status FROM users WHERE id = ?');
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) { return ['ok' => false, 'error' => 'No such user in this store.']; }
    if ($row['status'] !== 'active') {
        return ['ok' => false, 'error' => $row['name'] . ' is disabled — re-enable the account before handing over ownership.'];
    }
    if (preg_match('/owner|admin/i', (string) $row['role'])) {
        return ['ok' => true, 'user' => $row['name'], 'granted' => false, 'demoted' => []];
    }
    $was = [];
    foreach ($pdo->query("SELECT id, name FROM users
                          WHERE LOWER(role) LIKE '%owner%' OR LOWER(role) LIKE '%admin%'")->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $was[] = (string) $o['name'];
    }
    /* Ownership MOVES: leaving two Owner rows behind would mean two accounts that no permission matrix
       can ever restrict, which is the very thing this restriction exists to prevent. */
    $demoted = [];
    $un = $pdo->prepare("UPDATE users SET role = 'Pharmacist' WHERE id = ?");
    foreach ($pdo->query("SELECT id, name, role FROM users
                          WHERE LOWER(role) LIKE '%owner%' OR LOWER(role) LIKE '%admin%'")->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $un->execute([(int) $o['id']]);
        $demoted[] = $o['name'];
    }
    $up = $pdo->prepare("UPDATE users SET role = 'Owner / Admin' WHERE id = ?");
    $up->execute([$userId]);
    return ['ok' => true, 'user' => (string) $row['name'], 'granted' => true, 'demoted' => $demoted];
}

/** Read back the current profile so the Store Profile page shows what is really stored. */
function sp_read(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $r) {
        $out[$r['setting_key']] = (string) $r['setting_value'];
    }
    return $out;
}

/**
 * Decode a data: URL into assets/uploads/logos/<subdomain>.<ext> and return the
 * relative path to store in `store_logo`.
 * Follows the existing avatar convention (users-api.php:306-317): base64 text from
 * the browser, 400,000-byte cap, PNG/JPG/WebP only, path stored not blob.
 * Magic bytes are checked because the client's claimed MIME type is not evidence.
 */
function sp_write_logo(string $appRoot, string $subdomain, string $dataUrl, ?string &$err): ?string
{
    $err = null;
    $dataUrl = trim($dataUrl);
    if ($dataUrl === '') { return null; }
    if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#', $dataUrl, $m)) {
        $err = 'Logo must be a PNG, JPG or WebP image.'; return null;
    }
    $bin = base64_decode($m[2], true);
    if ($bin === false)                        { $err = 'Logo could not be decoded.'; return null; }
    if (strlen($bin) > 400000)                 { $err = 'Logo is larger than 400 KB (' . number_format(strlen($bin) / 1024) . ' KB).'; return null; }
    $isPng  = strncmp($bin, "\x89PNG\r\n\x1a\n", 8) === 0;
    $isJpg  = strncmp($bin, "\xFF\xD8\xFF", 3) === 0;
    $isWebp = strncmp($bin, 'RIFF', 4) === 0 && strncmp(substr($bin, 8, 4), 'WEBP', 4) === 0;
    if (!$isPng && !$isJpg && !$isWebp)        { $err = 'That file is not actually an image, even though it claims to be.'; return null; }
    $ext  = $isPng ? 'png' : ($isWebp ? 'webp' : 'jpg');
    if ($ext !== ($m[1] === 'png' ? 'png' : ($m[1] === 'webp' ? 'webp' : 'jpg'))) {
        $err = 'The image data is ' . $ext . ' but the browser called it ' . $m[1] . '.'; return null;
    }
    $safe = preg_replace('/[^a-z0-9]/', '', strtolower($subdomain));
    if ($safe === '') { $err = 'Cannot name the logo file without a subdomain.'; return null; }
    $dir = rtrim($appRoot, '/') . '/assets/uploads/logos';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        $err = 'The uploads/logos folder could not be created — check permissions on assets/uploads.'; return null;
    }
    /* Replace any earlier logo with a different extension, or a store that uploads
       a JPG over its old PNG would keep serving the PNG (both paths would exist and
       the DB points at whichever was written last — cleaning up keeps it honest). */
    foreach (['png', 'jpg', 'webp'] as $other) {
        if ($other === $ext) { continue; }
        $stale = $dir . '/' . $safe . '.' . $other;
        if (is_file($stale)) { @unlink($stale); }
    }
    if (file_put_contents($dir . '/' . $safe . '.' . $ext, $bin) === false) {
        $err = 'Could not write the logo file.'; return null;
    }
    return 'assets/uploads/logos/' . $safe . '.' . $ext;
}

/** Remove a logo file the DB no longer points at (used when an admin clears it). */
function sp_drop_logo(string $appRoot, ?string $rel): void
{
    if ($rel === null || $rel === '' || strpos($rel, 'assets/uploads/logos/') !== 0) { return; }
    $path = rtrim($appRoot, '/') . '/' . $rel;
    if (is_file($path)) { @unlink($path); }
}

/* ===========================================================================
   BROWSER MIRROR — one source of truth for both sides of the same rule.
   Before this, each page carried its own hand-written idea of what a GSTIN
   looked like while PHP held the real one, and the two could drift silently.
   The JS below is GENERATED from the constants sp_validate() itself uses, so a
   field the browser waves through is a field PHP accepts, by construction.
   =========================================================================== */

/** Rules as the browser needs them: pattern without the PHP delimiters, plus wording. */
function sp_rules_map(): array
{
    $js = static function (string $re): string { return trim($re, '/'); };
    return [
        'gstin' => ['label' => 'GSTIN', 'max' => 15, 'upper' => true, 're' => $js(SP_GSTIN_RE),
                    'hint' => 'must be 15 characters: 2 digits, 5 letters, 4 digits, then letters/digits'],
        'pan'   => ['label' => 'PAN', 'max' => 10, 'upper' => true, 're' => $js(SP_PAN_RE),
                    'hint' => 'must be 10 characters: 5 letters, 4 digits, then a letter'],
        'dl20b' => ['label' => 'Drug licence 20B', 'max' => 20, 'upper' => true, 're' => $js(SP_DL_RE),
                    'hint' => 'letters, digits, slash or dash only'],
        'dl21b' => ['label' => 'Drug licence 21B', 'max' => 20, 'upper' => true, 're' => $js(SP_DL_RE),
                    'hint' => 'letters, digits, slash or dash only'],
        'email' => ['label' => 'E-mail', 'max' => 90, 'upper' => false, 're' => $js(SP_MAIL_RE),
                    'hint' => 'is not a valid e-mail address'],
        /* both numbers go through the same reader PHP uses (sp_phone), so the browser
           cannot call 0624-223XXXX wrong while PHP accepts it, or the other way round. */
        'phone'    => ['label' => 'Contact number', 'max' => 20, 'upper' => false, 'phone' => true,
                       'hint' => 'must be a 10-digit Indian number (+91 or a leading 0 is trimmed)'],
        'whatsapp' => ['label' => 'WhatsApp number', 'max' => 20, 'upper' => false, 'phone' => true,
                       'hint' => 'must be a 10-digit Indian number (+91 or a leading 0 is trimmed)'],
    ];
}

/** JSON handed to the page: rules, the 32 state names with their codes, phone wording. */
function sp_rules_json(): string
{
    $states = [];
    foreach (sp_state_names() as $n) { $states[] = ['name' => $n, 'code' => sp_code_for_state($n)]; }
    $codes = [];
    foreach (sp_gst_codes() as $c => $names) { $codes[sprintf('%02d', (int) $c)] = (string) $names[0]; }
    return (string) json_encode([
        'rules'      => sp_rules_map(),
        'states'     => $states,
        'gstinCodes' => $codes,
        'deadCodes'  => ['25' => 'merged into 26 in 2020', '28' => 'replaced by 37 after the AP split'],
        'phoneHint'  => 'must be a 10-digit Indian number (+91 or a leading 0 is trimmed)',
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/**
 * The form script, generated. A page opts in by putting data-sproot on a container
 * and data-sp="gstin" / "state" / "phone" ... on its inputs, so the same code runs
 * on the client-store page (ids f_*) and on the create-client form (ids sp_*).
 */
function sp_form_js(): string
{
    return "<script>\nwindow.SP_RULES = " . sp_rules_json() . ";\n" . <<< 'JS'
(function () {
    'use strict';
    var R = window.SP_RULES || {};
    var rules = R.rules || {};

    function fields(scope) { return Array.prototype.slice.call(scope.querySelectorAll('[data-sp]')); }
    function digits(v) { return String(v || '').replace(/\D+/g, ''); }
    function label(el) { var r = rules[el.getAttribute('data-sp')]; return r ? r.label : el.getAttribute('data-sp'); }

    /* one field -> null when acceptable, otherwise the sentence to show under it.
       Empty is ALWAYS acceptable: every profile field here is optional, and a value
       that is merely absent is the tenant's business, not a provisioning error. */
    function check(el) {
        var key = el.getAttribute('data-sp'), raw = String(el.value || '').trim();
        var r = rules[key];
        if (!r || !raw) { return null; }                       /* every profile field stays optional */
        if (r.phone) {
            var d = digits(raw);
            if (d.length === 12 && d.indexOf('91') === 0) { d = d.slice(2); }
            if (d.length === 11 && d.charAt(0) === '0')   { d = d.slice(1); }
            if (d.length !== 10) { return { level: 'bad', msg: r.hint }; }
            /* A landline is LEGAL data — sp_phone() only warns about it, and provisioning
               still saves it. If the browser blocked here, a number the server accepts would
               be impossible to send, so this returns a warning, never an error. */
            if (key === 'whatsapp' && d.charAt(0) < '6') {
                return { level: 'warn', msg: 'starts with ' + d.charAt(0) + ' — a landline; WhatsApp alerts need a mobile starting 6-9' };
            }
            return null;
        }
        var v = r.upper ? raw.toUpperCase().replace(/\s+/g, '') : raw;
        if (!new RegExp(r.re).test(v)) {
            return { level: 'bad', msg: r.hint + (key === 'gstin' && v.length ? ' (you typed ' + v.length + ')' : '') };
        }
        return null;
    }

    /* res is null | {level:'bad'|'warn', msg} */
    function paint(el, res) {
        var f = el.closest('.field'); if (!f) { return; }
        var s = f.querySelector('.sp-live');
        if (!s) { s = document.createElement('div'); s.className = 'sp-live'; f.appendChild(s); }
        var lv = res ? res.level : 'clean';
        s.className = 'sp-live ' + lv;
        s.textContent = res ? res.msg : '';
        f.classList.toggle('sp-bad', lv === 'bad');
        f.classList.toggle('sp-warn', lv === 'warn');
        if (lv === 'bad') { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); }
    }

    /* The first two digits of a GSTIN ARE the issuing state, so use them: show the
       code, fill an empty State box, and only warn when the two disagree. */
    function gstLink(scope) {
        var g = scope.querySelector('[data-sp="gstin"]'), st = scope.querySelector('[data-sp="state"]');
        if (!g) { return; }
        var v = String(g.value || '').trim().toUpperCase(), code = v.slice(0, 2);
        var chip = scope.querySelector('.sp-code');
        var known = /^\d{2}$/.test(code) ? (R.gstinCodes || {})[code] || '' : '';
        if (chip) {
            chip.textContent = /^\d{2}$/.test(code)
                ? code + (known ? ' · ' + known : ' · not a GST state code')
                    + ((R.deadCodes || {})[code] ? ' · ' + R.deadCodes[code] : '')
                : 'GST state code appears here';
            chip.className = 'sp-code ' + (known ? 'hit' : (/^\d{2}$/.test(code) ? 'miss' : ''));
        }
        if (!st) { return; }
        var have = String(st.value || '');
        var note = st.closest('.field') ? st.closest('.field').querySelector('.sp-note') : null;
        if (v.length >= 2 && known) {
            if (!have) {
                Array.prototype.forEach.call(st.options, function (o) { if (o.value === known && !st.value) { st.value = known; } });
                if (note) { note.className = 'sp-note ok'; note.textContent = 'State filled from the GSTIN — code ' + code + ' is ' + known + '.'; }
                paint(st, null);
            } else if (have !== known) {
                if (note) { note.className = 'sp-note warn';
                    note.textContent = 'You chose ' + have + ', but ' + code + ' is ' + known + ' — one of the two is wrong. Saving is still allowed.'; }
            } else if (note) { note.className = 'sp-note ok'; note.textContent = 'State matches the GSTIN.'; }
        } else if (note && !have) { note.className = 'sp-note'; note.textContent = note.getAttribute('data-idle') || ''; }
    }

    function wire(scope) {
        fields(scope).forEach(function (el) {
            var key = el.getAttribute('data-sp'), up = !!(rules[key] && rules[key].upper);
            el.addEventListener('input', function () {
                if (up) {
                    var p = el.selectionStart;
                    el.value = el.value.toUpperCase();
                    if (p !== null) { try { el.setSelectionRange(p, p); } catch (e) {} }
                }
                paint(el, check(el));
                if (key === 'gstin') { gstLink(scope); }
            });
            el.addEventListener('blur', function () { paint(el, check(el)); });
        });

        var form = scope.tagName === 'FORM' ? scope : scope.closest('form');
        if (!form || form.getAttribute('data-sp-bound')) { return; }
        form.setAttribute('data-sp-bound', '1');
        form.addEventListener('submit', function (ev) {
            var bad = [];
            fields(form).forEach(function (el) { var m = check(el); paint(el, m); if (m && m.level === 'bad') { bad.push(el); } });
            var bar = document.getElementById('sp-stop');
            if (!bad.length) { if (bar) { bar.hidden = true; } return; }
            ev.preventDefault();
            if (bar) {
                bar.hidden = false;
                bar.innerHTML = '<b>Not sent — ' + bad.length + ' field' + (bad.length > 1 ? 's' : '')
                    + ' to fix:</b> ' + bad.map(label).join(', ') + '. Nothing was created.';
            }
            bad[0].focus();
            if (bad[0].scrollIntoView) { bad[0].scrollIntoView({ block: 'center', behavior: 'smooth' }); }
        });
    }

    Array.prototype.slice.call(document.querySelectorAll('[data-sproot]')).forEach(function (root) {
        wire(root); gstLink(root);
    });
})();
JS
 . "\n</script>";
}
