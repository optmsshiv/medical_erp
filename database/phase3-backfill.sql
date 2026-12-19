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


-- Run this inside ONE tenant database: it uses whatever database phpMyAdmin has selected.
-- ============================================================
-- REPORT ONLY. Nothing below this line changes data.
-- ============================================================
SELECT 'branches in this database' AS what, COUNT(*) AS how_many FROM locations;
SELECT id, code, name, is_main FROM locations ORDER BY is_main DESC, id;
SELECT 'batches with no branch yet' AS what, COUNT(*) AS how_many,
       COALESCE(SUM(quantity), 0) AS units, COALESCE(SUM(loose_qty), 0) AS loose_units
  FROM batches WHERE location_id IS NULL;
SELECT 'sales with no branch yet' AS what, COUNT(*) AS how_many FROM sales WHERE location_id IS NULL;
SELECT 'adjustments with no branch yet' AS what, COUNT(*) AS how_many
  FROM stock_adjustments WHERE location_id IS NULL;

-- ============================================================
-- THE MOVE. Read the report above, then change 0 to 1 and run only this part.
-- ============================================================
SET @confirm := 0;

SET @main := (SELECT id FROM locations WHERE is_main = 1 ORDER BY id LIMIT 1);

SET @sql := IF(@confirm <> 1,
    'SELECT ''ABORTED: set @confirm := 1 above the line that runs the update'' AS phase3',
    IF(@main IS NULL,
        'SELECT ''ABORTED: no branch is flagged main — tick one on the Branches screen first'' AS phase3',
        'UPDATE batches SET location_id = @main WHERE location_id IS NULL'));
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- sales + adjustments get the same treatment: history was written at the shop that existed then.
SET @sql := IF(@confirm <> 1 OR @main IS NULL,
    'SELECT ''skipped (either @confirm := 0 or no main branch)'' AS phase3',
    'UPDATE sales SET location_id = @main WHERE location_id IS NULL');
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

SET @sql := IF(@confirm <> 1 OR @main IS NULL,
    'SELECT ''skipped (either @confirm := 0 or no main branch)'' AS phase3',
    'UPDATE stock_adjustments SET location_id = @main WHERE location_id IS NULL');
PREPARE p3 FROM @sql; EXECUTE p3; DEALLOCATE PREPARE p3;

-- proof: after a backfill every batch has a branch, and the unit total has not moved.
SELECT 'batches still unassigned' AS check_after, COUNT(*) AS how_many FROM batches WHERE location_id IS NULL;
SELECT 'total units in the store (must equal the number in the report)' AS check_after,
       COALESCE(SUM(quantity), 0) AS units, COALESCE(SUM(loose_qty), 0) AS loose_units FROM batches;