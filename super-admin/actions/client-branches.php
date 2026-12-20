<?php
require __DIR__ . '/../_guard.php';
require_once dirname(__DIR__, 2) . '/core/Database.php';
require_once __DIR__ . '/_lib.php';
require_once __DIR__ . '/_branches.php';
if (is_file(__DIR__ . '/_profile.php')) {
    require_once __DIR__ . '/_profile.php';
}

/* Saving the branch list of an EXISTING client. Every rule lives in _branches.php — the same
   sp_branch_post() the create-client form uses, the same sp_seed_branches() provisioning uses — so there
   is not a second definition of "what is a valid branch" anywhere in this app. This file only decides
   which database to open, what to say when it goes wrong, and where to send the admin back. */
$id = (int) ($_POST['client_id'] ?? 0);
$back = '/super-admin/client-branches.php?id=' . $id;

try {
    if ($id <= 0) {
        throw new RuntimeException('No client was named, so nothing was changed.');
    }
    $master = Database::master();
    $pdo = method_exists($master, 'pdo') ? $master->pdo() : $master;
    $st = $pdo->prepare('SELECT * FROM clients WHERE id = ?');
    $st->execute([$id]);
    $client = $st->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        throw new RuntimeException('No client with id ' . $id . ' — nothing was changed.');
    }
    [$tpdo, $cerr] = sp_tenant_pdo($client);
    if (!$tpdo) {
        throw new RuntimeException($cerr);
    }
    $profile = ['store_name' => (string) ($client['name'] ?? ''), 'store_city' => (string) ($client['city'] ?? ''),
                'store_state' => (string) ($client['state'] ?? ''), 'store_address' => (string) ($client['address'] ?? ''),
                'store_phone' => (string) ($client['phone'] ?? ''), 'store_gstin' => (string) ($client['gstin'] ?? '')];
    /* R120/R121 · the plan cap travels with the client row, and the branch count the validator compares
       against is read from the TENANT database inside sp_client_branch_save(), not from the POST — a form
       can be edited, the database cannot. A master where 2026_12_20_plan_quota.sql has not run has no
       max_branches column: 0 means "no quota supplied", so sp_branch_post() falls back to the
       SP_MAX_BRANCHES ceiling instead of inventing a limit of zero and locking the admin out. */
    $quota = isset($client['max_branches']) ? (int) $client['max_branches'] : 0;
    $res = sp_client_branch_save($tpdo, $_POST, $profile, $quota);
    if (!$res['ok']) {
        $_SESSION['flash_error'] = implode('  ', $res['errors']);
    } else {
        $msg = sp_branch_summary($res['result']);
        if ($res['result']['notes']) { $msg .= '  (' . implode('; ', $res['result']['notes']) . ')'; }
        $_SESSION['flash_ok_msg'] = $msg;
        $bp = sp_branch_post($_POST + ['branch_mode' => 'multi'], $quota, count((array) ($res['current']['rows'] ?? [])));
        if (!empty($bp['warnings'])) { $_SESSION['flash_warn_msg'] = implode('  ', $bp['warnings']); }
    }
} catch (Throwable $e) {
    $_SESSION['flash_error'] = $e->getMessage();
}

header('Location: ' . $back);
exit;
