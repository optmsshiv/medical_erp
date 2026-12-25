-- STAGING FIRST. Check existing column/table names and backup. MySQL DDL auto-commits.
ALTER TABLE users ADD COLUMN is_authorised_pharmacist TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE pharmacist_authorisation_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id INT UNSIGNED NOT NULL, actor_name VARCHAR(150) NOT NULL,
  target_id INT UNSIGNED NOT NULL, target_name VARCHAR(150) NOT NULL,
  previous_value TINYINT(1) NOT NULL, new_value TINYINT(1) NOT NULL,
  registration_no VARCHAR(40) NOT NULL, documents_verified TINYINT(1) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY target_history (target_id,id), KEY actor_history (actor_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
