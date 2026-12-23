-- Create the existing audit ledger only if it does not already exist.
CREATE TABLE IF NOT EXISTS sale_audit (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 invoice_no VARCHAR(60) NOT NULL,
 event VARCHAR(40) NOT NULL,
 detail TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_event (event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Run once in each tenant database after backing up. InnoDB is required.
-- sale_id links this snapshot to the sale without altering existing records.
CREATE TABLE rx_capture_context (
 sale_id INT UNSIGNED NOT NULL PRIMARY KEY,
 customer_name VARCHAR(150) NOT NULL DEFAULT '',
 customer_phone VARCHAR(32) NOT NULL DEFAULT '',
 doctor_id INT UNSIGNED NULL,
 doctor_name VARCHAR(150) NOT NULL DEFAULT '',
 cashier_name VARCHAR(150) NOT NULL DEFAULT '',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
