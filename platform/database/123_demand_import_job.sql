-- 123 demand import async jobs
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_import_job (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  filename VARCHAR(160) NOT NULL DEFAULT '',
  csv_text MEDIUMTEXT NOT NULL,
  mapping_json TEXT NOT NULL,
  draft TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'queued',
  total_rows INT NOT NULL DEFAULT 0,
  batch_id BIGINT UNSIGNED NULL DEFAULT NULL,
  result_json TEXT NOT NULL,
  error_text VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  started_at DATETIME(3) NULL DEFAULT NULL,
  finished_at DATETIME(3) NULL DEFAULT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_demand_import_job_owner (owner_id, id),
  KEY idx_demand_import_job_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand import async jobs';
