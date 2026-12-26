-- Staging first; MySQL DDL auto-commits. Inspect for an existing table before running.
CREATE TABLE stock_overview_adjustment_requests (
 request_key CHAR(64) NOT NULL PRIMARY KEY,
 request_fingerprint CHAR(64) NOT NULL,
 adjustment_id INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
