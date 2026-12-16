-- 2026_10_05_generic_groups.sql
-- WHY: api/v1/bootstrap.php joins `generic_groups` and reads `medicines.generic_group_id`, and
-- api/v1/medicines.php + api/v1/refresh.php reference it too — but NO file in this repo creates
-- either the table or the column (checked: api/v1/*.php, core/, database/migrations/*, super-admin/).
-- On a database that predates the feature, or a new tenant provisioned from an older template,
-- `$pdo->query(...)` returns false and the very next `->fetchAll()` is a FATAL
-- ("Call to a member function fetchAll() on false") -> bare HTTP 500 on bootstrap.php.
-- Symptom seen live: a brand-new client signed in and got "OFFLINE - no offline ticket on this
-- machine yet - sign in once with internet" while their connection was fine.
--
-- This migration is idempotent: safe to run twice, and safe on a tenant that already has them.
-- Run it against EACH tenant database (the same way the other dated migrations are applied).
--
-- NOT EXECUTED HERE: this sandbox has no MySQL/MariaDB binary, so this file is syntax-patterned
-- against the other migrations in this folder but has not been run against your server.

CREATE TABLE IF NOT EXISTS generic_groups (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(190) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_generic_groups_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add the FK-ish column only if it is absent (MySQL has no ADD COLUMN IF NOT EXISTS).
SET @bf_has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'medicines'
      AND COLUMN_NAME  = 'generic_group_id'
);
SET @bf_sql := IF(@bf_has_col = 0,
    'ALTER TABLE medicines ADD COLUMN generic_group_id INT NULL',
    'SELECT ''medicines.generic_group_id already present'' AS note');
PREPARE bf_stmt FROM @bf_sql;
EXECUTE bf_stmt;
DEALLOCATE PREPARE bf_stmt;

-- Index for the join, again only when missing.
SET @bf_has_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'medicines'
      AND INDEX_NAME   = 'idx_medicines_generic_group'
);
SET @bf_sql2 := IF(@bf_has_idx = 0,
    'ALTER TABLE medicines ADD INDEX idx_medicines_generic_group (generic_group_id)',
    'SELECT ''index already present'' AS note');
PREPARE bf_stmt2 FROM @bf_sql2;
EXECUTE bf_stmt2;
DEALLOCATE PREPARE bf_stmt2;
