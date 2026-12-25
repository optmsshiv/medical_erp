-- BACK UP FIRST. Run the duplicate-check query in DEPLOYMENT-NOTES.txt.
-- Resolve duplicates with a pharmacist/admin; never delete barcodes automatically.
-- Verify there is not already a single-column UNIQUE index on barcode.
-- Then run ONCE per tenant during a maintenance window:
ALTER TABLE medicines ADD UNIQUE KEY uq_medicines_barcode (barcode);
