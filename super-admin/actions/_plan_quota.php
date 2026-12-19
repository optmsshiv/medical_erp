<?php
/**
 * OPTMS-RX · R120 · Plan & Quotas — the one validator, shared by every write path.
 *
 * Upload to: <app root>/super-admin/actions/_plan_quota.php
 *
 * Why this file exists instead of four copies of the same if-chain: today `plan` is checked in
 * super-admin/actions/client-action.php (two places, both hardcoding ['trial','standard','annual'])
 * and at actions/create-client.php through the profile hook, and neither of them knows anything about
 * branch caps. A rule that lives in two places is already two rules — one of them will be the stale
 * one. Every screen that can change a plan, a cadence, a cap or the desktop flag calls this.
 *
 * It deliberately does NOT touch the database. The caller passes what it knows (which plans exist in
 * billing_plans, how many branches the tenant already has) because the branch count lives in the
 * TENANT database and the plan list in the MASTER — this file has no business reaching across both,
 * and a validator that needs a connection cannot be unit-tested against a fixture.
 *
 * Contract:
 *   optms_validate_plan_quota(array $input, int $existingBranchCount = 0, array $knownPlans = [])
 *     → ['values' => [...normalised...], 'errors' => [field => message], 'warnings' => [field => message]]
 *
 * Errors block the save. Warnings save and must be shown. That distinction is the whole reason the
 * quota_reason field exists: lowering a cap below reality is an error, but billing a client at ₹0 is
 * a warning the admin may have a perfectly good reason for.
 */

if (!defined('OPTMS_PLAN_QUOTA_LOADED')) {
define('OPTMS_PLAN_QUOTA_LOADED', 1);

/* The ceiling is the one the branch screens already enforce (_branches.php:61 SP_MAX_BRANCHES = 25).
   Redefined here only if that file was not loaded, so a plan save can never invent a higher ceiling
   than the branch form will physically accept. */
if (!defined('SP_MAX_BRANCHES')) { define('SP_MAX_BRANCHES', 25); }

/* Legacy values are kept on purpose. clients.plan on the live master holds trial | standard | annual
   (see super-admin/actions/billing-action.php:76-80, which prices from plan and special-cases
   'annual'), so refusing 'standard' would make every existing client invalid the moment this ships.
   New tiers are accepted because billing_plans is a TABLE, not an enum — the rows are the truth, and
   $knownPlans (when the caller can supply it) is what actually gates the list. */
define('OPTMS_PLAN_FALLBACK', ['trial', 'standard', 'annual', 'starter', 'growth', 'pro', 'enterprise']);
define('OPTMS_CYCLES', ['monthly', 'quarterly', 'annual']);


/**
 * The single source of truth for "what period does this client get billed for".
 *
 * Today that maths is inline at super-admin/actions/billing-action.php:80-86 and keyed off the PLAN.
 * Once billing_cycle exists it must be keyed off the CYCLE — two sources of truth for one invoice
 * window is how a client ends up with an annual invoice and a monthly due date. Call this from the
 * billing engine and delete the inline branch; the values below are byte-identical to what the inline
 * code produces for monthly and annual, which tools/sttest/plquota.php checks by running both.
 *
 * @return array{from:string,to:string,suffix:string,months:int}
 */
function optms_billing_period(?string $cycle, ?string $today = null): array
{
    $cycle = strtolower(trim((string) $cycle));
    if (!in_array($cycle, OPTMS_CYCLES, true)) { $cycle = 'monthly'; }   /* unknown/blank → the default the column carries */
    $t = $today ?: date('Y-m-d');
    $y = (int) substr($t, 0, 4);
    if ($cycle === 'annual') {
        return ['from' => $y . '-01-01', 'to' => $y . '-12-31', 'suffix' => (string) $y, 'months' => 12];
    }
    if ($cycle === 'quarterly') {
        $m = (int) substr($t, 5, 2);
        $q0 = (int) floor(($m - 1) / 3) * 3 + 1;                 /* calendar quarter, so it never straddles a year */
        $from = sprintf('%04d-%02d-01', $y, $q0);
        /* last day of the THIRD month of the quarter. `Y-m-t` on $from is the end of the first month —
           caught by running it, which is the only way this class of bug gets caught. */
        $to = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $q0 + 2)));
        return ['from' => $from, 'to' => $to, 'suffix' => $y . 'Q' . (int) floor(($m - 1) / 3 + 1), 'months' => 3];
    }
    return ['from' => date('Y-m-01', strtotime($t)), 'to' => date('Y-m-t', strtotime($t)),
            'suffix' => date('Ym', strtotime($t)), 'months' => 1];
}

/** Normalise a posted 0/1-ish flag. Returns 0, 1, or null when the value is not a flag at all. */
function optms_flag01($v): ?int
{
    if ($v === null) { return 0; }                                  /* an unchecked checkbox sends nothing */
    if (is_bool($v)) { return $v ? 1 : 0; }
    $s = strtolower(trim((string) $v));
    if ($s === '' ) { return 0; }
    if (in_array($s, ['1', 'on', 'yes', 'true', 'y', 'enabled'], true)) { return 1; }
    if (in_array($s, ['0', 'off', 'no', 'false', 'n', 'disabled'], true)) { return 0; }
    return null;
}

/**
 * @param array  $input              the POST-shaped array (missing keys are allowed)
 * @param int    $existingBranchCount branches this client already has, counted from ITS OWN database
 * @param array  $planPrices         code => price, straight from billing_plans (empty = fall back to
 *                                   the known set). Passing the PRICE, not just the code, is what lets
 *                                   this file tell the difference between "a tier we accept" and
 *                                   "a tier the invoice engine will skip because ₹0 sits against it"
 *                                   — the mismatch that would otherwise only surface as a missing
 *                                   payment weeks later.
 */
function optms_validate_plan_quota(array $input, int $existingBranchCount = 0, array $planPrices = []): array
{
    $errors = [];
    $warns = [];
    $out = [];

    /* ---- plan ---- */
    $plan = strtolower(trim((string) ($input['plan'] ?? $input['plan_code'] ?? '')));
    if ($plan === '') {
        $errors['plan'] = 'Choose a plan.';
    } else {
        $allowed = array_keys($planPrices) ? array_values(array_unique(array_map('strtolower', array_keys($planPrices))))
                                          : OPTMS_PLAN_FALLBACK;
        if (!in_array($plan, $allowed, true)) {
            $errors['plan'] = 'Unknown plan "' . $plan . '" — accepted here: ' . implode(', ', $allowed) . '.';
        }
    }
    $out['plan'] = $plan;

    /* ---- billing cycle ---- */
    $cycle = strtolower(trim((string) ($input['billing_cycle'] ?? '')));
    if ($cycle === '') { $cycle = 'monthly'; }                      /* the column default; never store '' */
    if (!in_array($cycle, OPTMS_CYCLES, true)) {
        $errors['billing_cycle'] = 'Billing cycle must be monthly, quarterly or annual (got "' . $cycle . '").';
    }
    $out['billing_cycle'] = $cycle;

    /* ---- max branches ---- */
    $rawMax = $input['max_branches'] ?? null;
    $max = null;
    if ($rawMax === null || $rawMax === '') {
        $errors['max_branches'] = 'Enter a branch limit between 1 and ' . SP_MAX_BRANCHES . '.';
    } elseif (!preg_match('/^\d{1,3}$/', trim((string) $rawMax))) {
        $errors['max_branches'] = 'The branch limit has to be a whole number.';
    } else {
        $max = (int) trim((string) $rawMax);
        if ($max < 1) { $errors['max_branches'] = 'A client needs at least one branch — that is what the main branch is.'; }
        if ($max > SP_MAX_BRANCHES) { $errors['max_branches'] = 'The ceiling is ' . SP_MAX_BRANCHES . ' branches per client.'; }
    }
    /* The cap cannot be lowered underneath reality. Without this check an admin sets 1 on a tenant
       that has three branches, and the branch screen starts refusing edits to branches they already
       own — the "why can I not save anything" ticket. Note it is an error on the CAP, not on the
       branches: R120 still lets them edit existing branches while over cap, and only blocks adds. */
    if ($max !== null && $existingBranchCount > 0 && $max < $existingBranchCount) {
        $errors['max_branches'] = 'This client already has ' . $existingBranchCount . ' branch'
            . ($existingBranchCount === 1 ? '' : 'es') . '. Raise the limit to at least '
            . $existingBranchCount . ' before saving, or close a branch first.';
        $max = null;
    }
    $out['max_branches'] = $max;

    /* ---- offline desktop ----
       Present-but-unchecked means OFF. Absent means "this form does not carry the switch", which must
       NOT be read as off: the trial modal posts only plan + date, and treating a missing key as 0 would
       switch every client's desktop access off the first time someone extended a trial. Callers that
       render the checkbox also render <input type="hidden" name="offline_desktop_present" value="1">,
       which is how an unchecked box is told apart from a form that never had one. */
    $carriesFlag = array_key_exists('offline_desktop_enabled', $input)
        || !empty($input['offline_desktop_present']);
    if ($carriesFlag) {
        $off = optms_flag01($input['offline_desktop_enabled'] ?? null);
        if ($off === null) {
            $errors['offline_desktop_enabled'] = 'The offline desktop switch only accepts on or off.';
            $off = 0;
        }
        $out['offline_desktop_enabled'] = $off;
    }

    /* ---- trial end date ---- */
    $date = trim((string) ($input['trial_ends_at'] ?? ''));
    if ($date === '') {
        if ($plan === 'trial') {
            $warns['trial_ends_at'] = 'Plan is Trial with no end date — the client stays on trial until someone sets one.';
        }
    } elseif (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        $errors['trial_ends_at'] = 'Trial end date must be a real date in YYYY-MM-DD form.';
        $date = '';
    } elseif ($plan !== 'trial' && $date !== '' && $date >= date('Y-m-d')) {
        $warns['trial_ends_at'] = 'A future trial date is kept, but a ' . ucfirst($plan) . ' client is billed anyway.';
    } elseif ($plan === 'trial' && $date < date('Y-m-d')) {
        $warns['trial_ends_at'] = 'That trial date is in the past — the expiry job treats this client as due.';
    }
    $out['trial_ends_at'] = $date;

    /* ---- reason for a quota change (audited, not stored on clients) ---- */
    $reason = trim((string) ($input['quota_reason'] ?? ''));
    if (function_exists('mb_strlen')) { $rlen = mb_strlen($reason); } else { $rlen = strlen($reason); }
    if ($rlen > 200) {
        $errors['quota_reason'] = 'Keep the reason to 200 characters (this one is ' . $rlen . ').';
        $reason = substr($reason, 0, 197) . '…';                    /* still shown, never stored past the column */
    }
    $out['quota_reason'] = $reason;

    /* ---- cross-field warnings that are not errors ---- */
    if ($plan !== '' && $plan !== 'trial' && $planPrices) {
        /* billing-action.php:79 is the reason: a plan whose price is 0, or that has no row at all, is
           not billed and the reason only shows up in the skip list. Accepted — a free tier is a
           legitimate choice — but never quietly. */
        $price = $planPrices[$plan] ?? $planPrices[strtoupper($plan)] ?? null;
        if ($price === null) {
            $warns['plan'] = '"' . $plan . '" has no row in billing_plans — the invoice engine will skip this client.';
        } elseif ((float) $price <= 0) {
            $warns['plan'] = '"' . $plan . '" is priced at ₹0 in billing_plans — the invoice engine will skip this client until a price is set.';
        }
    }
    if ($existingBranchCount > 0 && $max !== null && $existingBranchCount === $max) {
        $warns['max_branches'] = 'At the cap: ' . $existingBranchCount . ' of ' . $max . '. Adding another branch will be refused until this is raised.';
    }

    return ['values' => $out, 'errors' => $errors, 'warnings' => $warns];
}

/** One-line summary for the audit row: old → new, only what actually moved. */
function optms_quota_diff(array $before, array $after): array
{
    $keys = ['plan', 'billing_cycle', 'max_branches', 'offline_desktop_enabled', 'trial_ends_at'];
    $changes = [];
    foreach ($keys as $k) {
        $b = trim((string) ($before[$k] ?? ''));
        $a = trim((string) ($after[$k] ?? ''));
        if ($b === $a) { continue; }
        if ($k === 'offline_desktop_enabled') { $b = ((int) $b ? 'on' : 'off'); $a = ((int) $a ? 'on' : 'off'); if ($b === $a) { continue; } }
        $changes[] = $k . ': ' . ($b === '' ? '—' : $b) . ' → ' . ($a === '' ? '—' : $a);
    }
    return $changes;
}

/** The UPDATE SET list, built from validated values only. Nothing reaches SQL that did not come out of the validator. */
/**
 * @param array $only     columns this screen is allowed to write (empty = all the validator returned)
 * @param array $existing the columns that actually exist on `clients`. A master where
 *                        2026_10_20_super_admin_control.sql has not been run yet has no trial_ends_at,
 *                        and an UPDATE that names it is a fatal in the middle of a save. Passing the
 *                        live column list turns that into "that column is not here yet" at the UI.
 */
function optms_quota_set(array $values, array $only = [], array $existing = []): array
{
    $map = ['plan' => 'plan', 'billing_cycle' => 'billing_cycle', 'max_branches' => 'max_branches',
            'offline_desktop_enabled' => 'offline_desktop_enabled', 'trial_ends_at' => 'trial_ends_at'];
    $set = [];
    foreach ($map as $v => $col) {
        if ($only && !in_array($col, $only, true)) { continue; }
        if (!array_key_exists($v, $values) || $values[$v] === null) { continue; }
        /* A blank trial date is NOT a request to erase it. Their existing screen already reads it that
           way — client-action.php:71 only writes when $newDate !== '' — and an empty string bound into a
           DATE column is a 1292 fatal in strict mode, which is how this was found: the first version of
           this function crashed the whole save because someone opened the modal and pressed Save without
           touching the date. Blank means "this field was left alone". Clearing a trial date deliberately
           is a separate, explicit action, not a side effect of an untouched form. */
        if ($col === 'trial_ends_at' && (string) $values[$v] === '') { continue; }
        if ($existing && !in_array($col, $existing, true)) { continue; }   /* not migrated here yet */
        $set[$col] = $values[$v];
    }
    return $set;
}

/**
 * Validate → diff → write → audit, in one call, so every screen that can change a plan does it the same
 * way. Returns ['ok'=>bool,'errors'=>[],'warnings'=>[],'changes'=>[],'values'=>[]].
 *
 * Why it takes $master as an argument and $auditFn as a closure instead of calling _lib.php directly:
 * this file is required by three actions and by the test suite, and a validator that reaches for a global
 * connection cannot be executed against a fixture. The caller keeps ownership of its own session,
 * flash messages and audit helper (super-admin/actions/_lib.php:111).
 *
 * The write is a single UPDATE of only the columns that changed AND exist, so a master where
 * 2026_12_20_plan_quota.sql has not run yet degrades to "the plan fields are not here yet" at the UI
 * instead of a fatal half-way through a save. Nothing here touches tenant data: plan, cadence, cap and
 * the desktop switch are master-side; which branches exist is a tenant-side fact and stays that way.
 */
function optms_apply_plan_quota(PDO $master, array $client, array $input, array $planPrices = [],
                                int $existingBranchCount = 0, ?callable $auditFn = null,
                                array $screenFields = [], array $existingColumns = []): array
{
    $v = optms_validate_plan_quota($input, $existingBranchCount, $planPrices);
    $out = ['ok' => false, 'written' => false, 'errors' => $v['errors'], 'warnings' => $v['warnings'],
            'changes' => [], 'values' => $v['values']];
    if ($v['errors']) { return $out; }

    $before = ['plan' => (string) ($client['plan'] ?? ''), 'billing_cycle' => (string) ($client['billing_cycle'] ?? ''),
               'max_branches' => isset($client['max_branches']) ? (string) $client['max_branches'] : '',
               'offline_desktop_enabled' => isset($client['offline_desktop_enabled']) ? (string) $client['offline_desktop_enabled'] : '',
               'trial_ends_at' => substr((string) ($client['trial_ends_at'] ?? ''), 0, 10)];
    $set = optms_quota_set($v['values'], $screenFields, $existingColumns);
    $out['changes'] = optms_quota_diff($before, $v['values']);
    /* Nothing moved, so nothing is written — the condition is on the DIFF, not on $set. That distinction
       is the point: a caller that passes the whole form gets a $set full of values even when every one of
       them already matches the row, and issuing an UPDATE anyway means a re-click re-stamps the row and (in
       a table with ON UPDATE CURRENT_TIMESTAMP) fakes an edit that never happened. `written` is returned so
       the test can assert the skip instead of inferring it from an audit row that happens to be absent. */
    if (!$set || !$out['changes']) { $out['ok'] = true; return $out; }

    $parts = [];
    foreach ($set as $col => $val) {
        /* column names come from optms_quota_set()'s own map, never from user input; values are bound */
        $parts[] = "`$col` = ?";
    }
    $st = $master->prepare('UPDATE clients SET ' . implode(', ', $parts) . ' WHERE id = ?');
    $args = array_values($set);
    $args[] = (int) ($client['id'] ?? 0);
    $st->execute($args);
    $out['ok'] = true;
    $out['written'] = true;

    if ($auditFn !== null && $out['changes']) {
        $reason = trim((string) ($v['values']['quota_reason'] ?? ''));
        $auditFn('PLAN_QUOTA_SET', (int) ($client['id'] ?? 0),
            trim((string) ($client['name'] ?? '')) . ': ' . implode(' · ', $out['changes'])
            . ($reason !== '' ? '  (reason: ' . $reason . ')' : ''));
    }
    return $out;
}

} /* OPTMS_PLAN_QUOTA_LOADED */
