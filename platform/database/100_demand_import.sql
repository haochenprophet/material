-- 100 demand batch import audit
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_import_batch (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  filename VARCHAR(160) NOT NULL DEFAULT '',
  total_rows INT NOT NULL DEFAULT 0,
  groups_created INT NOT NULL DEFAULT 0,
  groups_duplicate INT NOT NULL DEFAULT 0,
  groups_failed INT NOT NULL DEFAULT 0,
  errors_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_import_batch_owner (owner_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand batch import audit';
