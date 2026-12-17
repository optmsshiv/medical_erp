<?php
require __DIR__ . '/../_guard.php';
require dirname(__DIR__, 2) . '/core/ClientProvisioner.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /super-admin/clients.php');
    exit;
}

try {
    $result = ClientProvisioner::provision([
        'name'           => $_POST['name'] ?? '',
        'subdomain'      => $_POST['subdomain'] ?? '',
        'admin_name'     => $_POST['admin_name'] ?? '',
        'admin_email'    => $_POST['admin_email'] ?? '',
        'admin_password' => $_POST['admin_password'] ?: null, // empty -> auto-generate
    ]);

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
