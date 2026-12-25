-- Backup first. Run once per tenant after verifying that this table does not already exist.
CREATE TABLE medicine_create_requests (
  request_key CHAR(64) NOT NULL PRIMARY KEY,
  request_fingerprint CHAR(64) NOT NULL,
  medicine_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
