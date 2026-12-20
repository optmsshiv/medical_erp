-- =============================================================================
-- OPTMS-RX · R120 · PLAN & QUOTAS — run ONCE against the MASTER database
--
--   mysql -u root -p optms_master < database/2026_12_20_plan_quota.sql
--   (in phpMyAdmin: select the database that holds `clients` FIRST, then the SQL tab,
--    then run SELECT DATABASE(); and read it back before you paste anything.)
--
-- WHICH DATABASE: the MASTER. This is the opposite of phase3.sql / phase3-backfill.sql,
-- which run inside one TENANT database. `clients` lives in the master; the master has no
-- sales/batches/locations. Running this file in a tenant database adds three columns to a
-- table that does not exist there, which the guards below report as a sentence instead of
-- pretending to succeed.
--
-- Idempotent in their house style (the same guarded PREPARE/EXECUTE shape as
-- 2026_10_20_super_admin_control.sql): MySQL 5.7 has no ALTER TABLE ... ADD COLUMN IF NOT
-- EXISTS, so every statement asks information_schema first. Safe to run twice.
--
-- WHAT IT DELIBERATELY DOES NOT DO
--   * It does not add `plan_code`. `clients.plan` is already the column the billing engine
--     reads (actions/billing-action.php:76) and plan codes are already DATA in
--     `billing_plans` (code, price, active), read by planPrices() in actions/_lib.php:200.
--     A second vocabulary column would leave new tiers with no billing_plans row, so
--     billing-action.php:79 would skip them with "plan 'x' has price ₹0" and invoices would
--     silently stop. New tiers = new billing_plans rows (the portal edits those prices).
--   * It does not add an offline-desktop feature flag to `client_features`. Both are fine;
--     the request was for a column on `clients`, so the column is authoritative and the
--     features matrix is left alone rather than having two switches for one thing.
-- =============================================================================

SET @db := DATABASE();

-- ---------------------------------------------------------------- guard: right database?
/* If `clients` is not here, stop saying so instead of failing on the first ALTER. Nothing below
   touches data outside `clients`, so a run in the wrong database is inert either way — but an
   admin deserves to be told, in one line, rather than reading eight skipped statements. */
SET @has_clients := (SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clients');
SET @sql := IF(@has_clients = 0,
    'SELECT ''WRONG DATABASE: no clients table here — run this file in the MASTER, the database that holds clients'' AS phase_r120',
    'SELECT ''right database: clients is here'' AS phase_r120');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------- clients.billing_cycle
/* VARCHAR(16), not ENUM, on purpose: `plan` and `status` on this table are already VARCHAR and the
   allowed values are enforced in PHP (actions/_plan_quota.php), so adding a cadence later is an
   insert in one validator instead of an ALTER on a live table. The set is monthly | quarterly |
   annual — `trial` is deliberately NOT one of them. Trial is a plan (clients.plan='trial') and a
   status (clients.status='trial'); a cycle called 'trial' would mean "bill them how?" */
/* Every guard below asks TWO questions, not one. The first version of this file asked only
   "is the column missing" — and in a tenant database the answer is always yes, so it ran an ALTER
   against a table that is not there and threw ERROR 1146 at line 54 after printing a sentence that
   said it was skipping. Found by running the shipped file in the wrong database, which is the only
   way to find it. */
SET @has_cycle := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'billing_cycle');
SET @sql := IF(@has_clients = 0, 'SELECT ''skip: no clients table in this database — this file runs in the MASTER'' AS r120',
    IF(@has_cycle = 0,
        'ALTER TABLE clients ADD COLUMN billing_cycle VARCHAR(16) NOT NULL DEFAULT ''monthly'' AFTER plan',
        'SELECT ''skip: clients.billing_cycle already exists'' AS r120'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------- clients.max_branches
/* DEFAULT 1, as decided. Read the REPORT at the bottom of this file before you enforce it: any
   tenant that already has more branches than 1 is now over its own cap. That is not a broken
   state — the app is written to refuse only NEW branches past the cap and to keep letting you
   EDIT branches you already have (sp_branch_post() in super-admin/actions/_branches.php).
   Raise the cap on those clients and the refusals stop. */
SET @has_maxb := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'max_branches');
SET @sql := IF(@has_clients = 0, 'SELECT ''skip: no clients table in this database — this file runs in the MASTER'' AS r120',
    IF(@has_maxb = 0,
        'ALTER TABLE clients ADD COLUMN max_branches INT UNSIGNED NOT NULL DEFAULT 1 AFTER billing_cycle',
        'SELECT ''skip: clients.max_branches already exists'' AS r120'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------- clients.offline_desktop_enabled
/* 0 = off until you switch it on, as decided. Worth knowing what that choice costs:
   core/TenantPolicy.php is fail-open by design — an unknown feature answers "allowed" so a control
   plane outage can never lock a pharmacy out mid-sale. A column defaulting to 0 is fail-CLOSED by
   construction. R120 therefore reads it as an explicit desktop entitlement and treats "column
   missing" as allowed, so the one deliberate switch does not turn into an accidental kill switch
   the day the master is unreachable. See optmsOfflineDesktop() in core/TenantPolicy.php. */
SET @has_off := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'offline_desktop_enabled');
SET @sql := IF(@has_clients = 0, 'SELECT ''skip: no clients table in this database — this file runs in the MASTER'' AS r120',
    IF(@has_off = 0,
        'ALTER TABLE clients ADD COLUMN offline_desktop_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER max_branches',
        'SELECT ''skip: clients.offline_desktop_enabled already exists'' AS r120'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------- seed: do not change how anyone is billed
/* THE BEHAVIOUR-PRESERVING LINE. Today the invoice period comes from the plan:
   billing-action.php:80 makes an annual plan a Jan 1 → Dec 31 invoice and anything else a calendar
   month. Once billing_cycle is the thing the engine reads, every existing `annual` client must be
   seeded to 'annual' or the migration would quietly convert them to 12 monthly invoices.
   Rerunnable: it only ever writes the value the row already implies. */
SET @sql := IF(@has_clients = 1 AND @has_cycle = 0,
    'UPDATE clients SET billing_cycle = ''annual'' WHERE plan = ''annual''',
    'SELECT ''skip: seeding already applied on an earlier run (or no clients table)'' AS r120');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

/* Heal anything that is not one of the three words (a hand-edited row, a value from a rolled-back
   attempt). If it finds rows, it prints them first — the UPDATE below does not swallow evidence. */
SET @sql := IF(@has_clients = 1,
    'SELECT id, name, plan, billing_cycle AS bad_cycle FROM clients WHERE billing_cycle NOT IN (''monthly'',''quarterly'',''annual'')',
    'SELECT ''skip: no clients table'' AS r120');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@has_clients = 1,
    'UPDATE clients SET billing_cycle = ''monthly'' WHERE billing_cycle NOT IN (''monthly'',''quarterly'',''annual'')',
    'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------- sanity ceiling note
/* SP_MAX_BRANCHES (super-admin/actions/_branches.php:61) is 25 and stays the hard ceiling: no
   value stored here can let a client past it. That is why max_branches is INT UNSIGNED with no
   CHECK — MySQL 5.7 parses CHECK on InnoDB and ignores it, so the ceiling lives in PHP where it
   is actually enforced and tested. */
SET @sql := IF(@has_clients = 0 OR @has_maxb = 0, 'SELECT 1',
    'SELECT ''max_branches is a per-client cap; SP_MAX_BRANCHES (25) remains the hard ceiling'' AS r120');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- =============================================================================
-- REPORT — read this before you enforce quotas on a client that already has branches.
-- =============================================================================
SET @sql := IF(@has_clients = 0, 'SELECT ''no clients table in this database'' AS r120',
    'SELECT plan, billing_cycle, COUNT(*) AS clients FROM clients GROUP BY plan, billing_cycle ORDER BY plan');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@has_clients = 0, 'SELECT ''no clients table in this database'' AS r120',
    'SELECT COUNT(*) AS clients_defaulted_to_1_branch FROM clients WHERE max_branches = 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@has_clients = 0, 'SELECT ''no clients table in this database'' AS r120',
    'SELECT COUNT(*) AS offline_desktop_enabled FROM clients WHERE offline_desktop_enabled = 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

/* Which plan values will the validator accept, and which of them can actually be billed?
   A tier with no billing_plans row (or price 0) is accepted by the form and skipped by the
   invoice engine — that mismatch is the whole reason R120 keeps one plan column. */
SET @has_bp := (SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_plans');
SET @sql := IF(@has_bp = 0, 'SELECT ''billing_plans not created yet — run 2026_10_20_billing.sql'' AS r120',
    'SELECT code, price, active, IF(price > 0, ''billable'', ''NOT BILLABLE — engine skips it'') AS note FROM billing_plans ORDER BY sort_order, code');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

/* The over-cap list cannot be produced by SQL: a client''s branches live in that client''s OWN database
   (its `locations` table), and a migration cannot reach N unknown databases with N unknown credentials.
   R120 shows it where the tenant credentials already are — super-admin/client-branches.php prints an
   amber "at the plan limit" or red "cap below reality" banner with the real count, and that count comes
   from the tenant itself. There is no report in this file that pretends to know it. */
SELECT 'done. Open super-admin/client-branches.php for each tenant: it shows X of N branches from the tenant database, and warns where the cap is below reality.' AS r120;
