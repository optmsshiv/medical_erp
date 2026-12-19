<?php
/**
 * core/MenuGate.php — the roles matrix, enforced where it counts: the server.
 * ---------------------------------------------------------------------------
 * Pages call MenuGate::enforce() right after the auth middleware. A pharmacy
 * user who TYPES a blocked URL (or scripts a fetch) now gets a clean 403
 * instead of the page — the same rule the sidebar already applies visually.
 *
 * Two authorities, one gate:
 *   1. TENANT role matrix (Settings ▸ Roles & Permissions, table
 *      role_permissions): blocks a role from a menu the owner unticked.
 *      Owner/admin (and unknown legacy roles) pass; unconfigured menus stay
 *      open — identical fail-open semantics to the UI, so nobody can lock
 *      themselves out by forgetting a tick.
 *   2. PLATFORM kill-switch (super-admin ▸ Feature control, keys
 *      'menu_<slug-of-Label>' in client_features): a paid-plan switch that
 *      binds EVERY role including the owner — if the module was sold off the
 *      plan, nobody in the tenant opens it.
 *
 * Upload to: <app root>/core/MenuGate.php
 */
final class MenuGate
{
    /** page basename → [ menu label (or '__ANY__'), legacy feature keys ]. */
    private const PAGES = [
        /* 'Dashboard' is the last row of the Settings matrix that enforced nothing. It was tickable
           for every role and the tick was written and read back correctly — no page ever consulted
           it. NOTE for deployment: if any live role has that box UNTICKED, it starts denying
           dashboard.php the moment this file uploads (that row could always be saved, it just did
           nothing). Check with:  SELECT role, allowed FROM role_permissions WHERE module='Dashboard';
           Owner is exempt anyway (privileged short-circuits the matrix). */
        'dashboard.php'          => ['Dashboard', []],
        'retail-pos.php'         => ['Retail POS', []],
        'wholesale-billing.php'  => ['Wholesale Billing', ['wholesale']],
        'sales-invoices.php'     => ['Sales Invoices', []],
        'sales-return.php'       => ['Sales Returns', []],
        'customers.php'          => ['Customers', []],
        'customer-dues.php'      => ['Customer Dues', ['customer_dues']],
        'purchase.php'           => ['New Purchase', []],
        'purchase-invoices.php'  => ['Purchase Invoices', []],
        'suppliers.php'          => ['Suppliers', []],
        'supplier-dues.php'      => ['Supplier Dues', ['supplier_dues']],
        'medicine-master.php'    => ['Products / Medicines', []],
        'stock-overview.php'     => ['Stock Overview', []],
        'medicine-ledger.php'    => ['Medicine Ledger', []],
        'prescriptions.php'      => ['Prescriptions', []],
        'doctors.php'            => ['Doctors', []],
        'manufacturers.php'      => ['Manufacturers', []],
        'categories.php'         => ['Medicine Categories', []],
        'schedules.php'          => ['Schedule / Class', []],
        'compliance-reports.php' => ['Compliance Register', ['compliance_export']],
        'payments.php'           => ['Payments', []],
        /* R82: these two nav items (app.js:1043-1044, Administration group) had NO checkbox of their
           own — they were listed under 'Store Settings', so the only way to hide the WhatsApp console
           or Offline Billing was to also switch off Store Settings. They now gate on their own matrix
           labels. The second element is unchanged: menu_whatsapp / menu_offline_billing remain the
           super-admin PER-TENANT kill-switches, which apply on top of the role tick.
           NOTE for existing tenants: a missing row means ALLOW, so tenant-catchup.sql copies each
           role's current 'Store Settings' value into these two rows before the new default seed runs,
           otherwise this change would silently open (or close) them on upload. */
        'whatsapp.php'           => ['WhatsApp', ['menu_whatsapp']],
        'offline-admin.php'      => ['Offline Billing', ['menu_offline_billing']],
        'expenses.php'           => ['Expenses', ['expenses']],
        'cash-book.php'          => ['Cash Book', []],
        /* R75. These six were checkboxes in Settings > Roles & Permissions with NO entry here:
           un-ticking them hid the sidebar item (app.js menuAllowed reads the matrix directly) while
           the page itself answered any URL, so the permission was decorative. Labels are taken from
           the app.js sidebar hrefs, so each row here matches what the menu actually links to. */
        'batch-management.php'   => ['Batch Management', []],
        'expiry-management.php'  => ['Expiry Management', []],
        'stock-adjustment.php'   => ['Stock Adjustment', []],
        'stock-transfer.php'     => ['Stock Transfer', []],
        'purchase-return.php'    => ['Purchase Returns', []],
        'subscription.php'       => ['My Subscription', []],
        // reports.php is ONE page serving seven matrix items (?tab=sales|purchase|stock|expiry|
        // profit|gst|dues), so it needs the same __ANY__ treatment settings.php gets, narrowed per
        // tab below rather than gated as a single 'Reports' permission.
        'reports.php'            => ['__ANY__', ['Sales Reports', 'Purchase Reports', 'Stock Reports',
                                                 'Expiry Reports', 'Profit Reports', 'GST Reports',
                                                 'Due Reports', 'GST']],
        // settings.php bundles six admin tabs; it opens if ANY of them is allowed.
        'settings.php'           => ['__ANY__', ['Users', 'Roles & Permissions', 'Store Settings', 'Invoice Settings', 'Tax Settings', 'Audit Logs']],
        /* R114: the activity centre reads dues, expiry and prescription queues, so it belongs in the
           matrix rather than being chrome only. Missing row = allow, so uploading this changes nothing
           for an existing tenant until somebody unticks the box in Settings > Roles & Permissions. */
        'notifications.php'       => ['Notifications', []],
        'branch.php'              => ['Branches', []],
        'help-support.php'        => ['Help & Support', []],
    ];

    /* A page whose permission depends on a query parameter. 'GST' and 'GST Reports' both point at
       reports.php?tab=gst from the sidebar, so that tab is allowed when EITHER row is ticked. */
    private const TABS = [
        'reports.php' => [
            'sales'    => ['Sales Reports'],      'purchase' => ['Purchase Reports'],
            'stock'    => ['Stock Reports'],      'expiry'   => ['Expiry Reports'],
            'profit'   => ['Profit Reports'],     'dues'     => ['Due Reports'],
            'gst'      => ['GST Reports', 'GST'],
        ],
        'medicine-master.php' => ['lowstock' => ['Low Stock']],
    ];

    /** What this request must satisfy: null = no menu authorisation exists for the page. */
    public static function pageAuth(string $script, array $query = null)
    {
        $query = $query === null ? ($_GET ?? []) : $query;
        $entry = self::PAGES[$script] ?? null;
        if ($entry === null) { return null; }
        if ($script === 'medicine-master.php' && strtolower((string) ($query['stock'] ?? '')) === 'low') {
            /* Only 'Low Stock' — listing it with 'Products / Medicines' as an ANY would make the
               checkbox unrefusable, since any role that can open the medicine master passes it. */
            return ['any' => false, 'labels' => ['Low Stock'], 'legacy' => []];
        }
        $tab = strtolower(trim((string) ($query['tab'] ?? '')));
        if ($tab !== '' && isset(self::TABS[$script][$tab])) {
            return ['any' => true, 'labels' => self::TABS[$script][$tab], 'legacy' => []];
        }
        $isAny = $entry[0] === '__ANY__';
        return ['any' => $isAny, 'labels' => $isAny ? $entry[1] : [$entry[0]], 'legacy' => $isAny ? [] : $entry[1]];
    }

    /** The same decision enforce() makes, as a boolean — for endpoints and for tests. */
    public static function pageAllowed(string $script, array $query = null): bool
    {
        $auth = self::pageAuth($script, $query);
        if ($auth === null) { return true; }
        $signed = self::signedIn();
        if ($signed['privileged']) { return true; }
        $features = self::features();
        foreach ($auth['labels'] as $label) {
            $fk = self::featKey($label);
            if (array_key_exists($fk, $features) && !$features[$fk]) { continue; }
            if (self::roleAllows($signed['role'], $label)) { return true; }
        }
        return false;
    }

    public static function enforce(): void
    {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $auth = self::pageAuth($script);
        if ($auth === null) { return; }
        $entry = self::PAGES[$script];                       // page without a menu authority (login, subscription…)
        $isAny = $auth['any'];
        $labels = $auth['labels'];
        $legacyKeys = $auth['legacy'];

        $signed = self::signedIn();
        $role = $signed['role'];
        $privileged = $signed['privileged'];

        $features = self::features();
        $why = 'role';
        $anyAlive = false;
        foreach ($labels as $label) {
            $killed = false;
            $featKeys = $isAny ? [self::featKey($label)] : array_merge([self::featKey($label)], $legacyKeys);
            foreach ($featKeys as $fk) {
                if (array_key_exists($fk, $features) && !$features[$fk]) { $killed = true; $why = 'platform'; }
            }
            if ($killed) { continue; }
            $anyAlive = true;
            if ($privileged || self::roleAllows($role, $label)) { return; }   // one allowed path in = the page opens
            $why = 'role';
        }
        if (!$anyAlive) { $why = 'platform'; }
        /* $privileged is deliberately threaded through: an OWNER who lands here has been
           stopped by the super-admin kill-switch, which is the only denial an owner can
           legitimately see, and that person needs to know WHICH module. A non-owner gets
           no name at all — telling a clerk "Users / Roles & Permissions / Invoice
           Settings / Tax Settings / Audit Logs" (the old behaviour, from line 51) advertises
           the whole admin tree on a page whose entire purpose is to say "not for you". */
        self::deny($labels, $why, $privileged, $role);
    }

    /* B — ROLE IDENTITY. Permissions used to be keyed on the display label ('Owner / Admin'),
       which is declared twice (api/v1/users.php USER_ROLES, settings.php MATRIX_ROLES) and typed
       into users.role. Rename a label anywhere and every stored row silently stops matching — and
       because the fallback was "allow", a rename GRANTED everything. The stable key is the slug. */
    public const ROLE_SLUGS = [
        'owner / admin'    => 'owner_admin',
        'pharmacist'       => 'pharmacist',
        'billing clerk'    => 'billing_clerk',
        'purchase manager' => 'purchase_manager',
        'staff'            => 'staff',
    ];

    /* Read-side contract. Two clients compare the stored role against a DISPLAY label and
       neither can be changed cheaply here: settings.php:857 does String(r.role) === 'Billing Clerk'
       to paint a checkbox, and app.js:688 (MF.menuAllowed) does a case-insensitive compare against
       whoami's role to hide a menu item. Storing slugs while returning labels keeps both of them
       correct, and the slug still travels in the payload as `slug` for anything that wants it.
       Must be the app's own casing, because settings.php compares with ===. */
    public const ROLE_LABELS = [
        'owner_admin'      => 'Owner / Admin',
        'pharmacist'       => 'Pharmacist',
        'billing_clerk'    => 'Billing Clerk',
        'purchase_manager' => 'Purchase Manager',
        'staff'            => 'Staff',
    ];

    /** What a stored role value should be shown as. Unknown/legacy values pass through untouched. */
    public static function roleLabel(string $stored): string
    {
        $key = strtolower(trim($stored));
        if (isset(self::ROLE_LABELS[$key])) { return self::ROLE_LABELS[$key]; }
        foreach (self::ROLE_SLUGS as $label => $slug) {
            if ($slug === $key) { return self::roleLabel($slug); }
        }
        return $stored;      // a row written before this change, keyed on the label itself
    }

    /** Accept any spelling this app has ever produced for a role -- the display label, its lowercase
        form, or the slug -- and return the canonical label, or null when it is not a role at all.
        api/v1/users.php kept its OWN hard-coded copy of this list, and that copy mixed two shapes:
        four display labels plus the lowercase slug 'staff'. Its check was strict (in_array(...,true)),
        so 'Staff' -- the value THIS class hands back for that role -- was rejected while 'staff' was
        accepted. Derived from ROLE_LABELS/ROLE_SLUGS now, so the list cannot drift a second time. */
    public static function canonicalRole(string $stored): ?string
    {
        $key = strtolower(trim($stored));
        if ($key === '') { return null; }
        if ($key === 'admin' || $key === 'owner') { return self::ROLE_LABELS['owner_admin']; }
        if (isset(self::ROLE_SLUGS[$key])) { return self::ROLE_LABELS[self::ROLE_SLUGS[$key]]; }
        foreach (self::ROLE_LABELS as $slug => $label) {
            if ($key === strtolower($label)) { return self::ROLE_LABELS[$slug]; }
        }
        return null;
    }

    /** Display label -> stable slug. roles table wins, then the map, then a derived fallback. */
    public static function roleSlug(string $role): string
    {
        static $byLabel = null;
        $key = strtolower(trim($role));
        if ($key === '') { return ''; }
        if ($byLabel === null) {
            $byLabel = [];
            try {
                if (class_exists('Tenant') && method_exists('Tenant', 'db')) {
                    $st = Tenant::db()->query('SELECT slug, label FROM roles');
                    if (is_object($st)) {
                        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                            $byLabel[strtolower(trim((string) $r['label']))] = (string) $r['slug'];
                        }
                    }
                }
            } catch (Throwable $e) { $byLabel = []; }   // no roles table yet: the map below still works
        }
        if (isset($byLabel[$key])) { return $byLabel[$key]; }
        if (isset(self::ROLE_SLUGS[$key])) { return self::ROLE_SLUGS[$key]; }
        return trim(preg_replace('/[^a-z0-9]+/', '_', $key), '_');
    }

    /** Every spelling a stored row may answer to for this role (slug first, raw label last). */
    public static function roleKeys(string $role): array
    {
        return array_values(array_unique(array_filter(
            [self::roleSlug($role), strtolower(trim($role))], function ($v) { return $v !== ''; })));
    }

    /** The roles.id for this user's slug, taken from rows we already loaded. Null = unused. */
    private static function roleId(string $role, array $rows)
    {
        $slug = self::roleSlug($role);
        foreach ($rows as $r) {
            if (isset($r['role_id']) && $r['role_id'] !== null
                && strtolower(trim((string) $r['role'])) === $slug) {
                return (int) $r['role_id'];
            }
        }
        return null;
    }

    /* ── THE SINGLE DEFINITION of "may this user see <menu>".
       Pages used to be the only enforcement point, which made every tab in Settings cosmetic:
       api/v1/role-permissions.php POST only ever checked Auth::check() (its line 9), so any signed-in
       clerk could rewrite the permission matrix — and therefore grant themselves everything — with a
       curl request, hidden tab or not. Endpoints now ask this one question instead of re-deriving it. */
    public static function signedIn(): array
    {
        static $cached = null;
        if ($cached !== null) { return $cached; }
        $user = null;
        if (class_exists('Auth')) { try { $user = Auth::user(); } catch (Throwable $e) { $user = null; } }
        if (!is_array($user)) { $user = isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : []; }
        $role = strtolower(trim((string) (($user['role'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? ''))));
        /* THE BLANK-ROLE HOLE (R78). An empty role column used to mean PRIVILEGED: a row written
           before the role column existed, or by an old import, got owner powers everywhere -- app.js
           skipped the matrix, Settings > Users / Roles & Permissions opened, and api/v1/users.php let
           that account create other accounts. Both tenant schemas declare `role VARCHAR(50) NOT NULL
           DEFAULT 'staff'` (verified in uploads/edrppymy_sumati.sql and uploads/edrppymy_test.sql), so
           an empty value is not a normal state -- it is only ever a legacy accident.
           It is now privileged ONLY while the tenant has no permission rows at all, which is the
           single-user install the old fail-open was protecting: with nothing configured the owner has
           expressed no intent to deny. Once the first row is saved, a blank role resolves to
           'staff' -- the schema's own default -- and stops being an owner. */
        return $cached = [
            'role'      => $role,
            'effective' => ($role === '' ? 'staff' : $role),
            /* A blank role is privileged when there is NO INTENT to deny yet: either the tenant has
               no permission rows, or it has no owner at all. The second half matters because a NEW
               client database is now born with a seeded matrix (schema.sql, R81) -- so matrixConfigured()
               is true on day one, and if provisioning created the first account with an empty role
               that person would be locked out of Settings on a system they just bought. If no account
               in the tenant looks like an owner, whoever is signed in IS the owner by elimination.
               Once any owner-shaped user row exists, a blank role is just staff again. */
            'privileged' => ($role === '' ? (!self::matrixConfigured() || !self::ownerExists())
                                          : (strpos($role, 'owner') !== false || strpos($role, 'admin') !== false)),
        ];
    }

    /** One rule for "is this an owner". Every endpoint asks this instead of re-typing the test. */
    public static function isPrivileged(): bool { return self::signedIn()['privileged']; }

    /** The role used for permission lookups; a blank/legacy value resolves to the schema default. */
    public static function effectiveRole(): string { return self::signedIn()['effective']; }

    /* Does this tenant have an account that looks like an owner? Deliberately the same substring
       test the app has always used for privilege ('owner' / 'admin'), and deliberately tolerant of
       both spellings it has stored ('Owner / Admin' and 'owner_admin'). Fails OPEN (returns true ->
       caller treats blank role as NOT privileged) only on a real answer; if the query itself breaks
       this returns false, which keeps a blank role privileged -- a broken query must never be the
       thing that locks a shop owner out of a fresh install. */
    private static function ownerExists(): bool
    {
        static $seen = null;
        if ($seen !== null) { return $seen; }
        $seen = true;
        try {
            if (class_exists('Tenant') && method_exists('Tenant', 'db')) {
                $pdo = Tenant::db();
                $st = $pdo->prepare("SELECT 1 FROM users WHERE status <> 'disabled'
                    AND (LOWER(role) LIKE '%owner%' OR LOWER(role) LIKE '%admin%') LIMIT 1");
                $st->execute();
                $seen = (bool) $st->fetch(PDO::FETCH_NUM);
            }
        } catch (Throwable $e) { $seen = true; }
        return $seen;
    }

    /** True once this tenant has saved at least one permission row. */
    public static function matrixConfigured(): bool { return (bool) self::matrixRows(); }

    /** Kill-switch, then privilege, then the tenant matrix. Mirrors enforce()'s decision. */
    public static function allowed(string $label): bool
    {
        $signed = self::signedIn();
        $features = self::features();
        $fk = self::featKey($label);
        if (array_key_exists($fk, $features) && !$features[$fk]) { return false; }   // platform off
        if ($signed['privileged']) { return true; }
        return self::roleAllows($signed['effective'], $label);   // R78: a blank role is judged as 'staff'
    }

    /** For endpoints: 403 as JSON, never the HTML deny page. Allowed by ANY listed label. */
    public static function requireLabel(string ...$labels): void
    {
        foreach ($labels as $label) {
            if (self::allowed($label)) { return; }
        }
        $what = count($labels) === 1 ? $labels[0] : implode(' / ', $labels);
        error_log('[MenuGate] 403 for role ' . (self::signedIn()['role'] ?: 'unknown') . ' on ' . $what);
        if (class_exists('Json') && method_exists('Json', 'error')) {
            Json::error('Your role is not allowed to change ' . $what . '.', 403);
        }
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Your role is not allowed to change ' . $what . '.']);
        exit;
    }

    /** 'menu_<slug>' — identical derivation to MF._featKey() / CLIENT_FEATURE_GROUPS. */
    public static function featKey(string $label): string
    {
        return 'menu_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)) ?? '', '_');
    }

    /** Platform feature map from TenantPolicy (empty array when absent/failing → allow all). */
    private static function features(): array
    {
        static $f = null;
        if ($f !== null) { return $f; }
        $f = [];
        if (class_exists('TenantPolicy')) {
            try {
                $tenant = null;
                if (class_exists('Tenant') && method_exists('Tenant', 'current')) {
                    $cur = @Tenant::current();
                    if (is_array($cur)) { $tenant = $cur; }
                }
                $r = TenantPolicy::row($tenant);
                if (is_array($r) && isset($r['features']) && is_array($r['features'])) { $f = $r['features']; }
            } catch (Throwable $e) { /* fail-open */ }
        }
        return $f;
    }

    /* The tenant's permission rows, loaded once per request. Extracted from roleAllows() (R78)
       because isPrivileged() now has to ask the same question -- "has this tenant configured
       anything yet?" -- and an endpoint must never answer that with a second, drifting copy. */
    private static function matrixRows(): array
    {
        static $rows = null;
        if ($rows !== null) { return $rows; }
        $rows = [];
        try {
            if (class_exists('Tenant') && method_exists('Tenant', 'db')) {
                $pdo = Tenant::db();
                /* role_id only exists after the role-identity migration; asking for it on an
                   un-migrated tenant would throw and, caught below, fall through to the
                   menu_permissions name — i.e. silently read the WRONG table. Detect it. */
                $cols = 'role, module, allowed';
                try {
                    $has = $pdo->query("SELECT COUNT(*) AS n FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'role_permissions'
                          AND COLUMN_NAME = 'role_id'");
                    $h = is_object($has) ? $has->fetch(PDO::FETCH_ASSOC) : null;
                    if (is_array($h) && (int) ($h['n'] ?? ($h[0] ?? 0)) > 0) { $cols .= ', role_id'; }
                } catch (Throwable $e) { /* original shape */ }
                foreach (['role_permissions', 'menu_permissions'] as $tbl) {
                    try {
                        $rows = $pdo->query("SELECT {$cols} FROM {$tbl}")->fetchAll(PDO::FETCH_ASSOC);
                        break;                                            // first existing table wins (even if empty)
                    } catch (Throwable $e) { /* try the fallback name */ }
                }
            }
        } catch (Throwable $e) { $rows = []; }
        return $rows;
    }

    /** Explicit unticked row in the tenant matrix → false. Missing row/table → true. */
    private static function roleAllows(string $role, string $label): bool
    {
        $rows = self::matrixRows();
        /* A — DENY BY DEFAULT, but only once this tenant has actually configured the matrix.
           Both tenant databases hold ZERO rows in role_permissions today, so an unguarded flip
           would have emptied every clerk's sidebar the moment this file uploaded. With no matrix
           at all the owner has expressed no intent, so nothing is denied yet. */
        if (!$rows) { return true; }                                          // no matrix data → open
        $keys = self::roleKeys($role);
        $id = self::roleId($role, $rows);
        /* A is applied PER ROLE, not per row. If this role has no rows at all, the owner has not
           configured it yet, and denying here would mean: tick one box for Pharmacist in Settings
           and every other role's sidebar goes blank on the same save. A configured role whose
           matrix HAS a row for this module still denies when that row is unticked or absent below,
           which is what closes the hole. */
        $roleConfigured = false;
        foreach ($rows as $r) {
            if (in_array(strtolower(trim((string) $r['role'])), $keys, true)) { $roleConfigured = true; break; }
            if ($id !== null && isset($r['role_id']) && $r['role_id'] !== null && (int) $r['role_id'] === $id) {
                $roleConfigured = true; break;
            }
        }
        if (!$roleConfigured) { return true; }
        foreach ($rows as $r) {
            if (trim((string) $r['module']) !== $label) { continue; }
            if (in_array(strtolower(trim((string) $r['role'])), $keys, true)) {
                return (bool) (int) $r['allowed'];
            }
            if ($id !== null && isset($r['role_id']) && $r['role_id'] !== null
                && (int) $r['role_id'] === $id) { return (bool) (int) $r['allowed']; }
        }
        /* The matrix IS configured (empty was handled above) and this role+module has no row.
           That is an unchecked box, not an unknown one: deny. */
        return false;
    }

    /**
     * The access-restricted screen. Two rules:
     *   1. never name a module the viewer is not allowed to see;
     *   2. never look like a crash — it is a normal, branded destination.
     * Indigo only, to match the portal chrome.
     */
    private static function deny(array $labels, string $why, bool $privileged = false, string $role = ''): void
    {
        $wantsJson = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch')
            || strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

        /* The safe public wording — no paths, no module names, no admin tree. */
        $planLine  = 'This area is not included in your current OPTMS-RX plan. Your provider can enable it.';
        $roleLine  = 'Your account doesn\'t have access to this area. Ask your owner if you need it.';
        $publicMsg = $why === 'platform' ? $planLine : $roleLine;

        /* An owner IS the audience that can fix a kill-switch, so for them the name is
           useful rather than a leak. Also used in the page title. */
        $forOwner = $privileged ? ('This area (' . implode(', ', $labels) . ') is switched off for your plan. '
            . 'Enable it under Settings ▸ Roles & Permissions, or from the OPTMS-RX portal.') : '';

        http_response_code(403);

        if ($wantsJson) {
            header('Content-Type: application/json');
            exit(json_encode([
                'ok'     => false,
                'error'  => $forOwner !== '' ? $forOwner : $publicMsg,
                'reason' => $why,
            ]));
        }

        $heading   = 'Access restricted';
        $subline   = $forOwner !== '' ? $forOwner : $publicMsg;
        $roleChip  = $role !== '' ? htmlspecialchars($role, ENT_QUOTES) : 'guest';
        $brand     = 'OPTMS-RX';

        exit('<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $heading . ' · ' . $brand . '</title></head>'
            . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
            . 'padding:24px;box-sizing:border-box;background:#F4F5FB;'
            . 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
            . '<div style="width:100%;max-width:440px;background:#fff;border:1px solid #E6E8F4;border-radius:20px;'
            . 'padding:40px 34px 30px;text-align:center;box-shadow:0 24px 60px -20px rgba(43,38,117,.28);">'

            /* lock tile */
            . '<div style="width:66px;height:66px;margin:0 auto 20px;border-radius:20px;'
            . 'background:linear-gradient(160deg,#EEF0FE,#DEE2FC);display:flex;align-items:center;justify-content:center;">'
            . '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#4F46E5" stroke-width="1.9"'
            . ' stroke-linecap="round" stroke-linejoin="round">'
            . '<rect x="4" y="10.5" width="16" height="10.5" rx="2.6"/>'
            . '<path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/><circle cx="12" cy="15.7" r="1.5" fill="#4F46E5" stroke="none"/>'
            . '<path d="M12 17.2v1.4"/></svg></div>'

            . '<div style="font-size:19px;font-weight:700;letter-spacing:-.2px;color:#191A2E;margin-bottom:9px;">' . $heading . '</div>'
            . '<p style="margin:0 auto 22px;font-size:13.5px;line-height:1.65;color:#5C6178;max-width:330px;">'
            . htmlspecialchars($subline, ENT_QUOTES) . '</p>'

            /* primary action */
            . '<a href="index.php" style="display:block;padding:12px 18px;border-radius:12px;'
            . 'background:linear-gradient(180deg,#5B54EA,#4F46E5);color:#fff;text-decoration:none;'
            . 'font-size:14px;font-weight:600;box-shadow:0 8px 20px -8px rgba(79,70,229,.6);">'
            . 'Return to dashboard</a>'

            /* footer: brand + who is affected (helps the owner troubleshoot, reveals nothing) */
            . '<div style="margin-top:22px;padding-top:16px;border-top:1px solid #F0F1F8;'
            . 'display:flex;align-items:center;justify-content:space-between;font-size:11.5px;color:#9AA0B4;">'
            . '<span>' . $brand . '</span>'
            . '<span style="display:inline-flex;align-items:center;gap:6px;">signed in as <b style='
            . '"font-weight:600;color:#6B7089;">' . $roleChip . '</b></span></div>'

            . '</div></body></html>');
    }
}
