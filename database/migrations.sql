-- Back up the tenant database first. Run once in EACH tenant database.
-- These fields are absent from the customer schema supplied on 22 Dec 2026.
ALTER TABLE customers
  ADD COLUMN trade_name VARCHAR(150) NULL,
  ADD COLUMN alternate_phone VARCHAR(20) NULL,
  ADD COLUMN email VARCHAR(150) NULL,
  ADD COLUMN dl_20b_expiry DATE NULL,
  ADD COLUMN dl_21b_no VARCHAR(50) NULL,
  ADD COLUMN dl_21b_expiry DATE NULL,
  ADD COLUMN fssai_no VARCHAR(14) NULL,
  ADD COLUMN pan VARCHAR(10) NULL,
  ADD COLUMN city VARCHAR(100) NULL,
  ADD COLUMN supply_state VARCHAR(2) NULL,
  ADD COLUMN pin_code VARCHAR(6) NULL,
  ADD COLUMN shipping_address VARCHAR(255) NULL,
  ADD COLUMN shipping_same TINYINT(1) NULL;
