-- Run once per tenant, after taking a backup. InnoDB required.
CREATE TABLE rx_record_requests (
 request_key CHAR(64) NOT NULL PRIMARY KEY,
 request_fingerprint CHAR(64) NOT NULL,
 prescription_id INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
