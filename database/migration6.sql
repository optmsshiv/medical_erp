-- STAGING ONLY. DBA: review all statements and existing triggers first; take a verified backup.
-- Assumes the exact medicines schema supplied (InnoDB, INT UNSIGNED id).
-- MySQL DDL auto-commits. Do not run partially or blindly rerun.
ALTER TABLE medicines ADD COLUMN substitute_revision BIGINT UNSIGNED NOT NULL DEFAULT 0;

-- This trigger makes changes permanent for approval purposes even if details are later reverted.
-- Check existing BEFORE UPDATE triggers and MySQL version/ordering before installing.
DELIMITER //
CREATE TRIGGER medicines_substitute_revision_bu BEFORE UPDATE ON medicines FOR EACH ROW
BEGIN
  IF NOT (BINARY NEW.name <=> BINARY OLD.name) OR NOT (BINARY NEW.brand_ref <=> BINARY OLD.brand_ref) OR NOT (BINARY NEW.brand_name <=> BINARY OLD.brand_name)
    OR NOT (BINARY NEW.generic_name <=> BINARY OLD.generic_name)
    OR NOT (BINARY NEW.composition <=> BINARY OLD.composition) OR NOT (BINARY NEW.generic_group <=> BINARY OLD.generic_group)
    OR NOT (NEW.generic_group_id <=> OLD.generic_group_id)
    OR NOT (BINARY NEW.dosage_form <=> BINARY OLD.dosage_form) OR NOT (BINARY NEW.unit <=> BINARY OLD.unit)
    OR NOT (BINARY NEW.pack_size <=> BINARY OLD.pack_size) OR NOT (NEW.pack_qty <=> OLD.pack_qty)
    OR NOT (BINARY NEW.sub_unit <=> BINARY OLD.sub_unit) OR NOT (NEW.allow_loose_sale <=> OLD.allow_loose_sale)
    OR NOT (BINARY NEW.schedule_class <=> BINARY OLD.schedule_class) OR NOT (NEW.schedule_id <=> OLD.schedule_id) OR NOT (NEW.class_id <=> OLD.class_id)
    OR NOT (NEW.rx_required <=> OLD.rx_required)
    OR NOT (BINARY NEW.status <=> BINARY OLD.status) THEN
      SET NEW.substitute_revision = OLD.substitute_revision + 1;
  ELSE
      SET NEW.substitute_revision = OLD.substitute_revision;
  END IF;
END//
DELIMITER ;

CREATE TABLE medicine_substitute_links (
 source_id INT UNSIGNED NOT NULL, target_id INT UNSIGNED NOT NULL,
 source_hash CHAR(64) NOT NULL, target_hash CHAR(64) NOT NULL,
 approval_event_id BIGINT UNSIGNED NOT NULL, approved_by BIGINT UNSIGNED NOT NULL, approved_name VARCHAR(150) NOT NULL,
 approved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(source_id,target_id), KEY target_lookup(target_id),
 CONSTRAINT sub_source_fk FOREIGN KEY(source_id) REFERENCES medicines(id) ON DELETE CASCADE,
 CONSTRAINT sub_target_fk FOREIGN KEY(target_id) REFERENCES medicines(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE medicine_substitute_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 source_id INT UNSIGNED NOT NULL, target_id INT UNSIGNED NOT NULL,
 event VARCHAR(20) NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
 actor_name VARCHAR(150) NOT NULL, source_hash CHAR(64) NOT NULL, target_hash CHAR(64) NOT NULL,
 source_snapshot TEXT NOT NULL, target_snapshot TEXT NOT NULL,
 link_event_id BIGINT UNSIGNED NULL, sale_id BIGINT UNSIGNED NULL,
 customer_id BIGINT UNSIGNED NULL, doctor_id BIGINT UNSIGNED NULL, prescription_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY source_event (source_id,id), KEY target_event(target_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
