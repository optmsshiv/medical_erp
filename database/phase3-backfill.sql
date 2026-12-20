-- =============================================================================
-- OPTMS · PHASE 3 · give today's stock to the main branch (RUN NOTHING ELSE FIRST) — generated, do not hand-edit
--
-- Regenerate:  php tools/sttest/mkphase3.php
-- Source:      branch-provision/super-admin/actions/_branches.php (sp_phase3_sql / sp_phase3_backfill_sql)
-- Proved on:   the client's own CREATE TABLE text, in tools/sttest/scope.php
--
-- Server is MySQL 5.7.44, which has no ALTER TABLE ... ADD COLUMN IF NOT EXISTS, so every statement
-- below is wrapped in a guard that asks information_schema first. That makes this file safe to run
-- twice and safe on a tenant that is missing one of the tables: it prints what it skipped.
--
-- This one moves rows. It opens with a report, and the UPDATEs refuse to run until @confirm is changed
-- to 1 by hand. If no branch is flagged main it aborts rather than guessing which shop owns the stock.
-- =============================================================================


-- WHERE TO RUN IT: inside the SAME tenant database phase3.sql ran in, not the master. This file
-- UPDATEs rows in users, sales and batches, and those tables exist only inside a tenant database; the
-- master holds the client list. Run on the master it finds no users table, prints that as a line, and
-- changes nothing — but run it on the WRONG tenant and it stamps that tenant's stock onto that tenant's
-- main branch, which is why it asks for @confirm. Check with SELECT DATABASE(); before you click Go.

-- ============================================================
-- REPORT ONLY. Nothing below this line changes data.
-- ============================================================
/* Every query below is guarded the way phase3.sql guards its ALTERs, and for the same reason: this file is
   read by a person in phpMyAdmin who may be about to run it in the wrong database. An unguarded
   `Unknown column 'code'` looks like a bug in the script; a sentence that names the missing thing is an
   instruction. Nothing here depends on the tables existing, and nothing here changes data. */
SET @loc := (SELECT COUNT(*) FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'locations');
SET @locmain := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'locations' AND COLUMN_NAME = 'is_main');
SET @sql := IF(@loc = 0, 'SELECT ''branches in this database'' AS what, 0 AS how_many',
               'SELECT ''branches in this database'' AS what, COUNT(*) AS how_many FROM locations');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF(@loc = 0,
    'SELECT ''no locations table here — open super-admin Clients > Branches and save once, then run phase3.sql'' AS phase3',
    IF(@locmain = 0,
        'SELECT ''locations is the old shape (no is_main/code): save the Branches screen once to repair it, then run this file'' AS phase3',
        'SELECT id, code, name, is_main FROM locations ORDER BY is_main DESC, id'));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id') = 0,
    'SELECT ''skip the report: batches has no location_id — run phase3.sql in THIS database first'' AS phase3',
    IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'loose_qty') = 0,
        'SELECT ''batches with no branch yet'' AS what, COUNT(*) AS how_many, COALESCE(SUM(quantity),0) AS units, 0 AS loose_units FROM batches',
        'SELECT ''batches with no branch yet'' AS what, COUNT(*) AS how_many, COALESCE(SUM(quantity),0) AS units, COALESCE(SUM(loose_qty),0) AS loose_units FROM batches'));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'location_id') = 0,
    'SELECT ''skip the report: sales has no location_id — run phase3.sql in THIS database first'' AS phase3',
    'SELECT ''sales with no branch yet'' AS what, COUNT(*) AS how_many FROM sales WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'location_id') = 0,
    'SELECT ''skip the report: stock_adjustments has no location_id — run phase3.sql in THIS database first'' AS phase3',
    'SELECT ''adjustments with no branch yet'' AS what, COUNT(*) AS how_many FROM stock_adjustments WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3r FROM @sql; EXECUTE p3r; DEALLOCATE PREPARE p3r;

-- ============================================================
-- THE MOVE. Read the report above, then change 0 to 1 and run only this part.
-- ============================================================
/* @confirm and a main branch are not the only preconditions: these tables only get a
   location_id when phase3.sql has been run in THIS database. Without a column check a backfill
   on an un-migrated tenant died with #1054 in the middle of the UPDATEs, after the report had
   already told the reader the column was missing. Each UPDATE now asks the same question. */
SET @confirm := 0;

/* Set via a prepared statement, because on a tenant where phase3.sql has not run (or where locations is the
   old shape) the plain subquery is an error, not an empty result. @main staying NULL is what makes every
   UPDATE below refuse to run, which is the outcome we want: no branch, no stamping. */
SET @main := NULL;
SET @sql := IF(@locmain = 0, 'SELECT NULL INTO @main',
               'SELECT id INTO @main FROM locations WHERE is_main = 1 ORDER BY id LIMIT 1');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3m FROM @sql; EXECUTE p3m; DEALLOCATE PREPARE p3m;

SET @sql := IF(@confirm <> 1,
    'SELECT ''ABORTED: set @confirm := 1 above the line that runs the update'' AS phase3',
    IF(@main IS NULL,
        'SELECT ''ABORTED: no branch is flagged main — tick one on the Branches screen first'' AS phase3',
        IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id') = 0,
            'SELECT ''ABORTED: batches has no location_id — run phase3.sql in THIS database first'' AS phase3',
            'UPDATE batches SET location_id = @main WHERE location_id IS NULL')));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- sales + adjustments get the same treatment: history was written at the shop that existed then.
SET @slq_tbl := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'location_id');
SET @sql := IF(@confirm <> 1 OR @main IS NULL OR @slq_tbl = 0,
    'SELECT ''skipped: set @confirm := 1, flag a main branch, and run phase3.sql in THIS database first'' AS phase3',
    'UPDATE sales SET location_id = @main WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

SET @alq_tbl := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'location_id');
SET @sql := IF(@confirm <> 1 OR @main IS NULL OR @alq_tbl = 0,
    'SELECT ''skipped: set @confirm := 1, flag a main branch, and run phase3.sql in THIS database first'' AS phase3',
    'UPDATE stock_adjustments SET location_id = @main WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- proof: after a backfill every batch has a branch, and the unit total has not moved.
/* Guarded too, so the file is safe to run top-to-bottom in a database it was not meant for: the header
   promises it prints what it skipped rather than throwing, and a proof line that errors is a proof line
   nobody trusts. @loc is recomputed because a reader may select just this part and run it. */
SET @bhasloc := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id');
SET @sql := IF(@bhasloc = 0, 'SELECT ''nothing was moved: batches has no location_id here'' AS check_after',
               'SELECT ''batches still unassigned'' AS check_after, COUNT(*) AS how_many FROM batches WHERE location_id IS NULL');
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3p FROM @sql; EXECUTE p3p; DEALLOCATE PREPARE p3p;
/* This is the proof line of the whole file, and it was the one statement here with no guard:
   `batches.loose_qty` exists only on a tenant that has had the sub-unit column added (bootstrap.php
   guards the same absence in PHP), so on an older tenant this SELECT died with #1054 directly after
   a backfill that had worked. The proof line is the last thing a reader looks at, and a proof line
   that errors is a proof line nobody trusts. Guarded now, like everything else in the file. */
SET @bl := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'location_id');
SET @blq := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'batches' AND COLUMN_NAME = 'loose_qty');
SET @sql := IF(@bl = 0, 'SELECT ''nothing to prove: batches has no location_id in this database'' AS check_after',
            IF(@blq = 0,
               'SELECT ''total units in the store (must equal the number in the report)'' AS check_after, COALESCE(SUM(quantity), 0) AS units, 0 AS loose_units FROM batches',
               'SELECT ''total units in the store (must equal the number in the report)'' AS check_after, COALESCE(SUM(quantity), 0) AS units, COALESCE(SUM(loose_qty), 0) AS loose_units FROM batches'));
SET @sql := IF(@sql IS NULL, 'SELECT CONCAT(''This statement needs the SET line directly above it, run in the same session: '', ''phpMyAdmin Import tab — not one pasted line'') AS read_this_first', @sql);
PREPARE p3q FROM @sql; EXECUTE p3q; DEALLOCATE PREPARE p3q;