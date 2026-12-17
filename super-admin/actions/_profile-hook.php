<?php
/* =============================================================================
   super-admin/actions/_profile-hook.php
   Glue between the create-client form and super-admin/actions/_profile.php.

   Two entry points, designed around the rule already in create-client.php:
   onboarding success must never be undone by a follow-up step.

     sp_check_input()      runs BEFORE provisioning. Throws, so the caller's existing
                           catch turns it into a red flash and NO database is created.
                           Fixing a typo is cheaper than deleting a tenant.
     sp_after_provision()  runs AFTER provisioning. Never throws. Returns a sentence
                           that is added to the success flash, so the admin can see
                           what actually landed in the tenant's Store Settings.
   ============================================================================= */

require_once __DIR__ . '/_profile.php';

/** Names as the form shows them, so an error message reads like the form. */
function sp_labels(): array
{
    return [
        'store_name'    => 'Store name',
        'store_address' => 'Address',
        'store_city'    => 'City',
        'store_state'   => 'State',
        'store_type'    => 'Store type',
        'store_gstin'   => 'GSTIN',
        'store_pan'     => 'PAN',
        'store_dl20b'   => 'Drug licence 20B',
        'store_dl21b'   => 'Drug licence 21B',
        'store_phone'   => 'Contact number',
        'store_email'   => 'E-mail',
        'whatsapp'      => 'WhatsApp number',
    ];
}

/**
 * Validate the store-profile part of $_POST. Throws RuntimeException with every
 * problem listed in one message, so a client is not created with a typo in the
 * GSTIN that then prints on every invoice.
 * @return array the validated values (caller may reuse them)
 */
function sp_check_input(): array
{
    $r = sp_validate($_POST);
    if ($r['e']) {
        $names = sp_labels(); $list = [];
        foreach ($r['e'] as $field => $why) { $list[] = ($names[$field] ?? $field) . ' ' . $why; }
        throw new RuntimeException('Store profile was not accepted: ' . implode('; ', $list) . '. Nothing was created.');
    }
    if (isset($_POST['logo_data']) && trim((string) $_POST['logo_data']) !== '') {
        $junk = null;
        sp_probe_logo(trim((string) $_POST['logo_data']), $junk);   /* cheap pre-flight: reject before cPanel work */
        if ($junk !== null) { throw new RuntimeException('Logo: ' . $junk . ' Nothing was created.'); }
    }
    return $r['v'];
}

/** Validate a logo data URL without writing anything. Returns rel-path-for or null. */
function sp_probe_logo(string $dataUrl, ?string &$err): ?string
{
    $tmp = sys_get_temp_dir() . '/optms-logo-' . bin2hex(random_bytes(4));
    @mkdir($tmp . '/assets/uploads', 0775, true);
    $rel = sp_write_logo($tmp, 'probe', $dataUrl, $err);
    /* The probe writes to a temp tree, so the path it returns is not the real one. */
    if ($rel !== null) { @unlink($tmp . '/' . $rel); }
    @rmdir($tmp . '/assets/uploads/logos'); @rmdir($tmp . '/assets/uploads'); @rmdir($tmp . '/assets'); @rmdir($tmp);
    return $rel;
}

/**
 * Seed one tenant's Store Settings from the create-client form.
 * Safe to call when nothing was filled in: it just writes store_code.
 * @return array{written:int, skipped:int, code:string, logo:string, notes:array<string>}
 */
function sp_after_provision(array $result): array
{
    $out = ['written' => 0, 'skipped' => 0, 'code' => '', 'logo' => '', 'notes' => []];
    try {
        require_once __DIR__ . '/_lib.php';
        $sd = strtolower(trim((string) ($result['subdomain'] ?? '')));
        if ($sd === '') { $out['notes'][] = 'no subdomain returned by provisioning'; return $out; }

        $row = master()->query('SELECT id, name, db_name, db_user, db_password, db_host, whatsapp'
            . ' FROM clients WHERE subdomain = ' . master()->quote($sd) . ' LIMIT 1')->fetch();
        if (!$row) { $out['notes'][] = 'client row not found after provisioning'; return $out; }

        $clean = sp_validate($_POST)['v'];
        /* The business name is the store name unless the admin typed a different one:
           bootstrap.php:201 already falls back to the client name, but only for display —
           writing it means the tenant can later change the store name without renaming
           the account. */
        if (!isset($clean['store_name'])) { $clean['store_name'] = (string) $row['name']; }
        $clean['store_code'] = sp_store_code($sd, (int) $row['id']);

        if (!empty($_POST['logo_data']) && trim((string) $_POST['logo_data']) !== '') {
            $lerr = null;
            $rel = sp_write_logo(dirname(__DIR__, 2), $sd, trim((string) $_POST['logo_data']), $lerr);
            if ($rel !== null) { $clean['store_logo'] = $rel; $out['logo'] = $rel; }
            else { $out['notes'][] = 'logo: ' . $lerr; }
        }

        $pdo = tenantDb($row);
        $seeded = sp_seed($pdo, $clean, false);
        $out['written'] = $seeded['written'];
        $out['skipped'] = $seeded['skipped'];
        /* Only claim the code once it is actually in the tenant's database. */
        $out['code'] = (string) $clean['store_code'];

        $warn = sp_validate($_POST)['w'];
        $names = sp_labels();
        foreach ($warn as $field => $why) { $out['notes'][] = ($names[$field] ?? $field) . ' ' . $why; }
    } catch (Throwable $e) {
        /* Provisioning already worked — report, never fail. */
        $out['notes'][] = 'store profile could not be seeded: ' . $e->getMessage();
    }
    return $out;
}

/** One-line human summary for the success flash. */
function sp_summary(array $s): string
{
    $bits = [];
    if (($s['written'] ?? 0) > 0) { $bits[] = $s['written'] . ' store-profile field(s) saved'; }
    if (!empty($s['code']))      { $bits[] = 'store code ' . $s['code']; }
    if (!empty($s['logo']))      { $bits[] = 'logo saved'; }
    if (($s['skipped'] ?? 0) > 0) { $bits[] = $s['skipped'] . ' already filled'; }
    foreach (($s['notes'] ?? []) as $n) { $bits[] = 'note: ' . $n; }
    return $bits ? implode(' · ', $bits) : 'nothing to seed';
}
