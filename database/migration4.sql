-- Backup first. Run ONCE per tenant after checking that the columns do not already exist.
ALTER TABLE sales ADD COLUMN tax_origin_state CHAR(2) NULL, ADD COLUMN tax_supply_state CHAR(2) NULL;
