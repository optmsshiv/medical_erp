-- Back up the tenant database. Run once on every tenant database.
ALTER TABLE sales ADD COLUMN prescription_id INT UNSIGNED NULL DEFAULT NULL;
CREATE INDEX idx_sales_prescription_id ON sales (prescription_id);
