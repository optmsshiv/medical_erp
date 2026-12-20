-- =====================================================================================
-- new-client-check.sql   —   run this ONCE against the database of the client you just
--                              created (in phpMyAdmin: select that database first, then
--                              import/run this file). Read-only. Nothing here changes data.
--
-- How to run: queries (1)(2)(3)(3b)(5) are for the CLIENT's database; query (4) is for the MASTER.
-- If you use the mysql CLI add --force, so a missing table (which is itself the bad news) does not
-- stop the rest of the report:   mysql --force -u USER -p CLIENT_DB < new-client-check.sql
--
-- Why: provisioning fixed itself at step 1 (CPANEL_HOST), but the three things that decide
-- whether the new client can actually sign in and see a correct sidebar happen AFTER that —
-- which schema template the server applied (ClientProvisioner.php:62 reads
-- <app root>/database/client-schema/schema.sql, NOT the copy in this workspace), whether the
-- role matrix is the new 46-item one, and whether the subdomain exists in DNS at all.
-- =====================================================================================

-- (1) Did the schema template REALLY apply? ClientProvisioner.php:60 runs the whole file with one
--     $pdo->exec(). If the server still has the pre-repair template this reports a healthy-looking
--     database with almost nothing in it, which is exactly the failure we saw when testing here.
--     EXPECT 40 base tables and 10 views. A number below that means the schema did not apply.
SELECT (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE')  AS base_tables_expect_40,
       (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW')        AS views_expect_10;

-- (2) The role matrix. Must be 230 rows = 5 roles x 46 modules, with 0 NULL role_id.
--     220 means the server applied the OLD template: WhatsApp and Offline Billing have no
--     checkbox there, so no role can be restricted for them. Fix: run tenant-catchup.sql.
SELECT COUNT(*)                                AS matrix_rows_expect_230,
       COUNT(DISTINCT module)                  AS modules_expect_46,
       SUM(module = 'WhatsApp')                AS whatsapp_rows_expect_5,
       SUM(module = 'Offline Billing')         AS offline_billing_rows_expect_5,
       SUM(role_id IS NULL)                    AS rows_missing_role_id_expect_0
    FROM role_permissions;

-- (3) The first admin. ClientProvisioner.php:64-68 writes the literal 'admin', which IS accepted
--     (MenuGate treats any role containing 'admin' as privileged), but roleLabel() echoes it back
--     un-mapped, so Settings can paint the role cell oddly. One line to normalise it:
SELECT id, name, email, role, status,
       CASE WHEN role IN ('admin','owner_admin','Owner / Admin') THEN 'OK - privileged'
            WHEN role = '' THEN 'DANGER - blank role'
            ELSE 'check against roles.slug' END AS verdict
    FROM users;

-- (3b) Blank or unknown roles are the privilege hole we closed in R81. Must return ZERO rows.
SELECT id, role FROM users
    WHERE role IS NULL OR TRIM(role) = ''
       OR (LOWER(TRIM(role)) NOT LIKE '%owner%' AND LOWER(TRIM(role)) NOT LIKE '%admin%'
           AND LOWER(TRIM(role)) NOT IN ('pharmacist','billing clerk','billing_clerk',
                                         'purchase manager','purchase_manager','staff'));

-- (4) Database naming.  ** RUN THIS ONE AGAINST THE MASTER DATABASE, NOT THE CLIENT'S **
--     (clients lives in edrppymy_optms_pharma — see MASTER_DB_NAME in .env; ClientProvisioner.php:84
--     is what writes it.) In phpMyAdmin select that database first. Two things to look at:
--     a) DOUBLE PREFIX - line 61's comment says this host needs the already-prefixed name, the
--        class header says cPanel adds it. If you see edrppymy_edrppymy_..., that comment is wrong
--        and every later client inherits the mistake.
--     b) TRUNCATION COLLISION - db_user is built as edrppymy_u_ + only the first 5 characters of the
--        subdomain (16-char cap). 'sumati' and 'sumati-store' both yield edrppymy_u_sumat.
-- SELECT db_name, db_user, subdomain, status FROM clients ORDER BY id DESC LIMIT 10;
-- (commented out so this file cannot error mid-way on the wrong database — paste it when you are
--  connected to the master db)

-- (5) DNS. CpanelApi only ever calls the Mysql module (create_database / create_user /
--     set_privileges_on_database) - it never calls Subdomain::add, and ClientProvisioner.php:93 only
--     BUILDS the login URL string. So nothing in provisioning created the host record. If the subdomain
--     has no A record the client cannot open https://sub.yourdomain.com at all, however good the
--     database is. Test from the server (not your laptop - a panel/hosts entry can hide this):
--
--       dig +short rx.optms.co.in
--       curl -sS -o /dev/null -w '%{http_code}\n' https://rx.optms.co.in/login.php
--
--     Empty dig output = create the subdomain in cPanel (Domains > Subdomains), or add an A record
--     for *.optms.co.in -> 162.214.80.127 if you want every client to resolve without a step.
