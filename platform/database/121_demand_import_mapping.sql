-- 121 demand import mapping profiles
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_import_mapping (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  name VARCHAR(80) NOT NULL DEFAULT '',
  mapping_json TEXT NOT NULL,
  headers_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_mapping_owner_name (owner_id, name),
  KEY idx_sc_demand_mapping_owner (owner_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand import column mapping profiles';
