-- Optms Rx — role identity (option B), then the precondition for deny-by-default (option A).
-- REVISION 2. Revision 1 failed on the user's server with
--   #1267 - Illegal mix of collations (utf8mb4_general_ci,IMPLICIT) and (utf8mb4_unicode_ci,IMPLICIT)
-- because it created `roles` and `rp_map` with an EXPLICIT utf8mb4_unicode_ci while
-- role_permissions inherits the server default (utf8mb4_general_ci). Their dumps declare only
-- "DEFAULT CHARSET=utf8mb4" with no COLLATE, so no collation should be assumed here: it is now
-- READ FROM THE TENANT and every new object is created with that same collation.
--
-- WHY THIS MIGRATION EXISTS. role_permissions keyed permissions on the DISPLAY LABEL
-- ('Owner / Admin', 'Billing Clerk'). That label is declared twice (api/v1/users.php:17 USER_ROLES,
-- settings.php:832 MATRIX_ROLES) and typed into users.role. Rename it anywhere and every stored row
-- stops matching core/MenuGate.php, which used to return true for "no row" — so a rename silently
-- GRANTED the role everything, including the 25 pages MenuGate::PAGES controls.
--
-- Run against EACH tenant database, BEFORE the two PHP files. Safe to re-run from the top, and
-- specifically safe to re-run now: a partial first attempt leaves `roles` and the `role_id` column
-- behind, and step 1 below realigns that table's collation before anything compares against it.
--
-- NOT EXECUTED HERE: this sandbox has no mysql/mariadb binary and apt is permission-denied, so this
-- file is still unrun against MySQL. It is, however, written against the failure your server
-- reported rather than a collation I picked.

SET @db = DATABASE();

-- 0. the collation this tenant's permission rows actually use -----------------
SET @rpcol = COALESCE((SELECT C.COLLATION_NAME FROM information_schema.COLUMNS C
        WHERE C.TABLE_SCHEMA = @db AND C.TABLE_NAME = 'role_permissions'
          AND C.COLUMN_NAME = 'role' AND C.COLLATION_NAME IS NOT NULL),
    'utf8mb4_general_ci');

-- 1. the identity table, in THAT collation ----------------------------------
SET @sql = CONCAT('CREATE TABLE IF NOT EXISTS `roles` (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug       VARCHAR(50)  NOT NULL,
    label      VARCHAR(100) NOT NULL,
    system     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_roles_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=', @rpcol);
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Revision-1 leftovers: if `roles` was created as utf8mb4_unicode_ci, bring it in line before any
-- join compares it against role_permissions. Only runs when it actually differs.
SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'slug'
          AND COLLATION_NAME <> @rpcol),
    CONCAT('ALTER TABLE `roles` CONVERT TO CHARACTER SET utf8mb4 COLLATE ', @rpcol), 'SELECT 1'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- The five roles the app knows today (api/v1/users.php:17 USER_ROLES). Re-running only refreshes
-- labels; the slug — the thing permissions point at — never changes.
INSERT INTO roles (slug, label, system) VALUES
    ('owner_admin',     'Owner / Admin',    1),
    ('pharmacist',      'Pharmacist',       0),
    ('billing_clerk',   'Billing Clerk',    0),
    ('purchase_manager','Purchase Manager', 0),
    ('staff',           'Staff',            0)
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- 2. role_permissions gains role_id ----------------------------------------
SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db
    AND TABLE_NAME='role_permissions' AND COLUMN_NAME='role_id'), 'SELECT 1',
    'ALTER TABLE `role_permissions` ADD COLUMN `role_id` INT UNSIGNED NULL'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = (SELECT IF(EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db
    AND TABLE_NAME='role_permissions' AND INDEX_NAME='idx_rp_role_id'), 'SELECT 1',
    'ALTER TABLE `role_permissions` ADD INDEX `idx_rp_role_id` (`role_id`)'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3. convert rows spelled as labels into slugs ------------------------------
-- Temp table built in the SAME collation (that is what #1267 was). Two passes because the unique
-- key is (role, module): a tenant holding BOTH spellings of one module would collide on UPDATE, so
-- the older label row is deleted first, and the <> guard keeps an already-slugged row from
-- deleting itself.
SET @sql = CONCAT('CREATE TEMPORARY TABLE `rp_map` (
    label VARCHAR(100) NOT NULL,
    slug  VARCHAR(50)  NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=', @rpcol);
DROP TEMPORARY TABLE IF EXISTS rp_map;
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO rp_map (label, slug) VALUES
    ('Owner / Admin','owner_admin'), ('Pharmacist','pharmacist'), ('Billing Clerk','billing_clerk'),
    ('Purchase Manager','purchase_manager'), ('Staff','staff'), ('staff','staff');

DELETE rp FROM role_permissions rp
    JOIN rp_map m ON LOWER(TRIM(rp.role)) = LOWER(m.label)
    JOIN role_permissions s ON s.module = rp.module AND LOWER(s.role) = LOWER(m.slug)
    WHERE LOWER(TRIM(rp.role)) <> LOWER(m.slug);

UPDATE role_permissions rp
    JOIN rp_map m ON LOWER(TRIM(rp.role)) = LOWER(m.label)
    SET rp.role = m.slug;

DROP TEMPORARY TABLE IF EXISTS rp_map;

-- 4. point the rows at the identity ----------------------------------------
UPDATE role_permissions rp JOIN roles r ON r.slug = rp.role SET rp.role_id = r.id;

-- 5. A — the precondition. 'staff' is the schema default (schema.sql:18
--    `role VARCHAR(50) NOT NULL DEFAULT 'staff'`) and the api default
--    (api/v1/users.php:195 `$input['role'] ?? 'staff'`), but it is NOT in settings.php:832
--    MATRIX_ROLES, so the owner cannot configure it. With deny-by-default live, an unconfigurable
--    role is a locked-out role. Seed permissive staff rows ONLY if the tenant has already expressed
--    intent (role_permissions non-empty); otherwise leave the table empty so enforcement keeps
--    allowing until the owner actually saves a matrix.
INSERT INTO role_permissions (role, module, allowed, role_id)
SELECT 'staff', r.module, 1, rr.id
FROM (SELECT DISTINCT module FROM role_permissions) r
JOIN roles rr ON rr.slug = 'staff'
WHERE (SELECT COUNT(*) FROM role_permissions WHERE LOWER(TRIM(role)) = 'staff') = 0
  AND (SELECT COUNT(*) FROM role_permissions) > 0
ON DUPLICATE KEY UPDATE allowed = allowed;

-- 6. verify ---------------------------------------------------------------
-- (a) must report the SAME collation in both columns; if it does not, a #1267 is still possible
SELECT @rpcol AS role_permissions_role,
       (SELECT COLLATION_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'slug') AS roles_slug;

-- (b) must return 0 rows: no permission row may still be keyed on a display label
SELECT rp.role, rp.module FROM role_permissions rp
LEFT JOIN roles r ON r.slug = rp.role
WHERE rp.role IS NOT NULL AND r.slug IS NULL;

-- (c) must return 0 rows: every row must carry its identity
SELECT id, role, module FROM role_permissions WHERE role_id IS NULL;
