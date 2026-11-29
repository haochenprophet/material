-- 115 demand automation lock
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_automation_lock (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lock_name VARCHAR(64) NOT NULL,
  owner_run_no VARCHAR(48) NOT NULL,
  acquired_at DATETIME(3) NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  released_at DATETIME(3) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_lock_active (lock_name, released_at, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='automation run lock (no delete)';
