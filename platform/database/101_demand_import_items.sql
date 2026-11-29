-- 101 demand import batch items / rollback
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_import_item (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  rfq_no VARCHAR(40) NOT NULL DEFAULT '',
  title VARCHAR(160) NOT NULL DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT 'created' COMMENT 'created/duplicate/rolled_back',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_import_item (batch_id, rfq_no),
  KEY idx_sc_demand_import_item_batch (batch_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand import batch items';
