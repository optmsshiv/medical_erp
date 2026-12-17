<?php
require __DIR__ . '/../_guard.php';
require dirname(__DIR__, 2) . '/core/ClientProvisioner.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /super-admin/clients.php');
    exit;
}

try {
    /* Store profile is validated BEFORE any database exists: a typo in a GSTIN would
       otherwise print on every invoice that tenant ever issues. Throwing here means the
       catch at the bottom shows it and nothing is created. */
    $spHook = is_file(__DIR__ . '/_profile-hook.php');
    if ($spHook) {
        require_once __DIR__ . '/_profile-hook.php';
        sp_check_input();
    }

    /* Pre-existing notice, fixed while we are in this file: the form tells admins to leave the
       password box blank, and blank hit $_POST['admin_password'] with no guard, so every
       "auto-generate" provisioning logged an Undefined array key warning. */
    if (!isset($_POST['admin_password'])) { $_POST['admin_password'] = ''; }
    $result = ClientProvisioner::provision([
        'name'           => $_POST['name'] ?? '',
        'subdomain'      => $_POST['subdomain'] ?? '',
        'admin_name'     => $_POST['admin_name'] ?? '',
        'admin_email'    => $_POST['admin_email'] ?? '',
        'admin_password' => $_POST['admin_password'] ?: null, // empty -> auto-generate
    ]);

    /* Seed the tenant's Store Settings from the same form. Deliberately after provisioning
       and wrapped inside the hook so a seeding problem is reported, never fatal — the
       database and login already exist. */
    if ($spHook) {
        require_once __DIR__ . '/_profile-hook.php';
        $result['store_summary'] = sp_summary(sp_after_provision($result));
    } else {
        /* This used to be is_file() + silence: the profile fields the admin had just
           typed vanished and the page looked like a normal success. Failures get said. */
        $result['store_summary'] = 'NOT SAVED — super-admin/actions/_profile-hook.php is missing, so the form could not be validated or seeded. Upload it, then edit this client\'s Store Profile tab.';
    }
    $_SESSION['flash_success'] = $result;

    /* Optional: remember the WhatsApp number, say welcome on it, and log the
       send. All best-effort — onboarding already succeeded; nothing here may
       turn a green path red. */
    $wa = trim((string) ($_POST['whatsapp'] ?? ''));
    $sd = strtolower(trim((string) ($_POST['subdomain'] ?? '')));
    if ($wa !== '' && $sd !== '') {
        try {
            require_once __DIR__ . '/_lib.php';
            waEnsure();
            $num = waNorm($wa, waCfg()['cc']);
            master()->query('UPDATE clients SET whatsapp = ' . master()->quote($num) . ' WHERE subdomain = ' . master()->quote($sd) . ' LIMIT 1');
            $cl = master()->query('SELECT id, name FROM clients WHERE subdomain = ' . master()->quote($sd) . ' LIMIT 1')->fetch();
            if ($cl) {
                $domain = function_exists('env') ? env('APP_DOMAIN', 'optms.co.in') : 'optms.co.in';
                $r = waSend((int) $cl['id'], $num, 'onboard', [(string) $cl['name'], 'https://' . $sd . '.' . $domain, (string) ($_POST['admin_email'] ?? '')],
                    'Welcome to OPTMS-RX, ' . $cl['name'] . '! Your pharmacy console is live at https://' . $sd . '.' . $domain . ' — sign in with the credentials shared by your administrator.');
                audit('WA_ONBOARD', (int) $cl['id'], $num . ' → ' . ($r['ok'] ? 'welcome sent' : ($r['error'] ?? 'failed')));
            }
        } catch (Throwable $waErr) { /* silence by design */ }
    }
} catch (Throwable $e) {
    $_SESSION['flash_error'] = $e->getMessage();
}

header('Location: /super-admin/clients.php');
exit;
